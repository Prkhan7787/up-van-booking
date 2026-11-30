<?php
declare(strict_types=1);
namespace App\Contracts;

interface DriverScheduleRepository
{
    public function isLinked(int $userId): bool;
    public function listAssignments(?int $userId): array;
    public function findAssignment(?int $userId, int $assignmentId): ?array;
    public function listAssignmentPassengers(?int $userId, int $assignmentId): array;
}
