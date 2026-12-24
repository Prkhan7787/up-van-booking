<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\SessionManager;
use App\Models\AuthState;

final class CamsSessionRevalidator
{
    public function __construct(
        private readonly CamsAuthorizationVerifier $verifier,
        private readonly int $intervalSeconds=300,
        private readonly SessionManager $sessions=new SessionManager(),
        private readonly ?\Closure $audit=null,
    ) {
        if ($intervalSeconds<30||$intervalSeconds>3600) throw new \InvalidArgumentException('CAMS revalidation interval rejected.');
    }

    /** Revalidate Microsoft+CAMS sessions on expiry and before each POST operation. */
    public function revalidate(AuthState $state,bool $force=false,?int $now=null): bool
    {
        if (($_SESSION['auth_provider']??null)!=='microsoft_cams') return true;
        $email=$_SESSION['cams_email']??null;
        $checked=$_SESSION['cams_authorization_checked_at']??null;
        $now??=time();
        if (!$force&&is_int($checked)&&$checked<=$now&&($now-$checked)<$this->intervalSeconds) return true;
        if (!is_string($email)||$email===''||strlen($email)>254||filter_var($email,FILTER_VALIDATE_EMAIL)===false) {
            return $this->deny($state->userId,'cams.authorization.denied','permission_response_invalid');
        }
        try {
            $this->verifier->verify($email,$state->roles);
            $_SESSION['cams_authorization_checked_at']=$now;
            return true;
        } catch (CamsAuthorizationDeniedException $error) {
            return $this->deny($state->userId,'cams.authorization.denied',$error->reasonCode);
        } catch (CamsAuthorizationUnavailableException $error) {
            return $this->deny($state->userId,'cams.authorization.unavailable',$error->reasonCode);
        } catch (\Throwable) {
            return $this->deny($state->userId,'cams.authorization.unavailable','transport_unavailable');
        }
    }

    private function deny(int $userId,string $event,string $reason): bool
    {
        try {
            if ($this->audit!==null) ($this->audit)($event,$userId,$reason);
            else MicrosoftIdentityMappingFactory::recordAuthenticationEvent($event,$userId,$reason);
        } catch (\Throwable) {
            try { AuthenticationAuditFallback::record($event,$reason); } catch (\Throwable) { /* Still invalidate the session. */ }
        }
        $this->sessions->invalidateAuthentication();
        return false;
    }
}
