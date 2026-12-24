<?php
declare(strict_types=1);
namespace App\Services\Dms;

/**
 * Frozen PDFs and DMS state per booking, kept under storage/dms (outside the web root).
 *
 *   storage/dms/{id}.pdf   the exact file DMS pulls
 *   storage/dms/{id}.json  {ref, con, sub, status, opened_at, opened_by, booking_version, sha256, bytes,
 *                           approved_at, dms_document_id, dms_document_date, dms_url, synced_at}
 *
 * status: opened (sent to DMS, waiting) · approved (listed by LinkDocApi)
 * Files, not DB columns: the runtime DB account has a strict, verified grant set, so the integration
 * adds no tables. Writes are atomic (temp file + rename).
 */
final class DmsDocumentStore
{
    public const MAX_PDF_BYTES = 15 * 1024 * 1024;

    private string $dir;

    public function __construct(?string $dir = null)
    {
        $dir ??= \App\Core\Env::get('DMS_STORAGE_DIR', '') ?: dirname(__DIR__, 3) . '/storage/dms';
        $this->dir = rtrim($dir, '/\\');
    }

    public function pdfPath(int $id): string { return $this->dir . '/' . $id . '.pdf'; }

    public function hasPdf(int $id): bool { return is_file($this->pdfPath($id)); }

    /** @return array<string,mixed>|null */
    public function state(int $id): ?array
    {
        $file = $this->dir . '/' . $id . '.json';
        if (!is_file($file)) return null;
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    /** @param list<int> $ids @return array<int,array<string,mixed>> */
    public function states(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) { $state = $this->state((int)$id); if ($state !== null) $out[(int)$id] = $state; }
        return $out;
    }

    /** Freeze a PDF for a booking and mark it as sent to DMS. Returns the stored state. */
    public function storePdf(int $id, string $pdf, int $actorId, int $bookingVersion): array
    {
        if (strlen($pdf) < 800 || strlen($pdf) > self::MAX_PDF_BYTES || !str_starts_with($pdf, '%PDF-')) {
            throw new \InvalidArgumentException('DMS_PDF_INVALID');
        }
        $this->ensureDir();
        $this->atomicWrite($this->pdfPath($id), $pdf);
        $this->publishToForms($id, $pdf);
        $previous = $this->state($id) ?? [];
        $state = [
            'ref' => DmsConfig::ref($id), 'con' => DmsConfig::con(), 'sub' => DmsConfig::sub(),
            'status' => ($previous['status'] ?? '') === 'approved' ? 'approved' : 'opened',
            'opened_at' => gmdate('c'), 'opened_by' => $actorId, 'booking_version' => $bookingVersion,
            'sha256' => hash('sha256', $pdf), 'bytes' => strlen($pdf),
            'first_opened_at' => $previous['first_opened_at'] ?? gmdate('c'),
            'send_count' => (int)($previous['send_count'] ?? 0) + 1,
        ] + array_intersect_key($previous, array_flip(['approved_at', 'dms_document_id', 'dms_document_date', 'dms_url', 'synced_at']));
        $this->writeState($id, $state);
        return $state;
    }

    /** Undo a first send whose approval failed: remove the frozen PDF, its UP Forms copy and its state. */
    public function discard(int $id): void
    {
        @unlink($this->pdfPath($id));
        @unlink($this->dir . '/' . $id . '.json');
        if (\App\Core\Env::get('DMS_FORM_PDF_DIR', '') !== 'off') @unlink(self::formsPdfDir() . '/' . DmsConfig::ref($id) . '.pdf');
    }

    /** Record that DMS lists this document (approved). Idempotent; returns false if nothing changed. */
    public function markApproved(int $id, array $item): bool
    {
        $state = $this->state($id);
        if ($state === null || ($state['status'] ?? '') === 'approved') return false;
        $state['status'] = 'approved';
        $state['approved_at'] = gmdate('c');
        $state['dms_document_id'] = (string)($item['DocumentID'] ?? '');
        $state['dms_document_date'] = (string)($item['DocumentDate'] ?? '');
        $state['dms_url'] = (string)($item['URL'] ?? '');
        $state['dms_link_status'] = $item['LINK_status'] ?? null;
        $state['synced_at'] = gmdate('c');
        $this->writeState($id, $state);
        return true;
    }

    /** @return list<int> booking ids that have been sent to DMS */
    public function sentIds(): array
    {
        $ids = [];
        foreach (glob($this->dir . '/*.json') ?: [] as $file) {
            $name = basename($file, '.json');
            if (ctype_digit($name)) $ids[] = (int)$name;
        }
        sort($ids);
        return $ids;
    }

    private function writeState(int $id, array $state): void
    {
        $this->ensureDir();
        $this->atomicWrite($this->dir . '/' . $id . '.json', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('DMS_STORAGE_UNAVAILABLE');
        }
    }

    /**
     * DMS fetches every con/sub agreed with กองกลาง from UP Forms (https://appupili.up.ac.th/form/pdf/?ref=...),
     * which looks up storage/pdfs/{any}/{any}/{ref}.pdf on disk. Dropping our frozen copy there lets /form/pdf/ serve it
     * with no change to UP Forms. Refs start at 0100000, far above UP Forms' own ids, so names never collide.
     * Fails the send (nothing recorded as sent) when the copy cannot be written, since DMS would then 404.
     */
    public static function formsPdfDir(): string
    {
        $dir = \App\Core\Env::get('DMS_FORM_PDF_DIR', '');
        return rtrim($dir !== '' ? $dir : dirname(__DIR__, 4) . '/form/storage/pdfs/car_booking/ga08', '/\\');
    }

    private function publishToForms(int $id, string $pdf): void
    {
        if (\App\Core\Env::get('DMS_FORM_PDF_DIR', '') === 'off') return;
        $dir = self::formsPdfDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new \RuntimeException('DMS_FORMS_DIR_UNAVAILABLE');
        $this->atomicWrite($dir . '/' . DmsConfig::ref($id) . '.pdf', $pdf);
    }

    private function atomicWrite(string $path, string $bytes): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes)) { @unlink($tmp); throw new \RuntimeException('DMS_STORAGE_WRITE_FAILED'); }
        if (!@rename($tmp, $path)) {
            // Windows cannot rename over an existing file that is open; retry once after removing it.
            @unlink($path);
            if (!@rename($tmp, $path)) { @unlink($tmp); throw new \RuntimeException('DMS_STORAGE_WRITE_FAILED'); }
        }
    }
}
