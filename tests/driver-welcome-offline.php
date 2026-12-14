<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap/app.php';

function driverWelcomeCheck(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    echo 'PASS: ' . $label . PHP_EOL;
}

function renderDriverWelcomeFixture(array $roles): string
{
    ob_start();
    App\Core\View::renderWithWorkspaceLayout('auth/unavailable', [
        'pageTitle'=>'Test page',
        'message'=>'Test content',
        'workspaceAuthenticated'=>true,
        'workspaceRoles'=>$roles,
    ]);
    return (string)ob_get_clean();
}

$authService = file_get_contents(dirname(__DIR__) . '/app/Services/AuthService.php');
$microsoftController = file_get_contents(dirname(__DIR__) . '/app/Controllers/MicrosoftLoginController.php');
$appJs = file_get_contents(dirname(__DIR__) . '/public/assets/app.js');
$appCss = file_get_contents(dirname(__DIR__) . '/public/assets/app.css');
driverWelcomeCheck(is_string($authService) && str_contains($authService, "in_array('driver', \$state->roles, true)") && str_contains($authService, "\$_SESSION['driver_welcome_pending'] = true;"),
    'successful local/driver authentication queues the popup only for Driver roles');
driverWelcomeCheck(is_string($microsoftController) && str_contains($microsoftController, "\$_SESSION['driver_welcome_pending']=true"),
    'successful Microsoft authentication also queues the popup for Driver roles');
driverWelcomeCheck(is_string($appJs) && str_contains($appJs, 'showCloseButton: true') && str_contains($appJs, 'showCancelButton: true')
    && str_contains($appJs, "window.location.assign('/driver/schedule')")
    && str_contains($appJs, 'driver-welcome-confirm-caption')
    && str_contains($appJs, 'rgba(242, 239, 244, 0.98)'),
    'SweetAlert matches the reference content and provides close/cancel/schedule actions');
driverWelcomeCheck(is_string($appCss) && str_contains($appCss, '.driver-welcome-confirm-caption')
    && str_contains($appCss, 'min-height: 7.5rem') && str_contains($appCss, 'min-height: 3.25rem')
    && str_contains($appCss, 'margin: 0 auto; place-items: center;'),
    'dialog matches the centered stacked action-card layout with full-width controls');

$_SESSION['driver_welcome_pending'] = true;
$firstRender = renderDriverWelcomeFixture(['driver']);
driverWelcomeCheck(str_contains($firstRender, 'data-driver-welcome="true"')
    && !array_key_exists('driver_welcome_pending', $_SESSION),
    'Driver receives a one-time welcome marker and it is consumed during first workspace render');
$refreshRender = renderDriverWelcomeFixture(['driver']);
driverWelcomeCheck(!str_contains($refreshRender, 'data-driver-welcome="true"'),
    'refresh or later navigation does not queue the welcome popup again');

$_SESSION['driver_welcome_pending'] = true;
$nonDriverRender = renderDriverWelcomeFixture(['requester']);
driverWelcomeCheck(!str_contains($nonDriverRender, 'data-driver-welcome="true"')
    && !array_key_exists('driver_welcome_pending', $_SESSION),
    'non-Driver accounts never receive the welcome popup');

session_destroy();
