<?php
declare(strict_types=1);
namespace App\Database;

/** Minimal additional read capability for checking whether an officer edited a submitted request. */
final class RequesterSubmittedDeletionGrantPlan
{
    public static function rules(): array
    {
        return BookingCapabilityGrantGuard::merge(
            RequesterDraftDeletionGrantPlan::rules(),
            self::runtimeAllowance(),
        );
    }

    /** Exact extra runtime privilege approved for this capability. */
    public static function runtimeAllowance(): array
    {
        return ['tables'=>[
            'booking_requests'=>['SELECT'=>['updated_by']],
        ]];
    }

    /** Proposed only; applying this grant requires separate approval. */
    public static function supplementalSql(): string
    {
        return ("GRANT SELECT (updated_by) ON ".RuntimeDatabase::name().".booking_requests TO 'up_van_auth_test'@'127.0.0.1'");
    }
}
