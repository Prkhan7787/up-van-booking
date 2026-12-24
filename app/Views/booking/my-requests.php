<?php
declare(strict_types=1);
use App\Modules\Booking\BookingApprovalService;
use App\Modules\Booking\OfficerBookingDisplay;
?>
<section class="my-requests-page rounded-xl border border-up-200 bg-white px-4 py-5 shadow-sm sm:px-8 sm:py-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-3">
            <h1 class="workspace-page-title">คำร้องของฉัน</h1>
        </div>
        <form method="get" action="<?= e(app_base()) ?>/my/booking-requests" class="w-full sm:w-auto">
            <label for="my-status-filter" class="sr-only">กรองสถานะ</label>
            <select id="my-status-filter" name="status" data-request-status-filter class="min-h-11 w-full rounded-full border border-up-200 bg-white px-4 py-2 text-up-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up/20 sm:min-w-56">
                <option value="all" <?= $statusFilter==='all' ? 'selected' : '' ?>>ทุกสถานะ</option>
                <option value="approved" <?= $statusFilter==='approved' ? 'selected' : '' ?>>อนุมัติแล้ว</option>
                <option value="rejected" <?= $statusFilter==='rejected' ? 'selected' : '' ?>>ไม่อนุมัติ</option>
                <option value="pending" <?= $statusFilter==='pending' ? 'selected' : '' ?>>รอตรวจสอบ</option>
            </select>
        </form>
    </div>
    <?php if (!$rows): ?>
        <p class="mt-4 text-slate-600">ยังไม่มีคำร้อง</p>
    <?php else: ?>
    <div class="mt-6 overflow-x-auto overscroll-x-contain rounded-xl border border-up-100" role="region" aria-label="ตารางคำร้องของฉัน" tabindex="0">
        <table class="w-full min-w-[960px] table-fixed border-collapse text-left text-sm text-slate-700">
            <colgroup>
                <col class="w-[150px]"><col class="w-[200px]"><col class="w-[150px]">
                <col class="w-[190px]"><col class="w-[150px]"><col class="w-[120px]">
            </colgroup>
            <thead class="bg-up-50 text-slate-800"><tr>
                <?php foreach (['สถานะคำร้อง','ใช้รถไปที่ไหน','วันที่ส่งคำร้อง','ผลการแจ้ง','ดูรายละเอียด','ลบคำร้อง'] as $heading): ?>
                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-bold text-up-900"><?= e($heading) ?></th>
                <?php endforeach; ?>
            </tr></thead>
            <tbody class="divide-y divide-slate-200">
            <?php foreach (array_slice($rows,0,25) as $row): ?>
                <?php
                $notified = !empty($row['notified_outcome']);
                [$label,$color] = OfficerBookingDisplay::status($row['workflow_status']);
                $statusTone = match ($color) {
                    'bg-yellow-500' => 'pending',
                    'bg-green-600' => 'approved',
                    'bg-red-600' => 'rejected',
                    default => 'neutral',
                };
                ?>
                <tr>
                    <td class="align-middle px-3 py-3">
                        <span class="booking-status-pill is-<?= e($statusTone) ?>"><?= e($label) ?></span>
                    </td>
                    <td class="align-middle break-words px-3 py-3"><?= e(trim((string)($row['destination'] ?? '')) ?: '—') ?></td>
                    <td class="align-middle whitespace-nowrap px-3 py-3"><?= e(OfficerBookingDisplay::date($row['submitted_at'])) ?></td>
                    <td class="align-middle break-words px-3 py-3"><?= e(OfficerBookingDisplay::notification((string)$row['workflow_status'], $notified)) ?></td>
                    <td class="align-middle px-3 py-3"><a class="inline-flex min-h-11 items-center justify-center rounded-full bg-up px-4 text-center font-bold text-white hover:bg-up-900" href="<?= e(app_base().(($row['workflow_status']??'')==='draft' ? '/bookings/detail?id='.(int)$row['id'] : '/my/booking-requests/detail?id='.(int)$row['id'])) ?>">ดูรายละเอียด</a></td>
                    <td class="align-middle px-3 py-3">
                        <?php if (!empty($allStatusDeleteEnabled) && !empty($canDeleteOwnRequest)): ?>
                            <form method="post" action="<?= e(app_base()) ?>/my/booking-requests/delete-all-status" data-booking-delete data-delete-scope="owner">
                                <input type="hidden" name="_token" value="<?= e((string)($csrfToken??'')) ?>">
                                <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
                                <input type="hidden" name="booking_version" value="<?= (int)($row['version']??0) ?>">
                                <button type="button" data-booking-delete-button title="ลบคำร้อง" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-red-600 px-4 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60" <?= (int)($row['version']??0)>0 ? '' : 'disabled' ?>>ลบ</button>
                            </form>
                        <?php elseif (($row['workflow_status']??'')==='submitted'): ?>
                            <?php if (!empty($canDeleteOwnSubmitted)): ?>
                                <?php $submittedDeleteEligible=in_array((int)$row['id'],$deletableSubmittedIds??[],true); $submittedDeleteReady=!empty($submittedDeleteEnabled) && $submittedDeleteEligible && (int)($row['version']??0)>0; $submittedDeleteMessage=empty($submittedDeleteEnabled) ? 'ยังลบไม่ได้ เพราะสิทธิ์หรือการตั้งค่าระบบยังไม่พร้อม' : 'ลบไม่ได้ เพราะเจ้าหน้าที่เริ่มดำเนินการหรือมอบหมายแล้ว'; ?>
                                <form method="post" action="<?= e(app_base()) ?>/my/booking-requests/delete" data-booking-delete>
                                    <input type="hidden" name="_token" value="<?= e((string)($csrfToken??'')) ?>">
                                    <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="booking_version" value="<?= (int)($row['version']??0) ?>">
                                    <button type="button" data-booking-delete-button title="<?= e($submittedDeleteReady ? 'ลบคำร้อง' : $submittedDeleteMessage) ?>" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-red-600 px-4 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60" <?= $submittedDeleteReady ? '' : 'disabled' ?>>ลบ</button>
                                    <?php if (!$submittedDeleteReady): ?><p class="mt-1 text-xs text-slate-600" role="status"><?= e($submittedDeleteMessage) ?></p><?php endif; ?>
                                </form>
                            <?php else: ?>
                                <button type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-red-600 px-3 font-bold text-white opacity-60" disabled title="ยังไม่เปิดใช้การลบทุกสถานะ">ลบ</button>
                                <p class="mt-1 text-sm text-slate-600" role="status">ยังไม่เปิดใช้การลบทุกสถานะ</p>
                            <?php endif; ?>
                        <?php elseif (!empty($canDeleteOwnRequest)): ?>
                            <button type="button" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-red-600 px-3 font-bold text-white opacity-60" disabled title="ยังไม่เปิดใช้การลบทุกสถานะ">ลบ</button>
                            <p class="mt-1 text-sm text-slate-600" role="status">ยังไม่เปิดใช้การลบทุกสถานะ</p>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    <?php if ($page>1): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?<?= e(http_build_query(['page'=>$page-1,'status'=>$statusFilter])) ?>">ก่อนหน้า</a><?php endif; ?>
    <?php if (count($rows)>25): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?<?= e(http_build_query(['page'=>$page+1,'status'=>$statusFilter])) ?>">ถัดไป</a><?php endif; ?>
</section>
