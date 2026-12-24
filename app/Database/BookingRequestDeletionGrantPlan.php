<?php
declare(strict_types=1);
namespace App\Database;

/** Proposed least-privilege additions for gated all-status deletion; this class never executes GRANT. */
final class BookingRequestDeletionGrantPlan
{
    public static function runtimeAllowance(): array
    {
        return ['tables'=>[
            'booking_requests'=>[
                'SELECT'=>['id','requester_id','requested_vehicle_id','workflow_status','version','deleted_at'],
                'UPDATE'=>['deleted_at','deleted_by','deletion_reason','updated_by','version'],
            ],
            'vehicles'=>['SELECT'=>['id'],'UPDATE'=>['updated_by']],
            'vehicle_assignments'=>[
                'SELECT'=>['id','booking_request_id','vehicle_id','status','starts_at','driver_acknowledged_at','actual_return_at'],
                'UPDATE'=>['status','cancelled_at','cancelled_by','cancellation_reason','updated_by'],
            ],
            'audit_logs'=>[
                'SELECT'=>['user_id','action','entity_type','entity_id'],
                'INSERT'=>['user_id','action','entity_type','entity_id','metadata'],
            ],
        ]];
    }

    public static function rules(): array
    {
        return BookingCapabilityGrantGuard::merge(AuthRuntimeGrantPlan::rules(), self::runtimeAllowance());
    }

    /** Proposal only; applying these permissions requires separate owner approval. */
    public static function supplementalSql(): array
    {
        $account = "'up_van_auth_test'@'127.0.0.1'";
        return [
            // Keep every column grant separate: combined column grants appeared in
            // SHOW GRANTS but were ineffective in local MySQL 8.4.9 privilege probes.
            "GRANT SELECT (`driver_acknowledged_at`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT SELECT (`actual_return_at`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT UPDATE (`status`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT UPDATE (`cancelled_at`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT UPDATE (`cancelled_by`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT UPDATE (`cancellation_reason`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
            "GRANT UPDATE (`updated_by`) ON `" . RuntimeDatabase::name() . "`.`vehicle_assignments` TO {$account}",
        ];
    }
}
