<?php
declare(strict_types=1);
namespace App\Contracts;

interface DriverScheduleRepository
{
    public function isLinked(int $userId): bool;
    /** Null user ID is reserved for an explicitly authorized staff-wide view. */
    public function listAssignments(?int $userId): array;
    public function findAssignment(?int $userId, int $assignmentId): ?array;
    public function listAssignmentPassengers(?int $userId, int $assignmentId): array;
}
