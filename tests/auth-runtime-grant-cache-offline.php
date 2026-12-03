<?php
declare(strict_types=1);

// Synthetic grants only: no application bootstrap, credentials, session or PDO.
// CLI: php -n tests/auth-runtime-grant-cache-offline.php [--benchmark]
// HTTP isolation/benchmark: use this file as a loopback PHP CLI-server router.
if (!in_array(PHP_SAPI, ['cli', 'cli-server'], true)) {
    http_response_code(404);
    exit;
}
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    }
});

use App\Database\{AuthRuntimeGrantPlan, AdminUserGrantPlan, BookingCapabilityGrantGuard,
    BookingRequestDeletionGrantPlan, ConnectionFactory, DriverAuthGrantPlan,
    RequesterSubmittedDeletionGrantPlan, VehicleAdminGrantPlan};

function syntheticGrants(array $plan): array
{
    $grants = ["GRANT USAGE ON *.* TO 'up_van_auth_test'@'127.0.0.1'"];
    foreach ($plan['tables'] as $table => $privileges) {
        foreach ($privileges as $privilege => $columns) {
            $scope = $columns === null ? '' : ' ('.implode(', ', array_map(static fn(string $name): string => '`'.$name.'`', $columns)).')';
            $grants[] = "GRANT $privilege$scope ON `up_van_booking_test`.`$table` TO 'up_van_auth_test'@'127.0.0.1'";
        }
    }
    return $grants;
}

try {
    $method = new ReflectionMethod(ConnectionFactory::class, 'evaluateAuthRuntimeGrants');
    $initial = $method->getStaticVariables();
    $freshRequest = ($initial['lastInput'] ?? null) === null && ($initial['lastResult'] ?? null) === null;
    $sitePlan = BookingCapabilityGrantGuard::merge(
        VehicleAdminGrantPlan::rules(true, false, true, false, true),
        BookingCapabilityGrantGuard::additions()['intake_approval_delivery'],
        DriverAuthGrantPlan::additions(),
        AdminUserGrantPlan::driverCreationRules(),
    );
    $grants = syntheticGrants($sitePlan);
    $submittedDeletePlan=BookingCapabilityGrantGuard::merge($sitePlan,RequesterSubmittedDeletionGrantPlan::runtimeAllowance());
    $submittedDeleteGrants=syntheticGrants($submittedDeletePlan);
    $allStatusDeletePlan=BookingCapabilityGrantGuard::merge($submittedDeletePlan,BookingRequestDeletionGrantPlan::runtimeAllowance());
    $allStatusDeleteGrants=syntheticGrants($allStatusDeletePlan);
    $mode = PHP_SAPI === 'cli' ? (in_array('--benchmark', $argv, true) ? 'benchmark' : 'regression') : (string)($_GET['mode'] ?? 'regression');
    $benchmark = $mode === 'benchmark';
    if ($benchmark) {
        $durations = [];
        $statuses = [];
        $start = hrtime(true);
        for ($i = 0; $i < 6; $i++) {
            $callStart = hrtime(true);
            $result = ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true);
            $durations[] = (hrtime(true) - $callStart) / 1e6;
            $statuses[] = $result['status'];
        }
        $report = ['mode'=>'synthetic_benchmark', 'sapi'=>PHP_SAPI, 'fresh_request'=>$freshRequest,
            'calls'=>6, 'grant_records'=>count($grants), 'total_ms'=>(hrtime(true)-$start)/1e6,
            'call_ms'=>$durations, 'statuses'=>$statuses, 'profile'=>$result['profile']];
    } elseif ($mode === 'isolation-denial') {
        if (PHP_SAPI !== 'cli-server') throw new RuntimeException('HTTP_REQUEST_ISOLATION_REQUIRES_CLI_SERVER');
        if (!$freshRequest) throw new RuntimeException('HTTP_REQUEST_REUSED_PRIOR_CACHE');
        $changed = [...$grants, "GRANT ALL PRIVILEGES ON *.* TO 'up_van_auth_test'@'127.0.0.1'"];
        $uncached = new ReflectionMethod(ConnectionFactory::class, 'evaluateAuthRuntimeGrantsUncached');
        $expected = $uncached->invoke(null, $changed, false, true, true);
        $actual = ConnectionFactory::evaluateAuthRuntimeGrants($changed, false, true, true);
        if ($actual !== $expected || $actual['status'] === 'PASS') throw new RuntimeException('HTTP_REQUEST_CACHED_PASS_FOR_DIFFERENT_GRANTS');
        $report = ['mode'=>$mode, 'status'=>'PASS', 'fresh_request'=>$freshRequest, 'changed_grants'=>'excess ALL PRIVILEGES',
            'result'=>$actual['status'], 'matches_uncached'=>$actual === $expected];
    } else {
        $checks = 0;
        $check = static function (bool $ok, string $label) use (&$checks): void {
            if (!$ok) throw new RuntimeException($label);
            $checks++;
        };
        $check($freshRequest, 'cache must be empty at request entry');
        $uncached = new ReflectionMethod(ConnectionFactory::class, 'evaluateAuthRuntimeGrantsUncached');
        $pass = ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true);
        $check($pass['status'] === 'PASS' && str_starts_with((string)$pass['profile'], 'driver_'), 'reviewed Driver provisioning profile passes');
        $submittedDeletePass=ConnectionFactory::evaluateAuthRuntimeGrants($submittedDeleteGrants,false,true,true);
        $check($submittedDeletePass['status']==='PASS'
            && str_ends_with((string)$submittedDeletePass['profile'],'_requester_submitted_delete'),
            'approved SELECT(updated_by) is accepted only as a supplemental reviewed profile');
        $allStatusDeletePass=ConnectionFactory::evaluateAuthRuntimeGrants($allStatusDeleteGrants,false,true,true);
        $check($allStatusDeletePass['status']==='PASS'
            && $allStatusDeletePass['profile']==='driver_admin_provisioning_vehicles_booking_read_province_fuel_intake_approval_delivery_requester_submitted_delete_all_status_delete',
            'all-status deletion grants are accepted as an extension of the existing submitted-delete profile');
        $authOnlyAllStatus=syntheticGrants(BookingCapabilityGrantGuard::merge(
            AuthRuntimeGrantPlan::rules(),BookingRequestDeletionGrantPlan::runtimeAllowance(),
        ));
        $check(ConnectionFactory::evaluateAuthRuntimeGrants($authOnlyAllStatus,false,true,true)['status']==='FAIL',
            'all-status deletion cannot be composed onto an auth-only account profile');
        $archiveAuditSelect=$allStatusDeletePlan['tables']['audit_logs']['SELECT'] ?? [];
        $check(array_diff(['user_id','action','entity_type','entity_id'],$archiveAuditSelect)===[],
            'all-status deletion profile includes the audit fields used by personal archive reads');
        $unexpectedSubmittedDelete=syntheticGrants(BookingCapabilityGrantGuard::merge(
            $submittedDeletePlan,
            ['tables'=>['booking_requests'=>['SELECT'=>['cancellation_reason']]]],
        ));
        $check(ConnectionFactory::evaluateAuthRuntimeGrants($unexpectedSubmittedDelete,false,true,true)['status']==='FAIL',
            'other unreviewed booking_requests SELECT columns remain rejected');
        $check(ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true) === $pass, 'repeat returns the complete identical result');
        $pass['status'] = 'FAIL';
        $pass['effective_privileges']['users'][] = 'ALTER';
        $check(ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true) === $uncached->invoke(null, $grants, false, true, true), 'caller mutation cannot poison cached arrays');

        $cases = [
            'missing grants'=>[array_slice($grants, 0, -1), false, true, true],
            'global privilege'=>[[...$grants, "GRANT SELECT ON *.* TO 'up_van_auth_test'@'127.0.0.1'"], false, true, true],
            'global ALL PRIVILEGES'=>[[...$grants, "GRANT ALL PRIVILEGES ON *.* TO 'up_van_auth_test'@'127.0.0.1'"], false, true, true],
            'DDL privilege'=>[[...$grants, "GRANT ALTER ON `up_van_booking_test`.`users` TO 'up_van_auth_test'@'127.0.0.1'"], false, true, true],
            'grant option'=>[[...$grants, $grants[1].' WITH GRANT OPTION'], false, true, true],
            'other database'=>[str_replace('`up_van_booking_test`', '`different_database`', $grants), false, true, true],
            'roles unresolved'=>[$grants, false, false, true],
            'fuel disabled'=>[$grants, false, true, false],
            'partial revoke'=>[[...$grants, "REVOKE SELECT ON `up_van_booking_test`.* FROM 'up_van_auth_test'@'127.0.0.1'"], true, true, true],
            'malformed record'=>[[...$grants, null], false, true, true],
            'malformed object'=>[[...$grants, new stdClass()], false, true, true],
            'empty grants'=>[[], false, true, true],
        ];
        foreach ($cases as $name => $args) {
            ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true);
            $expected = $uncached->invoke(null, ...$args);
            $actual = ConnectionFactory::evaluateAuthRuntimeGrants(...$args);
            $check($actual === $expected && $actual['status'] !== 'PASS', $name.' fails closed after a cached PASS');
            $check(ConnectionFactory::evaluateAuthRuntimeGrants(...$args) === $expected, $name.' stays identical on repeat');
            $check(ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true)['status'] === 'PASS', 'valid input is reevaluated after '.$name);
        }
        foreach ([
            'partial revokes'=>[$grants, true, true, true],
            'unresolved roles'=>[$grants, false, false, true],
            'fuel flag'=>[$grants, false, true, false],
            'added grant'=>[[...$grants, "GRANT SELECT ON *.* TO 'up_van_auth_test'@'127.0.0.1'"], false, true, true],
            'removed grant'=>[array_slice($grants, 0, -1), false, true, true],
            'reordered grants'=>[array_reverse($grants), false, true, true],
            'different profile'=>[AuthRuntimeGrantPlan::grantSql(false), false, true, false],
        ] as $label => $args) {
            ConnectionFactory::evaluateAuthRuntimeGrants($grants, false, true, true);
            $expected = $uncached->invoke(null, ...$args);
            $actual = ConnectionFactory::evaluateAuthRuntimeGrants(...$args);
            $check($actual === $expected, $label.' produces exactly the uncached diagnostics');
            if (!in_array($label, ['partial revokes', 'reordered grants', 'different profile'], true)) {
                $check($actual['status'] !== 'PASS', $label.' cannot reuse a prior PASS');
            }
            if (PHP_SAPI === 'cli-server' && $label !== 'reordered grants') {
                $cache = $method->getStaticVariables();
                $check($cache['lastInput'] === serialize($args), $label.' replaces the exact cache key');
            }
        }
        $wrapperSource = file_get_contents(dirname(__DIR__).'/app/Database/ConnectionFactory.php');
        $evaluateAt = strpos($wrapperSource, '$result = self::evaluateAuthRuntimeGrantsUncached($grants, $partialRevokes, $rolesResolved, $fuelEnabled);');
        $storeAt = strpos($wrapperSource, '$lastInput = $input;', $evaluateAt === false ? 0 : $evaluateAt);
        $check($evaluateAt !== false && $storeAt !== false && $evaluateAt < $storeAt
            && (new ReflectionMethod(ConnectionFactory::class, 'evaluateAuthRuntimeGrantsUncached'))->isPrivate(),
            'exception escapes before storage and raw evaluator is not a public bypass');
        $cache = $method->getStaticVariables();
        $check(PHP_SAPI === 'cli' ? ($cache['lastInput'] === null && $cache['lastResult'] === null) : is_string($cache['lastInput']), 'CLI bypass / HTTP memoization policy');
        if (PHP_SAPI === 'cli-server') {
            $args = [$grants, false, true, true];
            ConnectionFactory::evaluateAuthRuntimeGrants(...$args);
            $cache = $method->getStaticVariables();
            $check($cache['lastInput'] === serialize($args), 'exact complete inputs used as cache key');
            ConnectionFactory::evaluateAuthRuntimeGrants([...$grants, null], false, true, true);
            $check($method->getStaticVariables() === $cache, 'malformed input not retained');
            $check(BookingCapabilityGrantGuard::evaluate($grants, ['tables'=>['users'=>['DELETE'=>null]]], false, true, true)['status'] === 'FAIL', 'cached union cannot grant a missing module capability');
            $check(BookingCapabilityGrantGuard::evaluate($grants, AdminUserGrantPlan::driverCreationRules(), false, true, true)['status'] === 'PASS', 'reviewed module capability still passes');
            $missingScoped = new ReflectionMethod(ConnectionFactory::class, 'assertScopedGrants');
            $check($missingScoped->isPublic(), 'scoped identity and grant guard remains public and unchanged');
        }
        $report = ['mode'=>'regression', 'status'=>'PASS', 'checks'=>$checks, 'sapi'=>PHP_SAPI, 'fresh_request'=>$freshRequest];
    }
    if (PHP_SAPI !== 'cli') header('Content-Type: application/json');
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
} catch (Throwable $error) {
    if (PHP_SAPI !== 'cli') http_response_code(500);
    echo json_encode(['status'=>'FAIL', 'reason'=>$error->getMessage()], JSON_THROW_ON_ERROR), PHP_EOL;
    if (PHP_SAPI === 'cli') exit(1);
}
