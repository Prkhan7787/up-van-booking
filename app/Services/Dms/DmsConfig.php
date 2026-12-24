<?php
declare(strict_types=1);
namespace App\Services\Dms;

use App\Core\Env;

/**
 * UP DMS settings for form UPILI-GA08 (van request).
 *
 * The flow (see Z:\form\docs\upili-ga08-updms-integration.md):
 *   1. An officer sends a request to DMS: we freeze its PDF, then redirect to ck_link_conect.aspx?ref&con&sub.
 *   2. DMS pulls the PDF from our public  GET /pdf/?ref=…&con=…&sub=…  (no login).
 *   3. tools/dms_sync.php polls LinkDocApi.ashx; a listed document = approved in DMS (badge only).
 *
 * ref = DMS_REF_OFFSET + booking id, zero-padded to 7 digits. The offset keeps our refs clear of
 * documents the old UP Forms system already sent with the same con/sub (7958/40).
 */
final class DmsConfig
{
    public const REF_DIGITS = 7;

    public static function enabled(): bool { return self::bool('DMS_HANDOFF_ENABLED', true) && self::con() !== '' && self::sub() !== ''; }
    public static function linkUrl(): string { return rtrim(Env::get('DMS_LINK_URL', 'https://dms.up.ac.th/dms_main/data/ck_link_conect.aspx'), '?&'); }
    public static function con(): string { return trim(Env::get('DMS_CON_CODE', '7958')); }
    public static function sub(): string { return trim(Env::get('DMS_SUB_ID', '40')); }
    public static function refOffset(): int { return max(0, (int)Env::get('DMS_REF_OFFSET', '100000')); }
    public static function statusApiUrl(): string { return Env::get('DMS_STATUS_API_URL', 'https://dms.up.ac.th/dms_main/data/LinkDocApi.ashx'); }
    public static function statusApiKey(): string { return trim(Env::get('DMS_STATUS_API_KEY', '')); }
    public static function pageSize(): int { return max(1, min(200, (int)Env::get('DMS_STATUS_PAGE_SIZE', '50'))); }
    public static function timeout(): int { return max(5, min(120, (int)Env::get('DMS_STATUS_TIMEOUT', '20'))); }
    public static function maxPages(): int { return max(1, min(100, (int)Env::get('DMS_STATUS_MAX_PAGES', '20'))); }
    public static function listedMeansApproved(): bool { return self::bool('DMS_STATUS_LISTED_MEANS_APPROVED', true); }

    public static function ref(int $bookingId): string
    {
        return str_pad((string)(self::refOffset() + $bookingId), self::REF_DIGITS, '0', STR_PAD_LEFT);
    }

    /** Booking id for a ref (padded or not); null when the ref is malformed or below the offset. */
    public static function bookingIdFromRef(mixed $ref): ?int
    {
        if (!is_string($ref) && !is_int($ref)) return null;
        $ref = trim((string)$ref);
        if (!preg_match('/^\d{1,10}$/', $ref)) return null;
        $id = (int)$ref - self::refOffset();
        return $id >= 1 ? $id : null;
    }

    public static function handoffUrl(int $bookingId): string
    {
        return self::linkUrl() . '?' . http_build_query(['ref' => self::ref($bookingId), 'con' => self::con(), 'sub' => self::sub()]);
    }

    private static function bool(string $key, bool $default): bool
    {
        $value = strtolower(trim(Env::get($key, $default ? 'true' : 'false')));
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }
}
