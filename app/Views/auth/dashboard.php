<section class="mx-auto max-w-5xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
    <p class="text-sm font-bold text-up">UP VAN BOOKING</p>
    <h1 class="mt-2 text-2xl font-black text-slate-900">ยินดีต้อนรับ</h1>
    <p class="mt-2 leading-7 text-slate-600">การเข้าสู่ระบบสำเร็จ สิทธิ์ของคุณตรวจสอบจากฐานข้อมูลในทุกคำขอ</p>
    <div class="mt-6">
        <h2 class="text-sm font-bold text-slate-700">บทบาทที่ได้รับ</h2>
        <?php if ($roles === []): ?>
            <p class="mt-2 text-sm text-slate-600">บัญชีนี้ยังไม่มีบทบาท จึงไม่สามารถใช้ฟังก์ชันอื่นได้</p>
        <?php else: ?>
            <ul class="mt-2 flex flex-wrap gap-2" aria-label="บทบาทผู้ใช้">
                <?php foreach ($roles as $role): ?><li class="rounded-full border border-up-200 bg-up-50 px-3 py-1.5 text-sm font-semibold text-up"><?= e(App\Services\RoleLabels::label($role)) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php if (in_array('driver', $roles, true)): ?>
    <div class="mt-6 rounded-xl border border-up-200 bg-up-50 p-4">
        <h2 class="font-bold text-up">พื้นที่พนักงานขับรถ</h2>
        <p class="mt-1 text-sm text-slate-700">ดูเฉพาะงานที่ผูกกับบัญชีนี้</p>
        <a href="/driver/schedule" class="mt-3 inline-flex min-h-11 items-center rounded-lg bg-up px-4 py-2 font-semibold text-white">เปิดตารางงานของฉัน</a>
    </div>
    <?php endif; ?>
    <?php if ($canViewReports ?? false): ?>
    <section class="mt-6 rounded-2xl border border-up-200 bg-white p-4 sm:p-6" aria-labelledby="booking-report-title">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-up">ภาพรวมระบบ</p>
                <h2 id="booking-report-title" class="mt-1 text-lg font-bold text-slate-900">สรุปคำร้องตามสถานะ</h2>
                <p class="mt-1 text-sm leading-6 text-slate-600">จำนวนคำร้องที่บันทึกในระบบ แยกตามสถานะล่าสุด</p>
            </div>
            <?php if ($reportsAvailable ?? false): ?>
            <div class="rounded-xl bg-up-50 px-4 py-3 text-right">
                <p class="text-xs font-semibold text-slate-600">คำร้องทั้งหมด</p>
                <p class="text-2xl font-black tabular-nums text-up"><?= (int)$reportTotal ?></p>
            </div>
            <?php endif; ?>
        </div>
        <?php if (!($reportsAvailable ?? false)): ?>
            <p class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-700">ระบบรายงานยังไม่พร้อมแสดงข้อมูลในขณะนี้</p>
        <?php elseif (($reportRows ?? []) === []): ?>
            <p class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-700">ยังไม่มีคำร้องในระบบ</p>
        <?php else: ?>
            <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($reportRows as $row): ?>
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                        <dt class="text-sm font-semibold text-slate-700"><?= e($row['status_label']) ?></dt>
                        <dd class="text-xl font-black tabular-nums text-up"><?= (int)$row['total'] ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</section>
