<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;

final class CamsAuthorizationConfiguration
{
    public const VERIFY_URL='https://appupili.up.ac.th/cams/api/v1/auth/verify';
    public const PROGRAM_CODE='CAR_BOOKING';

    public function __construct(
        public readonly string $verifyUrl,
        #[\SensitiveParameter] public readonly string $apiKey,
        public readonly CamsRoleMapping $roleMapping,
        public readonly int $connectTimeoutSeconds=3,
        public readonly int $timeoutSeconds=8,
        public readonly int $revalidationIntervalSeconds=300,
    ) {}

    /** @param array<string,mixed> $environment */
    public static function fromEnvironment(array $environment): ?self
    {
        if (($environment['CAMS_LOGIN_ENABLED']??null)!=='true') return null;
        $appEnvironment=strtolower(trim((string)($environment['APP_ENV']??'production')));
        $testGate=($environment['TEST_AUTH_EXECUTION_APPROVED']??'false')==='true';
        if (!in_array($appEnvironment,['local','development','test'],true)||!$testGate) return null;
        $url=trim((string)($environment['CAMS_VERIFY_URL']??self::VERIFY_URL));
        $key=(string)($environment['CAMS_API_KEY']??'');
        $intervalValue=$environment['CAMS_REVALIDATION_INTERVAL_SECONDS']??'300';
        $interval=is_int($intervalValue)?$intervalValue:(is_string($intervalValue)&&ctype_digit($intervalValue)?(int)$intervalValue:0);
        if ($interval<30||$interval>3600) return null;
        if ($key===''||strlen($key)>4096||preg_match('/[\r\n\x00]/',$key)) return null;
        $parts=parse_url($url);
        if (!is_array($parts)||($parts['scheme']??null)!=='https'||strtolower((string)($parts['host']??''))!=='appupili.up.ac.th'
            ||($parts['path']??null)!=='/cams/api/v1/auth/verify'||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])) return null;
        try { $mapping=CamsRoleMapping::fromJson((string)($environment['CAMS_ROLE_MAPPING_JSON']??'')); }
        catch (\Throwable) { return null; }
        return new self($url,$key,$mapping,3,8,$interval);
    }

    public static function fromRuntimeEnvironment(): ?self
    {
        $appEnvironment=strtolower(trim(Env::get('APP_ENV','production')));
        if ($appEnvironment==='production'||!in_array($appEnvironment,['local','development','test'],true)
            ||!\App\Core\AuthFeature::testExecutionEnabled()) return null;
        return self::fromEnvironment([
            'CAMS_LOGIN_ENABLED'=>Env::get('CAMS_LOGIN_ENABLED'),
            'APP_ENV'=>Env::get('APP_ENV','production'),
            'TEST_AUTH_EXECUTION_APPROVED'=>Env::get('TEST_AUTH_EXECUTION_APPROVED','false'),
            'CAMS_VERIFY_URL'=>Env::get('CAMS_VERIFY_URL',self::VERIFY_URL),
            'CAMS_API_KEY'=>Env::get('CAMS_API_KEY'),
            'CAMS_ROLE_MAPPING_JSON'=>Env::get('CAMS_ROLE_MAPPING_JSON'),
            'CAMS_REVALIDATION_INTERVAL_SECONDS'=>Env::get('CAMS_REVALIDATION_INTERVAL_SECONDS','300'),
        ]);
    }
}
