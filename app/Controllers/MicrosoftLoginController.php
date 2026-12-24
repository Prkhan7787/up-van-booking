<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\View;
use App\Services\MicrosoftOidcConfiguration;
use App\Services\MicrosoftIdTokenValidator;

final class MicrosoftLoginController
{
    /** Transport injection is for offline tests; normal web routing uses HTTPS methods below. */
    public function __construct(
        private readonly ?\Closure $tokenExchange = null,
        private readonly ?\Closure $jwksProvider = null,
        private readonly ?\App\Services\CamsAuthorizationVerifier $camsVerifier = null,
        private readonly ?\Closure $identityResolver = null,
        private readonly ?\Closure $authAudit = null
    ) {}

    public function start(): void
    {
        $config = MicrosoftOidcConfiguration::fromRuntimeEnvironment();
        if ($config === null) {
            http_response_code(503);
            View::render('auth/unavailable', [
                'pageTitle'=>'Microsoft 365 ยังไม่ได้ตั้งค่า',
                'message'=>'การเข้าสู่ระบบ Microsoft 365 ยังไม่พร้อมให้บริการ กรุณาติดต่อผู้ดูแล',
            ]);
            return;
        }
        try {
            $state = self::randomToken();
            $nonce = self::randomToken();
            $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $_SESSION['microsoft_oidc_pending'] = [
                'state'=>$state, 'nonce'=>$nonce, 'verifier'=>$verifier, 'created_at'=>time(),
            ];
            header('Cache-Control: no-store');
            header('Location: '.$config->authorizationUrl($state, $nonce, $verifier), true, 302);
        } catch (\Throwable) {
            http_response_code(503);
            View::render('auth/unavailable', [
                'pageTitle'=>'เริ่มการเข้าสู่ระบบไม่ได้',
                'message'=>'ไม่สามารถเริ่มการเข้าสู่ระบบ Microsoft 365 ได้ กรุณาลองใหม่ภายหลัง',
            ]);
        }
    }

    public function callback(): void
    {
        $pending=$_SESSION['microsoft_oidc_pending'] ?? null;
        unset($_SESSION['microsoft_oidc_pending']); // consume before any network operation; callback is single-use
        $config=MicrosoftOidcConfiguration::fromRuntimeEnvironment();
        $state=$_GET['state'] ?? null; $code=$_GET['code'] ?? null;
        if ($config===null || !is_array($pending) || !is_string($state) || !is_string($code)
            || $code==='' || strlen($code)>4096 || !is_string($pending['state']??null)
            || !is_string($pending['nonce']??null) || !is_string($pending['verifier']??null)
            || !is_int($pending['created_at']??null) || $pending['created_at']>time()
            || time()-$pending['created_at']>600 || !hash_equals($pending['state'],$state)) {
            $this->audit('login.microsoft.failure',null,'oidc_invalid');
            $this->denied(); return;
        }
        try {
            if (!class_exists(\Firebase\JWT\JWT::class) || ($this->tokenExchange===null && !function_exists('curl_init'))) { $this->denied(); return; }
            $token=$this->tokenExchange!==null ? ($this->tokenExchange)($config,$code,$pending['verifier']) : $this->postToken($config,$code,$pending['verifier']);
            $keys=$this->jwksProvider!==null ? ($this->jwksProvider)($config) : $this->fetchJwks($config);
            $claims=(new MicrosoftIdTokenValidator())->validate($token,$keys,$config,$pending['nonce']);
            // CAMS is the only authority: who may sign in and which roles they get.
            // The ID token is already signature-, tenant- and nonce-checked above.
            try { $email=\App\Services\MicrosoftVerifiedEmail::fromClaims($claims); }
            catch (\Throwable) {
                $this->audit('login.microsoft.failure',null,'email_missing');
                $this->denied(); return;
            }
            $verifier=$this->camsVerifier ?? \App\Services\CamsAuthorizationFactory::create();
            try {
                $cams=$verifier->authorize($email);
            } catch (\App\Services\CamsAuthorizationDeniedException $e) {
                $this->audit('cams.authorization.denied',null,$e->reasonCode);
                $this->denied('บัญชีนี้ยังไม่ได้รับสิทธิ์ใช้งานระบบจองรถในระบบ CAMS กรุณาติดต่อผู้ดูแล'); return;
            } catch (\App\Services\CamsAuthorizationUnavailableException $e) {
                $this->audit('cams.authorization.unavailable',null,$e->reasonCode);
                $this->denied('ไม่สามารถตรวจสอบสิทธิ์กับระบบ CAMS ได้ในขณะนี้ กรุณาลองใหม่ภายหลัง'); return;
            }
            $name=is_string($claims->name??null)?$claims->name:null;
            try {
                $state=$this->identityResolver!==null
                    ? ($this->identityResolver)($email,$name,$cams)
                    : \App\Services\CamsUserProvisioner::create()->resolve($email,$name,$cams);
            } catch (\App\Services\CamsDriverAccountException) {
                $this->audit('login.microsoft.failure',null,'account_inactive');
                $this->denied('อีเมลนี้เป็นบัญชีพนักงานขับรถ กรุณาเข้าสู่ระบบด้วยเบอร์โทรศัพท์หรืออีเมลและรหัสผ่าน'); return;
            }
            if (!$state instanceof \App\Models\AuthState) {
                $this->audit('login.microsoft.failure',null,'account_inactive');
                $this->denied('บัญชีของคุณในระบบจองรถถูกปิดใช้งาน กรุณาติดต่อผู้ดูแล'); return;
            }
            $this->audit('login.microsoft.success',$state->userId,null);
            (new \App\Core\SessionManager())->establish($state->userId,$state->authVersion);
            $_SESSION['auth_provider']='microsoft_cams';
            $_SESSION['cams_email']=$email;
            $_SESSION['cams_authorization_checked_at']=time();
            if (in_array('driver',$state->roles,true)) $_SESSION['driver_welcome_pending']=true;
            header('Location: '.$config->applicationRoot(),true,303);
        } catch (\Throwable) { $this->audit('login.microsoft.failure',null,'authentication_failed'); $this->denied(); }
    }

    private function audit(string $event,?int $userId,?string $reason,?\App\Services\MicrosoftIdentityMappingService $mapping=null): void
    {
        try {
            if ($this->authAudit!==null) { ($this->authAudit)($event,$userId,$reason); return; }
            if ($mapping!==null) { $mapping->recordAuthenticationEvent($event,$userId,$reason); return; }
            \App\Services\MicrosoftIdentityMappingFactory::recordAuthenticationEvent($event,$userId,$reason);
        } catch (\Throwable) {
            if ($event==='login.microsoft.success') throw new \RuntimeException('AUTH_AUDIT_UNAVAILABLE');
        }
    }

    private function postToken(MicrosoftOidcConfiguration $config,string $code,string $verifier): string
    {
        $ch=curl_init('https://login.microsoftonline.com/'.$config->tenantId.'/oauth2/v2.0/token');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query([
            'client_id'=>$config->clientId,'client_secret'=>$config->clientSecret,'grant_type'=>'authorization_code',
            'code'=>$code,'redirect_uri'=>$config->redirectUri,'code_verifier'=>$verifier,
        ],'','&',PHP_QUERY_RFC3986),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded']]);
        $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if (!is_string($body)||$status!==200) throw new \RuntimeException('OIDC_TOKEN_EXCHANGE_FAILED');
        $json=json_decode($body,true,16,JSON_THROW_ON_ERROR); unset($body);
        if (!is_array($json)||!is_string($json['id_token']??null)||strlen($json['id_token'])>32768) throw new \RuntimeException('OIDC_TOKEN_RESPONSE_INVALID');
        return $json['id_token'];
    }

    private function fetchJwks(MicrosoftOidcConfiguration $config): array
    {
        $ch=curl_init('https://login.microsoftonline.com/'.$config->tenantId.'/discovery/v2.0/keys');
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['Accept: application/json']]);
        $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if (!is_string($body)||$status!==200) throw new \RuntimeException('OIDC_JWKS_FETCH_FAILED');
        $json=json_decode($body,true,16,JSON_THROW_ON_ERROR); unset($body);
        if (!is_array($json)||!is_array($json['keys']??null)) throw new \RuntimeException('OIDC_JWKS_INVALID');
        return $json;
    }

    private function denied(string $message='ไม่สามารถยืนยันการเข้าสู่ระบบด้วยบัญชี Microsoft ได้ กรุณาลองใหม่อีกครั้ง'): void
    {
        http_response_code(403);
        View::render('auth/unavailable',['pageTitle'=>'ไม่สามารถเข้าสู่ระบบได้','message'=>$message]);
    }

    private static function randomToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
