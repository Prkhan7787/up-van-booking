<?php
declare(strict_types=1);
$homeDriverWelcomePending = false;
if (session_status() === PHP_SESSION_ACTIVE && array_key_exists('driver_welcome_pending', $_SESSION)) {
    $homeDriverWelcomePending = ($workspaceAuthenticated ?? false) === true
        && is_array($workspaceRoles ?? null)
        && in_array('driver', $workspaceRoles, true)
        && $_SESSION['driver_welcome_pending'] === true;
    unset($_SESSION['driver_welcome_pending']);
}
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="app-base" content="<?= e(app_base()) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#512D6D">
    <title><?= e($appName) ?> | มหาวิทยาลัยพะเยา</title>
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/app.css?v=home-promo-20261218-footer-1">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/sweetalert2.min.css">
    <script src="<?= e(app_base()) ?>/assets/sweetalert2.min.js" defer></script>
    <script src="<?= e(app_base()) ?>/assets/app.js" defer></script>
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/typography.css?v=1">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/shell.css?v=shell-20261221-8">
    <script src="<?= e(app_base()) ?>/assets/shell.js?v=shell-20261221-8" defer></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased"<?= $homeDriverWelcomePending ? ' data-driver-welcome="true"' : '' ?>>
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3">ข้ามไปยังเนื้อหา</a>
<?php $activeNav = 'home'; $pageTitle = 'หน้าแรก'; require __DIR__ . '/partials/navigation.php'; ?>
<?php
$homePolicy = new App\Services\AuthorizationPolicy();
$homeRoles = $workspaceRoles ?? [];
$homeAuthenticated = $workspaceAuthenticated ?? false;
$renderHomeGuideArt = static function (string $art): string {
    return match ($art) {
        'calendar' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M24 122c9-20 32-25 49-14 14-26 52-25 64 3 17-8 34 2 39 11H24Z" fill="#F1E7FC"/><rect x="42" y="24" width="86" height="83" rx="13" fill="#E8D8F8"/><path d="M42 37c0-7 6-13 13-13h60c7 0 13 6 13 13v12H42V37Z" fill="#9B5DC8"/><path d="M61 17v17M109 17v17" stroke="#C99BE7" stroke-width="7" stroke-linecap="round"/><g fill="#B786DA"><rect x="55" y="59" width="12" height="12" rx="3"/><rect x="78" y="59" width="12" height="12" rx="3"/><rect x="101" y="59" width="12" height="12" rx="3"/><rect x="55" y="81" width="12" height="12" rx="3"/><rect x="78" y="81" width="12" height="12" rx="3"/></g><rect x="101" y="80" width="12" height="13" rx="3" fill="#EFC044"/><circle cx="133" cy="101" r="27" fill="#FFF" stroke="#6F3597" stroke-width="5"/><path d="M133 86v16l11 6" stroke="#9B5DC8" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><circle cx="133" cy="101" r="3" fill="#EFC044"/></svg>
SVG,
        'route' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="m25 49 39-18 40 17 47-19v78l-45 18-42-17-39 18V49Z" fill="#F2E9FC" stroke="#D6B8EF" stroke-width="4" stroke-linejoin="round"/><path d="m64 31 1 77m39-60 2 77" stroke="#D6B8EF" stroke-width="4"/><path d="M51 85c12-21 34 1 48-19 9-13 17-15 25-11" stroke="#B17BD4" stroke-width="4" stroke-linecap="round" stroke-dasharray="5 7"/><path d="M39 58c0-12 9-21 20-21s20 9 20 21c0 15-20 35-20 35S39 73 39 58Z" fill="#F2C34A"/><circle cx="59" cy="58" r="7" fill="#FFF8DE"/><path d="M104 53c0-13 10-23 22-23s22 10 22 23c0 17-22 40-22 40s-22-23-22-40Z" fill="#74339A"/><circle cx="126" cy="53" r="7" fill="#E6D4F4"/><path d="M28 119c10-11 19-13 30-9" stroke="#E8D8F8" stroke-width="9" stroke-linecap="round"/></svg>
SVG,
        'form' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M31 123c8-18 25-23 42-15 12-19 39-22 53-5 16-7 35 2 42 20H31Z" fill="#F1E7FC"/><path d="M50 20h57l24 24v72H50V20Z" fill="#FFF" stroke="#C59BE2" stroke-width="5" stroke-linejoin="round"/><path d="M106 21v25h24" fill="#EADAF8" stroke="#C59BE2" stroke-width="5" stroke-linejoin="round"/><path d="M67 60h46M67 76h46M67 92h31" stroke="#A974CF" stroke-width="6" stroke-linecap="round"/><path d="m112 99 31-31 11 11-31 31-15 5 4-16Z" fill="#7E40A6"/><path d="m139 72 7-7a7 7 0 0 1 10 10l-7 7-10-10Z" fill="#E5C4F2"/><path d="m108 115 15-5-11-11-4 16Z" fill="#EFC044"/></svg>
SVG,
        'send' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M24 105c14-18 25-20 39-12 16-25 45-29 62-8 18-12 36-2 43 16H24Z" fill="#F1E7FC"/><path d="m35 54 112-35-34 102-25-39-53-28Z" fill="#71339A"/><path d="m35 54 77 28 35-63-67 68-1 36 18-39" fill="#9C5CC8"/><path d="m35 54 77 28 35-63-67 68-1 36 18-39" stroke="#B986D8" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="139" cy="104" r="23" fill="#F0BF39"/><path d="m128 104 8 8 15-17" stroke="#FFF" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/><path d="m26 82 19 4M38 100l12-1" stroke="#D9C0EF" stroke-width="5" stroke-linecap="round"/></svg>
SVG,
        'review' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M24 123c10-18 26-22 42-13 14-22 44-24 59-5 17-10 36-2 43 18H24Z" fill="#F1E7FC"/><rect x="43" y="29" width="82" height="89" rx="10" fill="#FFF" stroke="#B986D8" stroke-width="5"/><rect x="68" y="20" width="34" height="17" rx="7" fill="#EFC044"/><path d="m57 56 6 6 12-13m-18 31 6 6 12-13m-18 31 6 6 12-13" stroke="#8D4AB5" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/><path d="M85 57h25M85 82h25M85 107h18" stroke="#D0AFE8" stroke-width="5" stroke-linecap="round"/><circle cx="126" cy="96" r="22" fill="#8E4CB4"/><circle cx="126" cy="91" r="7" fill="#EADAF8"/><path d="M112 111c3-10 9-14 14-14s11 4 14 14" fill="#EADAF8"/><path d="m140 112 15 15" stroke="#71339A" stroke-width="8" stroke-linecap="round"/></svg>
SVG,
        'van' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M20 119c10-18 26-23 42-14 16-23 45-24 60-5 18-8 34 0 42 19H20Z" fill="#F1E7FC"/><path d="M27 70c0-10 8-18 18-18h53c7 0 13 3 18 9l20 24v21H27V70Z" fill="#FFF" stroke="#8847AE" stroke-width="5" stroke-linejoin="round"/><path d="M99 57v31H37V69c0-7 5-12 12-12h50Zm8 3 20 24h-20V60Z" fill="#DCC5F0"/><path d="M42 96h87" stroke="#B687D7" stroke-width="5"/><circle cx="52" cy="105" r="13" fill="#6E3594"/><circle cx="52" cy="105" r="6" fill="#E8D8F8"/><circle cx="115" cy="105" r="13" fill="#6E3594"/><circle cx="115" cy="105" r="6" fill="#E8D8F8"/><circle cx="143" cy="103" r="23" fill="#F0BF39"/><circle cx="143" cy="95" r="7" fill="#FFF"/><path d="M131 115c2-9 6-13 12-13s10 4 12 13" fill="#FFF"/></svg>
SVG,
        'status' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M18 117c11-17 25-20 42-12 14-21 43-22 57-5 18-9 39-1 47 17H18Z" fill="#F1E7FC"/><path d="M32 28h100a8 8 0 0 1 8 8v62H24V36a8 8 0 0 1 8-8Z" fill="#71339A"/><rect x="32" y="37" width="100" height="50" rx="4" fill="#FFF"/><rect x="43" y="48" width="30" height="6" rx="3" fill="#D5B6EB"/><rect x="43" y="62" width="54" height="6" rx="3" fill="#E6D4F4"/><circle cx="109" cy="62" r="12" fill="#F0BF39"/><path d="m103 62 4 4 8-9" stroke="#FFF" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/><path d="M72 98v10m-20 7h60" stroke="#8847AE" stroke-width="6" stroke-linecap="round"/><circle cx="51" cy="77" r="5" fill="#B986D8"/></svg>
SVG,
        'travel' => <<<'SVG'
<svg viewBox="0 0 180 140" fill="none" aria-hidden="true"><path d="M17 113c14-16 31-21 50-13 18-26 48-28 63-8 18-8 33 0 39 21H17Z" fill="#F1E7FC"/><path d="M87 115c3-22 22-26 28-44 7-18-10-26-2-43 5-10 14-13 25-14" stroke="#B986D8" stroke-width="12" stroke-linecap="round"/><path d="M87 115c3-22 22-26 28-44 7-18-10-26-2-43 5-10 14-13 25-14" stroke="#E7D6F6" stroke-width="5" stroke-linecap="round" stroke-dasharray="2 10"/><path d="M122 24c0-12 9-21 20-21s20 9 20 21c0 15-20 35-20 35s-20-20-20-35Z" fill="#F0BF39"/><circle cx="142" cy="24" r="6" fill="#FFF8DE"/><path d="M22 90h39c8 0 13 3 17 8l10 12v10H22V90Z" fill="#7B3CA0"/><path d="M30 95h27v12H30z" fill="#E4D2F3"/><circle cx="37" cy="121" r="8" fill="#54267B"/><circle cx="72" cy="121" r="8" fill="#54267B"/><circle cx="37" cy="121" r="3" fill="#E8D8F8"/><circle cx="72" cy="121" r="3" fill="#E8D8F8"/></svg>
SVG,
        default => '',
    };
};
$homeGuideSteps = [
    ['title'=>'เลือกวันและเวลาเดินทาง','description'=>'เลือกรถและผู้ขับ พร้อมกำหนดวันและเวลาที่ต้องการเดินทาง','details'=>'ที่หน้า “ขอใช้รถตู้” เลือกรถตามหมายเลขทะเบียนและพนักงานขับรถจากรายการที่ระบบเปิดให้เลือก แล้วกำหนดวันเริ่ม วันสิ้นสุด เวลาเริ่ม และเวลาสิ้นสุดในปฏิทิน ระบบใช้ช่วงเวลานี้ตรวจข้อมูลการใช้รถและคนขับ การเลือกนี้ยังไม่ถือเป็นการจองหรืออนุมัติ','art'=>'calendar'],
    ['title'=>'เลือกเส้นทางและจุดหมาย','description'=>'ระบุต้นทาง ปลายทาง และปักหมุดบนแผนที่','details'=>'ค้นหาสถานที่หรือเลือกจุดบนแผนที่เพื่อกำหนดจุดรับและจุดส่ง ตรวจหมุดต้นทาง–ปลายทางให้ถูกต้อง แล้วดำเนินการต่อไปยังแบบฟอร์มคำร้อง','art'=>'route'],
    ['title'=>'กรอกแบบฟอร์มคำร้อง','description'=>'ระบุวัตถุประสงค์ จำนวนผู้เดินทาง และรายละเอียด','details'=>'กรอกข้อมูลการเดินทางและรายละเอียดตามช่องในแบบฟอร์มคำร้อง ตรวจทานให้ครบ และแนบเอกสารประกอบที่เกี่ยวข้องตามที่ระบบกำหนด แบบฟอร์มเดิมยังเป็นเอกสารคำร้อง A4','art'=>'form'],
    ['title'=>'ส่งคำร้อง','description'=>'ตรวจสอบข้อมูลให้ครบ แล้วส่งคำร้องให้เจ้าหน้าที่','details'=>'เมื่อข้อมูลครบ ให้กด “ส่งคำร้องให้เจ้าหน้าที่ตรวจ” ระบบจะบันทึกคำร้องเข้าสู่ขั้นตอนตรวจสอบ การส่งคำร้องยังไม่ยืนยันว่าได้รับอนุมัติ','art'=>'send'],
    ['title'=>'รอการพิจารณาอนุมัติ','description'=>'เจ้าหน้าที่ตรวจสอบรายละเอียดและส่งต่อผู้มีอำนาจพิจารณา','details'=>'ติดตามการตรวจและผลพิจารณาตามขั้นตอนของระบบ สถานะที่แสดงขึ้นอยู่กับผลจริงของคำร้อง หากไม่อนุมัติจะแสดงผลดังกล่าว การตรวจสอบยังไม่ใช่การจัดรถ','art'=>'review'],
    ['title'=>'จัดรถตู้และมอบหมายผู้ขับ','description'=>'เมื่ออนุมัติแล้ว เจ้าหน้าที่จัดรถและมอบหมายพนักงานขับรถ','details'=>'เมื่อคำร้องได้รับอนุมัติ เจ้าหน้าที่จึงดำเนินการจัดรถตู้และมอบหมายผู้ขับแยกต่างหาก การอนุมัติไม่ได้หมายความว่าจัดรถแล้ว','art'=>'van'],
    ['title'=>'ตรวจสอบผลคำร้อง','description'=>'ติดตามสถานะและผลพิจารณาได้ที่เมนู “คำร้องของฉัน”','details'=>'เปิดเมนู “คำร้องของฉัน” แล้วดูรายละเอียดคำร้อง ระบบแสดงสถานะจริง เช่น “รอตรวจสอบ”, “อนุมัติแล้ว” หรือ “ไม่อนุมัติ” ข้อมูลการจัดรถและผู้ขับแสดงแยกจากผลพิจารณา','art'=>'status'],
    ['title'=>'เดินทางตามกำหนด','description'=>'ตรวจข้อมูลรถ ผู้ขับ วันเวลา และเส้นทางก่อนออกเดินทาง','details'=>'เมื่อมีข้อมูลการจัดรถแล้ว ให้ตรวจทะเบียนรถ ผู้ขับ วันเวลา และเส้นทางจากรายละเอียดคำร้องหรือตารางงาน แล้วเดินทางตามกำหนดที่ได้รับอนุมัติและจัดรถไว้','art'=>'travel'],
];
$homeCanRequest = $homeAuthenticated
    && $homePolicy->allows($homeRoles, 'calendar.view')
    && $homePolicy->allows($homeRoles, 'booking.submit_own');
$homeRequestHref = !$homeAuthenticated ? app_url('/login') : ($homeCanRequest ? app_url('/bookings/calendar') : '#home-services-title');
$homeRequestLabel = !$homeAuthenticated ? 'เข้าสู่ระบบเพื่อขอใช้รถตู้' : ($homeCanRequest ? 'ขอใช้รถตู้' : 'ดูบริการของฉัน');
?>
<main id="main" class="home-page mx-auto w-full px-4 pt-5 sm:px-6 lg:px-8">
    <section class="home-hero" aria-labelledby="home-title">
        <img class="home-hero-campus" src="<?= e(app_base()) ?>/assets/images/homepage-background-v2.jpg" width="420" height="240" alt="" fetchpriority="high" decoding="async">
        <div class="home-hero-photo-shade" aria-hidden="true"></div>
        <svg class="home-hero-wave" viewBox="0 0 1000 400" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="home-hero-purple" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stop-color="#4b1d70"/>
                    <stop offset="0.58" stop-color="#62308a"/>
                    <stop offset="1" stop-color="#7e4aa2"/>
                </linearGradient>
            </defs>
            <path d="M0 0H520C497 43 474 76 439 108C388 155 380 207 411 251C442 294 395 337 335 365C304 379 278 391 252 400H0Z" fill="url(#home-hero-purple)"/>
            <path d="M520 0C497 43 474 76 439 108C388 155 380 207 411 251C442 294 395 337 335 365C304 379 278 391 252 400" fill="none" stroke="#e9bc27" stroke-width="8" vector-effect="non-scaling-stroke"/>
        </svg>
        <div class="home-hero-copy">
            <div class="home-brand-lockup">
                <img src="<?= e(app_base()) ?>/assets/images/home-brand-logo.png" width="1002" height="413" alt="โลโก้สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา" decoding="async" class="home-brand-logo">
            </div>
            <h1 id="home-title">ระบบจองรถตู้</h1>
            <p class="home-hero-description">บริการจองรถตู้ ติดตามคำร้อง และจัดการการเดินทางภายในระบบเดียว</p>
            <a class="home-hero-button" href="<?= e($homeRequestHref) ?>">
                <?= $renderNavigationIcon($homeCanRequest ? 'calendar' : 'users', 'size-5') ?>
                <span><?= e($homeRequestLabel) ?></span>
                <span class="home-hero-button-arrow" aria-hidden="true">→</span>
            </a>
        </div>
        <section class="home-promo" aria-labelledby="home-promo-title">
            <div class="home-promo-heading">
                <p>UP CAR BOOKING</p>
                <h2 id="home-promo-title">แบบฟอร์ม <strong>จองรถตู้</strong></h2>
                <span>ส่งคำร้องและติดตามการเดินทางผ่านระบบ</span>
            </div>
            <svg class="home-promo-skyline" viewBox="0 0 640 110" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 98V71h27v-9h14v9h6v27z M56 98V46h18V31h16v15h18v52z M113 98V61h12V51h18v10h12v37z M164 98V54h15V43h23v11h15v44z M226 98V69h18V58h14v11h12v29z M279 98V39h18V19h19v20h18v59z M343 98V58h18V48h16v10h10v40z M396 98V46h15V35h20v11h13v52z M453 98V66h14V56h17v10h11v32z M504 98V50h17V40h19v10h19v48z M566 98V57h14V46h19v11h16v41z M624 98V72h16v26z M0 98h640v12H0z" fill="currentColor"/>
            </svg>
            <div class="home-promo-bottom">
                <img src="<?= e(app_base()) ?>/assets/images/university-van-illustration.webp" width="1555" height="687" alt="ภาพประกอบรถตู้" decoding="async">
                <div class="home-promo-contact">
                    <span class="home-promo-phone-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M6.62 10.79a15.05 15.05 0 0 0 6.59 6.59l2.2-2.2a1 1 0 0 1 1.01-.24c1.12.37 2.33.57 3.58.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1C10.61 21 3 13.39 3 4c0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.46.57 3.58.11.35.03.74-.25 1.02l-2.2 2.19z" fill="currentColor"/>
                            <path d="M14 4.25a5.75 5.75 0 0 1 5.75 5.75M14 1.5A8.5 8.5 0 0 1 22.5 10" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.6"/>
                        </svg>
                    </span>
                    <div>
                        <span>ติดต่อสอบถาม</span>
                        <a href="tel:+6654466705">0 5446 6705</a>
                        <small>ภายใน 3532</small>
                    </div>
                </div>
            </div>
            <span class="home-promo-orb" aria-hidden="true"></span>
        </section>
    </section>

    <section class="home-guide-section" aria-labelledby="home-services-title">
        <div class="home-section-heading">
            <div class="home-section-title-wrap">
                <span aria-hidden="true"></span>
                <div>
                    <p class="home-section-kicker">ขั้นตอนการใช้งานระบบ</p>
                    <h2 id="home-services-title">วิธีการจองรถตู้มหาวิทยาลัยพะเยา</h2>
                </div>
            </div>
            <div class="home-guide-flow" aria-label="เลือกเวลา เลือกเส้นทาง กรอกแบบฟอร์ม และส่งคำร้อง">
                <?= $renderNavigationIcon('van', 'size-6') ?>
                <span>เลือกเวลา</span><span aria-hidden="true">›</span>
                <span>เลือกเส้นทาง</span><span aria-hidden="true">›</span>
                <span>กรอกแบบฟอร์ม</span><span aria-hidden="true">›</span>
                <span>ส่งคำร้อง</span>
            </div>
        </div>
        <div id="home-guide-grid" class="home-guide-grid">
            <?php foreach ($homeGuideSteps as $index => $step): $number = $index + 1; ?>
            <article class="home-guide-card">
                <div class="home-guide-card-heading">
                    <span class="home-guide-number" aria-hidden="true"><?= e((string)$number) ?></span>
                    <h3><?= e($step['title']) ?></h3>
                </div>
                <p class="home-guide-description"><?= e($step['description']) ?></p>
                <button
                    type="button"
                    class="home-guide-action"
                    data-home-guide
                    data-guide-title="<?= e('ขั้นที่ '.$number.' · '.$step['title']) ?>"
                    data-guide-description="<?= e($step['details']) ?>"
                    aria-label="<?= e('ดูรายละเอียดขั้นที่ '.$number.' '.$step['title']) ?>"
                >ดูรายละเอียด <span aria-hidden="true">→</span></button>
                <span class="home-guide-art" aria-hidden="true"><?= $renderHomeGuideArt($step['art']) ?></span>
            </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>
<?php require __DIR__ . '/partials/site-footer.php'; ?>
</body>
</html>
