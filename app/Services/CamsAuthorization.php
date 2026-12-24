<?php
declare(strict_types=1);
namespace App\Services;

/** Result of a successful CAMS check. Roles come only from CAMS_ROLE_MAPPING_JSON. */
final class CamsAuthorization
{
    /** @param list<string> $roles */
    public function __construct(
        public readonly string $levelCode,
        public readonly array $roles,
        public readonly ?string $displayName=null,
    ) {}
}
