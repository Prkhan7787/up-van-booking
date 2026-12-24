<?php
declare(strict_types=1);
namespace App\Services\Notifications;

final class GraphClient
{
    private static ?array $cachedToken = null;

    /** @param array<string,mixed> $payload @return array{ok:bool,retryable:bool,code:string,request_id:?string} */
    public function sendMail(array $payload): array
    {
        $mode = \App\Core\Env::get('GRAPH_MODE', 'dry_run');
        if ($mode === 'dry_run') return $this->dryRun($payload);
        if ($mode !== 'live') return ['ok'=>false,'retryable'=>false,'code'=>'MODE_INVALID','request_id'=>null];
        if (!extension_loaded('curl')) return ['ok'=>false,'retryable'=>false,'code'=>'CURL_UNAVAILABLE','request_id'=>null];
        $tenant = trim((string)\App\Core\Env::get('GRAPH_TENANT_ID', ''));
        $client = trim((string)\App\Core\Env::get('GRAPH_CLIENT_ID', ''));
        $secret = (string)\App\Core\Env::get('GRAPH_CLIENT_SECRET', '');
        $sender = trim((string)\App\Core\Env::get('GRAPH_MAIL_SENDER', ''));
        $appUrl = trim((string)\App\Core\Env::get('APP_URL', ''));
        if ($tenant === '' || $client === '' || $secret === '' || $sender === '' || $appUrl === '' || preg_match('/^https?:\/\/(localhost|127\.0\.0\.1|\[::1\])(?::|\/|$)/i', $appUrl)) {
            return ['ok'=>false,'retryable'=>false,'code'=>'NOT_CONFIGURED','request_id'=>null];
        }
        $token = $this->token($tenant, $client, $secret);
        if (!$token['ok']) return $token;
        $recipient = (string)($payload['to'] ?? '');
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) return ['ok'=>false,'retryable'=>false,'code'=>'RECIPIENT_INVALID','request_id'=>null];
        $message = ['subject'=>(string)($payload['subject'] ?? ''),'body'=>['contentType'=>'HTML','content'=>(string)($payload['body_html'] ?? '')],
            'toRecipients'=>[['emailAddress'=>['address'=>$recipient]]]];
        if (!empty($payload['attachment_path'])) {
            $path = $this->safeAttachment((string)$payload['attachment_path']);
            if ($path === null) return ['ok'=>false,'retryable'=>false,'code'=>'ATTACHMENT_UNAVAILABLE','request_id'=>null];
            $bytes = file_get_contents($path);
            if (!is_string($bytes)) return ['ok'=>false,'retryable'=>true,'code'=>'ATTACHMENT_READ_FAILED','request_id'=>null];
            $message['attachments'] = [['@odata.type'=>'#microsoft.graph.fileAttachment','name'=>'คำร้องขอใช้รถตู้.pdf','contentType'=>'application/pdf','contentBytes'=>base64_encode($bytes)]];
        }
        $json = json_encode(['message'=>$message,'saveToSentItems'=>\App\Core\Env::get('GRAPH_MAIL_SAVE_SENT','true') === 'true'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $url = 'https://graph.microsoft.com/v1.0/users/' . rawurlencode($sender) . '/sendMail';
        $reply = $this->http($url, ['Authorization: Bearer '.$token['token'],'Content-Type: application/json'], $json);
        $requestId = $reply['headers']['request-id'] ?? $reply['headers']['client-request-id'] ?? null;
        if ($reply['status'] === 202) return ['ok'=>true,'retryable'=>false,'code'=>'ACCEPTED','request_id'=>$requestId];
        $retryable = $reply['status'] === 0 || in_array($reply['status'], [408,409,429,500,502,503,504], true);
        return ['ok'=>false,'retryable'=>$retryable,'code'=>'GRAPH_HTTP_'.$reply['status'],'request_id'=>$requestId];
    }

    /** @return array{ok:bool,retryable:bool,code:string,request_id:?string,token?:string} */
    private function token(string $tenant, string $client, string $secret): array
    {
        if (self::$cachedToken !== null && self::$cachedToken['expires_at'] > time() + 60) return ['ok'=>true,'retryable'=>false,'code'=>'TOKEN_OK','request_id'=>null,'token'=>self::$cachedToken['access_token']];
        $body = http_build_query(['client_id'=>$client,'client_secret'=>$secret,'scope'=>'https://graph.microsoft.com/.default','grant_type'=>'client_credentials']);
        $reply = $this->http('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token',['Content-Type: application/x-www-form-urlencoded'],$body);
        $data = json_decode($reply['body'], true);
        if ($reply['status'] === 200 && is_array($data) && is_string($data['access_token'] ?? null)) {
            self::$cachedToken=['access_token'=>$data['access_token'],'expires_at'=>time()+max(60,(int)($data['expires_in']??3600))];
            return ['ok'=>true,'retryable'=>false,'code'=>'TOKEN_OK','request_id'=>null,'token'=>self::$cachedToken['access_token']];
        }
        $retryable = $reply['status'] === 0 || in_array($reply['status'], [408,429,500,502,503,504], true);
        return ['ok'=>false,'retryable'=>$retryable,'code'=>'TOKEN_FAILED','request_id'=>null];
    }

    /** @return array{status:int,body:string,headers:array<string,string>} */
    private function http(string $url, array $headers, string $body): array
    {
        $responseHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>max(5,min(60,(int)\App\Core\Env::get('GRAPH_TIMEOUT','20'))),CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_HEADERFUNCTION=>static function($curl,string $line)use(&$responseHeaders):int{$parts=explode(':',$line,2);if(count($parts)===2)$responseHeaders[strtolower(trim($parts[0]))]=trim($parts[1]);return strlen($line);}]);
        $out = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        return ['status'=>$status,'body'=>is_string($out)?$out:'','headers'=>$responseHeaders];
    }

    /** @param array<string,mixed> $payload @return array{ok:bool,retryable:bool,code:string,request_id:?string} */
    private function dryRun(array $payload): array
    {
        $dir = dirname(__DIR__, 3).'/storage/logs/notifications';
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) return ['ok'=>false,'retryable'=>true,'code'=>'DRY_RUN_LOG_UNAVAILABLE','request_id'=>null];
        $record = ['mode'=>'dry_run','transport'=>'Microsoft Graph (simulated; no network)','recipient'=>(string)($payload['to'] ?? ''),'subject'=>(string)($payload['subject'] ?? ''),
            'attachment_present'=>!empty($payload['attachment_path']) && $this->safeAttachment((string)$payload['attachment_path'])!==null,'at'=>gmdate('c')];
        $file = $dir.'/dry-run-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        $written = @file_put_contents($file,json_encode($record,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
        return $written===false?['ok'=>false,'retryable'=>true,'code'=>'DRY_RUN_LOG_FAILED','request_id'=>null]:['ok'=>true,'retryable'=>false,'code'=>'SIMULATED','request_id'=>null];
    }

    private function safeAttachment(string $path): ?string
    {
        $root = realpath(dirname(__DIR__,3).'/storage/notifications/attachments'); $file = realpath($path);
        if ($root===false||$file===false||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||filesize($file)>8388608) return null;
        $h = fopen($file,'rb'); $sig=$h?fread($h,5):false; if($h)fclose($h);
        return $sig==='%PDF-'?$file:null;
    }
}
