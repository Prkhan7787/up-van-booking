<?php
declare(strict_types=1);
namespace App\Modules\Booking;

/** Persisted identity and workflow state only; no client roles or proposed resource assignment. */
final readonly class BookingState
{
    // Legacy persisted values remain readable so historical requests do not break list/detail rendering.
    // BookingTransitionPolicy intentionally has no edges from or to these retired states.
    public const LEGACY_STATUSES=['pending_approval','awaiting_rejection_notice'];
    public const STATUSES=['draft','submitted','under_review','awaiting_assignment','assigned','completed','closed_rejected','cancelled',...self::LEGACY_STATUSES];
    public function __construct(public int $id,public int $ownerId,public string $status,public int $version)
    {
        if ($id<1 || $ownerId<1 || $version<1 || $version>4294967295 || !in_array($status,self::STATUSES,true)) throw new \InvalidArgumentException('Invalid booking state.');
    }
    public function next(string $status): self {return new self($this->id,$this->ownerId,$status,$this->version+1);}
}
