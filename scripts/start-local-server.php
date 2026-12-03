<?php
declare(strict_types=1);

// Local 8088 launcher: preserve the reviewed runtime and add all-status deletion.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root . '/bootstrap/cli.php';
$rollback = in_array('--rollback', $argv, true);
$checkOnly = in_array('--check', $argv, true);
foreach (array_slice($argv, 1) as $arg) {
    if (!in_array($arg, ['--check', '--rollback'], true)) {
        fwrite(STDERR, "Unsupported launcher option.\n"); exit(2);
    }
}
if (App\Core\Env::get('APP_ENV') !== 'local') {
    fwrite(STDERR, "Local environment required.\n"); exit(2);
}
// Values captured from the approved 8088 process; credentials remain in .env.
$runtime = [
    'AUTH_TEST_DB_PORT' => '3306',
    'TEST_AUTH_EXECUTION_APPROVED' => 'true',
    'TEST_DB_EXECUTION_APPROVED' => 'true',
    'TEST_BOOKING_APPROVAL_APPROVED' => 'true',
    'TEST_BOOKING_OFFICER_EDIT_APPROVED' => 'true',
    'TEST_BOOKING_OFFICER_READ_APPROVED' => 'true',
    'TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED' => 'true',
    'TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED' => 'true',
    'TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE' => 'true',
    'TEST_BOOKING_APPROVAL_AUTHORITIES' => '{"16":{"kind":"director"}}',
    'TEST_BOOKING_ALL_STATUS_DELETE_APPROVED' => $rollback ? 'false' : 'true',
];
foreach ($runtime as $name => $value) putenv($name . '=' . $value);
try {
    $config = App\Database\ConnectionFactory::config('auth_test');
    if ($config['host'] !== '127.0.0.1' || (int)$config['port'] !== 3306
        || $config['database'] !== 'up_van_booking_test' || $config['username'] !== 'up_van_auth_test') {
        throw new RuntimeException('Rejected target');
    }
    $db = App\Database\ConnectionFactory::connect('auth_test');
    $identity = $db->query('SELECT DATABASE() AS db, CURRENT_USER() AS account, @@port AS port, @@server_uuid AS uuid')->fetch(PDO::FETCH_ASSOC);
    if ($identity['db'] !== 'up_van_booking_test' || $identity['account'] !== 'up_van_auth_test@127.0.0.1'
        || (int)$identity['port'] !== 3306 || $identity['uuid'] !== App\Database\Migration007TargetIdentity::UUID) {
        throw new RuntimeException('Rejected identity');
    }
    if (!$rollback && App\Core\BookingRuntimeFeature::allStatusDeleteService() === null) {
        throw new RuntimeException('Deletion unavailable');
    }
    unset($db);
} catch (Throwable) {
    fwrite(STDERR, "Local test database identity, grants or deletion readiness failed; server not started.\n"); exit(1);
}
fwrite(STDOUT, 'PASS: up_van_booking_test identity and runtime; all-status delete ' . ($rollback ? 'disabled (rollback)' : 'enabled') . ".\n");
if ($checkOnly) exit(0);
$existing = @stream_socket_client('tcp://127.0.0.1:8088', $errorCode, $errorText, 1);
if (is_resource($existing)) {
    fclose($existing);
    fwrite(STDERR, "Port 8088 is occupied; existing server left running.\n"); exit(1);
}
// Relative process paths also support a checkout whose Windows path is Thai.
chdir($root);
$command = ['.runtime\\php84\\php.exe', '-n', '-d', 'extension_dir=.runtime/php84/ext',
    '-d', 'extension=pdo_mysql', '-d', 'extension=mbstring', '-d', 'extension=openssl',
    '-S', '127.0.0.1:8088', '-t', 'public'];
$descriptors = [
    0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
    1 => ['file', $root . '/storage/php-8088.out.log', 'a'],
    2 => ['file', $root . '/storage/php-8088.err.log', 'a'],
];
$process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
if (!is_resource($process)) { fwrite(STDERR, "PHP server could not start.\n"); exit(1); }
exit(proc_close($process));
