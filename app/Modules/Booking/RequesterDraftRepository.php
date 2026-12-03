<?php
declare(strict_types=1);
namespace App\Modules\Booking;

interface RequesterDraftRepository
{
    public function transaction(callable $operation): mixed;
    public function listOwn(int $ownerId,int $limit,int $offset): array;
    public function listAll(int $limit,int $offset): array;
    public function find(int $id): ?array;
    /** Restrict requester detail/document reads in SQL, before fetching personal data. */
    public function findOwned(int $id,int $ownerId): ?array;
    public function lock(int $id): ?array;
    public function lockOwned(int $id,int $ownerId): ?array;
    public function insert(int $ownerId,array $fields): int;
    public function update(int $id,int $ownerId,int $expectedVersion,array $fields): bool;
    public function hasBlockingBookingAssignment(int $id): bool;
    public function hasAnyBookingAssignment(int $id): bool;
    /** Return IDs that remain requester-deletable from one owned-list page. */
    public function eligibleSubmittedDeletionIds(int $ownerId,array $ids): array;
    public function softDeleteDraft(int $id,int $ownerId,int $expectedVersion): bool;
    public function softDeleteSubmitted(int $id,int $ownerId,int $expectedVersion): bool;
    public function appendDraftHistory(int $id,int $actorId,int $version): void;
    public function auditDraft(string $action,int $id,int $actorId,int $version,array $metadata=[]): void;
}
