<?php
declare(strict_types=1);
namespace App\Modules\Booking;

interface BookingRequestDeletionRepository
{
    public function transaction(callable $operation): mixed;
    public function requestSnapshot(int $id): ?array;
    /** @return list<array{id:int,vehicle_id:int,status:string}> */
    public function assignmentVehicleSnapshots(int $bookingId): array;
    public function lockVehicle(int $vehicleId): ?array;
    public function lockRequest(int $id, ?int $ownerId): ?array;
    /** @return list<array<string,mixed>> */
    public function lockAssignments(int $bookingId): array;
    public function hasPersonalArchive(int $bookingId, int $ownerId): bool;
    public function auditPersonalArchive(int $id, int $actorId, string $status, int $version, string $reason): void;
    public function cancelActiveAssignment(int $assignmentId, int $actorId, string $reason): bool;
    public function softDelete(int $id, ?int $ownerId, int $version, int $actorId, string $reason): bool;
    public function auditDeletion(int $id, int $actorId, string $scope, string $status, int $version, array $cancelledAssignmentIds, string $reason): void;
}
