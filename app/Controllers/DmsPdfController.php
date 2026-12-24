<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Services\Dms\DmsConfig;
use App\Services\Dms\DmsDocumentStore;

/**
 * Public endpoint UP DMS pulls the frozen PDF from:  GET /pdf/?ref=0100187&con=7958&sub=40
 *
 * No login and no key (DMS cannot send one). Only PDFs an officer explicitly sent to DMS exist here,
 * so unsent requests can never be fetched. con/sub mismatches are logged, not blocked, so documents
 * already in DMS keep opening if the codes change later. Rate limited per IP; 404s more strictly.
 */
final class DmsPdfController
{
    private const OK_PER_MINUTE = 300;
    private const MISS_PER_MINUTE = 30;

    public function show(): void
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!$this->allow($ip, 'miss', self::MISS_PER_MINUTE, peek: true) || !$this->allow($ip, 'ok', self::OK_PER_MINUTE)) {
            $this->fail(429, 'Too Many Requests');
            return;
        }
        $id = DmsConfig::bookingIdFromRef($_GET['ref'] ?? null);
        $store = new DmsDocumentStore();
        if ($id === null || !$store->hasPdf($id)) {
            $this->allow($ip, 'miss', self::MISS_PER_MINUTE);
            $this->log('dms.pdf.not_found', ['ref' => substr((string)($_GET['ref'] ?? ''), 0, 20), 'ip' => $ip]);
            $this->fail(404, 'Not Found');
            return;
        }
        $con = (string)($_GET['con'] ?? ''); $sub = (string)($_GET['sub'] ?? '');
        if ($con !== DmsConfig::con() || $sub !== DmsConfig::sub()) {
            $this->log('dms.pdf.code_mismatch', ['booking_id' => $id, 'con' => substr($con, 0, 12), 'sub' => substr($sub, 0, 12)]);
        }
        $path = $store->pdfPath($id);
        $size = filesize($path);
        header_remove('Content-Security-Policy');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="VAN-' . DmsConfig::ref($id) . '.pdf"');
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
        $this->log('dms.pdf.served', ['booking_id' => $id, 'bytes' => $size, 'ip' => $ip]);
        readfile($path);
    }

    private function fail(int $status, string $text): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        echo $text;
    }

    /** Fixed one-minute window per IP and bucket, in storage/cache. */
    private function allow(string $ip, string $bucket, int $limit, bool $peek = false): bool
    {
        $dir = dirname(__DIR__, 2) . '/storage/cache/dms-rate';
        if (!is_dir($dir)) @mkdir($dir, 0770, true);
        $file = $dir . '/' . $bucket . '-' . hash('sha256', $ip) . '.cnt';
        $window = (int)floor(time() / 60);
        $handle = @fopen($file, 'c+');
        if ($handle === false) return true; // never block DMS because the cache folder is unwritable
        try {
            flock($handle, LOCK_EX);
            [$seen, $count] = array_map('intval', explode(':', (string)stream_get_contents($handle)) + [0, 0]);
            if ($seen !== $window) $count = 0;
            if ($count >= $limit) return false;
            if (!$peek) { ftruncate($handle, 0); rewind($handle); fwrite($handle, $window . ':' . ($count + 1)); }
            return true;
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    private function log(string $event, array $context): void
    {
        $line = json_encode(['at' => date('c'), 'event' => $event] + $context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents(dirname(__DIR__, 2) . '/storage/logs/dms.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
