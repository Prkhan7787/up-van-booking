<?php
declare(strict_types=1);
namespace App\Database;

/** Review artifact only. Nothing in this class executes GRANT or REVOKE. */
final class AdminUserGrantPlan
{
    public static function rules(): array
    {
        $rules = AuthRuntimeGrantPlan::rules();
        $rules['tables']['users']['SELECT'] = ['id','username','email','display_name','is_active','created_at','password_hash','auth_version'];
        $rules['tables']['users']['INSERT'] = ['username','email','display_name','password_hash','is_active'];
        $rules['tables']['users']['UPDATE'] = ['display_name','password_hash','is_active','auth_version'];
        $rules['tables']['user_roles']['INSERT'] = ['user_id','role_id'];
        // MySQL has no column-scoped DELETE. This is limited to this one table.
        $rules['tables']['user_roles']['DELETE'] = null;
        return $rules;
    }

    public static function deletionRules(): array
    {
        return BookingCapabilityGrantGuard::merge(self::rules(), ['tables'=>[
            'users'=>['SELECT'=>['deleted_at','deleted_by'],'UPDATE'=>['deleted_at','deleted_by']],
            'drivers'=>['SELECT'=>['id','user_id'],'UPDATE'=>['is_active']],
            'booking_requests'=>['SELECT'=>['id','requester_id','workflow_status','a4_request_data','deleted_at']],
            'vehicle_assignments'=>['SELECT'=>['id','driver_id','status']],
        ]]);
    }

    public static function supplementalSql(): array
    {
        return [
            ("GRANT SELECT (`email`, `display_name`, `created_at`), INSERT (`username`, `email`, `display_name`, `password_hash`, `is_active`), UPDATE (`display_name`, `is_active`, `auth_version`) ON `".RuntimeDatabase::name()."`.`users` TO 'up_van_auth_test'@'127.0.0.1'"),
            ("GRANT INSERT (`user_id`, `role_id`), DELETE ON `".RuntimeDatabase::name()."`.`user_roles` TO 'up_van_auth_test'@'127.0.0.1'"),
        ];
    }

    public static function deletionSql(): array
    {
        return [
            ("GRANT SELECT (`deleted_at`, `deleted_by`), UPDATE (`deleted_at`, `deleted_by`) ON `".RuntimeDatabase::name()."`.`users` TO 'up_van_auth_test'@'127.0.0.1'"),
            ("GRANT SELECT (`id`, `requester_id`, `workflow_status`, `a4_request_data`, `deleted_at`) ON `".RuntimeDatabase::name()."`.`booking_requests` TO 'up_van_auth_test'@'127.0.0.1'"),
            ("GRANT SELECT (`id`, `user_id`), UPDATE (`is_active`) ON `".RuntimeDatabase::name()."`.`drivers` TO 'up_van_auth_test'@'127.0.0.1'"),
            ("GRANT SELECT (`id`, `driver_id`, `status`) ON `".RuntimeDatabase::name()."`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'"),
        ];
    }

    public static function driverCreationRules(): array
    {
        return BookingCapabilityGrantGuard::merge(self::rules(), ['tables'=>[
            'users'=>['INSERT'=>['nickname']],
            'drivers'=>[
                'SELECT'=>['id','staff_code','is_active','user_id'],
                'INSERT'=>['staff_code','display_name','contact_phone','is_active','user_id','created_by','updated_by'],
                'UPDATE'=>['user_id'],
            ],
        ]]);
    }

    public static function driverCreationSql(): array
    {
        return [
            ("GRANT INSERT (`nickname`) ON `".RuntimeDatabase::name()."`.`users` TO 'up_van_auth_test'@'127.0.0.1'"),
            ("GRANT SELECT (`id`, `staff_code`, `is_active`, `user_id`), INSERT (`staff_code`, `display_name`, `contact_phone`, `is_active`, `user_id`, `created_by`, `updated_by`), UPDATE (`user_id`) ON `".RuntimeDatabase::name()."`.`drivers` TO 'up_van_auth_test'@'127.0.0.1'"),
        ];
    }
}
