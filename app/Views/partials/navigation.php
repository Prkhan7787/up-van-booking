<?php
declare(strict_types=1);
/*
 * App shell: left sidebar (collapsible on desktop, drawer on mobile) + sticky top header.
 * Styles: public/assets/shell.css · Behaviour: public/assets/shell.js
 */
$navigationAuthenticated = $workspaceAuthenticated ?? false;
$navigationRoles = $workspaceRoles ?? [];
$navigationAccountName = trim((string)($workspaceDisplayName ?? ''));
if ($navigationAccountName === '') $navigationAccountName = 'บัญชีผู้ใช้';
$navigationRoleLabels = App\Services\RoleLabels::ALL;
$navigationPolicy = new App\Services\AuthorizationPolicy();
$navBell = $navigationAuthenticated ? App\Modules\Notification\BellCounter::forCurrentUser() : ['count' => 0, 'items' => []];
$navigationPendingCount = (int)$navBell['count'];
$navigationCollapsed = ($_COOKIE['up_sidebar'] ?? '') === 'collapsed';
$navigationActive = $activeNav ?? '';
$navigationGroups = [
    [
        'label' => 'ภาพรวม',
        'items' => [
            ['label' => 'หน้าแรก', 'href' => '/', 'active' => 'home', 'icon' => 'home'],
            ['label' => 'คำร้องของฉัน', 'href' => '/my/booking-requests', 'active' => 'my-requests', 'icon' => 'inbox'],
        ],
    ],
    [
        'label' => 'การจองและปฏิบัติงาน',
        'items' => [
            ['label' => 'ขอใช้รถตู้', 'href' => '/bookings/calendar', 'active' => 'booking-calendar', 'also' => ['booking'], 'icon' => 'calendar', 'permissions' => ['calendar.view', 'booking.submit_own']],
            ['label' => 'งานขับรถ', 'href' => '/driver/dashboard', 'active' => 'driver-schedule', 'icon' => 'wheel', 'permissions' => ['driver.schedule.view']],
            ['label' => 'แผนที่และค่าเดินทาง', 'href' => '/bookings/travel-estimate', 'active' => 'travel-estimate', 'icon' => 'map', 'permissions' => ['travel_estimate.view']],
            ['label' => 'คำร้องทั้งหมด', 'href' => '/officer/booking-requests', 'active' => 'booking-officer', 'icon' => 'clipboard', 'permissions' => ['booking.officer_queue.view']],
            ['label' => 'รายงาน', 'href' => '/reports', 'active' => 'reports', 'icon' => 'chart', 'permissions' => ['reports.view']],
        ],
    ],
    [
        'label' => 'การจัดการระบบ',
        'items' => [
            ['label' => 'บัญชีผู้ใช้', 'href' => '/admin/users', 'active' => 'admin-users', 'icon' => 'users', 'permissions' => ['users.manage']],
            ['label' => 'รถตู้', 'href' => '/admin/vehicles', 'active' => 'admin-vehicles', 'icon' => 'van', 'permissions' => ['vehicles.admin']],
            ['label' => 'System Log', 'href' => '/admin/system-logs', 'active' => 'system-logs', 'icon' => 'activity', 'permissions' => ['logs.view']],
        ],
    ],
];

$navigationCurrentLabel = null;
foreach ($navigationGroups as &$navigationGroup) {
    $navigationGroup['items'] = array_values(array_filter(
        $navigationGroup['items'],
        static function (array $item) use ($navigationAuthenticated, $navigationPolicy, $navigationRoles): bool {
            if (!$navigationAuthenticated) return false;

            foreach ($item['permissions'] ?? [] as $permission) {
                if (!$navigationPolicy->allows($navigationRoles, $permission)) return false;
            }
            return true;
        }
    ));
}
unset($navigationGroup);
// Highlight by URL first (exact path), then fall back to the page's activeNav key.
$navigationPath = function_exists('app_strip_base') ? (string)app_strip_base((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH)) : '';
$navigationMatchesPath = false;
foreach ($navigationGroups as $navigationGroup) foreach ($navigationGroup['items'] as $item) if ($item['href'] === $navigationPath) $navigationMatchesPath = true;
$navigationIsCurrent = static function (array $item) use ($navigationPath, $navigationMatchesPath, $navigationActive): bool {
    if ($navigationMatchesPath) return $item['href'] === $navigationPath;
    return $navigationActive !== '' && ($navigationActive === $item['active'] || in_array($navigationActive, $item['also'] ?? [], true));
};
foreach ($navigationGroups as $navigationGroup) foreach ($navigationGroup['items'] as $item) if ($navigationIsCurrent($item)) $navigationCurrentLabel = $navigationGroup['label'];

$navigationIcon = static function (string $icon, string $class = 'ux-icon'): string {
    $paths = [
        'home' => '<path d="m3 10.5 9-7 9 7V20a1 1 0 0 1-1 1h-5v-6.5H9V21H4a1 1 0 0 1-1-1z"/>',
        'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
        'calendar' => '<rect x="3" y="4.5" width="18" height="16.5" rx="2.5"/><path d="M16 2.5v4M8 2.5v4M3 10h18M8 14h2M14 14h2M8 17.5h2"/>',
        'wheel' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.2"/><path d="M12 14.2V21M9.9 11.3 3.4 9.6M14.1 11.3l6.5-1.7"/>',
        'map' => '<path d="m9 4-6 2.5v13.5l6-2.5 6 2.5 6-2.5V4l-6 2.5z"/><path d="M9 4v13.5M15 6.5V20"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'users' => '<path d="M16 21v-1.5a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4V21"/><circle cx="9.5" cy="7.5" r="4"/><path d="M21 21v-1.5a4 4 0 0 0-3-3.87M16 3.63a4 4 0 0 1 0 7.75"/>',
        'van' => '<path d="M2 16V8a2 2 0 0 1 2-2h11l4.5 4.5H21a1 1 0 0 1 1 1V16a1 1 0 0 1-1 1h-1.5"/><path d="M2 16a1 1 0 0 0 1 1h1.5M9.5 17h5M2 11h17.5M8 6v5M14 6v5"/><circle cx="7" cy="17.5" r="2"/><circle cx="17" cy="17.5" r="2"/>',
        'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'login' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="m10 17 5-5-5-5M15 12H3"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
        'close' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'collapse' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M9 3v18M16 10l-2 2 2 2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'chevron' => '<path d="m6 9 6 6 6-6"/>',
    ];
    return '<svg class="' . $class . '" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$icon] ?? $paths['clipboard']) . '</svg>';
};
// Kept for views that still call the old helper (home.php): icon name + Tailwind size class.
$renderNavigationIcon = static function (string $icon, string $size = 'size-4') use ($navigationIcon): string {
    return $navigationIcon($icon, $size . ' shrink-0');
};
$navigationInitials = static function (string $name): string {
    $name = preg_replace('/^(นาย|นางสาว|นาง|ดร\.|ผศ\.|รศ\.|ศ\.)\s*/u', '', trim($name)) ?? $name;
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $second = isset($parts[1]) ? mb_substr($parts[1], 0, 1) : '';
    $initials = mb_strtoupper($first . $second);
    return $initials !== '' ? $initials : 'U';
};
$navigationCanBook = $navigationAuthenticated
    && $navigationPolicy->allows($navigationRoles, 'calendar.view')
    && $navigationPolicy->allows($navigationRoles, 'booking.submit_own');
$navigationPageTitle = (string)($pageTitle ?? ($navigationActive === '' ? 'หน้าแรก' : 'UP Car Booking'));
?>
<?php if ($navigationAuthenticated): ?>
<aside id="ux-sidebar" class="ux-sidebar" data-ux-sidebar <?= $navigationCollapsed ? 'data-collapsed' : '' ?> aria-label="เมนูหลัก">
    <div class="ux-sidebar-brand">
        <a href="<?= e(app_base()) ?>/" class="ux-brand" aria-label="UP Car Booking หน้าแรก">
            <span class="ux-brand-mark" aria-hidden="true"><?= $navigationIcon('van', 'ux-icon ux-icon-lg') ?></span>
            <span class="ux-brand-text"><strong>UP Car Booking</strong><small>มหาวิทยาลัยพะเยา</small></span>
        </a>
        <button type="button" class="ux-icon-button ux-sidebar-close" data-ux-sidebar-close aria-label="ปิดเมนู"><?= $navigationIcon('close') ?></button>
    </div>

    <?php if ($navigationCanBook): ?>
    <div class="ux-sidebar-cta">
        <a href="<?= e(app_url('/bookings/calendar')) ?>" class="ux-cta" data-ux-tooltip="ขอใช้รถตู้">
            <?= $navigationIcon('plus') ?><span class="ux-label">ขอใช้รถตู้</span>
        </a>
    </div>
    <?php endif; ?>

    <nav class="ux-sidebar-nav" aria-label="เมนูหลัก">
        <?php foreach ($navigationGroups as $navigationGroup): if ($navigationGroup['items'] === []) continue; ?>
            <section class="ux-nav-group">
                <h2 class="ux-nav-heading"><span><?= e($navigationGroup['label']) ?></span></h2>
                <ul class="ux-nav-list" role="list">
                    <?php foreach ($navigationGroup['items'] as $item):
                        $isCurrent = $navigationIsCurrent($item); ?>
                        <li>
                            <a href="<?= e(app_url($item['href'])) ?>" class="ux-nav-link<?= $isCurrent ? ' is-active' : '' ?>" <?= $isCurrent ? 'aria-current="page"' : '' ?> data-ux-tooltip="<?= e($item['label']) ?>">
                                <span class="ux-nav-icon"><?= $navigationIcon($item['icon']) ?></span>
                                <span class="ux-label"><?= e($item['label']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>
    </nav>

    <div class="ux-sidebar-footer">
        <details class="ux-account">
            <summary class="ux-account-summary" data-ux-tooltip="<?= e($navigationAccountName) ?>">
                <span class="ux-avatar" aria-hidden="true"><?= e($navigationInitials($navigationAccountName)) ?></span>
                <span class="ux-account-text ux-label">
                    <strong><?= e($navigationAccountName) ?></strong>
                    <small><?= e($navigationRoles === [] ? 'ยังไม่มีบทบาท' : implode(' · ', array_map(static fn(string $r): string => $navigationRoleLabels[$r] ?? $r, $navigationRoles))) ?></small>
                </span>
                <?= $navigationIcon('chevron', 'ux-icon ux-account-chevron ux-label') ?>
            </summary>
            <div class="ux-account-panel">
                <p class="ux-account-panel-title">บทบาทที่ได้รับ</p>
                <div class="ux-role-chips">
                    <?php if ($navigationRoles === []): ?><span class="ux-role-chip">ยังไม่มีบทบาท</span><?php endif; ?>
                    <?php foreach ($navigationRoles as $role): ?><span class="ux-role-chip"><?= e($navigationRoleLabels[$role] ?? $role) ?></span><?php endforeach; ?>
                </div>
                <form action="<?= e(app_base()) ?>/logout" method="post">
                    <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                    <button type="submit" class="ux-logout"><?= $navigationIcon('logout') ?><span>ออกจากระบบ</span></button>
                </form>
            </div>
        </details>
    </div>
</aside>
<div class="ux-backdrop" data-ux-sidebar-close hidden></div>
<?php endif; ?>

<header class="ux-topbar<?= $navigationAuthenticated ? '' : ' ux-topbar-guest' ?>">
    <?php if ($navigationAuthenticated): ?>
        <button type="button" class="ux-icon-button ux-menu-button" data-ux-sidebar-toggle aria-controls="ux-sidebar" aria-expanded="<?= $navigationCollapsed ? 'false' : 'true' ?>" aria-label="เปิด/ปิดเมนู" title="ย่อ/ขยายเมนู">
            <?= $navigationIcon('menu', 'ux-icon ux-icon-mobile') ?><?= $navigationIcon('collapse', 'ux-icon ux-icon-desktop') ?>
        </button>
        <div class="ux-topbar-title">
            <?php if ($navigationCurrentLabel !== null): ?><span class="ux-crumb"><?= e($navigationCurrentLabel) ?></span><?php endif; ?>
            <strong><?= e($navigationPageTitle) ?></strong>
        </div>
        <div class="ux-topbar-actions">
            <span class="ux-today" data-ux-today aria-hidden="true"></span>
            <details class="ux-bell">
                <summary class="ux-icon-button ux-bell-button" aria-label="การแจ้งเตือนคำร้องค้าง" title="การแจ้งเตือน">
                    <svg class="ux-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    <?php if ($navigationPendingCount > 0): ?><span class="ux-bell-badge" data-ux-bell-count><?= e((string)min($navigationPendingCount, 99)) ?></span><?php endif; ?>
                </summary>
                <div class="ux-bell-panel" role="region" aria-label="คำร้องที่รอดำเนินการ">
                    <p class="ux-bell-head">คำร้องรอดำเนินการ <?= e((string)$navigationPendingCount) ?> รายการ</p>
                    <?php if ($navBell['items'] === []): ?>
                        <p class="ux-bell-empty">ไม่มีคำร้องที่รอดำเนินการ</p>
                    <?php else: ?>
                        <?php foreach ($navBell['items'] as $navItem): ?>
                            <a class="ux-bell-item" href="<?= e(app_base()) ?>/officer/booking-requests/detail?id=<?= (int)$navItem['id'] ?>">
                                <strong><?= e($navItem['request_number']) ?></strong>
                                <span><?= e((string)($navItem['requester_name'] ?? '-')) ?> · <?= e(\App\Modules\Booking\OfficerBookingDisplay::date($navItem['submitted_at'] ?? null)) ?> · <?= e(\App\Modules\Booking\OfficerBookingDisplay::status($navItem['workflow_status'])[0]) ?></span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </details>
            <span class="ux-avatar ux-avatar-sm" title="<?= e($navigationAccountName) ?>" aria-hidden="true"><?= e($navigationInitials($navigationAccountName)) ?></span>
        </div>
    <?php else: ?>
        <a href="<?= e(app_base()) ?>/" class="ux-brand ux-brand-guest" aria-label="UP Car Booking หน้าแรก">
            <span class="ux-brand-mark" aria-hidden="true"><?= $navigationIcon('van', 'ux-icon ux-icon-lg') ?></span>
            <span class="ux-brand-text"><strong>UP Car Booking</strong><small>มหาวิทยาลัยพะเยา</small></span>
        </a>
        <a href="<?= e(app_base()) ?>/login" class="ux-login-button"><?= $navigationIcon('login') ?><span>เข้าสู่ระบบ</span></a>
    <?php endif; ?>
</header>
