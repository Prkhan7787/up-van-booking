<!doctype html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="app-base" content="<?= e(app_base()) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เข้าสู่ระบบ | UP Car Booking</title>
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/app.css?v=login-v2-20261215-3">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/sweetalert2.min.css">
    <script src="<?= e(app_base()) ?>/assets/sweetalert2.min.js" defer></script>
    <script src="<?= e(app_base()) ?>/assets/app.js" defer></script>
    <script src="<?= e(app_base()) ?>/assets/login.js?v=van1" defer></script>
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/van-login.css?v=3">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/typography.css?v=1">
</head>
<body>
<main class="van-page">
    <section class="van-banner">
        <div class="van-brand">
            <a href="<?= e(app_base()) ?>/" aria-label="UPILI กลับหน้าแรก">UPILI</a>
            <h1>ระบบจองรถตู้</h1>
            <p>สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา</p>
        </div>
    </section>
    <section class="van-panel" aria-labelledby="login-title">
            <div class="van-content">
                <h2 id="login-title">เข้าสู่ระบบ</h2>
                <?php if (empty($testAuthEnabled) && empty($error)): ?>
                <p id="local-login-status" role="status" class="mt-4 text-sm leading-6 text-slate-600">คุณยังกรอกข้อมูลได้ แต่ขณะนี้ระบบยังไม่เปิดให้เข้าสู่ระบบด้วยบัญชีภายใน</p>
                <?php endif; ?>
                <?php if (!empty($error)): ?><div data-login-error role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-900"><?= e($error) ?></div><?php endif; ?>
                <div class="van-ms-block">
                <?php if (!empty($microsoftLoginEnabled)): ?>
                <a href="<?= e(app_base()) ?>/auth/microsoft/start" class="van-ms van-ms-primary" aria-describedby="microsoft-button-status">เข้าสู่ระบบด้วย Microsoft 365</a>
                <p id="microsoft-button-status" class="van-hint">สำหรับบุคลากร ใช้บัญชี @up.ac.th ของมหาวิทยาลัย</p>
                <?php else: ?>
                <button type="button" disabled aria-describedby="microsoft-button-status" class="van-ms">เข้าสู่ระบบด้วย Microsoft 365</button>
                <p id="microsoft-button-status" class="mt-2 text-center text-xs text-slate-500">ยังไม่เปิดใช้งาน</p>
                <?php endif; ?>
                </div>
                <div class="van-divider">หรือ สำหรับพนักงานขับรถ</div>
                <form data-login-form class="flex flex-col gap-4" action="<?= e(app_base()) ?>/login" method="post" aria-labelledby="login-title" <?= empty($testAuthEnabled) ? 'aria-describedby="local-login-status"' : '' ?>>
                    <input type="hidden" name="_token" value="<?= e(App\Core\Csrf::token()) ?>">
                    <div class="grid gap-2">
                        <label for="identifier" class="block text-sm font-semibold leading-6">เบอร์โทรศัพท์หรืออีเมล</label>
                        <div class="van-field">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2"/></svg>
                            <input id="identifier" name="identifier" type="text" inputmode="text" autocomplete="username" required maxlength="254" class="min-h-12 w-full rounded-xl border border-up-200 bg-white px-4 text-slate-700 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <label for="password" class="block text-sm font-semibold leading-6">รหัสผ่าน</label>
                        <div class="van-field">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="12" rx="2"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 5v2"/></svg>
                            <input id="password" name="password" type="password" autocomplete="current-password" required class="min-h-12 w-full rounded-xl border border-up-200 bg-white px-4 text-slate-700 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
                            <button type="button" data-show-password aria-label="แสดงรหัสผ่าน" aria-pressed="false" aria-controls="password">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/><path d="M3 3L21 21"/></svg>
                            </button>
                        </div>
                    </div>
                    <button type="submit" class="van-submit">เข้าสู่ระบบด้วยรหัสผ่าน</button>
                </form>
                <p data-login-request-status role="status" class="mt-2 text-sm text-slate-600" hidden></p>
            </div>
    </section>
</main>
</body>
</html>
