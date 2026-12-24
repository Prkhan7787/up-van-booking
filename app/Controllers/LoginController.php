<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\View;
use App\Core\AuthFeature;
use App\Services\AuthServiceFactory;
use App\Core\AuthRuntime;
use App\Core\ErrorReporter;

final class LoginController
{
    public function __construct(private readonly ?AuthRuntime $runtime = null) {}

    public function show(?\App\Models\AuthenticatedPrincipal $principal = null): void
    {
        if ($principal !== null) { header('Location: '.app_url('/'), true, 303); return; }
        View::render('auth/login', $this->loginViewData());
    }

    public function login(): void
    {
        if (!AuthFeature::passwordLoginEnabled()) {
            http_response_code(503);
            View::render('auth/login', $this->loginViewData(['error'=>'ขณะนี้ระบบยังไม่เปิดให้เข้าสู่ระบบด้วยบัญชีภายใน กรุณาติดต่อผู้ดูแลระบบ']));
            return;
        }
        $identifier = $_POST['identifier'] ?? null;
        $password = $_POST['password'] ?? null;
        if (!is_string($identifier) || !is_string($password)) {
            http_response_code(422);
            View::render('auth/login', $this->loginViewData(['error'=>'กรุณากรอกอีเมลหรือเบอร์โทรศัพท์ และรหัสผ่าน']));
            return;
        }
        try {
            ($this->runtime ?? AuthServiceFactory::createSessionRuntime())->auth->login($identifier, $password, $this->clientAddress());
            header('Location: '.app_url('/'), true, 303);
        } catch (\App\Core\AuthenticationException) {
            $this->retry(401, 'อีเมล เบอร์โทรศัพท์ หรือรหัสผ่านไม่ถูกต้อง');
        } catch (\RuntimeException $error) {
            header('X-Request-ID: '.ErrorReporter::report($error));
            $this->retry(503, 'ขณะนี้ระบบเข้าสู่ระบบไม่พร้อมใช้งาน กรุณาลองอีกครั้ง');
        }
    }

    public function retry(int $status, string $message): void
    {
        http_response_code($status);
        View::render('auth/login', $this->loginViewData(['error'=>$message]));
    }

    public function logout(): void
    {
        if (!AuthFeature::passwordLoginEnabled()) { $this->unavailable(); return; }
        ($this->runtime ?? AuthServiceFactory::createSessionRuntime())->auth->logout();
        header('Location: '.app_url('/'), true, 303);
    }

    private function clientAddress(): string
    {
        $address = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($address) ? $address : '';
    }

    private function unavailable(): void
    {
        http_response_code(503);
        View::render('auth/unavailable', [
            'pageTitle'=>'ยังไม่เปิดใช้การเข้าสู่ระบบ',
            'message'=>'การยืนยันตัวตนบนฐานทดสอบยังปิดอยู่ จึงไม่มีการเชื่อมต่อหรือบันทึกข้อมูลบัญชี',
        ]);
    }

    private function loginViewData(array $extra=[]): array
    {
        $passwordEnabled=AuthFeature::passwordLoginEnabled();
        return $extra + [
            'testAuthEnabled'=>$passwordEnabled,
            'microsoftLoginEnabled'=>AuthFeature::testExecutionEnabled() && \App\Services\MicrosoftOidcConfiguration::fromRuntimeEnvironment()!==null,
        ];
    }
}
