<?php
declare(strict_types=1);

use App\Database\ConnectionFactory;
use App\Database\MigrationPlan;
use App\Database\MigrationRunner;
use App\Database\MigrationTarget;
use App\Database\SafetyException;

// This launcher must never be usable as a web script, even if IIS is misconfigured.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$projectRoot = dirname(__DIR__);
$realProjectRoot = realpath($projectRoot);
$scriptPath = realpath(__FILE__);
if ($realProjectRoot === false || $scriptPath === false
    || !str_starts_with(strtolower($scriptPath), strtolower($realProjectRoot . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR))) {
    fwrite(STDERR, "Launcher path rejected.\n");
    exit(2);
}

$vendorAutoload = $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}
spl_autoload_register(static function (string $class) use ($projectRoot): void {
    if (!str_starts_with($class, 'App\\')) return;
    $file = $projectRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR
        . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
App\Core\Env::load($projectRoot . DIRECTORY_SEPARATOR . '.env');
date_default_timezone_set('Asia/Bangkok');

/** @return never */
function usage(): never
{
    fwrite(STDERR, "Usage:\n"
        . "  php tools/migrate.php status\n"
        . "  php tools/migrate.php plan\n"
        . "  php tools/migrate.php preflight\n"
        . "  php tools/migrate.php apply --confirm=up_van_booking --backup-manifest=<path> --backup-sha256=<64-hex>\n");
    exit(2);
}

/** @return array<string,string|bool> */
function parseOptions(array $args): array
{
    $options = [];
    foreach ($args as $arg) {
        if (!is_string($arg) || !preg_match('/\A--([a-z][a-z0-9-]*)(?:=(.*))?\z/D', $arg, $match)) usage();
        $key = $match[1];
        if (array_key_exists($key, $options)) usage();
        $options[$key] = isset($match[2]) ? $match[2] : true;
    }
    return $options;
}

/** Check a backup manifest and every listed file without printing paths or contents. */
function verifyBackup(string $manifestPath, string $expectedSha256, string $target, string $projectRoot): array
{
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $expectedSha256) || is_link($manifestPath) || !is_file($manifestPath)) {
        throw new SafetyException('BACKUP_MANIFEST_PATH_OR_HASH_REJECTED');
    }
    $manifestReal = realpath($manifestPath);
    $projectReal = realpath($projectRoot);
    if ($manifestReal === false || $projectReal === false
        || str_starts_with(strtolower($manifestReal), strtolower($projectReal . DIRECTORY_SEPARATOR))) {
        throw new SafetyException('BACKUP_MANIFEST_LOCATION_REJECTED');
    }
    $raw = file_get_contents($manifestReal);
    if ($raw === false || strlen($raw) > 65536 || !hash_equals($expectedSha256, hash('sha256', $raw))) {
        throw new SafetyException('BACKUP_MANIFEST_HASH_REJECTED');
    }
    $manifest = json_decode($raw, true);
    if (!is_array($manifest) || ($manifest['format'] ?? null) !== 'up-van-booking-logical-backup-v1'
        || ($manifest['database'] ?? null) !== $target || !is_string($manifest['created_at_utc'] ?? null)
        || !preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/D', $manifest['created_at_utc'])
        || !is_array($manifest['files'] ?? null) || !array_is_list($manifest['files']) || $manifest['files'] === []) {
        throw new SafetyException('BACKUP_MANIFEST_FORMAT_REJECTED');
    }
    $created = strtotime($manifest['created_at_utc']);
    if ($created === false || $created > time() || time() - $created > 86400) {
        throw new SafetyException('BACKUP_STALE_OR_FUTURE_REJECTED');
    }
    $root = realpath(dirname($manifestReal));
    if ($root === false || is_link(dirname($manifestReal))) throw new SafetyException('BACKUP_DIRECTORY_REJECTED');
    $verified = 0;
    foreach ($manifest['files'] as $item) {
        if (!is_array($item) || !is_string($item['path'] ?? null) || !is_int($item['bytes'] ?? null)
            || $item['bytes'] < 1 || !is_string($item['sha256'] ?? null)
            || !preg_match('/\A[a-f0-9]{64}\z/D', $item['sha256'])) {
            throw new SafetyException('BACKUP_FILE_ENTRY_REJECTED');
        }
        $relative = $item['path'];
        if ($relative === '' || str_contains($relative, '..') || str_contains($relative, ':')
            || str_starts_with($relative, '/') || str_starts_with($relative, '\\')) {
            throw new SafetyException('BACKUP_FILE_PATH_REJECTED');
        }
        $path = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative);
        if (is_link($path) || !is_file($path) || realpath($path) !== $path) throw new SafetyException('BACKUP_FILE_REJECTED');
        $bytes = filesize($path);
        $hash = hash_file('sha256', $path);
        if (!is_int($bytes) || $bytes !== $item['bytes'] || !is_string($hash) || !hash_equals($item['sha256'], $hash)) {
            throw new SafetyException('BACKUP_FILE_HASH_REJECTED');
        }
        $verified++;
    }
    return ['verified_files' => $verified, 'manifest_sha256' => hash('sha256', $raw)];
}

/** Validate the read-only schema/ledger view against the pinned plan. */
function preflight(MigrationRunner $runner, array $plan): array
{
    $state = $runner->status();
    $versions = array_column($plan, 'version');
    $ledger = $state['migrations'];
    $ledgerVersions = array_column($ledger, 'version');
    if ($state['ledger'] === 'absent' && $state['objects'] !== []) throw new SafetyException('PREFLIGHT_OBJECTS_WITHOUT_LEDGER');
    if (count($ledgerVersions) > count($versions) || array_slice($versions, 0, count($ledgerVersions)) !== $ledgerVersions) {
        throw new SafetyException('PREFLIGHT_LEDGER_ORDER_REJECTED');
    }
    $expectedObjects = $state['ledger'] === 'present' ? ['schema_migrations'] : [];
    foreach ($ledger as $index => $row) {
        $entry = $plan[$index] ?? null;
        if (!is_array($entry) || !hash_equals((string)$entry['sha256'], (string)$row['checksum'])
            || $row['status'] !== 'applied' || (int)$row['completed_statements'] !== count($entry['statements'])
            || (int)$row['total_statements'] !== count($entry['statements'])) {
            throw new SafetyException('PREFLIGHT_LEDGER_CHECKSUM_OR_STATE_REJECTED');
        }
        $expectedObjects = array_merge($expectedObjects, $entry['objects']);
    }
    $actualObjects = $state['objects'];
    sort($actualObjects, SORT_STRING);
    sort($expectedObjects, SORT_STRING);
    if ($actualObjects !== $expectedObjects) throw new SafetyException('PREFLIGHT_SCHEMA_INVENTORY_REJECTED');
    return ['identity_guard' => 'PASS', 'grant_scope_guard' => 'PASS', 'schema_inventory' => 'PASS', 'ledger' => 'PASS',
        'applied' => $ledgerVersions, 'pending' => array_slice($versions, count($ledgerVersions))];
}

$args = array_slice($argv, 1);
if ($args === []) usage();
$mode = array_shift($args);
$options = parseOptions($args);
if (!in_array($mode, ['status', 'plan', 'preflight', 'apply'], true)) usage();
$allowed = $mode === 'apply' ? ['confirm', 'backup-manifest', 'backup-sha256'] : [];
if (array_diff(array_keys($options), $allowed) !== []) usage();
$target = MigrationTarget::PRODUCTION;
if ($mode === 'apply' && (($options['confirm'] ?? null) !== $target
    || !is_string($options['backup-manifest'] ?? null) || !is_string($options['backup-sha256'] ?? null))) usage();

try {
    // This is the dedicated migration profile. ConnectionFactory performs its existing
    // target, CURRENT_USER(), server-version and database-scoped DDL grant checks.
    $pdo = ConnectionFactory::connect(MigrationTarget::connectionPurpose($target));
    $runner = new MigrationRunner($pdo, $target);
    // Target-specific plan selection is explicit: 005 remains in the Test plan,
    // while Production is pinned to the 001-004 baseline only.
    $plan = MigrationPlan::forTarget($target);
    if ($mode === 'status') {
        echo json_encode($runner->status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($mode === 'plan') {
        $checked = preflight($runner, $plan);
        $versions = array_column($plan, 'version');
        echo json_encode(['target' => $target, 'applied' => $checked['applied'],
            'pending' => array_slice($versions, count($checked['applied'])),
            'plan' => MigrationPlan::summaryForTarget($target)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    if ($mode === 'preflight') {
        echo json_encode(preflight($runner, $plan), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    preflight($runner, $plan);
    $backup = verifyBackup((string)$options['backup-manifest'], (string)$options['backup-sha256'], $target, $projectRoot);
    $result = $runner->apply(); // Runner still enforces DB_PHASE_B_APPROVED, pinned SQL, target, grants and ledger.
    echo json_encode(['backup' => $backup, 'result' => $result], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (SafetyException $error) {
    fwrite(STDERR, 'Migration safety check failed: ' . $error->getMessage() . PHP_EOL);
    exit(3);
} catch (Throwable) {
    fwrite(STDERR, "Migration command failed; details were not displayed to avoid leaking connection information.\n");
    exit(4);
}
