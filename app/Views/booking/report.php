<?php declare(strict_types=1); ?>
<section class="booking-report-page rounded-2xl bg-white p-6">
<h1 class="workspace-page-title">รายงานจำนวนคำร้องตามสถานะ</h1>
<table class="mt-4"><thead><tr><th scope="col">สถานะ</th><th scope="col">จำนวนคำร้อง</th></tr></thead>
<tbody><?php foreach ($rows as $row): ?><tr><td class="p-2"><?= e(\App\Modules\Booking\OfficerBookingDisplay::status($row['workflow_status'])[0]) ?></td><td><?= (int)$row['total'] ?></td></tr><?php endforeach; ?></tbody></table>
<?php if (!$rows): ?><p>ยังไม่มีคำร้อง</p><?php endif; ?>
</section>
