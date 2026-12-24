<?php
declare(strict_types=1);
$thaiMonths = [1=>'มกราคม',2=>'กุมภาพันธ์',3=>'มีนาคม',4=>'เมษายน',5=>'พฤษภาคม',6=>'มิถุนายน',7=>'กรกฎาคม',8=>'สิงหาคม',9=>'กันยายน',10=>'ตุลาคม',11=>'พฤศจิกายน',12=>'ธันวาคม'];
$formatDriverDate = static function (?string $value) use ($thaiMonths): string {
    if ($value === null || $value === '') return 'ไม่ระบุ';
    try {
        $date = (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Bangkok'));
        $month = $thaiMonths[(int)$date->format('n')] ?? '';
        return $date->format('j').' '.$month.' พ.ศ. '.((int)$date->format('Y') + 543).' เวลา '.$date->format('H:i').' น.';
    } catch (Throwable) { return 'ไม่ระบุ'; }
};
?>
<section class="driver-schedule-page" aria-labelledby="driver-schedule-title">
    <div class="mb-5"><p class="text-sm font-bold tracking-wide text-up"><?= $detail !== null ? 'รายละเอียดงานขับรถ' : 'MY ASSIGNMENTS' ?></p><h1 id="driver-schedule-title" class="workspace-page-title mt-2"><?= $detail !== null ? 'รายละเอียดงานขับรถ' : 'ตารางงานขับรถ'.(array_intersect(['vehicle_officer','approver','admin'],$workspaceRoles ?? []) !== [] ? 'ทั้งหมด' : 'ของฉัน') ?></h1></div>
    <?php if (!$linked): ?><p role="status" class="rounded-xl border border-up-200 bg-up-50 p-4 text-sm leading-6">บัญชีนี้ยังไม่ถูกผูกกับข้อมูลพนักงานขับรถ จึงยังไม่มีงานให้แสดง</p><?php endif; ?>
<?php if ($detail !== null): ?>
        <?php
            $requesterPhone = trim((string)($detail['requester_phone'] ?? ''));
            $driverRoute = $detail['travel_context'] ?? null;
        ?>
        <article class="driver-assignment-document mb-5 rounded-2xl border border-up-200 bg-white p-4 shadow-sm sm:p-7" aria-labelledby="assignment-detail-title">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a href="<?= e(app_base()) ?>/driver/schedule" class="inline-flex min-h-12 items-center gap-2 rounded-xl border border-up-200 px-4 font-bold text-up hover:bg-up-50 focus-visible:outline focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-up">
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6M9 12h12" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span>กลับตารางงาน</span>
                </a>
                <button type="button" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-up px-5 font-bold text-white hover:bg-up-900 focus-visible:outline focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-up" data-print-driver-document>
                    <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 8V3h10v5M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2M7 14h10v7H7z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span>พิมพ์รายละเอียด</span>
                </button>
            </div>

            <div class="mt-5 border-b border-slate-200 pb-5">
                <p class="text-base font-bold text-up">งานเลขที่ <?= e((string)($detail['request_number'] ?? '—')) ?></p>
                <h2 id="assignment-detail-title" class="mt-1 text-2xl font-extrabold leading-tight text-slate-950">รายละเอียดการเดินทาง</h2>
            </div>

            <div class="driver-detail-cards mt-5">
                <section class="rounded-2xl bg-up p-5 text-white shadow-sm 2xl:col-span-2 sm:p-6" aria-labelledby="driver-trip-times-title">
                    <h3 id="driver-trip-times-title" class="flex items-center gap-3 text-xl font-extrabold">
                        <svg aria-hidden="true" class="h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18" stroke-linecap="round"/></svg>
                        <span>วันและเวลาเดินทาง</span>
                    </h3>
                    <dl class="mt-5 grid gap-5 sm:grid-cols-2">
                        <div><dt class="text-base font-semibold text-purple-100">เริ่มเดินทาง</dt><dd class="mt-2 break-words text-2xl font-extrabold leading-snug text-white"><?= e($formatDriverDate($detail['starts_at'] ?? null)) ?></dd></div>
                        <div><dt class="text-base font-semibold text-purple-100">สิ้นสุดการเดินทาง</dt><dd class="mt-2 break-words text-2xl font-extrabold leading-snug text-white"><?= e($formatDriverDate($detail['ends_at'] ?? null)) ?></dd></div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="driver-vehicle-title">
                    <h3 id="driver-vehicle-title" class="flex items-center gap-3 text-xl font-bold text-slate-950">
                        <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 13l2-6h14l2 6v6H3zM5 19v2M19 19v2M3 13h18M7 17h.01M17 17h.01" stroke-linecap="round" stroke-linejoin="round"/><path d="M7 7l1-3h8l1 3" stroke-linecap="round"/></svg>
                        <span>รถตู้และพนักงานขับรถ</span>
                    </h3>
                    <dl class="driver-detail-fields mt-5 text-base">
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">รถตู้</dt><dd class="mt-1 break-words text-lg font-bold text-slate-950"><?= e((string)($detail['vehicle_label'] ?? 'ไม่ระบุ')) ?></dd></div>
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">หมายเลขทะเบียน</dt><dd class="mt-1 break-words text-lg font-bold text-slate-950"><?= e((string)($detail['registration_number'] ?? 'ไม่ระบุ')) ?></dd></div>
                        <?php if (array_intersect(['vehicle_officer','approver','admin'],$workspaceRoles ?? []) !== []): ?><div class="driver-detail-field"><dt class="font-semibold text-slate-600">พนักงานขับรถ</dt><dd class="mt-1 break-words text-lg font-bold text-slate-950"><?= e((string)($detail['driver_name'] ?? 'ไม่ระบุ')) ?></dd></div><?php endif; ?>
                    </dl>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 xl:col-span-2" aria-labelledby="driver-locations-title">
                    <h3 id="driver-locations-title" class="flex items-center gap-3 text-xl font-bold text-slate-950">
                        <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        <span>ต้นทางและจุดหมาย</span>
                    </h3>
                    <dl class="driver-detail-fields mt-5 text-base">
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">ต้นทาง</dt><dd class="mt-1 break-words text-lg font-semibold text-slate-950"><?= e((string)($detail['travel_context']['origin'] ?? $detail['pickup_location'] ?? 'ไม่ระบุ')) ?></dd></div>
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">ปลายทาง</dt><dd class="mt-1 break-words text-lg font-semibold text-slate-950"><?= e((string)(($detail['destination'] ?? '') ?: ($detail['dropoff_location'] ?? 'ไม่ระบุ'))) ?></dd></div>
                    </dl>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 xl:col-span-2" aria-labelledby="driver-contacts-title">
                    <h3 id="driver-contacts-title" class="flex items-center gap-3 text-xl font-bold text-slate-950">
                        <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="8" r="4"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M19 8v6M16 11h6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span>ผู้ขอใช้รถและผู้ประสานงาน</span>
                    </h3>
                    <dl class="driver-detail-fields mt-5 text-base">
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">ชื่อผู้ขอใช้รถ</dt><dd class="mt-1 break-words text-lg font-bold text-slate-950"><?= e((string)($detail['requester_name'] ?? 'ไม่ระบุ')) ?></dd></div>
                        <div class="driver-detail-field"><dt class="font-semibold text-slate-600">เบอร์โทรศัพท์ผู้ขอใช้รถ</dt><dd class="mt-1 break-words text-lg font-bold text-slate-950"><?= $requesterPhone !== '' ? e($requesterPhone) : 'ไม่มีข้อมูลเบอร์โทร' ?></dd></div>
                        <?php if (!empty($detail['coordinator_name']) || !empty($detail['coordinator_phone'])): ?>
                            <div class="driver-detail-field"><dt class="font-semibold text-slate-600">ชื่อผู้ประสานงาน</dt><dd class="mt-1 break-words text-lg font-semibold text-slate-950"><?= !empty($detail['coordinator_name']) ? e((string)$detail['coordinator_name']) : 'ไม่ระบุ' ?></dd></div>
                            <?php if (!empty($detail['coordinator_phone'])): ?><div class="driver-detail-field"><dt class="font-semibold text-slate-600">เบอร์ผู้ประสานงาน</dt><dd class="mt-1 break-words text-lg text-slate-950"><?= e((string)$detail['coordinator_phone']) ?></dd></div><?php endif; ?>
                        <?php endif; ?>
                    </dl>
                </section>

                <section class="driver-detail-map rounded-2xl border border-slate-200 bg-white p-5 sm:p-6" aria-labelledby="driver-map-title">
                    <h3 id="driver-map-title" class="flex items-center gap-3 text-xl font-bold text-slate-950">
                        <svg aria-hidden="true" class="h-6 w-6 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span>แผนที่และเส้นทาง</span>
                    </h3>
                    <?php if (is_array($driverRoute)): ?>
                        <div class="mt-4 overflow-hidden rounded-2xl border border-slate-200">
                            <div id="driver-route-map" class="h-72 w-full" data-route="<?= e(json_encode($driverRoute,JSON_UNESCAPED_UNICODE|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)) ?>" aria-label="แผนที่เส้นทางงานขับรถ"></div>
                            <p id="driver-route-map-status" role="status" class="border-t border-slate-200 px-4 py-3 text-base text-slate-700">กำลังโหลดแผนที่เส้นทาง</p>
                        </div>
                        <dl class="driver-detail-fields mt-4 text-sm text-slate-600">
                            <div class="driver-detail-field"><dt class="font-semibold">พิกัดต้นทาง</dt><dd class="mt-1 break-all"><?= e(number_format((float)$driverRoute['origin_lat'],6,'.','')) ?>, <?= e(number_format((float)$driverRoute['origin_lng'],6,'.','')) ?></dd></div>
                            <div class="driver-detail-field"><dt class="font-semibold">พิกัดปลายทาง</dt><dd class="mt-1 break-all"><?= e(number_format((float)$driverRoute['destination_lat'],6,'.','')) ?>, <?= e(number_format((float)$driverRoute['destination_lng'],6,'.','')) ?></dd></div>
                        </dl>
                        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" referrerpolicy="strict-origin-when-cross-origin">
                        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
                        <script src="<?= e(app_base()) ?>/assets/driver-schedule-map.js" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
                    <?php else: ?>
                        <p role="status" class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-base leading-7 text-slate-700">คำร้องนี้ไม่มีพิกัดเส้นทางที่บันทึกไว้</p>
                    <?php endif; ?>
                </section>
            </div>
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
            <a href="<?= e(app_base()) ?>/driver/schedule/detail?id=<?= e((string)$assignment['assignment_id']) ?>" class="mt-4 inline-flex min-h-11 items-center font-semibold text-up underline">ดูรายละเอียดงาน</a>
        </article>
        <?php endforeach; ?>
        <?php if ($linked && $assignments === []): ?><p class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-600">ยังไม่มีงานที่เปิดให้แสดง</p><?php endif; ?>
    </div>
</section>
