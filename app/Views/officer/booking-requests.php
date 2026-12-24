<?php
declare(strict_types=1);
use App\Modules\Booking\OfficerBookingDisplay;

$officerSummaryIcon = static function (string $icon, string $size = 'size-5'): string {
    $paths = [
        'chart' => '<path d="M4 19V9m5 10V5m5 14v-7m5 7V3"/><path d="M2 21h20"/>',
        'document' => '<path d="M7 3h8l4 4v14H5V3z"/><path d="M14 3v5h5M8 12h8M8 16h8"/>',
        'van' => '<path d="M3 7h11v10H3zM14 10h4l3 4v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        'wheel' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2"/><path d="m12 10 2-6M10 12l-6 2m10-2 5 3"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    ];
    $path = $paths[$icon] ?? $paths['document'];
    return '<svg class="' . $size . ' shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
};
$officerStatusCards = [
    ['key'=>'total','label'=>'คำร้องทั้งหมด','tone'=>'purple','icon'=>'document'],
    ['key'=>'approved','label'=>'อนุมัติแล้ว','tone'=>'green','icon'=>'chart'],
    ['key'=>'pending','label'=>'รอตรวจสอบ','tone'=>'yellow','icon'=>'calendar'],
    ['key'=>'rejected','label'=>'ไม่อนุมัติ','tone'=>'red','icon'=>'document'],
];
?>
<section class="officer-booking-requests-page rounded-xl border border-up-200 bg-white px-4 py-5 shadow-sm sm:px-8 sm:py-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm font-bold tracking-[0.12em] text-[#775A00]">งานยานพาหนะ</p>
            <div class="mt-1 flex items-center gap-3">
                <h1 class="workspace-page-title">คำร้องทั้งหมด</h1>
            </div>
        </div>
        <form method="get" action="<?= e(app_base()) ?>/officer/booking-requests" class="w-full sm:w-auto">
            <label for="officer-status-filter" class="sr-only">กรองสถานะ</label>
            <select id="officer-status-filter" name="status" data-officer-status-filter class="min-h-11 w-full rounded-full border border-up-200 bg-white px-4 py-2 text-up-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up/20 sm:min-w-56">
                <option value="all" <?= $statusFilter==='all' ? 'selected' : '' ?>>ทุกสถานะ</option>
                <option value="approved" <?= $statusFilter==='approved' ? 'selected' : '' ?>>อนุมัติแล้ว</option>
                <option value="rejected" <?= $statusFilter==='rejected' ? 'selected' : '' ?>>ไม่อนุมัติ</option>
                <option value="pending" <?= $statusFilter==='pending' ? 'selected' : '' ?>>รอตรวจสอบ</option>
            </select>
        </form>
    </div>
    <?php if (!empty($canViewSummary)): ?>
    <div class="dashboard-page mt-5">
        <section aria-labelledby="officer-status-summary-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="officer-status-summary-title">สรุปสถานะคำร้อง</h2>
                    <p>จำนวนคำร้องจากข้อมูลล่าสุดในระบบ</p>
                </div>
            </div>
            <div class="dashboard-stat-grid">
                <?php foreach ($officerStatusCards as $card): ?>
                <article class="dashboard-stat-card is-<?= e($card['tone']) ?>">
                    <span class="dashboard-stat-copy"><span class="dashboard-stat-label"><?= e($card['label']) ?></span>
                    <strong class="dashboard-stat-value"><?= !empty($reportsAvailable) ? number_format((int)($reportCounts[$card['key']] ?? 0)) : '—' ?></strong></span>
                    <span class="dashboard-stat-icon"><?= $officerSummaryIcon($card['icon']) ?></span>
                </article>
                <?php endforeach; ?>
            </div>
            <?php if (empty($reportsAvailable)): ?>
            <p class="mt-3 text-sm text-slate-600" role="status">ข้อมูลสรุปคำร้องยังไม่พร้อมแสดงในขณะนี้</p>
            <?php endif; ?>
        </section>
        <section aria-labelledby="officer-resource-summary-title">
            <div class="dashboard-section-heading">
                <div>
                    <h2 id="officer-resource-summary-title">ทรัพยากรที่เปิดใช้งาน</h2>
                    <p>นับเฉพาะรถตู้และบัญชีพนักงานขับรถที่ใช้งานอยู่</p>
                </div>
            </div>
            <div class="dashboard-resource-grid">
                <article class="dashboard-resource-card">
                    <span class="dashboard-resource-icon"><?= $officerSummaryIcon('van', 'size-6') ?></span>
                    <div>
                        <p>รถตู้ที่เปิดใช้งาน</p>
                        <strong><?= $activeVehicleCount !== null ? number_format((int)$activeVehicleCount) : '—' ?></strong>
                        <?php if ($activeVehicleCount === null): ?><small>ข้อมูลยังไม่พร้อม</small><?php endif; ?>
                    </div>
                </article>
                <article class="dashboard-resource-card">
                    <span class="dashboard-resource-icon"><?= $officerSummaryIcon('wheel', 'size-6') ?></span>
                    <div>
                        <p>พนักงานขับรถที่เปิดใช้งาน</p>
                        <strong><?= $activeDriverCount !== null ? number_format((int)$activeDriverCount) : '—' ?></strong>
                        <?php if ($activeDriverCount === null): ?><small>ข้อมูลยังไม่พร้อม</small><?php endif; ?>
                    </div>
                </article>
            </div>
        </section>
    </div>
    <?php endif; ?>
    <?php if ($rows===[]): ?>
        <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
            <p class="font-bold text-slate-800"><?= e($statusFilter==='all' ? 'ยังไม่มีคำร้องที่ส่งเข้ามา' : 'ไม่พบคำร้องในสถานะที่เลือก') ?></p>
            <?php if ($statusFilter==='all'): ?><p class="mt-1 text-sm text-slate-600">เมื่อมีผู้ใช้ส่งคำร้องแล้ว รายการจะแสดงที่หน้านี้</p><?php endif; ?>
        </div>
    <?php else: ?>
        <div class="mt-4 overflow-x-auto overscroll-x-contain rounded-xl border border-slate-200" role="region" aria-label="ตารางคำร้องทั้งหมด" tabindex="0">
            <table class="w-full min-w-[1160px] table-fixed border-collapse text-left text-sm text-slate-700">
                <colgroup>
                    <col class="w-[150px]"><col class="w-[150px]"><col class="w-[210px]">
                    <col class="w-[150px]"><col class="w-[160px]"><col class="w-[230px]"><col class="w-[110px]">
                </colgroup>
                <thead class="bg-up-50 text-slate-800"><tr>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900">สถานะคำร้อง</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900">ผู้ขอ</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900">ใช้รถไปที่ไหน</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900">วันที่ส่งคำร้อง</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900">ผลการแจ้ง</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 text-right font-bold text-up-900">การดำเนินการ</th>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 text-right font-bold text-up-900">ลบคำร้อง</th>
                </tr></thead>
                <tbody class="divide-y divide-slate-200">
                <?php $dmsStates = (new \App\Services\Dms\DmsDocumentStore())->states(array_map(static fn($r)=>(int)$r['id'], array_slice($rows, 0, 25))); ?>
                <?php foreach(array_slice($rows, 0, 25) as $row): ?>
                    <?php [$status, $dot] = OfficerBookingDisplay::status((string)$row['workflow_status']); $statusTone = match ($dot) { 'bg-yellow-500'=>'pending', 'bg-green-600'=>'approved', 'bg-red-600'=>'rejected', default=>'neutral' }; ?>
                    <tr>
                        <td class="align-middle px-3 py-3">
                            <span class="booking-status-pill is-<?= e($statusTone) ?>"><?= e($status) ?></span>
                            <?php $dms = $dmsStates[(int)$row['id']]['status'] ?? null; if ($dms === 'approved'): ?><span class="dms-list-badge is-approved">DMS อนุมัติแล้ว</span><?php elseif ($dms === 'opened'): ?><span class="dms-list-badge is-waiting">อยู่ใน DMS</span><?php endif; ?>
                        </td>
                        <td class="align-middle break-words px-3 py-3"><?= e(($row['requester_name'] ?? '') ?: ($row['requester_username'] ?? '—')) ?></td>
                        <?php $destination = trim((string)($row['destination'] ?? '')); ?>
                        <td class="align-middle break-words px-3 py-3"><?= e($destination !== '' ? $destination : '—') ?></td>
                        <td class="align-middle whitespace-nowrap px-3 py-3"><?= e(OfficerBookingDisplay::date($row['submitted_at'] ?? null)) ?></td>
                        <td class="align-middle break-words px-3 py-3"><?= e(OfficerBookingDisplay::notification((string)$row['workflow_status'], !empty($row['notified_outcome']))) ?></td>
                        <td class="align-middle px-3 py-3 text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <?php if (($row['workflow_status']??'')==='draft' && !in_array('admin',$workspaceRoles??[],true)): ?>
                                    <span class="inline-flex min-h-11 items-center px-2 text-sm text-slate-500">ฉบับร่าง</span>
                                <?php else: ?>
                                    <a class="inline-flex min-h-11 max-w-full items-center justify-center rounded-full bg-up px-4 text-center font-bold text-white hover:bg-up-900" href="<?= e(app_base().(($row['workflow_status']??'')==='draft' ? '/bookings/detail?'.http_build_query(['id'=>$row['id']]) : '/officer/booking-requests/detail?'.http_build_query(['id'=>$row['id']]))) ?>">ดูรายละเอียด</a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="align-middle px-3 py-3 text-right">
                            <?php if (!empty($canDelete)): ?>
                                <?php $rowCanDelete = !empty($row['version']) && (!empty($allStatusDeleteEnabled) || (!empty($deleteEnabled) && in_array($row['workflow_status'], ['submitted','under_review'], true))); ?>
                                <?php $deleteDisabledReason = empty($allStatusDeleteEnabled) && empty($deleteEnabled) ? 'ยังไม่เปิดใช้การลบทุกสถานะ' : (empty($allStatusDeleteEnabled) ? 'ต้องเปิดใช้การลบทุกสถานะก่อน' : 'ข้อมูลเวอร์ชันไม่ถูกต้อง'); ?>
                                <form method="post" action="<?= e(app_base()) ?>/officer/booking-requests/delete" data-booking-delete data-delete-scope="staff">
                                    <input type="hidden" name="_token" value="<?= e(!empty($allStatusDeleteEnabled) ? ($allStatusDeleteCsrf ?? '') : ($deleteCsrf ?? '')) ?>">
                                    <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="booking_version" value="<?= (int)($row['version'] ?? 0) ?>">
                                    <button type="button" data-booking-delete-button title="<?= e($rowCanDelete ? 'ลบคำร้อง' : $deleteDisabledReason) ?>" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-red-600 px-4 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60"
                                        <?= $rowCanDelete ? '' : 'disabled' ?>>ลบ</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($canDelete) && empty($deleteEnabled) && empty($allStatusDeleteEnabled)): ?>
            <p class="mt-3 text-sm text-slate-600" role="status">ยังไม่เปิดใช้การลบทุกสถานะ</p>
        <?php endif; ?>
        <?php if ($page>1): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?<?= e(http_build_query(['page'=>(int)$page-1,'status'=>$statusFilter])) ?>">ก่อนหน้า</a><?php endif; ?>
        <?php if (count($rows)>25): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?<?= e(http_build_query(['page'=>(int)$page+1,'status'=>$statusFilter])) ?>">ถัดไป</a><?php endif; ?>
    <?php endif; ?>
</section>
