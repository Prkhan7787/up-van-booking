<?php
declare(strict_types=1);
namespace App\Services;

use App\Contracts\AdminUserRepository;
use App\Core\AdminUserInputException;
use App\Core\AdminUsersUnavailableException;
use App\Core\AuthorizationException;
use App\Models\AuthenticatedPrincipal;

final class AdminUserManagementService
{
    public const ROLES=['requester','vehicle_officer','approver','admin'];
    public const CREATION_ROLES=[...self::ROLES,'driver'];
    public function __construct(
        private readonly AdminUserRepository $users,
        private readonly PasswordHasher $hasher,
        public readonly bool $driverCreationEnabled = false,
    ) {}

    private function manager(AuthenticatedPrincipal $actor): void
    {
        if (array_intersect($actor->roles,['vehicle_officer','approver','admin'])===[]) throw new AuthorizationException();
        $live=$this->users->findUser($actor->userId);
        if ($live===null || !(bool)$live['is_active'] || ($live['deleted_at']??null)!==null || (int)$live['auth_version']!==$actor->authVersion) throw new AuthorizationException();
        $liveRoles=$live['roles']; $actorRoles=$actor->roles;
        sort($liveRoles,SORT_STRING); sort($actorRoles,SORT_STRING);
        if ($liveRoles!==$actorRoles) throw new AuthorizationException();
    }

    private function isAdmin(AuthenticatedPrincipal $actor): bool
    {
        return in_array('admin',$actor->roles,true);
    }

    public function listing(AuthenticatedPrincipal $actor, string $search='', string $role='', int $page=1): array
    {
        $this->manager($actor);
        if (mb_strlen($search,'UTF-8')>100 || ($role!=='' && !in_array($role,self::CREATION_ROLES,true)) || $page<1 || $page>10000) throw new AdminUserInputException('เงื่อนไขค้นหาไม่ถูกต้อง');
        return $this->users->listUsers(trim($search),$role,$page);
    }
    public function resetPassword(AuthenticatedPrincipal $actor,int $targetId,int $version,string $password,string $confirmation): void
    {
        $this->manager($actor);
        if ($targetId<1 || $version<1 || $targetId===$actor->userId) throw new AdminUserInputException('บัญชีที่เลือกไม่สามารถรีเซ็ตรหัสผ่านจากหน้านี้');
        if (!PasswordPolicy::isValidForSetting($password) || !hash_equals($password,$confirmation)) throw new AdminUserInputException('รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษรและยืนยันตรงกัน');
        $hash=$this->hasher->hash($password);
        $this->users->transaction(function()use($actor,$targetId,$version,$hash):void {
            $this->users->lockUsers([$actor->userId,$targetId]);
            $this->manager($actor);
            $target=$this->users->findUser($targetId);
            if($target===null || ($target['deleted_at']??null)!==null || (int)$target['auth_version']!==$version) throw new AdminUserInputException('ข้อมูลบัญชีเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
            if (in_array('admin',$target['roles'],true) && !$this->isAdmin($actor)) throw new AuthorizationException();
            if ($target['roles']!==['driver']) throw new AdminUserInputException('บัญชีบุคลากรเข้าสู่ระบบด้วย Microsoft 365 จึงไม่มีรหัสผ่านให้รีเซ็ต');
            $this->users->setPasswordHash($targetId,$hash);
            $this->users->bumpAuthVersion($targetId);
            $this->users->audit($actor->userId,'admin.user.password_reset',$targetId,['auth_version_before'=>$version,'auth_version_after'=>$version+1]);
        });
    }

    public function create(AuthenticatedPrincipal $actor, array $data): int
    {
        $this->manager($actor);
        foreach (['title','first_name','last_name','password','password_confirmation'] as $key) if (!is_string($data[$key] ?? null)) throw new AdminUserInputException('กรุณากรอกข้อมูลบัญชีให้ครบถ้วน');
        $title=trim($data['title']);
        if (!in_array($title,['นาย','นางสาว','นาง'],true)) throw new AdminUserInputException('กรุณาเลือกคำนำหน้าชื่อ');
        $firstName=trim($data['first_name']); $lastName=trim($data['last_name']);
        foreach ([$firstName,$lastName] as $part) {
            $length=function_exists('mb_strlen')?mb_strlen($part,'UTF-8'):preg_match_all('/./us',$part);
            if ($part==='' || $length===false || $length>100 || preg_match('/[\x00-\x1F\x7F]/u',$part)) throw new AdminUserInputException('กรุณากรอกชื่อและนามสกุลให้ถูกต้อง');
        }
        $name=$title.' '.$firstName.' '.$lastName;
        $nameLength=function_exists('mb_strlen')?mb_strlen($name,'UTF-8'):preg_match_all('/./us',$name);
        if ($nameLength===false || $nameLength>150) throw new AdminUserInputException('ชื่อ-นามสกุลยาวเกินกำหนด');
        // Staff accounts are created automatically on first Microsoft 365 sign-in, with roles from CAMS.
        // Only driver accounts (password sign-in) are created here.
        $role=$data['role'] ?? 'driver';
        if ($role!=='driver' || array_key_exists('roles',$data)) throw new AdminUserInputException('สร้างได้เฉพาะบัญชีพนักงานขับรถ บัญชีบุคลากรจะถูกสร้างอัตโนมัติเมื่อเข้าสู่ระบบด้วย Microsoft 365 และกำหนดสิทธิ์ที่ CAMS');
        if (!$this->driverCreationEnabled) throw new AdminUsersUnavailableException();
        $loginType=$data['login_type'] ?? 'email';
        if (!is_string($loginType) || !in_array($loginType,['email','phone'],true)) throw new AdminUserInputException('กรุณาเลือกประเภทข้อมูลเข้าสู่ระบบ');
        $email=null; $phone=null;
        if ($loginType==='email') {
            if (!is_string($data['email'] ?? null)) throw new AdminUserInputException('กรุณากรอก Email ให้ครบถ้วน');
            $email=strtolower(trim($data['email']));
            $username='local_'.bin2hex(random_bytes(20));
            if (filter_var($email,FILTER_VALIDATE_EMAIL)===false || strlen($email)>254) throw new AdminUserInputException('Email ไม่ถูกต้อง');
        } else {
            if (!is_string($data['phone'] ?? null)) throw new AdminUserInputException('กรุณากรอกเบอร์โทรศัพท์มือถือให้ครบถ้วน');
            $phone=PhoneNumberPolicy::normalize($data['phone']);
            if ($phone===null) throw new AdminUserInputException('กรุณากรอกเบอร์โทรศัพท์มือถือให้ถูกต้อง');
            $username=$phone;
        }
        if (!PasswordPolicy::isValidForSetting($data['password']) || !hash_equals($data['password'],$data['password_confirmation'])) throw new AdminUserInputException('รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษรและยืนยันตรงกัน');
        $nickname=null; $driverStaffCode=null; $driverPhone=$phone;
        if ($role==='driver') {
            // `drivers.staff_code` is an internal key; keep it system-managed rather than
            // asking admins to re-enter a staff number that is not part of this form.
            $driverStaffCode='SYS-'.strtoupper(bin2hex(random_bytes(12)));
        }
        return $this->persistNewAccount($actor,$username,$email,$name,$this->hasher->hash($data['password']),$role,$nickname,$driverStaffCode,$driverPhone);
    }

    private function persistNewAccount(AuthenticatedPrincipal $actor, string $username, ?string $email, string $name, string $hash, string $role, ?string $nickname = null, ?string $driverStaffCode = null, ?string $driverPhone = null): int
    {
        try {
            return $this->users->transaction(function () use ($actor,$username,$email,$name,$hash,$role,$nickname,$driverStaffCode,$driverPhone): int {
                $this->users->lockUsers([$actor->userId]); $this->manager($actor);
                $id=$this->users->createUser($username,$email,$name,$hash,$nickname);
                $this->users->setRoles($id,[$role]);
                $this->users->audit($actor->userId,'admin.user.created',$id,['roles'=>[$role],'source'=>'admin_user_management']);
                if ($role==='driver') {
                    if ($driverStaffCode===null) throw new AdminUserInputException('รหัสพนักงานขับรถไม่ถูกต้อง');
                    $driverId=$this->users->createOrLinkDriverProfile($id,$driverStaffCode,$name,$driverPhone,$actor->userId);
                    $this->users->audit($actor->userId,'driver.account.linked',$driverId,['user_id'=>$id,'source'=>'admin_user_management']);
                }
                return $id;
            });
        } catch (\PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0)===1062) {
                if ($role==='driver' && str_contains($error->getMessage(),'staff_code')) throw new AdminUserInputException('รหัสพนักงานขับรถนี้ถูกใช้งานแล้ว');
                throw new AdminUserInputException($role==='driver' && $email===null ? 'เบอร์โทรศัพท์นี้ถูกใช้งานแล้ว' : 'อีเมลหรือเบอร์โทรศัพท์ถูกใช้งานแล้ว');
            }
            throw $error;
        }
    }

    public function changeRoles(AuthenticatedPrincipal $actor, int $targetId, int $version, array $roles): void
    {
        $this->manager($actor);
        if ($roles===[] || count($roles)>4 || count(array_unique($roles,SORT_REGULAR))!==count($roles)) throw new AdminUserInputException('กรุณาเลือกบทบาทที่ถูกต้องอย่างน้อยหนึ่งบทบาท');
        foreach ($roles as $role) if (!is_string($role) || !in_array($role,self::ROLES,true)) throw new AdminUserInputException('บทบาทไม่ถูกต้อง');
        sort($roles,SORT_STRING);
        $this->change($actor,$targetId,$version,$roles,null);
    }

    public function changeStatus(AuthenticatedPrincipal $actor, int $targetId, int $version, bool $active): void
    {
        $this->manager($actor);
        $this->change($actor,$targetId,$version,null,$active);
    }

    /** Replace a single stored role only; multi-role accounts require separate review. */
    public function changePrimaryRole(AuthenticatedPrincipal $actor,int $targetId,int $version,string $previous,string $next): void
    {
        $this->manager($actor);
        if (!in_array($previous,self::ROLES,true) || !in_array($next,self::ROLES,true)) throw new AdminUserInputException('บทบาทไม่ถูกต้อง');
        $this->change($actor,$targetId,$version,null,null,[$previous,$next]);
    }

    public function historyTarget(AuthenticatedPrincipal $actor,int $targetId): array
    {
        $this->manager($actor);
        $row=$targetId>0 ? $this->users->findUser($targetId) : null;
        if ($row===null) throw new AdminUserInputException('ไม่พบบัญชีที่ต้องการดูประวัติ');
        return array_intersect_key($row,array_flip(['id','username','display_name','created_at']));
    }

    public function editName(AuthenticatedPrincipal $actor,int $targetId,string $expectedName,string $newName): void
    {
        $this->manager($actor);
        if ($targetId<1 || strlen($newName)>600 || preg_match('/\A[^\p{C}]{1,150}\z/u',$newName)!==1 || trim($newName)!==$newName) {
            throw new AdminUserInputException('ชื่อบัญชีไม่ถูกต้อง');
        }
        if ($expectedName===$newName) return;
        $this->users->transaction(function()use($actor,$targetId,$expectedName,$newName):void {
            $this->users->lockUsers([$actor->userId,$targetId]); $this->manager($actor);
            $target=$this->users->findUser($targetId);
            if ($target===null || ($target['deleted_at']??null)!==null || !hash_equals((string)$target['display_name'],$expectedName)) throw new AdminUserInputException('ข้อมูลบัญชีเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
            $this->users->setDisplayName($targetId,$expectedName,$newName);
            $this->users->audit($actor->userId,'admin.user.profile_name_changed',$targetId,['field'=>'display_name']);
        });
    }

    private function change(AuthenticatedPrincipal $actor, int $targetId, int $version, ?array $roles, ?bool $active, ?array $primaryChange=null): void
    {
        $this->manager($actor);
        if ($targetId<1 || $version<1) throw new AdminUserInputException('บัญชีหรือเวอร์ชันไม่ถูกต้อง');
        $this->users->transaction(function () use ($actor,$targetId,$version,$roles,$active,$primaryChange): void {
            $this->users->lockUsers([$actor->userId,$targetId]); $this->manager($actor);
            $target=$this->users->findUser($targetId);
            if ($target===null || ($target['deleted_at']??null)!==null || (int)$target['auth_version']!==$version) throw new AdminUserInputException('ข้อมูลบัญชีเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
            if (($roles!==null || $primaryChange!==null) && in_array('driver',$target['roles'],true)) {
                throw new AdminUserInputException('บัญชีพนักงานขับรถใช้บทบาทพนักงานขับรถเท่านั้น');
            }
            if ($roles!==null || $primaryChange!==null) {
                throw new AdminUserInputException('สิทธิ์ของบุคลากรกำหนดที่ระบบ CAMS และจะอัปเดตเมื่อผู้ใช้เข้าสู่ระบบครั้งถัดไป');
            }
            if ($primaryChange!==null) {
                if (array_diff($target['roles'],self::ROLES)!==[]) throw new AdminUserInputException('พบบทบาทที่ระบบไม่รู้จัก กรุณาตรวจสอบก่อนเปลี่ยนสิทธิ์');
                if (count($target['roles'])!==1) throw new AdminUserInputException('บัญชีมีหลายบทบาทหรือไม่มีบทบาท กรุณาตรวจสอบก่อนเปลี่ยนสิทธิ์');
                if (!in_array($primaryChange[0],$target['roles'],true)) throw new AdminUserInputException('บทบาทเดิมเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
                $roles=array_values(array_unique([...array_diff($target['roles'],[$primaryChange[0]]),$primaryChange[1]]));
            }
            if ($actor->userId===$targetId && $roles!==null) throw new AdminUserInputException('ไม่สามารถแก้บทบาทของตนเอง');
            if ($actor->userId===$targetId && $active===false) throw new AdminUserInputException('ไม่สามารถระงับบัญชีของตนเอง');
            $nextRoles=$roles ?? $target['roles']; $nextActive=$active ?? (bool)$target['is_active'];
            if (!$this->isAdmin($actor) && (in_array('admin',$target['roles'],true) || in_array('admin',$nextRoles,true))) throw new AuthorizationException();
            if ((bool)$target['is_active'] && in_array('admin',$target['roles'],true) && (!$nextActive || !in_array('admin',$nextRoles,true)) && $this->users->activeAdminCount()<=1) throw new AdminUserInputException('ไม่สามารถระงับหรือลดสิทธิ์ Admin คนสุดท้าย');
            $oldRoles=$target['roles']; sort($oldRoles,SORT_STRING); sort($nextRoles,SORT_STRING);
            if ($oldRoles===$nextRoles && (bool)$target['is_active']===$nextActive) return;
            if ($roles!==null) $this->users->setRoles($targetId,$nextRoles);
            if ($active!==null) $this->users->setStatus($targetId,$nextActive);
            $this->users->bumpAuthVersion($targetId);
            $this->users->audit($actor->userId,$roles!==null?'admin.user.roles_changed':'admin.user.status_changed',$targetId,[
                'before'=>['roles'=>$oldRoles,'active'=>(bool)$target['is_active']],
                'after'=>['roles'=>$nextRoles,'active'=>$nextActive],
            ]);
        });
    }

    public function delete(AuthenticatedPrincipal $actor,int $targetId,int $version): void
    {
        $this->manager($actor);
        if ($targetId<1 || $version<1 || $targetId===$actor->userId) throw new AdminUserInputException('ไม่สามารถลบบัญชีของตนเองหรือใช้ข้อมูลบัญชีนี้ได้');
        $this->users->transaction(function()use($actor,$targetId,$version):void {
            $this->users->lockUsers([$actor->userId,$targetId]);
            $this->manager($actor);
            $target=$this->users->findUser($targetId);
            if ($target===null || ($target['deleted_at']??null)!==null || (int)$target['auth_version']!==$version) throw new AdminUserInputException('ข้อมูลบัญชีเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
            $targetRoles=array_map(static fn($role): string => strtolower(trim((string)$role)),(array)($target['roles'] ?? []));
            sort($targetRoles,SORT_STRING);
            if ($targetRoles!==['driver']) throw new AdminUserInputException('Only accounts with the driver role may be deleted here.');

            $targetAdmin=in_array('admin',$target['roles'],true);
            if ($targetAdmin && !$this->isAdmin($actor)) throw new AuthorizationException();

            // Assignment takes this same driver-row mutex. A concurrent assignment
            // either completes before the check or sees the account inactive afterward.
            $this->users->lockDriverProfilesForUser($targetId);
            if ($this->users->hasUnfinishedWork($targetId)) throw new AdminUserInputException('ยังลบไม่ได้ เพราะบัญชีนี้มีคำร้องหรือการเดินทางที่ยังไม่เสร็จ');
            if ($targetAdmin && ($this->users->nonDeletedAdminCount()<=1 || ((bool)$target['is_active'] && $this->users->activeAdminCount()<=1))) throw new AdminUserInputException('ไม่สามารถลบ Admin คนสุดท้ายของระบบ');

            $this->users->softDeleteUser($targetId,$actor->userId,$version);
            $this->users->audit($actor->userId,'admin.user.deleted',$targetId,[
                'before'=>['roles'=>$target['roles'],'active'=>(bool)$target['is_active'],'auth_version'=>$version],
                'after'=>['roles'=>$target['roles'],'active'=>false,'auth_version'=>$version+1,'deleted'=>true],
            ]);
        });
    }
}
