<?php
declare(strict_types=1);

$navigationAuthenticated = $workspaceAuthenticated ?? false;
$navigationRoles = $workspaceRoles ?? [];
$navigationPolicy = new App\Services\AuthorizationPolicy();
$navigationGroups = [
    [
        'label' => 'ข้อมูลหลัก',
        'icon' => 'grid',
        'items' => [
            ['label' => 'หน้าแรก', 'href' => '/', 'active' => 'home', 'icon' => 'home'],
            ['label' => 'คำร้องของฉัน', 'href' => '/my/booking-requests', 'active' => 'my-requests', 'icon' => 'document'],
        ],
    ],
    [
        'label' => 'การจองและปฏิบัติงาน',
        'icon' => 'calendar',
        'items' => [
            ['label' => 'ขอใช้รถตู้', 'href' => '/bookings/calendar', 'active' => 'booking-calendar', 'icon' => 'van', 'permissions' => ['calendar.view', 'booking.submit_own']],
            ['label' => 'งานขับรถ', 'href' => '/driver/dashboard', 'active' => 'driver-schedule', 'icon' => 'wheel', 'permissions' => ['driver.schedule.view']],
            ['label' => 'แผนที่และคำนวณค่าเดินทาง', 'href' => '/bookings/travel-estimate', 'active' => 'travel-estimate', 'icon' => 'pin', 'permissions' => ['travel_estimate.view']],
            ['label' => 'คำร้องทั้งหมด', 'href' => '/officer/booking-requests', 'active' => 'booking-officer', 'icon' => 'document', 'permissions' => ['booking.officer_queue.view']],
        ],
    ],
    [
        'label' => 'การจัดการระบบ',
        'icon' => 'settings',
        'items' => [
            ['label' => 'จัดการบัญชีผู้ใช้', 'href' => '/admin/users', 'active' => 'admin-users', 'icon' => 'users', 'permissions' => ['users.manage']],
            ['label' => 'จัดการรถตู้', 'href' => '/admin/vehicles', 'active' => 'admin-vehicles', 'icon' => 'van', 'permissions' => ['vehicles.admin']],
            ['label' => 'System Log', 'href' => '/admin/system-logs', 'active' => 'system-logs', 'icon' => 'activity', 'permissions' => ['logs.view']],
        ],
    ],
];

foreach ($navigationGroups as &$navigationGroup) {
    $navigationGroup['items'] = array_values(array_filter(
        $navigationGroup['items'],
        static function (array $item) use ($navigationAuthenticated, $navigationPolicy, $navigationRoles): bool {
            if (!$navigationAuthenticated) {
                return false;
            }
            foreach ($item['permissions'] ?? [] as $permission) {
                if (!$navigationPolicy->allows($navigationRoles, $permission)) {
                    return false;
                }
            }
            return true;
        }
    ));
}
unset($navigationGroup);

$renderNavigationIcon = static function (string $icon, string $size = 'size-4'): string {
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        'chart' => '<path d="M4 19V9m5 10V5m5 14v-7m5 7V3"/><path d="M2 21h20"/>',
        'document' => '<path d="M7 3h8l4 4v14H5V3z"/><path d="M14 3v5h5M8 12h8M8 16h8"/>',
        'van' => '<path d="M3 7h11v10H3zM14 10h4l3 4v3h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
        'wheel' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2"/><path d="m12 10 2-6M10 12l-6 2m10-2 5 3"/>',
        'pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'settings' => '<path d="M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.8 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.8-1l-1.7.6-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.8-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.8 1l1.7-.6 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M9.5 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
        'activity' => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'logout' => '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>',
    ];
    $path = $paths[$icon] ?? $paths['document'];
    return '<svg class="' . $size . ' shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
};
?>
<header class="up-navigation border-b border-slate-200 bg-white">
    <div class="mx-auto flex w-full max-w-full flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 lg:px-8">
        <a href="/" class="flex min-h-12 items-center gap-3" aria-label="UP Van Booking หน้าแรก">
            <span class="grid size-11 place-items-center rounded-xl bg-up text-lg font-black text-white">UP</span>
            <span><strong class="block text-base text-up">UP Van Booking</strong><span class="text-sm text-slate-600">มหาวิทยาลัยพะเยา</span></span>
        </a>

        <details class="relative ml-auto xl:hidden" aria-label="เมนูหลัก">
            <summary class="inline-flex min-h-11 cursor-pointer list-none items-center rounded-lg px-3 text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-up focus:ring-offset-2" role="button">
                <span class="sr-only">เมนูหลัก</span>
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </summary>
            <div id="primary-mobile-menu" class="absolute right-0 top-full z-50 mt-2 max-h-[calc(100dvh-6rem)] w-64 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white p-3 shadow-lg">
                <?php if ($navigationAuthenticated): ?>
                    <?php foreach ($navigationGroups as $navigationGroup): ?>
                        <?php if ($navigationGroup['items'] !== []): ?>
                            <section class="up-nav-mobile-group py-2">
                                <h2 class="flex items-center gap-2 px-3 text-xs font-bold text-slate-500">
                                    <?= $renderNavigationIcon($navigationGroup['icon'], 'size-5') ?>
                                    <span><?= e($navigationGroup['label']) ?></span>
                                </h2>
                                <div class="mt-1 space-y-1">
                                    <?php foreach ($navigationGroup['items'] as $item): $isCurrent = ($activeNav ?? '') === $item['active']; ?>
                                        <a <?= $isCurrent ? 'aria-current="page"' : '' ?> href="<?= e($item['href']) ?>" class="flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold <?= $isCurrent ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-up' ?>">
                                            <?= $renderNavigationIcon($item['icon']) ?><span><?= e($item['label']) ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <form action="/logout" method="post" class="up-nav-mobile-logout mt-2 pt-3">
                        <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                        <button type="submit" class="flex min-h-10 w-full items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            <?= $renderNavigationIcon('logout') ?><span>ออกจากระบบ</span>
                        </button>
                    </form>
                <?php else: ?>
                    <div class="flex justify-end">
                        <a href="/login" class="flex min-h-10 items-center gap-2 rounded-lg bg-up px-3 py-2 text-sm font-bold text-white hover:bg-up-900">
                            <?= $renderNavigationIcon('users') ?><span>เข้าสู่ระบบ</span>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </details>

        <nav class="up-nav-desktop hidden w-full items-start justify-between gap-3 border-t border-slate-100 pt-3 xl:flex" aria-label="เมนูหลัก">
            <?php if ($navigationAuthenticated): ?>
                <?php foreach ($navigationGroups as $navigationGroup): ?>
                    <?php if ($navigationGroup['items'] !== []): ?>
                        <section class="up-nav-group flex flex-col gap-1">
                            <h2 class="flex items-center gap-1 px-1 text-xs font-bold text-slate-500">
                                <?= $renderNavigationIcon($navigationGroup['icon'], 'size-5') ?>
                                <span><?= e($navigationGroup['label']) ?></span>
                            </h2>
                            <div class="up-nav-items flex items-center gap-1">
                                <?php
                                $desktopItems = $navigationGroup['items'];
                                $desktopExtraItems = [];
                                if ($navigationGroup['label'] === 'การจัดการระบบ' && count($desktopItems) > 2) {
                                    $desktopExtraItems = array_slice($desktopItems, 2);
                                    $desktopItems = array_slice($desktopItems, 0, 2);
                                }
                                ?>
                                <?php foreach ($desktopItems as $item): $isCurrent = ($activeNav ?? '') === $item['active']; ?>
                                    <a <?= $isCurrent ? 'aria-current="page"' : '' ?> href="<?= e($item['href']) ?>" class="inline-flex min-h-10 items-center gap-1 whitespace-nowrap rounded-lg px-1 text-xs font-semibold <?= $isCurrent ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-up' ?>">
                                        <?= $renderNavigationIcon($item['icon']) ?><span><?= e($item['label']) ?></span>
                                    </a>
                                <?php endforeach; ?>
                                <?php if ($desktopExtraItems !== []): ?>
                                    <details class="up-nav-more">
                                        <summary class="inline-flex min-h-10 cursor-pointer list-none items-center gap-1 whitespace-nowrap rounded-lg px-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 hover:text-up">
                                            <?= $renderNavigationIcon('grid') ?><span>เพิ่มเติม</span>
                                        </summary>
                                        <div class="up-nav-more-panel w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                                            <?php foreach ($desktopExtraItems as $item): $isCurrent = ($activeNav ?? '') === $item['active']; ?>
                                <a <?= $isCurrent ? 'aria-current="page"' : '' ?> href="<?= e($item['href']) ?>" class="flex min-h-10 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold <?= $isCurrent ? 'bg-up text-white' : 'text-slate-700 hover:bg-slate-100 hover:text-up' ?>">
                                                    <?= $renderNavigationIcon($item['icon']) ?><span><?= e($item['label']) ?></span>
                                                </a>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php endforeach; ?>
                <form action="/logout" method="post" class="up-nav-logout ml-auto">
                    <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                    <button type="submit" class="inline-flex min-h-10 items-center gap-1 whitespace-nowrap rounded-lg border border-slate-300 px-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        <?= $renderNavigationIcon('logout') ?><span>ออกจากระบบ</span>
                    </button>
                </form>
            <?php else: ?>
                <a href="/login" class="ml-auto inline-flex min-h-10 items-center gap-2 rounded-lg bg-up px-4 text-sm font-bold text-white hover:bg-up-900">
                    <?= $renderNavigationIcon('users') ?><span>เข้าสู่ระบบ</span>
                </a>
            <?php endif; ?>
        </nav>
    </div>
</header>
