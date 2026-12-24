<?php declare(strict_types=1); ?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
<h1 class="text-2xl font-black"><?= e($listTitle ?? 'คำขอของฉัน') ?></h1>
<?php if ($rows===[]): ?><p class="mt-5 text-slate-600">ยังไม่มีคำขอ</p><?php endif; ?>
<ul class="mt-5 grid gap-3">
<?php foreach ($rows as $row): ?><li class="rounded-xl border border-slate-200 p-4"><a class="font-bold text-up underline" href="<?= e(app_base().'/bookings/detail?'.http_build_query(['id'=>$row['id']])) ?>"><?= e($row['request_number'] ?: 'Draft #'.$row['id']) ?></a><p class="mt-1 break-words text-sm text-slate-700"><?= e($row['destination'] ?: 'ยังไม่ระบุจุดหมาย') ?> · <?= e(\App\Modules\Booking\OfficerBookingDisplay::status((string)$row['workflow_status'])[0]) ?></p>
<?php
$isAllRequestsPage=($listPath??'')==='/bookings/admin';
$canDeleteThisRow=$isAllRequestsPage ? !empty($canDeleteAnyRequest) : !empty($canDeleteOwnRequest);
?>
<?php if ($canDeleteThisRow && !empty($allStatusDeleteEnabled)): ?>
    <?php $deleteAction=$isAllRequestsPage?'/officer/booking-requests/delete':'/my/booking-requests/delete-all-status'; ?>
    <form class="mt-3" method="post" action="<?= e(app_url($deleteAction)) ?>" data-booking-delete data-delete-scope="<?= $isAllRequestsPage ? 'staff' : 'owner' ?>">
        <input type="hidden" name="_token" value="<?= e((string)($csrfToken??'')) ?>">
        <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
        <input type="hidden" name="booking_version" value="<?= (int)($row['version']??0) ?>">
        <button type="button" data-booking-delete-button class="inline-flex min-h-11 items-center rounded-lg bg-red-600 px-3 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60" <?= (int)($row['version']??0)>0 ? '' : 'disabled' ?>>ลบ</button>
    </form>
<?php elseif (!$isAllRequestsPage && ($row['workflow_status']??'')==='draft' && !empty($canDeleteOwnDraft)): ?>
    <form class="mt-3" method="post" action="<?= e(app_base()) ?>/bookings/draft/delete" data-requester-draft-delete>
        <input type="hidden" name="_token" value="<?= e((string)($csrfToken??'')) ?>">
        <input type="hidden" name="booking_id" value="<?= (int)$row['id'] ?>">
        <input type="hidden" name="booking_version" value="<?= (int)$row['version'] ?>">
        <button type="button" data-requester-draft-delete-button class="inline-flex min-h-11 items-center rounded-lg border border-red-300 px-3 font-bold text-red-800 disabled:cursor-not-allowed disabled:opacity-60" <?= empty($draftDeleteEnabled)?'disabled title="ระบบยังไม่เปิดให้ลบแบบร่าง"':'' ?>>ลบแบบร่าง</button>
        <?php if (empty($draftDeleteEnabled)): ?><p class="mt-1 text-sm text-amber-800" role="status">ระบบยังไม่เปิดให้ลบแบบร่าง</p><?php endif; ?>
    </form>
<?php elseif ($canDeleteThisRow): ?>
    <button type="button" class="mt-3 inline-flex min-h-11 items-center rounded-lg bg-red-600 px-3 font-bold text-white opacity-60" disabled title="การลบทุกสถานะยังไม่พร้อม">ลบ</button>
    <p class="mt-1 text-sm text-slate-600" role="status">ระบบยังไม่เปิดสิทธิ์และการยกเลิก Assignment สำหรับการลบทุกสถานะ</p>
<?php endif; ?></li><?php endforeach; ?>
</ul>
<nav class="mt-5 flex gap-4" aria-label="หน้าคำขอ"><?php if ($page>1): ?><a href="<?= e(app_url(($listPath ?? '/bookings').'?page='.($page-1))) ?>">ก่อนหน้า</a><?php endif; ?><?php if ($hasNext): ?><a href="<?= e(app_url(($listPath ?? '/bookings').'?page='.($page+1))) ?>">ถัดไป</a><?php endif; ?></nav>
</section>
