<?php
declare(strict_types=1);
namespace App\Core;

final class AuthFeature
{
    /** Test-only switch; no authentication request may touch MySQL while disabled. */
    /** @param array<string,string>|null $environment Optional explicit environment for offline checks. */
    /** Production password login has its own approval switch and never opens the test gate. */
    public static function productionPasswordLoginEnabled(?array $environment=null): bool
    {
        $appEnvironment=strtolower(trim($environment!==null
            ?($environment['APP_ENV']??'production')
            :Env::get('APP_ENV','production')));
        $approved=$environment!==null
            ?($environment['PRODUCTION_PASSWORD_LOGIN_APPROVED']??'false')
            :Env::get('PRODUCTION_PASSWORD_LOGIN_APPROVED');
        return $appEnvironment==='production'&&$approved==='true';
    }

    /** True when the shared password login may run, on the test gate or on production. */
    public static function passwordLoginEnabled(?array $environment=null): bool
    {
        return self::testExecutionEnabled($environment)||self::productionPasswordLoginEnabled($environment);
    }

    public static function testExecutionEnabled(?array $environment=null): bool
    {
        $appEnvironment=strtolower(trim($environment!==null
            ?($environment['APP_ENV']??'production')
            :Env::get('APP_ENV','production')));
        $approved=$environment!==null
            ?($environment['TEST_AUTH_EXECUTION_APPROVED']??'false')
            :Env::get('TEST_AUTH_EXECUTION_APPROVED');
        return in_array($appEnvironment,['local','development','test'],true)&&$approved==='true';
    }
}
