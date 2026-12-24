<?php
declare(strict_types=1);
namespace App\Database;

use App\Core\Env;

/**
 * Schema used by the gated auth/booking runtime (account up_van_auth_test@127.0.0.1).
 * Read from AUTH_TEST_DB_DATABASE and limited to the two reviewed schema names;
 * any other value falls back to the test schema so identity checks fail closed.
 * Migration, reset and provisioning paths keep using MigrationTarget directly.
 */
final class RuntimeDatabase
{
    public static function name(): string
    {
        $name = trim(Env::get('AUTH_TEST_DB_DATABASE', MigrationTarget::TEST));
        return in_array($name, [MigrationTarget::TEST, MigrationTarget::PRODUCTION], true) ? $name : MigrationTarget::TEST;
    }

    /**
     * Expected @@server_uuid of the MySQL instance serving the runtime schema.
     * Read from RUNTIME_DB_SERVER_UUID; when unset or malformed, the reviewed
     * development instance UUID is kept so a different server is still rejected.
     */
    public static function serverUuid(): string
    {
        $uuid = strtolower(trim(Env::get('RUNTIME_DB_SERVER_UUID')));
        return preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/D', $uuid) === 1 ? $uuid : Migration007TargetIdentity::UUID;
    }
}
