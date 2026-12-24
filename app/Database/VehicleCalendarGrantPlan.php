<?php
declare(strict_types=1);
namespace App\Database;

/** Test-only vehicle calendar read plan; pending requests are not assigned to vehicles in current schema. */
final class VehicleCalendarGrantPlan
{
    public const VEHICLE_COLUMNS=['id','registration_number','label','passenger_capacity','is_active'];

    public static function evaluate(array $grants,bool $partialRevokes,bool $rolesResolved): array
    {
        return GrantVerifier::evaluateProfiles($grants,RuntimeDatabase::name(),[
            'vehicle_calendar'=>self::rules(),
            'vehicle_calendar_province'=>self::rules(true,false),
            'vehicle_calendar_requested_vehicle'=>self::rules(false,true),
            'vehicle_calendar_province_requested_vehicle'=>self::rules(true,true),
            'approved_runtime_union'=>VehicleAdminGrantPlan::rules(true,true),
            'approved_runtime_union_province'=>VehicleAdminGrantPlan::rules(true,true,true),
            'approved_runtime_union_requested_vehicle'=>VehicleAdminGrantPlan::rules(true,true,false,true),
            'approved_runtime_union_province_requested_vehicle'=>VehicleAdminGrantPlan::rules(true,true,true,true),
        ],$partialRevokes,$rolesResolved);
    }

    public static function evaluateForSchema(array $grants,bool $partialRevokes,bool $rolesResolved,bool $provinceEnabled,bool $requestedVehicleEnabled): array
    {
        return GrantVerifier::evaluateProfiles($grants,RuntimeDatabase::name(),[
            'vehicle_calendar_schema'=>self::rules($provinceEnabled,$requestedVehicleEnabled),
            'approved_runtime_union_schema'=>VehicleAdminGrantPlan::rules(true,true,$provinceEnabled,$requestedVehicleEnabled),
        ],$partialRevokes,$rolesResolved);
    }

    public static function rules(bool $provinceEnabled=false,bool $requestedVehicleEnabled=false): array
    {
        $rules=BookingCalendarGrantPlan::rules(true);
        $rules['tables']['vehicles']['SELECT']=self::VEHICLE_COLUMNS;
        if ($provinceEnabled) $rules['tables']['vehicles']['SELECT'][]='registration_province';
        if ($requestedVehicleEnabled) $rules['tables']['booking_requests']['SELECT'][]='requested_vehicle_id';
        $rules['tables']['drivers']=['SELECT'=>['id','user_id','is_active']];
        $rules['tables']['users']['SELECT']=array_values(array_unique([...($rules['tables']['users']['SELECT']??[]),'id','display_name','is_active']));
        $rules['tables']['user_roles']=['SELECT'=>['user_id','role_id']];
        $rules['tables']['roles']=['SELECT'=>['id','name']];
        return $rules;
    }

    public static function supplementalSql(): array
    {
        $account="'up_van_auth_test'@'127.0.0.1'";
        return [
            "GRANT SELECT (`registration_number`, `label`) ON `" . RuntimeDatabase::name() . "`.`vehicles` TO {$account}",
            "GRANT SELECT (`id`, `user_id`, `is_active`) ON `" . RuntimeDatabase::name() . "`.`drivers` TO {$account}",
            "GRANT SELECT (`id`, `display_name`, `is_active`) ON `" . RuntimeDatabase::name() . "`.`users` TO {$account}",
            "GRANT SELECT (`user_id`, `role_id`) ON `" . RuntimeDatabase::name() . "`.`user_roles` TO {$account}",
            "GRANT SELECT (`id`, `name`) ON `" . RuntimeDatabase::name() . "`.`roles` TO {$account}",
        ];
    }

    public static function supplementalProvinceSql(): string
    {
        return ("GRANT SELECT (`registration_province`) ON `".RuntimeDatabase::name()."`.`vehicles` TO 'up_van_auth_test'@'127.0.0.1'");
    }

    public static function supplementalRequestedVehicleSql(): string
    {
        return ("GRANT SELECT (`requested_vehicle_id`) ON `".RuntimeDatabase::name()."`.`booking_requests` TO 'up_van_auth_test'@'127.0.0.1'");
    }
}
