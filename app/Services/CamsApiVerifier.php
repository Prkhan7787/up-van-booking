<?php
declare(strict_types=1);
namespace App\Services;

final class CamsApiVerifier implements CamsAuthorizationVerifier
{
    /** @param null|\Closure(CamsAuthorizationConfiguration,array<string,string>):CamsHttpResponse $transport */
    public function __construct(private readonly CamsAuthorizationConfiguration $configuration,private readonly ?\Closure $transport=null) {}

    public function verify(string $verifiedMicrosoftEmail,array $localRoles): void
    {
        if ($localRoles===[]) throw new CamsAuthorizationDeniedException('permission_code_unmapped');
        $authorization=$this->authorize($verifiedMicrosoftEmail);
        if (!$this->configuration->roleMapping->permits($authorization->levelCode,$localRoles))
            throw new CamsAuthorizationDeniedException('permission_code_unmapped');
    }

    public function authorize(string $verifiedMicrosoftEmail): CamsAuthorization
    {
        $email=trim($verifiedMicrosoftEmail);
        if (strlen($email)>254||filter_var($email,FILTER_VALIDATE_EMAIL)===false||preg_match('/[\r\n\x00]/',$email))
            throw new CamsAuthorizationDeniedException('permission_response_invalid');
        $payload=['email'=>$email,'program_code'=>CamsAuthorizationConfiguration::PROGRAM_CODE];
        try { $response=$this->transport!==null?($this->transport)($this->configuration,$payload):$this->send($payload); }
        catch (CamsAuthorizationException $error) { throw $error; }
        catch (\Throwable) { throw new CamsAuthorizationUnavailableException('transport_unavailable'); }
        if (!$response instanceof CamsHttpResponse) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        if ($response->status!==200) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        try { $body=json_decode($response->body,true,16,JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw new CamsAuthorizationDeniedException('permission_response_invalid'); }
        if (!is_array($body)||($body['success']??null)!==true||($body['authorized']??null)!==true)
            throw new CamsAuthorizationDeniedException('cams_not_authorized');
        $permission=$body['permission']??null;
        $code=is_array($permission)?$permission['level_code']??null:null;
        $value=is_array($permission)?$permission['level_value']??null:null;
        if ((!is_string($code)&&!is_int($code))||trim((string)$code)===''||strlen((string)$code)>64
            ||(!is_int($value)&&!(is_string($value)&&ctype_digit($value)))||(int)$value<1)
            throw new CamsAuthorizationDeniedException('permission_response_invalid');
        $roles=$this->configuration->roleMapping->rolesFor((string)$code);
        if ($roles===null) throw new CamsAuthorizationDeniedException('permission_code_unmapped');
        $user=$body['user']??null;
        $name=is_array($user)&&is_string($user['display_name']??null)?trim($user['display_name']):'';
        $name=($name===''||mb_strlen($name)>150||preg_match('/[\x00-\x1F\x7F]/u',$name)!==0)?null:$name;
        return new CamsAuthorization((string)$code,$roles,$name);
    }

    /** @param array<string,string> $payload */
    private function send(array $payload): CamsHttpResponse
    {
        if (!function_exists('curl_init')) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        $request=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        $body='';
        $ch=curl_init($this->configuration->verifyUrl);
        if ($ch===false) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        curl_setopt_array($ch,[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$request,CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>$this->configuration->connectTimeoutSeconds,CURLOPT_TIMEOUT=>$this->configuration->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$this->configuration->apiKey],
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body):int{
                if (strlen($body)+strlen($chunk)>65536) return 0;
                $body.=$chunk;return strlen($chunk);
            },
        ]);
        $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if ($ok===false) throw new CamsAuthorizationUnavailableException('transport_unavailable');
        return new CamsHttpResponse($status,$body);
    }
}
