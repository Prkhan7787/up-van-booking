<?php
declare(strict_types=1);
namespace App\Services;

final class AuthenticationAuditFallback
{
    private const EVENTS=['login.microsoft.success','login.microsoft.failure','cams.authorization.denied','cams.authorization.unavailable'];
    private const REASONS=['oidc_invalid','identity_unmapped','email_missing','cams_not_authorized','permission_response_invalid','permission_code_unmapped','transport_unavailable','authentication_failed','account_inactive'];

    public static function record(string $event,?string $reason=null,?string $path=null): void
    {
        if (!in_array($event,self::EVENTS,true)||($reason!==null&&!in_array($reason,self::REASONS,true)))
            throw new \InvalidArgumentException('AUTH_AUDIT_FALLBACK_EVENT_REJECTED');
        $path??=dirname(__DIR__,2).'/storage/logs/auth-audit-fallback.log';
        $directory=dirname($path);
        if (!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory)) {
            error_log('AUTH_AUDIT_FALLBACK_WRITE_FAILED event='.$event.' reason='.($reason??'none'));
            throw new \RuntimeException('AUTH_AUDIT_FALLBACK_WRITE_FAILED');
        }
        $line=json_encode(['at_utc'=>gmdate('c'),'event'=>$event,'reason'=>$reason],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL;
        $written=@file_put_contents($path,$line,FILE_APPEND|LOCK_EX);
        if ($written!==strlen($line)) {
            error_log('AUTH_AUDIT_FALLBACK_WRITE_FAILED event='.$event.' reason='.($reason??'none'));
            throw new \RuntimeException('AUTH_AUDIT_FALLBACK_WRITE_FAILED');
        }
    }
}
