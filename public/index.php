<?php
declare(strict_types=1);
$requestStage = 'bootstrap';
try {
    require dirname(__DIR__) . '/bootstrap/app.php';
    $requestStage = 'routing';
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    $requestPath=app_strip_base(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (App\Core\TravelEstimateFeature::blocksPath($requestPath)) {
        http_response_code(404);
        header('Cache-Control: no-store');
        echo 'ไม่พบหน้าที่ต้องการ';
        return;
    }
    $driverScheduleDetailPage=$requestPath==='/driver/schedule/detail';
    $mapPage=($_SERVER['REQUEST_METHOD'] ?? 'GET')==='GET' && (in_array($requestPath,['/bookings/travel-estimate','/bookings/calendar'],true) || $driverScheduleDetailPage);
    $calculationPage=$requestPath==='/bookings/travel-estimate';
    if($mapPage){
        $nonce=base64_encode(random_bytes(18));$_SERVER['TRAVEL_MAP_NONCE']=$nonce;
        header('Referrer-Policy: strict-origin-when-cross-origin');
        $mapConnectSources=$calculationPage ? "'self' https://photon.komoot.io https://router.project-osrm.org" : ($driverScheduleDetailPage ? "'self' https://router.project-osrm.org" : "'self' https://photon.komoot.io");
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}' 'strict-dynamic'; style-src 'self' 'nonce-{$nonce}' https://unpkg.com; img-src 'self' https://tile.openstreetmap.org https://unpkg.com data: blob:; connect-src {$mapConnectSources}; font-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    }else header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    header('Cache-Control: no-store');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = app_strip_base(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if ($method === 'POST' && !App\Core\BookingWriteWindow::enterWebWrite()) {
        if ($path === '/login') {
            (new App\Controllers\LoginController())->retry(503, 'ขณะนี้ระบบเข้าสู่ระบบไม่พร้อมใช้งาน กรุณาลองอีกครั้ง');
            return;
        }
        http_response_code(503);
        echo 'ระบบกำลังปิดรับการเปลี่ยนข้อมูลชั่วคราว';
        return;
    }
    if ($method === 'POST' && !App\Core\Csrf::valid($_POST['_token'] ?? null)) {
        if ($path === '/login') {
            (new App\Controllers\LoginController())->retry(419, 'แบบฟอร์มหมดอายุ กรุณากรอกข้อมูลและลองเข้าสู่ระบบอีกครั้ง');
            return;
        }
        http_response_code(419);
        echo 'คำขอหมดอายุ กรุณาโหลดหน้าใหม่';
        return;
    }
    $routes = require dirname(__DIR__) . '/routes/web.php';
    $route = $routes[$method . ' ' . $path] ?? null;
    if ($route === null) {
        http_response_code(404);
        echo 'ไม่พบหน้าที่ต้องการ';
        return;
    }
    [$controller, $action] = $route;
    $runtime = null;
    $principal = null;
    if ($method === 'GET' && in_array($path, ['/', '/login'], true) && isset($_SESSION['auth'])) {
        $sessions = new App\Core\SessionManager();
        $requestStage = 'public_session_claims';
        if (!App\Core\AuthFeature::passwordLoginEnabled()) {
            $sessions->invalidateAuthentication();
        } elseif ($sessions->claims(touch: false) !== null) {
            $requestStage = 'public_session_auth_runtime';
            $runtime = App\Services\AuthServiceFactory::createSessionRuntime();
            $requestStage = 'public_session_auth_validation';
            $principal = $runtime->authentication->principal();
        }
    }
    $required = $route[2] ?? null;
    if (is_string($required)) {
        if (!App\Core\AuthFeature::passwordLoginEnabled()) {
            http_response_code(503);
            App\Core\View::render('auth/unavailable', ['pageTitle'=>'ยังไม่เปิดใช้ Authentication', 'message'=>'Test Authentication ถูกปิดอยู่ คำขอนี้ไม่ได้เชื่อมต่อฐานข้อมูล']);
            return;
        }
        $driverRoute = in_array($controller, [App\Controllers\DriverScheduleController::class, App\Controllers\DriverAccountLinkController::class], true);
        $requestStage = 'protected_session_precheck';
        if ((new App\Core\SessionManager())->claims(touch: false) === null) {
            throw new App\Core\AuthenticationRequiredException();
        }
        $requestStage = 'protected_auth_runtime';
        $runtime = App\Services\AuthServiceFactory::createSessionRuntime(driver: $driverRoute);
        $requestStage = 'protected_auth_validation';
        $principal = $runtime->authentication->requireAuthenticated();
        if ($required !== 'authenticated') $runtime->authorization->requirePermission($principal, $required);
    }
    $requestStage = 'controller';
    if ($controller === App\Controllers\LoginController::class) $instance = new $controller($runtime);
    elseif ($controller === App\Controllers\RequesterBookingController::class) $instance = new $controller(
        null,
        true,
        null,
        null,
        $action === 'deleteOwnAllStatus' ? App\Core\BookingRuntimeFeature::allStatusDeleteService() : null,
        $action === 'travelEstimate' && App\Core\TravelEstimateFeature::enabled() ? App\Core\BookingRuntimeFeature::officerService() : null
    );
    elseif ($controller === App\Controllers\BookingSubmissionController::class) $instance = new $controller(App\Core\BookingRuntimeFeature::submissionService());
    elseif ($controller === App\Controllers\OfficerBookingController::class) $instance = new $controller(
        App\Core\BookingRuntimeFeature::officerService(),
        in_array($action,['detail','update'],true) ? App\Core\BookingRuntimeFeature::officerEditService() : null,
        in_array($action,['index','delete'],true) ? App\Core\BookingRuntimeFeature::officerDeleteService() : null,
        in_array($action,['index','delete'],true) ? App\Core\BookingRuntimeFeature::allStatusDeleteService() : null
    );
    else $instance = new $controller();
    if ($controller === App\Controllers\BookingCalendarController::class || $controller === App\Controllers\RequesterBookingController::class || $controller === App\Controllers\BookingSubmissionController::class || $controller === App\Controllers\OfficerBookingController::class || $controller === App\Controllers\BookingApprovalController::class || $controller === App\Controllers\AdminVehicleController::class || $controller === App\Controllers\SystemLogController::class || $controller === App\Controllers\FormPreviewController::class || $controller === App\Controllers\DriverScheduleController::class || $controller === App\Controllers\DriverAccountLinkController::class || $controller === App\Controllers\AdminMicrosoftIdentityController::class || $action === 'dashboard' || $controller === App\Controllers\HomeController::class || ($controller === App\Controllers\LoginController::class && $action === 'show') || ($controller === App\Controllers\AdminUserManagementController::class && in_array($action,['index','submit'],true))) $instance->$action($principal);
    else $instance->$action();
} catch (App\Core\AuthenticationRequiredException) {
    header('Location: ' . (function_exists('app_url') ? app_url('/login') : '/login'), true, 303);
} catch (App\Core\AuthorizationException) {
    http_response_code(403);
    echo 'ไม่อนุญาตให้เข้าถึงรายการนี้';
} catch (Throwable $error) {
    $correlationId = App\Core\ErrorReporter::report($error, stage: $requestStage);
    if (!headers_sent()) {
        header('X-Request-ID: ' . $correlationId);
        http_response_code(500);
    }
    echo 'ระบบไม่พร้อมใช้งานชั่วคราว กรุณาติดต่อผู้ดูแล โดยแจ้งรหัสอ้างอิง ' . e($correlationId);
}
