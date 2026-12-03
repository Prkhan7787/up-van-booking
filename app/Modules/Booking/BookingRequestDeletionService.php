<?php
declare(strict_types=1);
namespace App\Modules\Booking;

use App\Core\AuthorizationException;
use App\Models\AuthenticatedPrincipal;
use App\Services\AuthorizationPolicy;
use DomainException;

final class BookingRequestDeletionService
{
    private const OWN_REASON = 'requester_all_status_removal';
    private const STAFF_REASON = 'staff_all_status_removal';

    public function __construct(private readonly BookingRequestDeletionRepository $repository) {}

    public function deleteOwn(AuthenticatedPrincipal $actor, int $id, int $version): string
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles, 'booking.request.delete_own')) throw new AuthorizationException();
        return $this->delete($actor, $id, $version, $actor->userId, 'own', self::OWN_REASON);
    }

    public function deleteAny(AuthenticatedPrincipal $actor, int $id, int $version): string
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles, 'booking.officer_request.delete')) throw new AuthorizationException();
        return $this->delete($actor, $id, $version, null, 'staff', self::STAFF_REASON);
    }

    private function delete(AuthenticatedPrincipal $actor, int $id, int $version, ?int $ownerId, string $scope, string $reason): string
    {
        if ($id < 1 || $version < 1 || $version >= 4294967295) throw new \InvalidArgumentException('BOOKING_ID_INVALID');
        return $this->repository->transaction(function () use ($actor, $id, $version, $ownerId, $scope, $reason): string {
            $snapshot = $this->repository->requestSnapshot($id);
            if ($snapshot === null) throw new DomainException('BOOKING_DELETE_CONFLICT');
            if ($ownerId !== null && (int)$snapshot['requester_id'] !== $ownerId) throw new AuthorizationException();

            $vehicleId = (int)($snapshot['requested_vehicle_id'] ?? 0);
            $assignmentSnapshots = $this->repository->assignmentVehicleSnapshots($id);
            $vehicleIds = $vehicleId > 0 ? [$vehicleId] : [];
            foreach ($assignmentSnapshots as $assignment) {
                if (($assignment['status'] ?? null) !== 'active') continue;
                $assignedVehicleId = (int)($assignment['vehicle_id'] ?? 0);
                if ($assignedVehicleId < 1) throw new DomainException('BOOKING_DELETE_ASSIGNMENT_STATE_INVALID');
                $vehicleIds[] = $assignedVehicleId;
            }
            $vehicleIds = array_values(array_unique(array_filter($vehicleIds, static fn(int $candidate): bool => $candidate > 0)));
            sort($vehicleIds, SORT_NUMERIC);
            foreach ($vehicleIds as $candidate) {
                if ($this->repository->lockVehicle($candidate) === null) throw new DomainException('BOOKING_DELETE_CONFLICT');
            }

            $row = $this->repository->lockRequest($id, $ownerId);
            if ($row === null) {
                if ($ownerId !== null) throw new AuthorizationException();
                throw new DomainException('BOOKING_DELETE_CONFLICT');
            }
            if ((int)$row['version'] !== $version
                || (int)($row['requested_vehicle_id'] ?? 0) !== $vehicleId
                || !in_array((string)$row['workflow_status'], BookingState::STATUSES, true)) {
                throw new DomainException('BOOKING_DELETE_CONFLICT');
            }

            if ($ownerId !== null && $this->repository->hasPersonalArchive($id, $ownerId)) {
                throw new DomainException('BOOKING_DELETE_CONFLICT');
            }

            $assignments = $this->repository->lockAssignments($id);
            $snapshotAssignments = [];
            foreach ($assignmentSnapshots as $assignment) {
                $snapshotAssignments[(int)$assignment['id']] = [(int)$assignment['vehicle_id'], (string)$assignment['status']];
            }
            $lockedAssignments = [];
            foreach ($assignments as $assignment) {
                $lockedAssignments[(int)$assignment['id']] = [(int)$assignment['vehicle_id'], (string)$assignment['status']];
            }
            ksort($snapshotAssignments, SORT_NUMERIC);
            ksort($lockedAssignments, SORT_NUMERIC);
            if ($snapshotAssignments !== $lockedAssignments) throw new DomainException('BOOKING_DELETE_CONFLICT');

            $archivePersonal = false;
            foreach ($assignments as $assignment) {
                $assignmentStatus = (string)($assignment['status'] ?? '');
                if ($assignmentStatus === 'completed' || $assignmentStatus === 'cancelled') continue;
                if ($assignmentStatus !== 'active') throw new DomainException('BOOKING_DELETE_ASSIGNMENT_STATE_INVALID');
                // An acknowledged or started trip remains operational; archive it before considering release.
                if (empty($assignment['starts_in_future'])
                    || $assignment['driver_acknowledged_at'] !== null
                    || $assignment['actual_return_at'] !== null) {
                    if ($ownerId === null) throw new DomainException('BOOKING_DELETE_ASSIGNMENT_IN_PROGRESS');
                    $archivePersonal = true;
                    break;
                }
            }

            if ($archivePersonal) {
                $this->repository->auditPersonalArchive($id, $actor->userId, (string)$row['workflow_status'], $version, self::OWN_REASON);
                return 'archived';
            }

            $cancelled = [];
            foreach ($assignments as $assignment) {
                if ((string)($assignment['status'] ?? '') !== 'active') continue;
                $assignmentId = (int)($assignment['id'] ?? 0);
                if ($assignmentId < 1 || !$this->repository->cancelActiveAssignment($assignmentId, $actor->userId, $reason)) {
                    throw new DomainException('BOOKING_DELETE_CONFLICT');
                }
                $cancelled[] = $assignmentId;
            }

            if (!$this->repository->softDelete($id, $ownerId, $version, $actor->userId, $reason)) {
                throw new DomainException('BOOKING_DELETE_CONFLICT');
            }
            $this->repository->auditDeletion($id, $actor->userId, $scope, (string)$row['workflow_status'], $version, $cancelled, $reason);
            return 'deleted';
        });
    }
}
