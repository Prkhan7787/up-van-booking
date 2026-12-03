<?php
declare(strict_types=1);
use App\Modules\Booking\OfficerBookingDisplay;
?>
<section class="rounded-2xl border border-up-200 bg-white p-3 sm:p-7">
    <div>
        <p class="text-sm font-bold text-up">งานยานพาหนะ</p>
        <h1 class="mt-1 text-2xl font-black">คำร้องทั้งหมด</h1>
    </div>
    <?php if ($rows===[]): ?>
        <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-6 text-center">
            <p class="font-bold text-slate-800">ยังไม่มีคำร้องที่ส่งเข้ามา</p>
            <p class="mt-1 text-sm text-slate-600">เมื่อมีผู้ใช้ส่งคำร้องแล้ว รายการจะแสดงที่หน้านี้</p>
        </div>
    <?php else: ?>
        <div class="mt-6 overflow-x-auto overscroll-x-contain rounded-xl border border-slate-200" role="region" aria-label="ตารางคำร้องทั้งหมด" tabindex="0">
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
                <?php foreach(array_slice($rows, 0, 25) as $row): ?>
                    <?php [$status, $dot] = OfficerBookingDisplay::status((string)$row['workflow_status']); ?>
                    <tr>
                        <td class="align-middle px-3 py-3">
                            <span class="inline-flex max-w-full items-center gap-2 font-semibold text-slate-800">
                                <span aria-hidden="true" class="inline-block size-2 shrink-0 rounded-full <?= e($dot) ?>"></span>
                                <span class="min-w-0 break-words"><?= e($status) ?></span>
                            </span>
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
                                    <a class="inline-flex min-h-11 max-w-full items-center justify-center rounded-lg bg-up px-3 text-center font-bold text-white hover:bg-up-900" href="<?= e(($row['workflow_status']??'')==='draft' ? '/bookings/detail?'.http_build_query(['id'=>$row['id']]) : '/officer/booking-requests/detail?'.http_build_query(['id'=>$row['id']])) ?>">ดูรายละเอียด</a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="align-middle px-3 py-3 text-right">
                            <?php if (!empty($canDelete)): ?>
                                <?php $rowCanDelete = !empty($row['version']) && (!empty($allStatusDeleteEnabled) || (!empty($deleteEnabled) && in_array($row['workflow_status'], ['submitted','under_review'], true))); ?>
                                <?php $deleteDisabledReason = empty($allStatusDeleteEnabled) && empty($deleteEnabled) ? 'ยังไม่เปิดใช้การลบทุกสถานะ' : (empty($allStatusDeleteEnabled) ? 'ต้องเปิดใช้การลบทุกสถานะก่อน' : 'ข้อมูลเวอร์ชันไม่ถูกต้อง'); ?>
                                <form method="post" action="/officer/booking-requests/delete" data-booking-delete data-delete-scope="staff">
                                    <input type="hidden" name="_token" value="<?= e(!empty($allStatusDeleteEnabled) ? ($allStatusDeleteCsrf ?? '') : ($deleteCsrf ?? '')) ?>">
                                    <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
                                    <input type="hidden" name="booking_version" value="<?= (int)($row['version'] ?? 0) ?>">
                                    <button type="button" data-booking-delete-button title="<?= e($rowCanDelete ? 'ลบคำร้อง' : $deleteDisabledReason) ?>" class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-red-600 px-3 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60"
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
        <?php if ($page>1): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?page=<?= (int)$page-1 ?>">ก่อนหน้า</a><?php endif; ?>
        <?php if (count($rows)>25): ?><a class="mt-4 inline-flex min-h-11 items-center rounded-lg border border-up px-4 font-bold text-up hover:bg-up-50" href="?page=<?= (int)$page+1 ?>">ถัดไป</a><?php endif; ?>
    <?php endif; ?>
</section>
