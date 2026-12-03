<?php
declare(strict_types=1);
namespace App\Database;

/** Minimal test-only grants for requester-owned Draft soft deletion. */
final class RequesterDraftDeletionGrantPlan
{
    public static function rules(): array
    {
        return BookingCapabilityGrantGuard::merge(
            AuthRuntimeGrantPlan::rules(),
            BookingSoftDelete::READ_GRANTS,
            BookingSoftDelete::WRITE_GRANTS,
            ['tables'=>[
                'booking_requests'=>[
                    'SELECT'=>['id','requester_id','workflow_status','version'],
                ],
                'audit_logs'=>['INSERT'=>['user_id','action','entity_type','entity_id','metadata']],
            ]]
        );
    }
}
