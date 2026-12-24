<?php
declare(strict_types=1);
namespace App\Core;

/** Temporary code-level switch for the travel estimate page and its supporting endpoint. */
final class TravelEstimateFeature
{
    private const ENABLED = false;

    public static function enabled(): bool
    {
        return self::ENABLED;
    }

    public static function blocksPath(string $path): bool
    {
        return !self::ENABLED && $path === '/bookings/travel-estimate/fuel-prices';
    }
}
