<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\AuthFeature;
use App\Core\AuthRuntime;
use App\Core\Env;
use App\Database\ConnectionFactory;
use App\Database\MigrationTarget;

/**
 * Production password-login runtime. It never uses the test gate, the test database or the test account:
 * it connects only through the 'runtime' purpose (database up_van_booking, account up_van_app, host 127.0.0.1).
 */
final class ProductionAuthRuntimeFactory
{
    public static function create(): AuthRuntime
    {
        if (!AuthFeature::productionPasswordLoginEnabled()) {
            throw new \RuntimeException('Production password authentication is not approved.');
        }
        $hmacSecret = Env::get('AUTH_RATE_LIMIT_HMAC_KEY');
        if (strlen($hmacSecret) < 32) throw new \RuntimeException('Authentication rate-limit key is not configured.');

        $db = ConnectionFactory::connect('runtime');
        if ((string)$db->query('SELECT DATABASE()')->fetchColumn() !== MigrationTarget::PRODUCTION) {
            throw new \RuntimeException('Production authentication database identity mismatch.');
        }
        return AuthServiceFactory::assemble($db, $hmacSecret);
    }
}
