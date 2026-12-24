<?php
declare(strict_types=1);
namespace App\Database;

/** Exact extra runtime capability required by Driver profile, linking and own-schedule reads. */
final class DriverAuthGrantPlan
{
    public static function additions(): array
    {
        return ['database'=>[], 'tables'=>[
            'users'=>['SELECT'=>['display_name','nickname']],
            'drivers'=>[
                'SELECT'=>['id','staff_code','display_name','is_active','user_id'],
                'UPDATE'=>['user_id'],
            ],
            'vehicle_assignments'=>['SELECT'=>['id','booking_request_id','vehicle_id','driver_id','starts_at','ends_at','status']],
            'booking_requests'=>['SELECT'=>['id','request_number','requester_name','coordinator_name','coordinator_phone','workflow_status','pickup_location','dropoff_location','a4_request_data']],
            'vehicles'=>['SELECT'=>['id','label','registration_number']],
            'booking_passengers'=>['SELECT'=>['id','booking_request_id','display_name','affiliation']],
        ]];
    }

    public static function rules(): array
    {
        return BookingCapabilityGrantGuard::merge(AuthRuntimeGrantPlan::rules(), self::additions());
    }

    /** Review artifact only. These grants are never executed by application code. */
    public static function grantSql(): array
    {
        $base = AuthRuntimeGrantPlan::grantSql(false);
        $schema = RuntimeDatabase::name();
        $account = "'up_van_auth_test'@'127.0.0.1'";
        return [...$base,
            "GRANT SELECT (`display_name`, `nickname`) ON `{$schema}`.`users` TO {$account}",
            "GRANT SELECT (`id`, `staff_code`, `display_name`, `is_active`, `user_id`), UPDATE (`user_id`) ON `{$schema}`.`drivers` TO {$account}",
            "GRANT SELECT (`id`, `booking_request_id`, `vehicle_id`, `driver_id`, `starts_at`, `ends_at`, `status`) ON `{$schema}`.`vehicle_assignments` TO {$account}",
            "GRANT SELECT (`id`, `request_number`, `workflow_status`, `requester_name`, `coordinator_name`, `coordinator_phone`, `pickup_location`, `dropoff_location`, `a4_request_data`) ON `{$schema}`.`booking_requests` TO {$account}",
            "GRANT SELECT (`id`, `label`, `registration_number`) ON `{$schema}`.`vehicles` TO {$account}",
            "GRANT SELECT (`id`, `booking_request_id`, `display_name`, `affiliation`) ON `{$schema}`.`booking_passengers` TO {$account}",
        ];
    }
}
