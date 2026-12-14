<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';
ob_start();
set_exception_handler(static function(Throwable $error): never {fwrite(STDERR,'Offline test error type='.get_class($error).' message='.$error->getMessage().' file='.$error->getFile().' line='.$error->getLine().PHP_EOL);exit(1);});

use App\Contracts\AdminUserRepository;
use App\Core\AdminUserInputException;
use App\Core\AuthorizationException;
use App\Models\AuthenticatedPrincipal;
use App\Services\AdminUserManagementService;
use App\Services\PasswordHasher;

$checks=0;
function checkAdmin(bool $ok,string $label): void {global $checks;if(!$ok)throw new RuntimeException('Offline Admin assertion failed: '.$label);$checks++;echo 'PASS: '.$label,PHP_EOL;}
function adminReject(callable $action,string $class=AdminUserInputException::class): bool {try{$action();}catch(Throwable $e){return $e instanceof $class;}return false;}
final class MemoryAdminUsers implements AdminUserRepository
{
    public array $rows=[]; public array $hashes=[]; public array $audits=[]; public array $locks=[]; public array $driverProfiles=[]; public array $unlinkedDrivers=[]; public array $unfinishedUsers=[];
    public ?int $adminCountOverride=null; public int $driverLocks=0;
    public bool $failAudit=false; public bool $failDriverLinkAudit=false; public ?Closure $beforeOperation=null;
    public function listUsers(string $search,string $role,int $page): array {
        $rows=array_values(array_filter($this->rows,static fn(array $r):bool=>($r['deleted_at']??null)===null && ($search==='' || str_contains(strtolower($r['username'].' '.$r['email'].' '.$r['display_name']),strtolower($search))) && ($role==='' || in_array($role,$r['roles'],true))));
        return ['rows'=>array_slice($rows,($page-1)*50,50),'page'=>$page,'has_next'=>count($rows)>$page*50];
    }
    public function findUser(int $id): ?array {return $this->rows[$id]??null;}
    public function setDisplayName(int $id,string $expected,string $displayName): void {
        if (($this->rows[$id]['display_name']??null)!==$expected) throw new RuntimeException('PROFILE_NAME_CONFLICT');
        $this->rows[$id]['display_name']=$displayName;
    }
    public function transaction(callable $operation): mixed {
        $snapshot=[$this->rows,$this->hashes,$this->audits,$this->driverProfiles,$this->unlinkedDrivers];
        try {if($this->beforeOperation!==null)($this->beforeOperation)();return $operation();}
        catch(Throwable $error){[$this->rows,$this->hashes,$this->audits,$this->driverProfiles,$this->unlinkedDrivers]=$snapshot;throw $error;}
    }
    public function lockUsers(array $ids): void {$this->locks[]=$ids;}
    public function activeAdminCount(): int {return $this->adminCountOverride??count(array_filter($this->rows,static fn(array $r):bool=>(bool)$r['is_active'] && ($r['deleted_at']??null)===null && in_array('admin',$r['roles'],true)));}
    public function nonDeletedAdminCount(): int {return count(array_filter($this->rows,static fn(array $r):bool=>($r['deleted_at']??null)===null && in_array('admin',$r['roles'],true)));}
    public function lockDriverProfilesForUser(int $userId): void {$this->driverLocks++;$this->locks[]=['driver_user_id'=>$userId];}
    public function hasUnfinishedWork(int $userId): bool {return !empty($this->unfinishedUsers[$userId]);}
    public function createUser(string $username,?string $email,string $displayName,string $hash,?string $nickname=null): int {
        foreach($this->rows as $row)if(strcasecmp($row['username'],$username)===0 || ($email!==null && $row['email']!==null && strcasecmp($row['email'],$email)===0)){$e=new PDOException('synthetic duplicate');$e->errorInfo=['23000',1062,'synthetic'];throw $e;}
        $id=max(array_keys($this->rows))+1;
        $this->rows[$id]=['id'=>$id,'username'=>$username,'email'=>$email,'display_name'=>$displayName,'nickname'=>$nickname,'is_active'=>1,'auth_version'=>1,'created_at'=>'2026-11-10 12:00:00','deleted_at'=>null,'roles'=>[]];$this->hashes[$id]=$hash;return $id;
    }
    public function createOrLinkDriverProfile(int $userId,string $staffCode,string $displayName,?string $contactPhone,int $actorUserId): int {
        if(isset($this->unlinkedDrivers[$staffCode])){
            $profile=$this->unlinkedDrivers[$staffCode];
            if($profile['user_id']!==null || !$profile['is_active'])throw new AdminUserInputException('Driver profile cannot be linked');
            $profile['user_id']=$userId;$this->driverProfiles[$profile['id']]=$profile;unset($this->unlinkedDrivers[$staffCode]);return $profile['id'];
        }
        foreach($this->driverProfiles as $profile)if($profile['staff_code']===$staffCode){$e=new PDOException('Duplicate entry for staff_code');$e->errorInfo=['23000',1062,'staff_code'];throw $e;}
        $id=count($this->driverProfiles)+1;$this->driverProfiles[$id]=['id'=>$id,'user_id'=>$userId,'staff_code'=>$staffCode,'display_name'=>$displayName,'contact_phone'=>$contactPhone,'created_by'=>$actorUserId,'updated_by'=>$actorUserId];return $id;
    }
    public function setRoles(int $id,array $roles): void {$this->rows[$id]['roles']=$roles;}
    public function setStatus(int $id,bool $active): void {$this->rows[$id]['is_active']=(int)$active;}
    public function bumpAuthVersion(int $id): void {$this->rows[$id]['auth_version']++;}
    public function setPasswordHash(int $id,string $hash): void {$this->hashes[$id]=$hash;}
    public function softDeleteUser(int $id,int $actorUserId,int $expectedAuthVersion): void {
        $row=$this->rows[$id]??null;
        if($row===null || ($row['deleted_at']??null)!==null || (int)$row['auth_version']!==$expectedAuthVersion)throw new AdminUserInputException('Account changed');
        $this->rows[$id]['deleted_at']='fixture-time';$this->rows[$id]['deleted_by']=$actorUserId;$this->rows[$id]['is_active']=0;$this->rows[$id]['auth_version']++;
    }
    public function audit(int $actor,string $action,int $target,array $metadata): void {if($this->failAudit || ($this->failDriverLinkAudit && $action==='driver.account.linked'))throw new RuntimeException('Synthetic audit unavailable');$this->audits[]=compact('actor','action','target','metadata');}
}
function adminFixture(): array {
    $repo=new MemoryAdminUsers();
    foreach([10=>['admin.second',['admin']],11=>['admin1',['admin']],20=>['request.user',['requester']]] as $id=>[$name,$roles])$repo->rows[$id]=['id'=>$id,'username'=>$name,'email'=>$name.'@example.test','display_name'=>'Dummy User','is_active'=>1,'auth_version'=>1,'created_at'=>'2026-11-10 12:00:00','deleted_at'=>null,'roles'=>$roles];
    return [$repo,new AdminUserManagementService($repo,new PasswordHasher()),new AuthenticatedPrincipal(10,1,['admin'])];
}
[$repo,$service,$actor]=adminFixture();
[$resetRepo,$resetService,$resetAdmin]=adminFixture();
checkAdmin(adminReject(fn()=>$resetService->resetPassword(new AuthenticatedPrincipal(20,1,['requester']),20,1,'new-pass-123','new-pass-123'),AuthorizationException::class),'Requester cannot reset passwords');
$resetService->resetPassword($resetAdmin,11,1,'new-pass-123','new-pass-123');
checkAdmin(password_verify('new-pass-123',$resetRepo->hashes[11]) && $resetRepo->rows[11]['auth_version']===2,'Admin can reset another Admin account password');
checkAdmin(adminReject(fn()=>$resetService->resetPassword($resetAdmin,10,1,'new-pass-123','new-pass-123')),'Admin cannot reset own password from account management');
checkAdmin(adminReject(fn()=>$resetService->resetPassword($resetAdmin,20,1,'short','short')) && adminReject(fn()=>$resetService->resetPassword($resetAdmin,20,1,'new-pass-123','different')),'Password reset validates length and confirmation');
checkAdmin(adminReject(fn()=>$resetService->resetPassword($resetAdmin,20,2,'new-pass-123','new-pass-123')),'Stale password reset version is rejected');
$resetRepo->failAudit=true;
checkAdmin(adminReject(fn()=>$resetService->resetPassword($resetAdmin,20,1,'new-pass-123','new-pass-123'),RuntimeException::class) && !isset($resetRepo->hashes[20]) && $resetRepo->rows[20]['auth_version']===1,'Audit failure rolls back password and session version');
$resetRepo->failAudit=false;$resetService->resetPassword($resetAdmin,20,1,'new-pass-123','new-pass-123');
checkAdmin(password_verify('new-pass-123',$resetRepo->hashes[20]) && password_get_info($resetRepo->hashes[20])['algoName']==='argon2id' && $resetRepo->rows[20]['auth_version']===2,'Reset stores Argon2id and revokes old sessions');
$resetAudit=$resetRepo->audits[array_key_last($resetRepo->audits)];
checkAdmin($resetAudit['action']==='admin.user.password_reset' && !str_contains(json_encode($resetAudit),'new-pass-123') && !str_contains(json_encode($resetAudit),'argon2id'),'Password reset audit contains no password or hash');
[$httpRepo,$httpService,$httpAdmin]=adminFixture();$resetController=new App\Controllers\AdminUserManagementController(null,$httpService);
$_POST=['action'=>'reset_password','user_id'=>'20','auth_version'=>'1','password'=>'offline-pass-456','password_confirmation'=>'offline-pass-456'];
ob_start();$resetController->submit($httpAdmin);ob_end_clean();
checkAdmin(http_response_code()===419 && !isset($httpRepo->hashes[20]),'Password reset POST without CSRF is rejected');
$_POST['_token']=App\Core\Csrf::token();$resetController->submit($httpAdmin);
checkAdmin(http_response_code()===303 && $httpRepo->rows[20]['auth_version']===2 && password_verify('offline-pass-456',$httpRepo->hashes[20]),'Admin CSRF password reset revokes target sessions and redirects');
$input=['title'=>'นาย','first_name'=>'ใหม่','last_name'=>'ผู้ใช้','email'=>'new@example.test','password'=>'dummy-password-123','password_confirmation'=>'dummy-password-123'];
$requester=new AuthenticatedPrincipal(20,1,['requester']);
checkAdmin(adminReject(fn()=>$service->listing($requester),AuthorizationException::class),'Requester cannot list accounts');
checkAdmin(adminReject(fn()=>$service->create($requester,$input),AuthorizationException::class),'Requester cannot create accounts');
checkAdmin(adminReject(fn()=>$service->changeRoles($requester,20,1,['admin']),AuthorizationException::class),'Requester cannot promote self');
checkAdmin(adminReject(fn()=>$service->changeStatus($requester,10,1,false),AuthorizationException::class),'Requester cannot change another account status');
checkAdmin(adminReject(fn()=>$service->listing(new AuthenticatedPrincipal(10,99,['admin'])),AuthorizationException::class),'Stale actor auth_version denied');
$repo->rows[10]['is_active']=0;
checkAdmin(adminReject(fn()=>$service->listing($actor),AuthorizationException::class),'Suspended Admin denied');$repo->rows[10]['is_active']=1;
$repo->rows[10]['roles']=['requester'];
checkAdmin(adminReject(fn()=>$service->listing($actor),AuthorizationException::class),'Roles reloaded from server storage');$repo->rows[10]['roles']=['admin'];
checkAdmin(adminReject(fn()=>$service->create($requester,$input+['role'=>'admin']),AuthorizationException::class),'Non-Admin cannot select privileged initial role');
checkAdmin(adminReject(fn()=>$service->create($actor,$input+['role'=>'super_admin'])),'Unknown initial role denied');
checkAdmin(adminReject(fn()=>$service->create($actor,$input+['role'=>['admin']])),'Array initial role denied');
checkAdmin(adminReject(fn()=>$service->create($actor,$input+['roles'=>['admin']])),'Forged initial multiple roles denied');
foreach([['password'=>'12345','password_confirmation'=>'12345'],['password_confirmation'=>'mismatch'],['email'=>'invalid'],['title'=>'ดร.'],['first_name'=>''],['last_name'=>'']] as $invalid){checkAdmin(adminReject(fn()=>$service->create($actor,array_replace($input,$invalid))),'Invalid create fields rejected');}
$id=$service->create($actor,$input+['display_name'=>'Client-supplied name must be ignored']);
checkAdmin(preg_match('/^local_[0-9a-f]{40}$/',(string)$repo->rows[$id]['username'])===1 && $repo->rows[$id]['display_name']==='นาย ใหม่ ผู้ใช้' && $repo->rows[$id]['roles']===['requester'],'Create derives a local identifier and builds display name from title, first and last name, ignoring submitted display_name');
checkAdmin(password_get_info($repo->hashes[$id])['algoName']==='argon2id' && password_verify($input['password'],$repo->hashes[$id]),'New password uses working Argon2id hash');
checkAdmin(!str_contains(json_encode($repo->audits,JSON_THROW_ON_ERROR),$input['password']) && !str_contains(json_encode($repo->audits,JSON_THROW_ON_ERROR),$repo->hashes[$id]),'Audit never contains submitted password or hash');
$phoneAccountInput=['login_type'=>'phone','phone'=>'+66 82-111-2233','title'=>'นางสาว','first_name'=>'มือถือ','last_name'=>'ตัวอย่าง','password'=>'phone-login-pass','password_confirmation'=>'phone-login-pass','role'=>'requester'];
$phoneAccountId=$service->create($actor,$phoneAccountInput);
checkAdmin($repo->rows[$phoneAccountId]['username']==='0821112233' && $repo->rows[$phoneAccountId]['display_name']==='นางสาว มือถือ ตัวอย่าง' && $repo->rows[$phoneAccountId]['email']===null && $repo->rows[$phoneAccountId]['roles']===['requester'],'Phone-login account keeps its canonical phone and builds display name from title and name, without placeholder email');
checkAdmin($repo->audits[0]['actor']===10 && $repo->audits[0]['metadata']===['roles'=>['requester'],'source'=>'admin_user_management'],'Create audit is automatic, without a user-supplied reason');
foreach(AdminUserManagementService::ROLES as $initialRole){
    [$roleRepo,$roleService,$roleActor]=adminFixture();
    $newId=$roleService->create($roleActor,$input+['role'=>$initialRole,'reason'=>'DO_NOT_LOG_CLIENT_REASON']);
    checkAdmin($roleRepo->rows[$newId]['roles']===[$initialRole] && $roleRepo->audits[0]['metadata']['roles']===[$initialRole] && !str_contains(json_encode($roleRepo->audits,JSON_THROW_ON_ERROR),'DO_NOT_LOG_CLIENT_REASON'),'Admin-authorized create assigns and audits '.$initialRole.' only');
}
checkAdmin(adminReject(fn()=>$service->create($actor,array_replace($input,['email'=>'NEW@Example.Test']))),'Case-insensitive duplicate email denied');
checkAdmin(count($service->listing($actor,'new','requester')['rows'])===1,'Search and role filter reach repository');
checkAdmin(adminReject(fn()=>$service->listing($actor,'','super_admin')),'Unknown role filter denied');
checkAdmin(adminReject(fn()=>$service->listing($actor,'','',0)),'Invalid page denied');
$service->changeRoles($actor,20,1,['requester','vehicle_officer']);
checkAdmin($repo->rows[20]['roles']===['requester','vehicle_officer'] && $repo->rows[20]['auth_version']===2,'Multiple roles saved and existing sessions revoked');
$roleAudit=$repo->audits[array_key_last($repo->audits)];
checkAdmin($roleAudit['actor']===10 && $roleAudit['target']===20 && $roleAudit['action']==='admin.user.roles_changed' && $roleAudit['metadata']===['before'=>['roles'=>['requester'],'active'=>true],'after'=>['roles'=>['requester','vehicle_officer'],'active'=>true]],'Role audit records actor, target, action, and old/new values without a user reason');
$service->changeRoles($actor,20,2,['requester','vehicle_officer']);
checkAdmin($repo->rows[20]['auth_version']===2,'Unchanged multi-role submission preserves all roles and auth_version');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,2,['requester','requester'])),'Duplicate dropdown role values denied');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,2,['invalid_role'])),'Invalid role assignment is denied without a reason parameter');
$service->changeStatus($actor,20,2,false);
checkAdmin(!$repo->rows[20]['is_active'] && $repo->rows[20]['auth_version']===3,'Suspension bumps auth_version');
$statusAudit=$repo->audits[array_key_last($repo->audits)];
checkAdmin($statusAudit['actor']===10 && $statusAudit['target']===20 && $statusAudit['action']==='admin.user.status_changed' && $statusAudit['metadata']===['before'=>['roles'=>['requester','vehicle_officer'],'active'=>true],'after'=>['roles'=>['requester','vehicle_officer'],'active'=>false]],'Status audit records actor, target, action, and old/new values without a user reason');
$service->changeStatus($actor,20,3,true);
checkAdmin((bool)$repo->rows[20]['is_active'] && $repo->rows[20]['auth_version']===4,'Account can be reactivated');
checkAdmin(adminReject(fn()=>$service->changeStatus($actor,10,1,false)),'Admin cannot suspend self');
$service->changeRoles($actor,11,1,['requester']);
checkAdmin($repo->rows[11]['roles']===['requester'] && $repo->rows[11]['auth_version']===2,'Admin can change another Admin account role when not the last Admin');
$service->changeStatus($actor,11,2,false);
checkAdmin(!$repo->rows[11]['is_active'] && $repo->rows[11]['auth_version']===3,'Admin can suspend another Admin account when not the last Admin');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,1,['admin'])),'Stale target version denied');
checkAdmin(adminReject(fn()=>$service->changeStatus($actor,999,1,false)),'Unknown target denied');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,4,['super_admin'])),'Unknown assignment role denied');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,4,[])),'Empty roles denied');
$repo->rows[11]['is_active']=0;
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,10,1,['requester'])),'Last active Admin cannot be demoted');
checkAdmin($repo->rows[10]['roles']===['admin'],'Rejected last-admin change preserves roles');
[$repo,$service,$actor]=adminFixture();$before=$repo->rows;$repo->failAudit=true;
checkAdmin(adminReject(fn()=>$service->create($actor,$input),RuntimeException::class) && $repo->rows===$before && $repo->hashes===[],'Audit failure rolls back complete create');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,20,1,['approver']),RuntimeException::class) && $repo->rows===$before,'Audit failure rolls back roles and auth_version');
checkAdmin(adminReject(fn()=>$service->changeStatus($actor,20,1,false),RuntimeException::class) && $repo->rows===$before,'Audit failure rolls back status and auth_version');
[$repo,$service,$actor]=adminFixture();$repo->beforeOperation=function()use($repo):void{$repo->rows[10]['roles']=['requester'];};
checkAdmin(adminReject(fn()=>$service->create($actor,$input),AuthorizationException::class),'Actor authorization rechecked inside locked transaction');
checkAdmin(adminReject(fn()=>$service->create($actor,$input+['role'=>'admin']),AuthorizationException::class) && count($repo->rows)===3,'Privileged create rechecks Admin under lock and rolls back when revoked');

$_SESSION=[];
$controller=new App\Controllers\AdminUserManagementController(null,$service);
checkAdmin(adminReject(fn()=>$controller->index(null),AuthorizationException::class),'Controller denies anonymous request');
checkAdmin(adminReject(fn()=>$controller->index($requester),AuthorizationException::class),'Controller denies non-Admin request');
$_POST=['action'=>'create'];ob_start();$controller->submit($actor);$body=ob_get_clean();
checkAdmin(http_response_code()===419 && str_contains($body,'คำขอหมดอายุ'),'POST without CSRF denied before service');

[$controllerRepo,$controllerService,$controllerActor]=adminFixture();
$controller=new App\Controllers\AdminUserManagementController(null,$controllerService);
http_response_code(200);
$_POST=['_token'=>App\Core\Csrf::token(),'action'=>'primary_role','user_id'=>'20','auth_version'=>'1','previous_role'=>'requester','primary_role'=>'approver'];
$controller->submit($controllerActor);
checkAdmin($controllerRepo->rows[20]['roles']===['approver'] && $controllerRepo->rows[20]['auth_version']===2,'Controller accepts CSRF-protected single-role change without a reason field');
$_POST=['_token'=>App\Core\Csrf::token(),'action'=>'roles','user_id'=>'20','auth_version'=>'2','roles'=>['requester','admin']];
ob_start();$controller->submit($controllerActor);ob_end_clean();
checkAdmin(http_response_code()===422 && $controllerRepo->rows[20]['roles']===['approver'],'Removed multi-role POST action is denied by controller');
$_POST=['_token'=>App\Core\Csrf::token(),'action'=>'status','user_id'=>'20','auth_version'=>'2','active'=>'0'];
$controller->submit($controllerActor);
checkAdmin((bool)$controllerRepo->rows[20]['is_active']===false && $controllerRepo->rows[20]['auth_version']===3,'Controller accepts CSRF-protected status changes without a reason field');

[$deleteRepo,$deleteService,$deleteAdmin]=adminFixture();
$deleteRepo->hashes[20]='preserved-password-hash';
$deleteService->delete($deleteAdmin,20,1);
checkAdmin($deleteRepo->rows[20]['deleted_at']!==null && $deleteRepo->rows[20]['deleted_by']===10 && $deleteRepo->rows[20]['is_active']===0 && $deleteRepo->rows[20]['auth_version']===2,'Soft delete writes tombstone, disables login and revokes prior sessions');
checkAdmin($deleteRepo->rows[20]['roles']===['requester'] && $deleteRepo->hashes[20]==='preserved-password-hash' && array_column($deleteRepo->listUsers('','',1)['rows'],'id')===[10,11],'Soft delete preserves account history fields and hides the account from normal listings');
checkAdmin($deleteRepo->audits[0]['action']==='admin.user.deleted' && $deleteRepo->audits[0]['actor']===10 && $deleteRepo->audits[0]['target']===20 && $deleteRepo->audits[0]['metadata']['after']['deleted']===true,'Soft delete writes target-specific audit metadata in the same transaction');
checkAdmin(adminReject(fn()=>$deleteService->delete($deleteAdmin,10,1)),'Admin cannot soft-delete own account');
[$unfinishedRepo,$unfinishedService,$unfinishedAdmin]=adminFixture();$unfinishedRepo->unfinishedUsers[20]=true;$beforeUnfinished=$unfinishedRepo->rows[20];
checkAdmin(adminReject(fn()=>$unfinishedService->delete($unfinishedAdmin,20,1)) && $unfinishedRepo->rows[20]===$beforeUnfinished && $unfinishedRepo->audits===[] && $unfinishedRepo->driverLocks===1,'Unfinished requester or driver work blocks deletion after locking linked driver profile');
foreach(['vehicle_officer','approver'] as $managerRole){
    [$staffRepo,$staffService]=adminFixture();
    $staffRepo->rows[20]['roles']=[$managerRole];$staffRepo->rows[21]=['id'=>21,'username'=>'ordinary','email'=>'ordinary@example.test','display_name'=>'Ordinary','is_active'=>1,'auth_version'=>1,'created_at'=>'2026-11-10 12:00:00','deleted_at'=>null,'roles'=>['requester']];
    $staffActor=new AuthenticatedPrincipal(20,1,[$managerRole]);$staffService->delete($staffActor,21,1);
    checkAdmin($staffRepo->rows[21]['deleted_at']!==null && $staffRepo->audits[0]['actor']===20,$managerRole.' can delete an ordinary account and create audit');
    checkAdmin(adminReject(fn()=>$staffService->delete($staffActor,11,1),AuthorizationException::class),$managerRole.' cannot delete an Admin account');
}
[$lastRepo,$lastService,$lastAdmin]=adminFixture();$lastRepo->adminCountOverride=1;
checkAdmin(adminReject(fn()=>$lastService->delete($lastAdmin,11,1)) && $lastRepo->rows[11]['deleted_at']===null,'Final active Admin cannot be deleted');
foreach ([0,1] as $targetActive) {
    [$adminRepo,$adminService,$adminActor]=adminFixture();
    $adminRepo->rows[11]['is_active']=$targetActive;
    $adminService->delete($adminActor,11,1);
    checkAdmin($adminRepo->rows[11]['deleted_by']===10 && $adminRepo->activeAdminCount()===1,'Admin may delete another Admin while preserving the active administrator');
}
checkAdmin(adminReject(fn()=>$deleteService->delete($deleteAdmin,20,1)) && count($deleteRepo->audits)===1,'A repeated delete cannot create another audit');
[$rollbackRepo,$rollbackService,$rollbackAdmin]=adminFixture();
$rollbackRepo->failAudit=true;
$before=$rollbackRepo->rows;
checkAdmin(adminReject(fn()=>$rollbackService->delete($rollbackAdmin,20,1),RuntimeException::class) && $rollbackRepo->rows===$before,'A failed deletion audit restores the account and its session version');
[$deleteHttpRepo,$deleteHttpService,$deleteHttpActor]=adminFixture();$deleteController=new App\Controllers\AdminUserManagementController(null,$deleteHttpService);
$_POST=['action'=>'delete','user_id'=>'20','auth_version'=>'1'];ob_start();$deleteController->submit($deleteHttpActor);ob_end_clean();
checkAdmin(http_response_code()===419 && $deleteHttpRepo->rows[20]['deleted_at']===null,'Delete POST without CSRF is rejected before mutation');
$_POST['_token']=App\Core\Csrf::token();$deleteController->submit($deleteHttpActor);
checkAdmin(http_response_code()===303 && $deleteHttpRepo->rows[20]['deleted_at']!==null && $deleteHttpRepo->audits[0]['action']==='admin.user.deleted','CSRF-protected delete route completes soft delete and audit');

$roles=(new App\Services\UiFoundationService())->adminUserManagementOptions()['roles'];
$accountRows=[['id'=>20,'username'=>'<script>alert(1)</script>','email'=>'<img src=x>','display_name'=>'<b>unsafe</b>','roles'=>['requester'],'is_active'=>1,'auth_version'=>1,'created_at'=>'2026-11-09 21:05:00']];
$actionsEnabled=true;$isAdmin=true;$actorId=10;$page=1;$hasNext=false;
ob_start();require dirname(__DIR__).'/app/Views/admin/users.php';$html=ob_get_clean();
checkAdmin(!str_contains($html,'<script>alert(1)</script>') && str_contains($html,'&lt;script&gt;') && !str_contains($html,'<img src=x>'),'Shared original view escapes account data');
checkAdmin(substr_count($html,'name="_token"')===6 && str_contains($html,'data-admin-confirm="เปลี่ยนบทบาทหลัก"') && str_contains($html,'data-admin-confirm="ยืนยันรีเซ็ตรหัสผ่านบัญชีนี้"'),'Create, edit-name, role, status, password reset and soft-delete forms have CSRF and confirmations');
checkAdmin(str_contains($html,'data-account-delete-name="&lt;b&gt;unsafe&lt;/b&gt;"') && str_contains($html,'name="action" value="delete"') && (str_contains($html,'text-red-700') || str_contains($html,'border-red-300')),'Delete form carries escaped account name, action, and red destructive styling');
checkAdmin(!str_contains($html,'จัดการหลายบทบาท') && !str_contains($html,'<dialog') && !str_contains($html,'data-role-editor'),'Removed multi-role modal and action are absent');
$roleLabels=array_column($roles,'label','value');
checkAdmin(!str_contains($html,'วันที่สร้าง') && !str_contains($html,'name="reason"') && !str_contains($html,'data-add-role'),'Main table hides created date and removes retired actions without reason fields');
checkAdmin(format_system_timestamp('2026-11-09 21:05:00')==='10/11/2026 04:05' && format_system_timestamp('invalid')==='—' && format_system_timestamp(null)==='—','Timestamp helper converts UTC to the system timezone and handles invalid or empty values');
checkAdmin($roleLabels===array_combine(AdminUserManagementService::ROLES,array_map(static fn(string $role):string=>$role.' — '.App\Services\RoleLabels::label($role),AdminUserManagementService::ROLES)) && App\Services\RoleLabels::label('vehicle_officer')==='เจ้าหน้าที่' && App\Services\RoleLabels::label('driver')!=='บทบาทที่ไม่รู้จัก','Existing role IDs remain while Vehicle Officer uses the updated display label');
$routes=require dirname(__DIR__).'/routes/web.php';
checkAdmin(isset($routes['GET /admin/users'],$routes['POST /admin/users']) && $routes['GET /admin/users'][2]==='users.manage' && $routes['POST /admin/users'][2]==='users.manage','Live Admin route remains protected by server-side RBAC');
checkAdmin(!isset($routes['GET /ui-preview/admin/users']) && !method_exists(App\Controllers\AdminUserManagementController::class,'preview'),'Admin users Preview route and public controller action are removed');
checkAdmin(str_contains($html,'action="/admin/users"') && !str_contains($html,'/ui-preview/admin/users'),'Live Admin view submits only to the protected route');
checkAdmin(!str_contains(file_get_contents(dirname(__DIR__).'/app/Views/layouts/workspace.php'),'/ui-preview/admin/users'),'Workspace has no link to removed Admin Preview');
[$repo,$service,$actor]=adminFixture();$repo->rows[20]['roles']=['requester','vehicle_officer'];
checkAdmin(adminReject(fn()=>$service->changePrimaryRole($actor,20,1,'requester','approver')) && $repo->rows[20]['roles']===['requester','vehicle_officer'] && $repo->audits===[],'Existing multi-role account cannot be changed or lose roles');
$repo->rows[20]['roles']=['requester'];
$service->changePrimaryRole($actor,20,1,'requester','requester');
checkAdmin($repo->rows[20]['roles']===['requester'] && $repo->rows[20]['auth_version']===1 && $repo->audits===[],'Saving unchanged role preserves version without audit');
$service->changePrimaryRole($actor,20,1,'requester','approver');
checkAdmin($repo->rows[20]['roles']===['approver'] && $repo->rows[20]['auth_version']===2,'Single role is replaced and session version bumps');
checkAdmin($repo->audits[0]['metadata']['before']['roles']===['requester'] && $repo->audits[0]['metadata']['after']['roles']===['approver'],'Single-role change audits old and new role values');
checkAdmin(adminReject(fn()=>$service->changePrimaryRole($actor,20,2,'requester','admin')),'Previous role absent from locked row is rejected');
checkAdmin(adminReject(fn()=>$service->changePrimaryRole($actor,20,1,'approver','admin')),'Stale primary-role version rejected');
checkAdmin(adminReject(fn()=>$service->changePrimaryRole($actor,20,2,'approver','super_admin')),'Unknown primary role rejected');
checkAdmin(adminReject(fn()=>$service->changeRoles($actor,10,1,['requester'])) && adminReject(fn()=>$service->changePrimaryRole($actor,10,1,'admin','requester')),'Self role changes denied even with another active Admin');
$service->changePrimaryRole($actor,11,1,'admin','requester');
checkAdmin($repo->rows[11]['roles']===['requester'] && $repo->rows[11]['auth_version']===2,'Admin can change another Admin primary role when not the last Admin');
$before=$repo->rows;$repo->failAudit=true;
checkAdmin(adminReject(fn()=>$service->changePrimaryRole($actor,20,2,'approver','requester'),RuntimeException::class) && $repo->rows===$before,'Primary role audit failure rolls back all changes');
[$repo,$service,$actor]=adminFixture();
$controller=new App\Controllers\AdminUserManagementController(null,$service);
$_POST=['_token'=>App\Core\Csrf::token(),'action'=>'primary_role','user_id'=>'20','auth_version'=>'1','previous_role'=>'requester','primary_role'=>'approver','roles'=>['admin']];
$controller->submit($actor);
checkAdmin($repo->rows[20]['roles']===['approver'],'Controller never trusts posted retained roles for primary changes');
$safeTarget=$service->historyTarget($actor,20);
checkAdmin(array_keys($safeTarget)===['id','username','display_name','created_at'],'History target exposes only required account fields');
checkAdmin(adminReject(fn()=>$service->historyTarget($requester,20),AuthorizationException::class),'Non-Admin cannot retrieve history target');
$historyRepo=new class implements App\Contracts\SystemLogRepository {
    public array $filters=[]; public bool $unavailable=false;
    public function search(App\Models\SystemLogFilter $filter):array {
        $this->filters[]=$filter;
        if($this->unavailable)throw new App\Core\SystemLogUnavailableException();
        return [['id'=>99,'user_id'=>42,'entity_type'=>'user','entity_id'=>'20','action'=>'admin.user.roles_changed','created_at'=>'2026-11-09 21:05:00','metadata'=>['before'=>['roles'=>['requester'],'active'=>true],'after'=>['roles'=>['approver','vehicle_officer'],'active'=>false],'password'=>'SECRET_MUST_NOT_RENDER']]];
    }
};
$logs=new App\Services\SystemLogService($historyRepo);
$controller=new App\Controllers\AdminUserManagementController(null,$service,$logs);
$_GET=['history'=>'20','history_page'=>'2'];ob_start();$controller->index($actor);$historyHtml=ob_get_clean();
$historyPanel=substr($historyHtml,(int)strpos($historyHtml,'<section id="user-history"'));
checkAdmin($historyRepo->filters[0]->targetUserId===20 && $historyRepo->filters[0]->page===2,'History uses target identity separately from actor and list pagination');
checkAdmin(str_contains($historyPanel,'10/11/2026 19:00') && str_contains($historyPanel,'10/11/2026 04:05') && str_contains($historyPanel,'#42'),'History shows persisted account creation date, event timestamp and actor ID');
checkAdmin(str_contains($historyPanel,e(App\Services\RoleLabels::label('requester'))) && str_contains($historyPanel,e(App\Services\RoleLabels::label('approver'))) && str_contains($historyPanel,e(App\Services\RoleLabels::label('vehicle_officer'))) && str_contains($historyPanel,e('ระงับบัญชี')) && !str_contains($historyPanel,'SECRET_MUST_NOT_RENDER'),'History renders safe old/new roles and status only');
checkAdmin(adminReject(fn()=>$logs->userHistory($requester,20),AuthorizationException::class),'Non-Admin cannot read account audit events');
$historyRepo->unavailable=true;ob_start();$controller->index($actor);$unavailableHtml=ob_get_clean();
checkAdmin(str_contains($unavailableHtml,'ต้องตรวจสิทธิ์ SELECT') && str_contains($unavailableHtml,'10/11/2026 19:00') && !str_contains($unavailableHtml,'10/11/2026 04:05'),'Missing log grant preserves account table and creation date without inventing audit history');
$calls=count($historyRepo->filters);$_GET=['history'=>'20 OR 1=1'];ob_start();$controller->index($actor);ob_end_clean();
checkAdmin(count($historyRepo->filters)===$calls && http_response_code()===422,'Invalid history identifier rejected before log access');
$_GET=[];ob_start();$controller->index($actor);ob_end_clean();
checkAdmin(count($historyRepo->filters)===$calls,'Normal account listing performs no audit reads');

[$driverRepo,$disabledService,$driverAdmin]=adminFixture();
$driverService=new AdminUserManagementService($driverRepo,new PasswordHasher(),true);
$driverController=new App\Controllers\AdminUserManagementController(null,$driverService);
$input=['login_type'=>'phone','phone'=>'+66 81-000-0000','title'=>'นาย','first_name'=>'ทดสอบ','last_name'=>'คนขับ','password'=>'offline-only-driver','password_confirmation'=>'offline-only-driver','role'=>'driver'];
checkAdmin(adminReject(fn()=>$disabledService->create($driverAdmin,$input),App\Core\AdminUsersUnavailableException::class),'Unified Driver creation fails closed without the grant capability');
foreach (['requester','driver','vehicle_officer','approver'] as $role) {
    checkAdmin(adminReject(fn()=>$driverService->create(new AuthenticatedPrincipal(20,1,[$role]),$input),AuthorizationException::class),$role.' cannot create a Driver account');
}
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,$input+['roles'=>['admin']])),'Unified account creation rejects forged roles');
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,array_replace($input,['phone'=>'invalid']))) && adminReject(fn()=>$driverService->create($driverAdmin,array_replace($input,['title'=>'ดร.']))),'Unified Driver form validates the shared phone and title');
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,array_replace($input,['password_confirmation'=>'mismatch']))),'Unified Driver form validates password confirmation');
$_POST=$input+['action'=>'create','_token'=>'invalid'];
ob_start();$driverController->submit($driverAdmin);ob_end_clean();
checkAdmin(http_response_code()===419 && count($driverRepo->rows)===3,'Driver creation POST requires CSRF before writing');
$driverRepo->beforeOperation=function()use($driverRepo):void{$driverRepo->rows[10]['auth_version']=2;};
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,$input),AuthorizationException::class) && $driverRepo->audits===[],'Admin is revalidated under the account transaction lock');
$driverRepo->beforeOperation=null;$driverRepo->failDriverLinkAudit=true;
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,$input),RuntimeException::class) && count($driverRepo->rows)===3 && $driverRepo->hashes===[] && $driverRepo->driverProfiles===[],'Failed driver-link audit rolls back account, profile, and role together');
$driverRepo->failDriverLinkAudit=false;
$_POST=$input+['action'=>'create','_token'=>App\Core\Csrf::token()];
$driverController->submit($driverAdmin);
$id=max(array_keys($driverRepo->rows));
$driver=$driverRepo->rows[$id];
checkAdmin(http_response_code()===303 && $driver['username']==='0810000000' && $driver['display_name']==='นาย ทดสอบ คนขับ' && $driver['nickname']===null,'Unified Admin form creates Driver and builds display name from title and name');
checkAdmin($driver['roles']===['driver'] && $driver['email']===null && $driver['is_active']===1,'Driver is active with only the Driver role and no email');
checkAdmin(count($driverRepo->driverProfiles)===1 && $driverRepo->driverProfiles[1]['user_id']===$id && preg_match('/\ASYS-[A-F0-9]{24}\z/',$driverRepo->driverProfiles[1]['staff_code'])===1 && $driverRepo->driverProfiles[1]['display_name']==='นาย ทดสอบ คนขับ' && $driverRepo->driverProfiles[1]['contact_phone']==='0810000000','Driver account and profile link transactionally with name-derived display and shared phone');
checkAdmin(password_verify($input['password'],$driverRepo->hashes[$id]) && password_get_info($driverRepo->hashes[$id])['algoName']==='argon2id','Driver password is stored as Argon2id');
checkAdmin($driverRepo->audits[0]===['actor'=>10,'action'=>'admin.user.created','target'=>$id,'metadata'=>['roles'=>['driver'],'source'=>'admin_user_management']] && $driverRepo->audits[1]['action']==='driver.account.linked','Unified Driver creation audits account and profile linkage without credentials');
checkAdmin(adminReject(fn()=>$driverService->create($driverAdmin,array_replace($input,['phone'=>'081 000 0000']))),'Equivalent phone numbers cannot create duplicate Driver login accounts');
$driverRepo->unlinkedDrivers['DRV-EXIST-001']=['id'=>7,'user_id'=>null,'staff_code'=>'DRV-EXIST-001','display_name'=>'ชื่อเดิมของพนักงาน','contact_phone'=>'0822222222','is_active'=>1,'created_by'=>20,'updated_by'=>20];
$preserveInput=array_replace($input,['phone'=>'0890000000','first_name'=>'ใหม่','last_name'=>'คนขับ']);
$newDriverId=$driverService->create($driverAdmin,$preserveInput);
checkAdmin($driverRepo->unlinkedDrivers['DRV-EXIST-001']['user_id']===null && $driverRepo->unlinkedDrivers['DRV-EXIST-001']['display_name']==='ชื่อเดิมของพนักงาน' && $driverRepo->rows[$newDriverId]['display_name']==='นาย ใหม่ คนขับ','Creating a Driver from title and name leaves existing unlinked personnel records unchanged');
checkAdmin(adminReject(fn()=>$driverService->changeRoles($driverAdmin,$id,1,['admin'])) && adminReject(fn()=>$driverService->changePrimaryRole($driverAdmin,$id,1,'driver','admin')),'A Driver account cannot be converted to a privileged role');
$driverService->changeStatus($driverAdmin,$id,1,false);
checkAdmin($driverRepo->rows[$id]['is_active']===0 && $driverRepo->rows[$id]['auth_version']===2,'Admin can deactivate Driver account and revoke prior sessions');
$_GET=['role'=>'driver'];ob_start();$driverController->index($driverAdmin);$driverHtml=ob_get_clean();
checkAdmin(str_contains($driverHtml,'data-login-type') && str_contains($driverHtml,'value="driver"') && !str_contains($driverHtml,'name="username"') && str_contains($driverHtml,'name="title"') && str_contains($driverHtml,'name="first_name"') && str_contains($driverHtml,'name="last_name"') && str_contains($driverHtml,'name="phone" type="tel"') && !str_contains($driverHtml,'name="staff_code"') && !str_contains($driverHtml,'name="nickname"') && !str_contains($driverHtml,'name="contact_phone"') && !str_contains($driverHtml,'data-driver-fields') && !str_contains($driverHtml,'สร้างบัญชีพนักงานขับรถ'),'Single account form uses title, first and last name, and phone without duplicate Driver-only inputs');
checkAdmin(strpos($driverHtml,'name="login_type"')<strpos($driverHtml,'name="email"') && strpos($driverHtml,'name="email"')<strpos($driverHtml,'name="title"') && strpos($driverHtml,'name="title"')<strpos($driverHtml,'name="first_name"') && strpos($driverHtml,'name="first_name"')<strpos($driverHtml,'name="last_name"') && strpos($driverHtml,'name="last_name"')<strpos($driverHtml,'name="password"') && strpos($driverHtml,'name="password"')<strpos($driverHtml,'name="password_confirmation"') && strpos($driverHtml,'name="password_confirmation"')<strpos($driverHtml,'name="role"') && !str_contains($driverHtml,'placeholder="อย่างน้อย 6 ตัวอักษร"') && str_contains($driverHtml,'placeholder="กรอกรหัสผ่าน"') && str_contains($driverHtml,'name="password" type="password" required minlength="6"'),'Create form follows the requested field order and keeps password validation without a minimum-length prompt');
checkAdmin(substr_count($driverHtml,'data-account-create')===1 && str_contains($driverHtml,'data-login-email-only') && str_contains($driverHtml,'data-login-phone-only'),'Single account form offers email/phone login choices');
checkAdmin(!isset((require dirname(__DIR__).'/routes/web.php')['GET /admin/driver-account-links'],(require dirname(__DIR__).'/routes/web.php')['POST /admin/driver-account-links']),'Separate driver-account-link routes are removed');
unset($_POST,$_GET);
echo 'PASS: ',$checks,' Admin user offline checks; no database connected.',PHP_EOL;
ob_end_flush();
