<?php declare(strict_types=1); ?>
<section class="booking-report-page rounded-2xl bg-white p-5 sm:p-6" aria-labelledby="booking-report-title">
    <header class="booking-report-heading">
        <h1 id="booking-report-title" class="workspace-page-title">รายงานจำนวนคำร้องตามสถานะ</h1>
        <p class="booking-report-description">ดูสรุปจำนวนคำร้องจากข้อมูลจริงในระบบ</p>
    </header>
    <div class="booking-report-table-card">
        <div class="booking-report-table-heading">
            <h2>จำนวนคำร้องจำแนกตามสถานะ</h2>
        </div>
        <div class="booking-report-table-scroll" role="region" aria-label="ตารางจำนวนคำร้องตามสถานะ" tabindex="0">
            <table>
                <caption class="sr-only">จำนวนคำร้องจริงในแต่ละสถานะ</caption>
                <thead><tr><th scope="col">สถานะ</th><th scope="col" class="booking-report-count-heading">จำนวนคำร้อง</th></tr></thead>
                <tbody>
                <?php if (!empty($rows)): ?>
                    <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e(\App\Modules\Booking\OfficerBookingDisplay::status($row['workflow_status'])[0]) ?></td>
                        <td class="booking-report-count"><?= (int)$row['total'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="2" class="booking-report-empty">ยังไม่มีคำร้อง</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
