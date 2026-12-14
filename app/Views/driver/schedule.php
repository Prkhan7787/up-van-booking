<?php
declare(strict_types=1);
$formatDriverDate = static function (?string $value): string {
    if ($value === null || $value === '') return '—';
    try { return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i'); }
    catch (Throwable) { return '—'; }
};
?>
<section class="driver-schedule-page" aria-labelledby="driver-schedule-title">
    <div class="mb-5"><p class="text-sm font-bold tracking-wide text-up">MY ASSIGNMENTS</p><h1 id="driver-schedule-title" class="workspace-page-title mt-2">ตารางงานขับรถ<?= array_intersect(['vehicle_officer','approver','admin'],$workspaceRoles ?? []) !== [] ? 'ทั้งหมด' : 'ของฉัน' ?></h1></div>
    <?php if (!$linked): ?><p role="status" class="rounded-xl border border-up-200 bg-up-50 p-4 text-sm leading-6">บัญชีนี้ยังไม่ถูกผูกกับข้อมูลพนักงานขับรถ จึงยังไม่มีงานให้แสดง</p><?php endif; ?>
<?php if ($detail !== null): ?>
        <article class="driver-assignment-document mb-5 rounded-2xl border border-up-200 bg-white p-5 sm:p-7" aria-labelledby="assignment-detail-title">
            <a href="/driver/schedule" class="text-sm font-semibold text-up underline">← กลับตารางงาน</a>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div><p class="text-xs font-bold tracking-wide text-up">เอกสารงานขับรถ · <?= e((string)($detail['request_number']??'')) ?></p><h2 id="assignment-detail-title" class="mt-1 text-xl font-bold">รายละเอียดการเดินทาง</h2></div>
                <button type="button" class="rounded-xl border border-up-200 px-4 py-2 font-semibold text-up" data-print-driver-document>พิมพ์รายละเอียด</button>
            </div>
            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="font-semibold text-slate-600">เริ่มเดินทาง</dt><dd class="mt-1"><?= e($formatDriverDate($detail['starts_at'] ?? null)) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">สิ้นสุด</dt><dd class="mt-1"><?= e($formatDriverDate($detail['ends_at'] ?? null)) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">รถ</dt><dd class="mt-1"><?= e((string)$detail['vehicle_label']) ?> · <?= e((string)$detail['registration_number']) ?></dd></div>
                <?php if (array_intersect(['vehicle_officer','approver','admin'],$workspaceRoles ?? []) !== []): ?><div><dt class="font-semibold text-slate-600">พนักงานขับรถ</dt><dd class="mt-1"><?= e((string)($detail['driver_name'] ?? '')) ?></dd></div><?php endif; ?>
                <div><dt class="font-semibold text-slate-600">ผู้ร้องขอ</dt><dd class="mt-1"><?= e((string)($detail['requester_name']??'—')) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">ผู้ประสานงาน</dt><dd class="mt-1"><?= e((string)($detail['coordinator_name']??'—')) ?><?= !empty($detail['coordinator_phone']) ? ' · '.e((string)$detail['coordinator_phone']) : '' ?></dd></div>
                <div><dt class="font-semibold text-slate-600">ต้นทาง</dt><dd class="mt-1 break-words"><?= e((string)($detail['travel_context']['origin'] ?? $detail['pickup_location'] ?? '—')) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">ปลายทาง</dt><dd class="mt-1 break-words"><?= e((string)($detail['destination'] ?: ($detail['dropoff_location'] ?? '—'))) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">จุดรับ</dt><dd><?= e((string)($detail['pickup_location'] ?? '—')) ?></dd></div>
                <div><dt class="font-semibold text-slate-600">จุดส่ง</dt><dd><?= e((string)($detail['dropoff_location'] ?? '—')) ?></dd></div>
            </dl>
            <?php $driverRoute=$detail['travel_context']??null; ?>
            <?php if(is_array($driverRoute)): ?>
                <div class="mt-4 grid gap-3 text-xs text-slate-600 sm:grid-cols-2">
                    <p>พิกัดต้นทาง: <?= e(number_format((float)$driverRoute['origin_lat'],6,'.','')) ?>, <?= e(number_format((float)$driverRoute['origin_lng'],6,'.','')) ?></p>
                    <p>พิกัดปลายทาง: <?= e(number_format((float)$driverRoute['destination_lat'],6,'.','')) ?>, <?= e(number_format((float)$driverRoute['destination_lng'],6,'.','')) ?></p>
                </div>
                <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                    <div id="driver-route-map" class="h-72 w-full" data-route="<?= e(json_encode($driverRoute,JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)) ?>" aria-label="แผนที่เส้นทางงานขับรถ"></div>
                    <p id="driver-route-map-status" role="status" class="border-t border-slate-200 px-4 py-2 text-sm text-slate-600">กำลังโหลดแผนที่เส้นทาง</p>
                </div>
                <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" referrerpolicy="strict-origin-when-cross-origin">
                <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
                <script src="/assets/driver-schedule-map.js" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
            <?php else: ?>
                <p role="status" class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-600">คำร้องนี้ไม่มีพิกัดเส้นทางที่บันทึกไว้</p>
            <?php endif; ?>
            <h3 class="mt-6 font-bold">ผู้โดยสารในงานนี้</h3>
            <?php if ($detail['passengers'] === []): ?><p class="mt-2 text-sm text-slate-600">ไม่มีรายชื่อผู้โดยสารในรายการ</p><?php else: ?><ul class="mt-2 list-inside list-disc space-y-1 text-sm"><?php foreach ($detail['passengers'] as $passenger): ?><li><?= e((string)$passenger['display_name']) ?><?= !empty($passenger['affiliation']) ? ' · '.e((string)$passenger['affiliation']) : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
        </article>
    <?php endif; ?>
    <div class="driver-assignment-grid grid gap-4 md:grid-cols-2">
        <?php foreach ($assignments as $assignment): ?>
        <article class="driver-assignment-card rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold text-up"><?= e((string)$assignment['vehicle_label']) ?></h2>
            <?php if (array_intersect(['vehicle_officer','approver','admin'],$workspaceRoles ?? []) !== []): ?><p class="mt-1 text-sm font-semibold text-slate-700">พนักงานขับรถ: <?= e((string)($assignment['driver_name'] ?? '')) ?></p><?php endif; ?>
            <p class="mt-1 text-xs font-semibold text-slate-600"><?= e((string)($assignment['request_number']??'')) ?></p>
            <p class="mt-2 text-sm text-slate-700"><?= e($formatDriverDate($assignment['starts_at'] ?? null)) ?> — <?= e($formatDriverDate($assignment['ends_at'] ?? null)) ?></p>
            <p class="mt-2 break-words text-sm"><strong>ต้นทาง:</strong> <?= e((string)($assignment['pickup_location'] ?? '—')) ?></p>
            <p class="mt-1 break-words text-sm"><strong>ปลายทาง:</strong> <?= e((string)(($assignment['destination'] ?? '') ?: ($assignment['dropoff_location'] ?? '—'))) ?></p>
            <a href="/driver/schedule/detail?id=<?= e((string)$assignment['assignment_id']) ?>" class="mt-4 inline-flex min-h-11 items-center font-semibold text-up underline">ดูรายละเอียดงาน</a>
        </article>
        <?php endforeach; ?>
        <?php if ($linked && $assignments === []): ?><p class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">ยังไม่มีงานที่เปิดให้แสดง</p><?php endif; ?>
    </div>
</section>
