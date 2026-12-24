<?php
declare(strict_types=1);
namespace App\Services;

/** Maps confirmed CAMS codes only as an allow-list; it never assigns local roles. */
final class CamsRoleMapping
{
    private const LOCAL_ROLES=['requester','vehicle_officer','approver','admin','driver'];
    /** @param array<string,list<string>> $mapping */
    private function __construct(private readonly array $mapping) {}

    public static function fromJson(string $json): self
    {
        if (trim($json)==='') return new self([]);
        if (strlen($json)>8192) throw new \InvalidArgumentException('CAMS_ROLE_MAPPING_INVALID');
        $decoded=json_decode($json,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($decoded)||array_is_list($decoded)||$decoded===[]) throw new \InvalidArgumentException('CAMS_ROLE_MAPPING_INVALID');
        $mapping=[];
        foreach($decoded as $code=>$roles){
            $code=(string)$code;
            if ($code===''||strlen($code)>64||!preg_match('/\A[A-Za-z0-9_.:-]+\z/D',$code)||!is_array($roles)||!array_is_list($roles)||$roles===[])
                throw new \InvalidArgumentException('CAMS_ROLE_MAPPING_INVALID');
            $normalized=[];
            foreach($roles as $role){
                if (!is_string($role)||!in_array($role,self::LOCAL_ROLES,true)||in_array($role,$normalized,true))
                    throw new \InvalidArgumentException('CAMS_ROLE_MAPPING_INVALID');
                $normalized[]=$role;
            }
            $mapping[$code]=$normalized;
        }
        return new self($mapping);
    }

    /** CAMS is the source of truth: the level code alone decides the local roles. @return list<string>|null */
    public function rolesFor(string $permissionCode): ?array
    {
        $mapped=$this->mapping[$permissionCode]??null;
        if ($mapped===null) return null;
        sort($mapped);
        return $mapped;
    }

    /** Local roles must equal exactly what the CAMS level grants (roles are synced at login). */
    public function permits(string $permissionCode,array $localRoles): bool
    {
        $mapped=$this->rolesFor($permissionCode);
        if ($mapped===null||$localRoles===[]) return false;
        foreach($localRoles as $role) if (!is_string($role)||!in_array($role,self::LOCAL_ROLES,true)) return false;
        $local=array_values(array_unique($localRoles)); sort($local);
        return $local===$mapped;
    }
}
