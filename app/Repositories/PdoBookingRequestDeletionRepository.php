<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Database\BookingCapabilityGrantGuard;
use App\Database\BookingRequestDeletionGrantPlan;
use App\Database\BookingSoftDelete;
use App\Database\GrantVerifier;
use App\Database\MigrationTarget;
use App\Database\Migration007TargetIdentity;
use App\Modules\Booking\BookingRequestDeletionRepository;
use App\Services\AuditLogger;
use PDO;

final class PdoBookingRequestDeletionRepository implements BookingRequestDeletionRepository
{
    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $db->getAttribute(PDO::ATTR_EMULATE_PREPARES) !== false) {
            throw new \RuntimeException('BOOKING_PDO_REJECTED');
        }
        $identity = $db->query('SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name, @@GLOBAL.partial_revokes AS partial_revokes')->fetch(PDO::FETCH_ASSOC);
        if (($identity['db_name'] ?? '') !== \App\Database\RuntimeDatabase::name()
            || ($identity['account_name'] ?? '') !== 'up_van_auth_test@127.0.0.1'
            || $db->query('SELECT @@server_uuid')->fetchColumn() !== \App\Database\RuntimeDatabase::serverUuid()
            || !BookingSoftDelete::available($db)) {
            throw new \RuntimeException('BOOKING_DELETE_TARGET_REJECTED');
        }
        // Read-only probes fail closed if any field required to release an assignment is absent or unreadable.
        $db->query('SELECT id, requester_id, requested_vehicle_id, workflow_status, version, deleted_at FROM booking_requests LIMIT 0');
        $db->query('SELECT id, booking_request_id, vehicle_id, status, starts_at, driver_acknowledged_at, actual_return_at FROM vehicle_assignments LIMIT 0');
        $resolved = GrantVerifier::currentUserGrants($db);
        $fuel = \App\Database\RuntimeColumnProbe::inspect($db, 'vehicles', 'fuel_type')['status'] === 'PRESENT';
        $evaluation = BookingCapabilityGrantGuard::evaluate(
            $resolved['grants'], BookingRequestDeletionGrantPlan::rules(), (bool)$identity['partial_revokes'],
            $resolved['roles_resolved'], $fuel,
        );
        if ($evaluation['status'] !== 'PASS') throw new \RuntimeException('BOOKING_DELETE_GRANTS_REJECTED');
    }

    public function transaction(callable $operation): mixed
    {
        if ($this->db->inTransaction()) throw new \RuntimeException('BOOKING_NESTED_TRANSACTION');
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->db->beginTransaction();
        try { $result = $operation(); $this->db->commit(); return $result; }
        catch (\Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
    }

    public function requestSnapshot(int $id): ?array
    {
        $q = $this->db->prepare('SELECT id, requester_id, requested_vehicle_id, workflow_status, version FROM booking_requests WHERE id=:id AND deleted_at IS NULL');
        $q->execute(['id'=>$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function assignmentVehicleSnapshots(int $bookingId): array
    {
        $this->requireTransaction();
        $q = $this->db->prepare('SELECT id, vehicle_id, status FROM vehicle_assignments WHERE booking_request_id=:id ORDER BY id');
        $q->execute(['id'=>$bookingId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function lockVehicle(int $vehicleId): ?array
    {
        $this->requireTransaction();
        $q = $this->db->prepare('SELECT id FROM vehicles WHERE id=:id FOR UPDATE');
        $q->execute(['id'=>$vehicleId]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function lockRequest(int $id, ?int $ownerId): ?array
    {
        $this->requireTransaction();
        $sql = 'SELECT id, requester_id, requested_vehicle_id, workflow_status, version FROM booking_requests WHERE id=:id AND deleted_at IS NULL';
        $params = ['id'=>$id];
        if ($ownerId !== null) { $sql .= ' AND requester_id=:owner'; $params['owner'] = $ownerId; }
        $q = $this->db->prepare($sql.' FOR UPDATE');
        $q->execute($params);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function lockAssignments(int $bookingId): array
    {
        $this->requireTransaction();
        $q = $this->db->prepare("SELECT id, vehicle_id, status, driver_acknowledged_at, actual_return_at,
            (starts_at > UTC_TIMESTAMP(6)) AS starts_in_future
            FROM vehicle_assignments WHERE booking_request_id=:id ORDER BY id FOR UPDATE");
        $q->execute(['id'=>$bookingId]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasPersonalArchive(int $bookingId, int $ownerId): bool
    {
        $this->requireTransaction();
        $q = $this->db->prepare("SELECT 1 FROM audit_logs
            WHERE user_id=:owner AND action='booking.request.personal_archived'
                AND entity_type='booking_request' AND entity_id=:id LIMIT 1");
        $q->execute(['owner'=>$ownerId,'id'=>(string)$bookingId]);
        return $q->fetchColumn() !== false;
    }

    public function auditPersonalArchive(int $id, int $actorId, string $status, int $version, string $reason): void
    {
        $this->requireTransaction();
        (new AuditLogger($this->db))->record($actorId, 'booking.request.personal_archived', 'booking_request', (string)$id, [
            'scope'=>'own','workflow_status'=>$status,'request_version'=>$version,
            'operation'=>'personal_archive','reason'=>$reason,
        ]);
    }

    public function cancelActiveAssignment(int $assignmentId, int $actorId, string $reason): bool
    {
        $this->requireTransaction();
        // Every status can be removed: cancel any active assignment regardless of trip
        // start or driver acknowledgement, so the calendar and driver schedule stay
        // consistent with a soft-deleted request (completed/cancelled rows are untouched).
        $q = $this->db->prepare("UPDATE vehicle_assignments
            SET status='cancelled', cancelled_at=UTC_TIMESTAMP(6), cancelled_by=:actor,
                cancellation_reason=:reason, updated_by=:editor
            WHERE id=:id AND status='active'");
        $q->execute(['actor'=>$actorId,'reason'=>$reason,'editor'=>$actorId,'id'=>$assignmentId]);
        return $q->rowCount() === 1;
    }

    public function softDelete(int $id, ?int $ownerId, int $version, int $actorId, string $reason): bool
    {
        $this->requireTransaction();
        $sql = 'UPDATE booking_requests SET deleted_at=UTC_TIMESTAMP(6), deleted_by=:actor, deletion_reason=:reason, updated_by=:editor, version=version+1 WHERE id=:id AND version=:version AND deleted_at IS NULL';
        $params = ['actor'=>$actorId,'reason'=>$reason,'editor'=>$actorId,'id'=>$id,'version'=>$version];
        if ($ownerId !== null) { $sql .= ' AND requester_id=:owner'; $params['owner'] = $ownerId; }
        $q = $this->db->prepare($sql);
        $q->execute($params);
        return $q->rowCount() === 1;
    }

    public function auditDeletion(int $id, int $actorId, string $scope, string $status, int $version, array $cancelledAssignmentIds, string $reason): void
    {
        $this->requireTransaction();
        (new AuditLogger($this->db))->record($actorId, 'booking.request.deleted', 'booking_request', (string)$id, [
            'scope'=>$scope,'workflow_status'=>$status,'from_version'=>$version,'to_version'=>$version+1,
            'reason'=>$reason,'cancelled_assignment_ids'=>array_values($cancelledAssignmentIds),
        ]);
    }

    private function requireTransaction(): void
    {
        if (!$this->db->inTransaction()) throw new \RuntimeException('BOOKING_DELETE_REQUIRES_TRANSACTION');
    }
}
