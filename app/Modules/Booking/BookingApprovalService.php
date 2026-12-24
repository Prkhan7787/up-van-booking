<?php
declare(strict_types=1);
namespace App\Modules\Booking;

use App\Core\AuthorizationException;
use App\Models\AuthenticatedPrincipal;
use App\Services\AuthorizationPolicy;

final class BookingApprovalService
{
    public const RESULT_STATUSES = ['awaiting_assignment','assigned','completed','closed_rejected'];
    public const EDITABLE = ['submitted', 'under_review'];
    public const OFFICER_VISIBLE = ['submitted', 'under_review', 'awaiting_assignment', 'assigned', 'completed', 'closed_rejected', 'cancelled'];
    private const SECTION3 = ['approval_outcome', 'rejection_reason', 'rejection_reason_continued', 'approver_printed_name', 'approver_position', 'decision_day', 'decision_month', 'decision_year'];

    /** Authority is provisioned on the server by user ID and never taken from form data. */
    public function __construct(private readonly BookingApprovalRepository $repo, private readonly array $authorities = []) {}

    /** Save the officer's requester-facing result and finish the workflow decision. */
    public function submitOfficerResult(AuthenticatedPrincipal $actor, int $id, int $version, array $post): void
    {
        $this->requirePermission($actor, 'booking.officer_request.forward');
        $result = self::section3($post);
        if (!in_array($result['approval_outcome'], ['approved', 'rejected'], true)) {
            throw new \InvalidArgumentException('BOOKING_OFFICER_RESULT_REQUIRED');
        }
        if ($result['approval_outcome'] === 'rejected'
            && trim($result['rejection_reason'] . ' ' . $result['rejection_reason_continued']) === '') {
            throw new \InvalidArgumentException('BOOKING_OFFICER_RESULT_REASON_REQUIRED');
        }

        $this->repo->transaction(function () use ($actor, $id, $version, $post, $result): void {
            $operatorName = trim((string)($actor->displayName ?? ''));
            if ($operatorName === '' || !A4RequestSnapshot::validDocumentText($operatorName)) {
                throw new \DomainException('BOOKING_OFFICER_NAME_REQUIRED');
            }
            $actionAt = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Bangkok'));
            $operatorFields = [
                'officer_printed_name'=>$operatorName,
                'officer_day'=>$actionAt->format('j'),
                'officer_month'=>$actionAt->format('n'),
                'officer_year'=>(string)((int)$actionAt->format('Y') + 543),
            ];
            $authoritativePost = array_replace($post, $operatorFields);
            $edit = BookingSubmissionService::editInTransaction($this->repo, $actor, $id, $version, $authoritativePost, true, $result['approval_outcome']==='approved');
            $row = $this->lockedRow($id, $edit['version'], self::EDITABLE);
            $snapshot = json_decode($row['a4_request_data'], true, 32, JSON_THROW_ON_ERROR);
            $priorDraft = A4RequestSnapshot::section3($row['a4_request_data'], 'section3_draft');
            $priorDecision = A4RequestSnapshot::section3($row['a4_request_data'], 'section3_decision');
            // This field is not editable by the officer; retain a previously prepared printed name only.
            $result['approver_printed_name'] = (string)($priorDraft['approver_printed_name'] ?? $priorDecision['approver_printed_name'] ?? '');
            $result = array_replace($result, $operatorFields, [
                'officer_action_actor_user_id'=>$actor->userId,
                'officer_action_name'=>$operatorName,
                'officer_action_at'=>$actionAt->format(\DateTimeInterface::ATOM),
            ]);
            $snapshot = A4RequestSnapshot::withSection3($row['a4_request_data'], 'section3_officer_result', $result);
            $state = $this->state($row);
            if ($state->status === 'submitted') $state = $this->transition($actor, $state, 'under_review');
            $revision = $state->version + 1;
            $digestRow = $row;
            $digestRow['a4_request_data'] = $snapshot;
            $digest = A4RequestSnapshot::documentDigest($digestRow);
            $snapshotData = json_decode($snapshot, true, 32, JSON_THROW_ON_ERROR);
            $snapshotData['external_delivery'] = [
                'target'=>'up_dms', 'status'=>'prepared_not_sent',
                'prepared_at'=>$snapshotData['external_delivery']['prepared_at'] ?? gmdate('c'),
                'revision'=>$revision, 'digest'=>$digest,
            ];
            $prepared = self::encodeSnapshot($snapshotData);
            $finalStatus = 'closed_rejected';
            if ($result['approval_outcome'] === 'approved') {
                $driverUserId=A4RequestSnapshot::driverUserId($row['a4_request_data']??null);
                if($driverUserId===null)throw new \DomainException('BOOKING_DRIVER_REQUIRED');
                $driver=$this->repo->lockDriverUser($driverUserId);
                if($driver===null)throw new \DomainException('BOOKING_DRIVER_UNAVAILABLE');
                $start=$row['requested_start_at']??null;$end=$row['requested_end_at']??null;
                if(!is_string($start)||!is_string($end)||$start>=$end)throw new \DomainException('BOOKING_DRIVER_SCHEDULE_REQUIRED');
                if($this->repo->hasDriverConflict($driverUserId,$start,$end,$id))throw new \DomainException('BOOKING_DRIVER_WINDOW_CONFLICT');
                $vehicleId=(int)($row['requested_vehicle_id']??0);
                if($vehicleId<1)throw new \DomainException('BOOKING_VEHICLE_UNAVAILABLE');
                $this->repo->createDriverAssignment($id,$vehicleId,(int)$driver['driver_id'],$start,$end,$actor->userId);
                $state = $this->transition($actor, $state, 'awaiting_assignment');
                $finalStatus='assigned';
            }
            if (!$this->repo->publishOfficerResult($id, $actor->userId, $result['approval_outcome'])) {
                throw new \DomainException('BOOKING_OFFICER_RESULT_ALREADY_PUBLISHED');
            }
            $after = $this->transition($actor, $state, $finalStatus, $prepared);
            $this->repo->auditOfficerResult($id, $actor->userId, $result['approval_outcome'], $after->version);
        });
    }

    private static function encodeSnapshot(array $snapshot): string
    {
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($json) > 170000) throw new \DomainException('BOOKING_PAYLOAD_TOO_LARGE');
        return $json;
    }

    public function sign(AuthenticatedPrincipal $actor, int $id, int $version, string $name): void
    {
        $this->requirePermission($actor, 'booking.signature.own');
        $this->repo->transaction(function () use ($actor, $id, $version, $name): void {
            $row = $this->lockedRow($id, $version, self::EDITABLE);
            if ((int)$row['requester_id'] !== $actor->userId) throw new AuthorizationException();
            $snapshot = json_decode($row['a4_request_data'], true, 32, JSON_THROW_ON_ERROR);
            $digest = A4RequestSnapshot::documentDigest($row);
            $revision = $snapshot['circulation']['revision'] ?? $version;
            $circulationDigest = $snapshot['circulation']['digest'] ?? $digest;
            if (!is_int($revision) || $revision > $version
                || !is_string($circulationDigest) || !hash_equals($circulationDigest, $digest)) {
                throw new \DomainException('BOOKING_VERSION_CONFLICT');
            }
            foreach (($snapshot['signatures'] ?? []) as $existing) {
                if (($existing['actor'] ?? null) === $actor->userId && hash_equals($digest, $existing['digest'] ?? '')) {
                    throw new \DomainException('BOOKING_VERSION_CONFLICT');
                }
            }
            if ($name === '' || $name !== trim($snapshot['fields']['requester_name'] ?? '')) {
                throw new \InvalidArgumentException('SIGNER_NAME_MISMATCH');
            }
            $snapshot['signatures'][$revision] = ['revision'=>$revision, 'name'=>$name,
                'actor'=>$actor->userId, 'signed_at'=>gmdate('c'), 'digest'=>$digest, 'source'=>'internal'];
            $before = $this->state($row);
            if (!$this->repo->saveSection3($id,$version,$actor->userId,self::encodeSnapshot($snapshot))) {
                throw new \DomainException('BOOKING_VERSION_CONFLICT');
            }
            $this->repo->audit('booking.requester_signed',$actor->userId,$before,$before->next($before->status));
        });
    }

    public function notifyRequester(AuthenticatedPrincipal $actor, int $id, int $version): void
    {
        $this->requirePermission($actor, 'booking.officer_request.notify');
        $this->repo->transaction(function () use ($actor,$id,$version): void {
            $row = $this->lockedRow($id,$version,self::RESULT_STATUSES);
            $outcome = $this->repo->decisionOutcome($id);
            $expected = $row['workflow_status'] === 'closed_rejected' ? 'rejected' : 'approved';
            if ($outcome !== $expected) throw new \DomainException('BOOKING_NOTIFICATION_NO_DECISION');
            if (!$this->repo->publishNotification($id,$actor->userId,$outcome)) {
                throw new \DomainException('BOOKING_NOTIFICATION_ALREADY_PUBLISHED');
            }
            $before = $this->state($row);
            $after = $before->next($before->status);
            if (!$this->repo->saveApprovalState($before,$after,$actor->userId)) throw new \DomainException('BOOKING_VERSION_CONFLICT');
            $this->repo->audit('booking.requester_notified',$actor->userId,$before,$after);
        });
    }

    public function ownedList(AuthenticatedPrincipal $actor, int $page, string $status='all'): array
    {
        $this->requirePermission($actor,'workspace.view');
        if(!in_array($status,['all','approved','rejected','pending'],true))$status='all';
        return $this->repo->ownedList($actor->userId,26,($page-1)*25,$status);
    }

    public function ownedDetail(AuthenticatedPrincipal $actor, int $id): array
    {
        $this->requirePermission($actor,'workspace.view');
        $row = $this->repo->ownedDetail($id,$actor->userId);
        if ($row === null || (int)$row['requester_id'] !== $actor->userId) throw new AuthorizationException();
        return $row;
    }

    public function saveAdminDraft(AuthenticatedPrincipal $actor, int $id, int $version, array $post): void
    {
        $this->requirePermission($actor, 'booking.section3_draft.edit');
        $fields = self::section3($post);
        $this->repo->transaction(function () use ($actor, $id, $version, $fields): void {
            $row = $this->lockedRow($id, $version, self::EDITABLE);
            $this->storeSection3($row, $actor, 'section3_draft', $fields);
            $this->repo->auditSection3($id, $actor->userId, $version);
        });
    }

    private function lockScheduled(int $id, int $version, array $statuses): array
    {
        $before = $this->repo->officerEditSnapshot($id);
        if (!$before || (int)$before['version'] !== $version || !in_array($before['workflow_status'], $statuses, true)) {
            throw new \DomainException('BOOKING_VERSION_CONFLICT');
        }
        $vehicleId = (int)($before['requested_vehicle_id'] ?? 0);
        $vehicle = $vehicleId > 0 ? $this->repo->lockVehicle($vehicleId) : null;
        $row = $this->lockedRow($id, $version, $statuses);
        if ((int)($row['requested_vehicle_id'] ?? 0) !== $vehicleId) throw new \DomainException('BOOKING_VERSION_CONFLICT');
        return $row + ['locked_vehicle'=>$vehicle];
    }

    private function lockedRow(int $id, int $version, array $statuses): array
    {
        $row = $this->repo->lockOfficerEditableRequest($id);
        if (!$row || (int)$row['version'] !== $version || !in_array($row['workflow_status'], $statuses, true)) {
            throw new \DomainException('BOOKING_VERSION_CONFLICT');
        }
        return $row;
    }

    private function assertNoConflict(array $row): void
    {
        $vehicle = $row['locked_vehicle'];
        if (empty($vehicle['is_active'])) throw new \DomainException('BOOKING_VEHICLE_UNAVAILABLE');
        if ((int)$vehicle['passenger_capacity'] < (int)($row['passenger_count'] ?? 0)) throw new \DomainException('BOOKING_VEHICLE_CAPACITY');
        $vehicleId = (int)$row['requested_vehicle_id'];
        $start = $row['requested_start_at'];
        $end = $row['requested_end_at'];
        if ($this->repo->hasRequestConflict($vehicleId, $start, $end, (int)$row['id'])
            || $this->repo->hasAssignmentConflict($vehicleId, $start, $end)) throw new \DomainException('BOOKING_WINDOW_CONFLICT');
    }

    private function transition(AuthenticatedPrincipal $actor, BookingState $before, string $status, ?string $snapshot = null, string $event = 'booking.status_changed'): BookingState
    {
        $after = $before->next($status);
        if (!$this->repo->saveApprovalState($before, $after, $actor->userId, $snapshot)) throw new \DomainException('BOOKING_VERSION_CONFLICT');
        $this->repo->appendHistory($actor->userId, $before, $after);
        $this->repo->audit($event, $actor->userId, $before, $after);
        return $after;
    }

    private function state(array $row): BookingState
    {
        return new BookingState((int)$row['id'], (int)$row['requester_id'], $row['workflow_status'], (int)$row['version']);
    }

    private function storeSection3(array $row, AuthenticatedPrincipal $actor, string $key, array $value): void
    {
        $snapshot = A4RequestSnapshot::withSection3($row['a4_request_data'] ?? null, $key, $value);
        if (!$this->repo->saveSection3((int)$row['id'], (int)$row['version'], $actor->userId, $snapshot)) {
            throw new \DomainException('BOOKING_VERSION_CONFLICT');
        }
    }

    public static function section3(array $post, bool $documentDraft = false): array
    {
        $fields = [];
        foreach (self::SECTION3 as $key) {
            $value = $post[$key] ?? '';
            if ($documentDraft ? !A4RequestSnapshot::validDocumentText($value) : (!is_string($value) || preg_match('/\A[^\p{C}]{0,1000}\z/u', $value) !== 1)) {
                throw new \InvalidArgumentException('BOOKING_DECISION_INVALID');
            }
            $fields[$key] = $documentDraft ? $value : trim($value);
        }
        if (!$documentDraft && !in_array($fields['approval_outcome'], ['', 'approved', 'rejected'], true)) {
            throw new \InvalidArgumentException('BOOKING_DECISION_INVALID');
        }
        return $fields;
    }

    private function requirePermission(AuthenticatedPrincipal $actor, string $permission): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles, $permission)) throw new AuthorizationException();
    }
}
