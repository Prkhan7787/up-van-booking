<?php
declare(strict_types=1);
$navigationAuthenticated = $workspaceAuthenticated ?? false;
$navigationRoles = $workspaceRoles ?? [];
$navigationPolicy = new App\Services\AuthorizationPolicy();
?>
<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6 lg:px-8">
        <a href="/" class="flex min-h-12 items-center gap-3" aria-label="UP Van Booking หน้าแรก">
            <span class="grid size-11 place-items-center rounded-xl bg-up text-lg font-black text-white">UP</span>
            <span><strong class="block text-base text-up">UP Van Booking</strong><span class="text-sm text-slate-600">มหาวิทยาลัยพะเยา</span></span>
        </a>
        <div class="flex min-w-0 flex-1 items-center justify-end gap-2">
            <!-- เมนูมือถือแบบย่อ: ใช้ <details> ไม่ต้องอาศัย JavaScript เข้ากับ CSP script-src 'self' -->
            <details class="relative group xl:hidden" aria-label="เมนูหลัก">
                <summary class="min-h-11 inline-flex items-center rounded-lg px-3 text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-up focus:ring-offset-2 list-none" role="button">
                    <span class="sr-only">เมนูหลัก</span>
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
                </summary>
                <div id="primary-mobile-menu" class="absolute right-0 top-full z-50 mt-2 max-h-[calc(100dvh-6rem)] w-64 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg">
                    <div class="px-3 py-2 space-y-1">
                        <?php if ($navigationAuthenticated): ?>
                            <a <?= ($activeNav ?? '') === 'home' ? 'aria-current="page"' : '' ?> href="/" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'home' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">หน้าแรก</a>
                            <a <?= ($activeNav ?? '') === 'dashboard' ? 'aria-current="page"' : '' ?> href="/dashboard" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'dashboard' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">ภาพรวม</a>
                            <a <?= ($activeNav ?? '') === 'my-requests' ? 'aria-current="page"' : '' ?> href="/my/booking-requests" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'my-requests' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">คำร้องของฉัน</a>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'calendar.view') && $navigationPolicy->allows($navigationRoles, 'booking.submit_own')): ?>
                                <a <?= ($activeNav ?? '') === 'booking-calendar' ? 'aria-current="page"' : '' ?> href="/bookings/calendar" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'booking-calendar' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">ขอใช้รถตู้</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'travel_estimate.view')): ?>
                                <a <?= ($activeNav ?? '') === 'travel-estimate' ? 'aria-current="page"' : '' ?> href="/bookings/travel-estimate" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'travel-estimate' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">แผนที่และคำนวณค่าเดินทาง</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'booking.officer_queue.view')): ?>
                                <a <?= ($activeNav ?? '') === 'booking-officer' ? 'aria-current="page"' : '' ?> href="/officer/booking-requests" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'booking-officer' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">คำร้องทั้งหมด</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'users.manage')): ?>
                                <a <?= ($activeNav ?? '') === 'admin-users' ? 'aria-current="page"' : '' ?> href="/admin/users" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'admin-users' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">จัดการบัญชีผู้ใช้</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'vehicles.admin')): ?>
                                <a <?= ($activeNav ?? '') === 'admin-vehicles' ? 'aria-current="page"' : '' ?> href="/admin/vehicles" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'admin-vehicles' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">จัดการรถตู้</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'drivers.manage')): ?>
                                <a <?= ($activeNav ?? '') === 'driver-links' ? 'aria-current="page"' : '' ?> href="/admin/driver-account-links" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'driver-links' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">ผูกบัญชีคนขับ</a>
                            <?php endif; ?>
                            <?php if ($navigationPolicy->allows($navigationRoles, 'logs.view')): ?>
                                <a <?= ($activeNav ?? '') === 'system-logs' ? 'aria-current="page"' : '' ?> href="/admin/system-logs" class="block min-h-11 px-3 py-2.5 rounded-lg text-sm font-semibold <?= ($activeNav ?? '') === 'system-logs' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>">System Log</a>
                            <?php endif; ?>
                            <form action="/logout" method="post" class="border-t border-slate-100 pt-3 mt-3">
                                <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                                <button type="submit" class="block w-full min-h-11 px-3 py-2.5 rounded-lg border border-slate-300 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">ออกจากระบบ</button>
                            </form>
                        <?php else: ?>
                            <a href="/login" class="block min-h-11 px-3 py-2.5 rounded-lg bg-up text-sm font-bold text-white hover:bg-up-900">เข้าสู่ระบบ</a>
                        <?php endif; ?>
                    </div>
                </div>
            </details>

            <!-- เมนูเดสก์ท็อป: แสดงแนวนอน รักษาเส้นทางและเงื่อนไขสิทธิ์เดิมทุกประการ -->
            <nav class="hidden min-w-0 max-w-full flex-wrap items-center justify-end gap-2 xl:flex" aria-label="เมนูหลัก">
                <?php if ($navigationAuthenticated): ?>
                    <a <?= ($activeNav ?? '') === 'home' ? 'aria-current="page"' : '' ?> class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'home' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/">หน้าแรก</a>
                    <a <?= ($activeNav ?? '') === 'dashboard' ? 'aria-current="page"' : '' ?> class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'dashboard' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/dashboard">ภาพรวม</a>
                    <a <?= ($activeNav ?? '') === 'my-requests' ? 'aria-current="page"' : '' ?> class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'my-requests' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/my/booking-requests">คำร้องของฉัน</a>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'calendar.view') && $navigationPolicy->allows($navigationRoles, 'booking.submit_own')): ?>
                        <a <?= ($activeNav ?? '') === 'booking-calendar' ? 'aria-current="page"' : '' ?> class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'booking-calendar' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/bookings/calendar">ขอใช้รถตู้</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'travel_estimate.view')): ?>
                        <a <?= ($activeNav ?? '') === 'travel-estimate' ? 'aria-current="page"' : '' ?> class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'travel-estimate' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/bookings/travel-estimate">แผนที่และคำนวณค่าเดินทาง</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'booking.officer_queue.view')): ?>
                        <a class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'booking-officer' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/officer/booking-requests">คำร้องทั้งหมด</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'users.manage')): ?>
                        <a class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'admin-users' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/admin/users">จัดการบัญชีผู้ใช้</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'vehicles.admin')): ?>
                        <a class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'admin-vehicles' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/admin/vehicles">จัดการรถตู้</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'drivers.manage')): ?>
                        <a class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'driver-links' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/admin/driver-account-links">ผูกบัญชีคนขับ</a>
                    <?php endif; ?>
                    <?php if ($navigationPolicy->allows($navigationRoles, 'logs.view')): ?>
                        <a class="inline-flex min-h-11 items-center rounded-lg px-4 py-2.5 text-sm font-semibold <?= ($activeNav ?? '') === 'system-logs' ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100' ?>" href="/admin/system-logs">System Log</a>
                    <?php endif; ?>
                    <form action="/logout" method="post" class="inline-flex">
                        <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                        <button type="submit" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">ออกจากระบบ</button>
                    </form>
                <?php else: ?>
                    <a class="inline-flex min-h-11 items-center rounded-lg bg-up px-4 py-2.5 text-sm font-bold text-white hover:bg-up-900" href="/login">เข้าสู่ระบบ</a>
                <?php endif; ?>
            </nav>
        </div>
    </div>
</header>
