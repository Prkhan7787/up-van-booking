<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';

use App\Controllers\OfficerBookingController;
use App\Controllers\RequesterBookingController;
use App\Core\AuthorizationException;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\BookingRequestDeletionRepository;
use App\Modules\Booking\BookingRequestDeletionService;
use App\Modules\Booking\BookingState;
use App\Services\AuthorizationPolicy;

$checks=0;
function allStatusDeleteCheck(bool $condition,string $message):void
{
    global $checks;
    if(!$condition){fwrite(STDERR,'FAIL: '.$message.PHP_EOL);throw new RuntimeException($message);}
    $checks++;
}

final class BookingDeleteMemoryRepository implements BookingRequestDeletionRepository
{
    public array $requests=[],$assignments=[],$audits=[],$history=[],$events=[],$archives=[];
    public bool $failAudit=false;
    public function transaction(callable $operation):mixed
    {
        $before=[$this->requests,$this->assignments,$this->audits,$this->history,$this->events,$this->archives];
        try{return $operation();}
        catch(Throwable $error){[$this->requests,$this->assignments,$this->audits,$this->history,$this->events,$this->archives]=$before;throw $error;}
    }
    public function requestSnapshot(int $id):?array
    {
        $row=$this->requests[$id]??null;
        return $row!==null && empty($row['deleted_at'])?$row:null;
    }
    public function assignmentVehicleSnapshots(int $bookingId):array
    {
        $this->events[]=['assignment-snapshot',$bookingId];
        return array_map(static fn(array $row):array=>[
            'id'=>(int)$row['id'],'vehicle_id'=>(int)$row['vehicle_id'],'status'=>(string)$row['status'],
        ],array_values(array_filter($this->assignments,static fn(array $row):bool=>(int)$row['booking_request_id']===$bookingId)));
    }
    public function lockVehicle(int $vehicleId):?array{$this->events[]=['vehicle-lock',$vehicleId];return ['id'=>$vehicleId];}
    public function lockRequest(int $id,?int $ownerId):?array
    {
        $this->events[]=['request-lock',$id,$ownerId];$row=$this->requestSnapshot($id);
        return $row!==null && ($ownerId===null || (int)$row['requester_id']===$ownerId)?$row:null;
    }
    public function lockAssignments(int $bookingId):array
    {
        $this->events[]=['assignment-lock',$bookingId];
        return array_map(static fn(array $row):array=>$row+['starts_in_future'=>true,'driver_acknowledged_at'=>null,'actual_return_at'=>null],array_values(array_filter($this->assignments,static fn(array $row):bool=>(int)$row['booking_request_id']===$bookingId)));
    }
    public function hasPersonalArchive(int $bookingId,int $ownerId):bool{return isset($this->archives[$ownerId.':'.$bookingId]);}
    public function auditPersonalArchive(int $id,int $actorId,string $status,int $version,string $reason):void
    {
        if($this->failAudit)throw new RuntimeException('fixture audit failure');
        $this->archives[$actorId.':'.$id]=['actor'=>$actorId,'id'=>$id,'version'=>$version];
        $this->audits[]=['booking.request.personal_archived',$id,$actorId,'own',$status,$version,[],$reason];
        $this->events[]=['personal-archive',$id];
    }
    public function cancelActiveAssignment(int $assignmentId,int $actorId,string $reason):bool
    {
        foreach($this->assignments as $index=>$row){
            if((int)$row['id']!==$assignmentId)continue;
            if(($row['status']??null)!=='active'||empty($row['starts_in_future'])||!empty($row['driver_acknowledged_at'])||!empty($row['actual_return_at']))return false;
            $this->assignments[$index]['status']='cancelled';$this->assignments[$index]['cancelled_by']=$actorId;$this->assignments[$index]['cancellation_reason']=$reason;$this->events[]=['assignment-cancel',$assignmentId];return true;
        }
        return false;
    }
    public function softDelete(int $id,?int $ownerId,int $version,int $actorId,string $reason):bool
    {
        $row=$this->requests[$id]??null;
        if($row===null||!empty($row['deleted_at'])||(int)$row['version']!==$version||($ownerId!==null&&(int)$row['requester_id']!==$ownerId))return false;
        $this->requests[$id]['deleted_at']='fixture';$this->requests[$id]['deleted_by']=$actorId;$this->requests[$id]['deletion_reason']=$reason;$this->requests[$id]['version']=$version+1;$this->events[]=['request-delete',$id];return true;
    }
    public function auditDeletion(int $id,int $actorId,string $scope,string $status,int $version,array $cancelledAssignmentIds,string $reason):void
    {
        if($this->failAudit)throw new RuntimeException('fixture audit failure');
        $this->audits[]=['booking.request.deleted',$id,$actorId,$scope,$status,$version,$cancelledAssignmentIds,$reason];$this->events[]=['audit',$id];
    }
}

function deletionRow(int $id,string $status='submitted',int $requester=22,int $vehicle=14,int $version=5):array
{
    return ['id'=>$id,'requester_id'=>$requester,'requested_vehicle_id'=>$vehicle,'workflow_status'=>$status,'version'=>$version,'deleted_at'=>null];
}

$owner=new AuthenticatedPrincipal(22,1,['requester']);
$admin=new AuthenticatedPrincipal(23,1,['admin']);
$officer=new AuthenticatedPrincipal(24,1,['vehicle_officer']);
$driver=new AuthenticatedPrincipal(25,1,['driver']);
$policy=new AuthorizationPolicy();
foreach(['requester','vehicle_officer','approver','admin'] as $role){
    allStatusDeleteCheck($policy->allows([$role],'booking.request.delete_own'),'own-delete permission includes '.$role.' while SQL still enforces ownership');
}
allStatusDeleteCheck(!$policy->allows(['driver'],'booking.request.delete_own'),'unknown submitter role has no own-delete capability');

$repo=new BookingDeleteMemoryRepository();
$service=new BookingRequestDeletionService($repo);
foreach(BookingState::STATUSES as $index=>$status){
    $id=100+$index;$repo->requests[$id]=deletionRow($id,$status);
    $service->deleteOwn($owner,$id,5);
    allStatusDeleteCheck(!empty($repo->requests[$id]['deleted_at'])&&$repo->requests[$id]['workflow_status']===$status&&$repo->requests[$id]['version']===6,'owner soft delete accepts workflow state '.$status.' and preserves status/history');
}
allStatusDeleteCheck(count($repo->history)===0&&count($repo->audits)===count(BookingState::STATUSES),'soft delete appends audit but does not erase or rewrite existing status history');

$repo->requests[200]=deletionRow(200,'assigned');
$repo->assignments=[['id'=>901,'booking_request_id'=>200,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>true,'driver_acknowledged_at'=>null,'actual_return_at'=>null]];
$service->deleteOwn($owner,200,5);
allStatusDeleteCheck($repo->assignments[0]['status']==='cancelled'&&$repo->assignments[0]['cancelled_by']===22,'future unacknowledged assignment is cancelled under the same transaction before request tombstone');
allStatusDeleteCheck(end($repo->audits)[6]===[901]&&$repo->requests[200]['deleted_at']!==null,'assignment cancellation ID and deletion are audited together');

$repo->requests[201]=deletionRow(201,'assigned');
$repo->assignments[]=['id'=>902,'booking_request_id'=>201,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>false,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$result=$service->deleteOwn($owner,201,5);
allStatusDeleteCheck($result==='archived'&&$repo->requests[201]['deleted_at']===null&&$repo->assignments[1]['status']==='active'&&$repo->hasPersonalArchive(201,22),'owner personal archive leaves started request and active assignment operational');
allStatusDeleteCheck(end($repo->audits)[0]==='booking.request.personal_archived','personal archive is recorded as a distinct immutable audit action');
try{$service->deleteOwn($owner,201,5);$duplicateArchiveBlocked=false;}catch(DomainException $error){$duplicateArchiveBlocked=$error->getMessage()==='BOOKING_DELETE_CONFLICT';}
allStatusDeleteCheck($duplicateArchiveBlocked&&count(array_filter($repo->audits,static fn(array $a):bool=>$a[0]==='booking.request.personal_archived'&&$a[1]===201))===1,'duplicate stale archive submission does not append another event');

$repo->requests[202]=deletionRow(202,'assigned');
$repo->assignments[]=['id'=>903,'booking_request_id'=>202,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>true,'driver_acknowledged_at'=>'ack','actual_return_at'=>null];
$result=$service->deleteOwn($owner,202,5);
allStatusDeleteCheck($result==='archived'&&$repo->requests[202]['deleted_at']===null&&$repo->assignments[2]['status']==='active'&&$repo->hasPersonalArchive(202,22),"driver-acknowledged request is hidden only from the owner's list without cancelling the trip");

$repo->requests[211]=deletionRow(211,'assigned',vehicle:0);
$repo->assignments[]=['id'=>911,'booking_request_id'=>211,'vehicle_id'=>99,'status'=>'active','starts_in_future'=>false,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$result=$service->deleteOwn($owner,211,5);
allStatusDeleteCheck($result==='archived'&&$repo->requests[211]['deleted_at']===null&&$repo->assignments[3]['status']==='active','started assignment is archived despite a null/different requested vehicle and stays operational');

$repo->requests[212]=deletionRow(212,'assigned',vehicle:30);
$repo->assignments[]=['id'=>912,'booking_request_id'=>212,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>true,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$eventStart=count($repo->events);$service->deleteOwn($owner,212,5);
$lockEvents=array_values(array_filter(array_slice($repo->events,$eventStart),static fn(array $event):bool=>$event[0]==='vehicle-lock'));
allStatusDeleteCheck($repo->assignments[4]['status']==='cancelled'&&array_column($lockEvents,1)===[14,30],'future assignment on a different vehicle is cancelled only after locking both vehicles in sorted order');

$repo->requests[210]=deletionRow(210,'assigned');
$repo->assignments[]=['id'=>910,'booking_request_id'=>210,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>false,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$csrfController=new RequesterBookingController(null,true,null,null,$service);
$_SESSION=['csrf_token'=>'fixture-token'];$_POST=['_token'=>'fixture-token','booking_id'=>'210','booking_version'=>'5'];ob_start();
try{$csrfController->deleteOwnAllStatus($owner);$archiveEndpointStatus=http_response_code();$archiveEndpointBody=(string)ob_get_contents();}
finally{ob_end_clean();}
allStatusDeleteCheck($archiveEndpointStatus===200&&str_contains($archiveEndpointBody,'"status":"archived"'),'owner delete endpoint returns a distinct personal-archive result');
allStatusDeleteCheck($repo->requests[210]['deleted_at']===null&&$repo->assignments[5]['status']==='active','archive endpoint preserves the active booking and assignment records');

$repo->requests[209]=deletionRow(209,'assigned');
$repo->assignments[]=['id'=>909,'booking_request_id'=>209,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>false,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
try{$service->deleteAny($admin,209,5);$staffInProgressRejected=false;}catch(DomainException $error){$staffInProgressRejected=$error->getMessage()==='BOOKING_DELETE_ASSIGNMENT_IN_PROGRESS';}
allStatusDeleteCheck($staffInProgressRejected&&$repo->requests[209]['deleted_at']===null&&$repo->assignments[6]['status']==='active','staff delete remains blocked from hiding an in-progress operation');

$repo->requests[203]=deletionRow(203,'completed');
$repo->assignments[]=['id'=>904,'booking_request_id'=>203,'vehicle_id'=>14,'status'=>'completed','starts_in_future'=>false,'driver_acknowledged_at'=>'ack','actual_return_at'=>'returned'];
$service->deleteOwn($owner,203,5);
allStatusDeleteCheck($repo->assignments[7]['status']==='completed'&&!empty($repo->requests[203]['deleted_at']),'completed assignment history remains intact when its request is soft-deleted');

$repo->requests[204]=deletionRow(204,'pending_approval');
$repo->assignments[]=['id'=>905,'booking_request_id'=>204,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>true,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$repo->failAudit=true;
try{$service->deleteOwn($owner,204,5);$auditFailed=false;}catch(RuntimeException){$auditFailed=true;}
$repo->failAudit=false;
allStatusDeleteCheck($auditFailed&&$repo->requests[204]['deleted_at']===null&&$repo->assignments[8]['status']==='active','audit failure rolls back both assignment cancellation and tombstone');

$repo->requests[213]=deletionRow(213,'assigned',vehicle:30);
$assignmentOffset=count($repo->assignments);
$repo->assignments[]=['id'=>913,'booking_request_id'=>213,'vehicle_id'=>14,'status'=>'active','starts_in_future'=>true,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$repo->assignments[]=['id'=>914,'booking_request_id'=>213,'vehicle_id'=>99,'status'=>'active','starts_in_future'=>false,'driver_acknowledged_at'=>null,'actual_return_at'=>null];
$archiveWithMixedAssignments=$service->deleteOwn($owner,213,5);
$mixedAssignments=array_slice($repo->assignments,$assignmentOffset);
allStatusDeleteCheck($archiveWithMixedAssignments==='archived'&&array_column($mixedAssignments,'status')===['active','active'],'personal archive preserves all assignments and never cancels a future assignment before discovering another active trip');

$repo->requests[205]=deletionRow(205,'submitted',requester:77);
try{$service->deleteOwn($owner,205,5);$wrongOwner=false;}catch(AuthorizationException){$wrongOwner=true;}
allStatusDeleteCheck($wrongOwner&&$repo->requests[205]['deleted_at']===null,'owner delete cannot cross requester principal');
try{$service->deleteOwn($driver,205,5);$roleDenied=false;}catch(AuthorizationException){$roleDenied=true;}
allStatusDeleteCheck($roleDenied,'RBAC rejects role without own-delete permission');

$repo->requests[206]=deletionRow(206,'cancelled',requester:77);
$service->deleteAny($admin,206,5);
allStatusDeleteCheck(!empty($repo->requests[206]['deleted_at'])&&end($repo->audits)[3]==='staff','authorized staff can delete any workflow state with staff audit scope');
try{$service->deleteAny($owner,206,5);$staffDenied=false;}catch(AuthorizationException){$staffDenied=true;}
allStatusDeleteCheck($staffDenied,'requester cannot invoke staff delete-any operation');

$repo->requests[207]=deletionRow(207,'under_review');
$csrfController=new RequesterBookingController(null,true,null,null,$service);
$invoke=static function(RequesterBookingController $controller,array $post)use($owner):int{
    $_SESSION=['csrf_token'=>'fixture-token'];$_POST=$post;ob_start();
    try{$controller->deleteOwnAllStatus($owner);return http_response_code();}
    finally{ob_end_clean();}
};
$post=['_token'=>'wrong','booking_id'=>'207','booking_version'=>'5'];
allStatusDeleteCheck($invoke($csrfController,$post)===419&&$repo->requests[207]['deleted_at']===null,'owner endpoint requires CSRF before any mutation');
$post['_token']='fixture-token';
allStatusDeleteCheck($invoke($csrfController,$post)===200&&!empty($repo->requests[207]['deleted_at']),'owner endpoint returns success only after the in-memory transaction completes');

$repo->requests[208]=deletionRow(208,'closed_rejected',requester:88);
$staffController=new OfficerBookingController(null,null,null,$service);
$_SESSION=['csrf_token'=>'fixture-token'];$_POST=['_token'=>'fixture-token','booking_id'=>'208','booking_version'=>'5'];ob_start();
try{$staffController->delete($admin);}finally{ob_end_clean();}
allStatusDeleteCheck(http_response_code()===200&&!empty($repo->requests[208]['deleted_at']),'staff route uses the all-status service when its capability is injected');

$plan=App\Database\BookingRequestDeletionGrantPlan::runtimeAllowance();
allStatusDeleteCheck($plan['tables']['vehicle_assignments']['UPDATE']===['status','cancelled_at','cancelled_by','cancellation_reason','updated_by'],'proposed DB allowance is limited to assignment cancellation columns');
$sql=App\Database\BookingRequestDeletionGrantPlan::supplementalSql();
allStatusDeleteCheck($sql===[
    "GRANT SELECT (`driver_acknowledged_at`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT SELECT (`actual_return_at`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT UPDATE (`status`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT UPDATE (`cancelled_at`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT UPDATE (`cancelled_by`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT UPDATE (`cancellation_reason`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
    "GRANT UPDATE (`updated_by`) ON `up_van_booking_test`.`vehicle_assignments` TO 'up_van_auth_test'@'127.0.0.1'",
],'test-only grant delta uses individual statements for each required column read and assignment update');
$repoSource=file_get_contents(dirname(__DIR__).'/app/Repositories/PdoBookingRequestDeletionRepository.php');
allStatusDeleteCheck(str_contains($repoSource,"starts_at > UTC_TIMESTAMP(6)")&&str_contains($repoSource,'driver_acknowledged_at IS NULL')&&str_contains($repoSource,'actual_return_at IS NULL'),'SQL conditional update protects in-progress or acknowledged trips against races');
allStatusDeleteCheck(str_contains($repoSource,'deleted_at IS NULL')&&str_contains($repoSource,'version=:version'),'soft-delete SQL retains tombstone and optimistic version guards');

$statuses=BookingState::STATUSES;
$myRows=array_map(static fn(string $status,int $index):array=>[
    'id'=>300+$index,'request_number'=>'R-'.(300+$index),'destination'=>'fixture','workflow_status'=>$status,
    'version'=>1,'submitted_at'=>null,'notified_outcome'=>null,
],$statuses,array_keys($statuses));
$rows=$myRows;$csrfToken='fixture-token';$allStatusDeleteEnabled=true;$canDeleteOwnRequest=true;$canDeleteOwnSubmitted=false;
$submittedDeleteEnabled=false;$deletableSubmittedIds=[];$page=1;
ob_start();require dirname(__DIR__).'/app/Views/booking/my-requests.php';$myRequestsHtml=ob_get_clean();
allStatusDeleteCheck(substr_count($myRequestsHtml,'action="/my/booking-requests/delete-all-status"')===count($statuses),'My Requests view renders the owner-scoped action for every known workflow status');

$rows=array_map(static fn(string $status,int $index):array=>[
    'id'=>400+$index,'request_number'=>'R-'.(400+$index),'destination'=>'fixture','workflow_status'=>$status,
    'version'=>1,'submitted_at'=>null,
],$statuses,array_keys($statuses));
$listTitle='คำขอของฉัน';$listPath='/bookings';$hasNext=false;$canDeleteOwnDraft=true;$draftDeleteEnabled=false;
ob_start();require dirname(__DIR__).'/app/Views/booking/mine.php';$mineHtml=ob_get_clean();
allStatusDeleteCheck(substr_count($mineHtml,'action="/my/booking-requests/delete-all-status"')===count($statuses),'requester list renders the all-status owner action for every known state when gated on');

$workspaceRoles=['admin'];$canDelete=true;$allStatusDeleteCsrf=$csrfToken;$deleteEnabled=false;$deleteCsrf='';$canRecall=false;$recallEnabled=false;$recallCsrf='';
$rows=array_map(static fn(string $status,int $index):array=>[
    'id'=>500+$index,'version'=>1,'request_number'=>'R-'.(500+$index),'requester_name'=>'fixture','requester_username'=>'fixture',
    'destination'=>'fixture','workflow_status'=>$status,'submitted_at'=>null,'notified_outcome'=>null,
],$statuses,array_keys($statuses));
ob_start();require dirname(__DIR__).'/app/Views/officer/booking-requests.php';$officerHtml=ob_get_clean();
allStatusDeleteCheck(substr_count($officerHtml,'action="/officer/booking-requests/delete"')===count($statuses),'staff list renders the staff-only action for every known workflow status when gated on');

foreach(['สถานะคำร้อง','ใช้รถไปที่ไหน','วันที่ส่งคำร้อง','ผลการแจ้ง','ดูรายละเอียด','ลบคำร้อง'] as $sharedLabel){
    allStatusDeleteCheck(str_contains($myRequestsHtml,$sharedLabel)&&str_contains($officerHtml,$sharedLabel),'same list concepts share the label '.$sharedLabel);
}
allStatusDeleteCheck(str_contains($myRequestsHtml,'ยังไม่แจ้งผล')&&str_contains($officerHtml,'ยังไม่แจ้งผล'),'unnotified result text is consistent across both pages');
foreach(['ฉบับร่าง','รอตรวจสอบ','อนุมัติแล้ว','ไม่อนุมัติ','ยกเลิก'] as $sharedStatus){
    allStatusDeleteCheck(str_contains($myRequestsHtml,$sharedStatus)&&str_contains($officerHtml,$sharedStatus),'workflow label matches on both pages: '.$sharedStatus);
}
$sharedDeleteButtonClass='inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg bg-red-600 px-3 font-bold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-60';
allStatusDeleteCheck(str_contains($myRequestsHtml,$sharedDeleteButtonClass)&&str_contains($officerHtml,$sharedDeleteButtonClass),'delete buttons use matching color, size and alignment styles');
allStatusDeleteCheck(str_contains($myRequestsHtml,'min-w-[960px]')&&str_contains($officerHtml,'min-w-[1160px]')&&str_contains($myRequestsHtml,'overflow-x-auto')&&str_contains($officerHtml,'overflow-x-auto'),'tables keep distinct column counts and horizontal scroll containers');

$js=file_get_contents(dirname(__DIR__).'/public/assets/app.js');
allStatusDeleteCheck(str_contains($js,"[data-booking-delete-button]")&&str_contains($js,'window.Swal.fire'),'all-status buttons use the existing SweetAlert confirmation handler');
echo "PASS: {$checks} all-status deletion offline checks; memory repository only, no database connection or live request writes.\n";
