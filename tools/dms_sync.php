<?php
declare(strict_types=1);
/*
 * Pull "approved" results for UPILI-GA08 from UP DMS (LinkDocApi) and mark sent requests as approved in DMS.
 *
 *   php tools\dms_sync.php              apply (Task Scheduler, every 10 minutes)
 *   php tools\dms_sync.php --dry-run    show what would change, write nothing
 *
 * Rules (กองกลาง, 17 Nov 2569 — see Z:\form\docs\upili-ga08-updms-integration.md §5.4):
 *   - LinkDocApi lists only documents that finished in DMS: listed = approved (DMS_STATUS_LISTED_MEANS_APPROVED).
 *   - An item counts only if SubFacultyID == DMS_CON_CODE and conect_sub_id == DMS_SUB_ID; Document_LINK_IDs
 *     repeat across systems, so the id alone is never trusted.
 *   - Only requests an officer actually sent to DMS (storage/dms/{id}.json) can be marked; already-approved
 *     ones are skipped (idempotent). Badge only: the booking workflow itself is not changed.
 *   - A lock file stops overlapping runs. The API key travels in the X-API-Key header, never in the URL.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) require_once $root . '/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) return;
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) require $file;
});
require $root . '/app/helpers.php';
App\Core\Env::load($root . '/.env');
date_default_timezone_set('Asia/Bangkok');

use App\Services\Dms\DmsConfig;
use App\Services\Dms\DmsDocumentStore;

$dryRun = in_array('--dry-run', $argv, true);
$log = static function (string $event, array $context = []) use ($root, $dryRun): void {
    $line = json_encode(['at' => date('c'), 'event' => $event, 'dry_run' => $dryRun] + $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    echo $line, PHP_EOL;
    if (!$dryRun) @file_put_contents($root . '/storage/logs/dms-sync.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
};

$apiKey = DmsConfig::statusApiKey();
if ($apiKey === '') { $log('dms.sync.disabled', ['reason' => 'DMS_STATUS_API_KEY is empty']); exit(0); }
if (!DmsConfig::listedMeansApproved()) { $log('dms.sync.disabled', ['reason' => 'DMS_STATUS_LISTED_MEANS_APPROVED=false and no other rule is configured']); exit(0); }

@mkdir($root . '/storage/cache', 0770, true);
$lock = fopen($root . '/storage/cache/dms-sync.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) { $log('dms.sync.skipped', ['reason' => 'another run is in progress']); exit(0); }

$store = new DmsDocumentStore();
$con = DmsConfig::con();
$sub = DmsConfig::sub();
$pageSize = DmsConfig::pageSize();
$stats = ['pages' => 0, 'items' => 0, 'other_system' => 0, 'not_ours' => 0, 'not_sent' => 0, 'already' => 0, 'approved' => 0];

try {
    for ($page = 1; $page <= DmsConfig::maxPages(); $page++) {
        $url = DmsConfig::statusApiUrl() . '?' . http_build_query(['subFacultyId' => $con, 'pageSize' => $pageSize, 'page' => $page]);
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => DmsConfig::timeout(), CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['X-API-Key: ' . $apiKey, 'Accept: application/json'],
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);

        if ($body === false || $status !== 200) throw new RuntimeException("DMS HTTP {$status} {$error}");
        $json = json_decode((string)$body, true);
        if (!is_array($json) || ($json['success'] ?? null) === false) throw new RuntimeException('DMS returned an unexpected body');
        $items = is_array($json['data'] ?? null) ? $json['data'] : [];
        $stats['pages']++;

        foreach ($items as $item) {
            $stats['items']++;
            if (!is_array($item) || (string)($item['SubFacultyID'] ?? '') !== $con || (string)($item['conect_sub_id'] ?? '') !== $sub) { $stats['other_system']++; continue; }
            $id = DmsConfig::bookingIdFromRef((string)($item['Document_LINK_ID'] ?? ''));
            if ($id === null) { $stats['not_ours']++; continue; }           // below the ref offset: an old UP Forms document
            $state = $store->state($id);
            if ($state === null) { $stats['not_sent']++; $log('dms.sync.unknown_ref', ['booking_id' => $id, 'dms_document_id' => $item['DocumentID'] ?? null]); continue; }
            if (($state['status'] ?? '') === 'approved') { $stats['already']++; continue; }
            $stats['approved']++;
            $log('dms.sync.approved', ['booking_id' => $id, 'ref' => $state['ref'] ?? null, 'dms_document_id' => $item['DocumentID'] ?? null, 'document_date' => $item['DocumentDate'] ?? null]);
            if (!$dryRun) $store->markApproved($id, $item);
        }
        if (count($items) < $pageSize) break;
    }
    $log('dms.sync.done', $stats);
    exit(0);
} catch (Throwable $error) {
    $log('dms.sync.failed', ['error' => $error->getMessage()] + $stats);
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
