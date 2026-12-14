<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';

use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\RequesterDraftRepository;
use App\Modules\Booking\RequesterDraftService;

$checks=0;
function draftDeleteCheck(bool $condition,string $message):void
{
    global $checks;
    if(!$condition){fwrite(STDERR,'FAIL: '.$message.PHP_EOL);throw new RuntimeException($message);}
    $checks++;
}
final class RequesterDraftDeleteMemory implements RequesterDraftRepository
{
    public array $rows=[],$audits=[],$history=[];
    public bool $assigned=false,$failAudit=false;
    public array $assignedIds=[];
    public function transaction(callable $operation):mixed
    {
        $before=[$this->rows,$this->audits,$this->history];
        try{return $operation();}
        catch(Throwable $error){[$this->rows,$this->audits,$this->history]=$before;throw $error;}
    }
    public function listOwn(int $ownerId,int $limit,int $offset):array{return [];}
    public function listAll(int $limit,int $offset):array{return [];}
    public function find(int $id):?array{return $this->rows[$id]??null;}
    public function findOwned(int $id,int $ownerId):?array{return null;}
    public function lock(int $id):?array{return $this->find($id);}
    public function lockOwned(int $id,int $ownerId):?array
    {
        $row=$this->rows[$id]??null;
        return $row!==null && (int)$row['requester_id']===$ownerId && empty($row['deleted_at']) ? $row : null;
    }
    public function insert(int $ownerId,array $fields):int{throw new LogicException('not used');}
    public function update(int $id,int $ownerId,int $expectedVersion,array $fields):bool{return false;}
    public function hasBlockingBookingAssignment(int $id):bool{return $this->assigned;}
    public function hasAnyBookingAssignment(int $id):bool{return $this->assigned||isset($this->assignedIds[$id]);}
    public function eligibleSubmittedDeletionIds(int $ownerId,array $ids):array
    {
        return array_values(array_filter($ids,function(int $id)use($ownerId):bool {
            $row=$this->rows[$id]??null;
            return $row!==null && (int)$row['requester_id']===$ownerId && $row['workflow_status']==='submitted'
                && (int)($row['updated_by']??0)===$ownerId && empty($row['deleted_at']) && !$this->hasAnyBookingAssignment($id);
        }));
    }
    public function softDeleteDraft(int $id,int $ownerId,int $expectedVersion):bool
    {
        $row=$this->rows[$id]??null;
        if($row===null||(int)$row['requester_id']!==$ownerId||$row['workflow_status']!=='draft'||(int)$row['version']!==$expectedVersion||!empty($row['deleted_at']))return false;
        $this->rows[$id]['deleted_at']='synthetic-time';
        $this->rows[$id]['deleted_by']=$ownerId;
        $this->rows[$id]['deletion_reason']=App\Database\BookingSoftDelete::REQUESTER_DRAFT_REASON;
        $this->rows[$id]['version']=$expectedVersion+1;
        return true;
    }
    public function softDeleteSubmitted(int $id,int $ownerId,int $expectedVersion):bool
    {
        $row=$this->rows[$id]??null;
        if($row===null||(int)$row['requester_id']!==$ownerId||$row['workflow_status']!=='submitted'||(int)$row['version']!==$expectedVersion||(int)($row['updated_by']??0)!==$ownerId||!empty($row['deleted_at']))return false;
        $this->rows[$id]['deleted_at']='synthetic-time';
        $this->rows[$id]['deleted_by']=$ownerId;
        $this->rows[$id]['deletion_reason']=App\Database\BookingSoftDelete::REQUESTER_SUBMITTED_REASON;
        $this->rows[$id]['updated_by']=$ownerId;
        $this->rows[$id]['version']=$expectedVersion+1;
        return true;
    }
    public function appendDraftHistory(int $id,int $actorId,int $version):void{$this->history[]=[$id,$actorId,$version];}
    public function auditDraft(string $action,int $id,int $actorId,int $version,array $metadata=[]):void
    {
        if($this->failAudit)throw new RuntimeException('synthetic audit failure');
        $this->audits[]=[$action,$id,$actorId,$version,$metadata];
    }
}
function draftDeleteCall(App\Controllers\RequesterBookingController $controller,AuthenticatedPrincipal $actor,array $post):array
{
    $_SESSION=['csrf_token'=>'draft-token'];$_POST=$post;
    ob_start();
    try{$controller->deleteDraft($actor);$body=ob_get_clean();return [http_response_code(),json_decode($body,true)];}
    catch(Throwable $error){ob_end_clean();throw $error;}
}
function submittedDeleteCall(App\Controllers\RequesterBookingController $controller,AuthenticatedPrincipal $actor,array $post):array
{
    $_SESSION=['csrf_token'=>'draft-token'];$_POST=$post;
    ob_start();
    try{$controller->deleteSubmittedRequest($actor);$body=ob_get_clean();return [http_response_code(),json_decode($body,true)];}
    catch(Throwable $error){ob_end_clean();throw $error;}
}
$owner=new AuthenticatedPrincipal(22,1,['requester']);
$other=new AuthenticatedPrincipal(23,1,['requester']);
$officer=new AuthenticatedPrincipal(24,1,['vehicle_officer']);
$admin=new AuthenticatedPrincipal(25,1,['admin']);
$repo=new RequesterDraftDeleteMemory();
$repo->rows[7]=['id'=>7,'requester_id'=>22,'workflow_status'=>'draft','version'=>4,'deleted_at'=>null];
$repo->rows[8]=['id'=>8,'requester_id'=>23,'workflow_status'=>'draft','version'=>2,'deleted_at'=>null];
$repo->history=[[7,22,1]];
$service=new RequesterDraftService($repo);
$controller=new App\Controllers\RequesterBookingController($service);

$routes=require dirname(__DIR__).'/routes/web.php';
$policy=new App\Services\AuthorizationPolicy();
$ownDeleteRoles=['requester','vehicle_officer','approver','admin','driver'];
draftDeleteCheck(array_reduce($ownDeleteRoles,static fn(bool $allowed,string $role):bool=>$allowed&&$policy->allows([$role],'booking.draft.delete_own'),true)
    && !$policy->allows(['unknown'],'booking.draft.delete_own'),
    'own-draft delete permission covers assigned roles while rejecting unknown roles');
draftDeleteCheck(($routes['POST /bookings/draft/delete'][2]??null)==='booking.draft.delete_own','draft delete uses a dedicated POST route permission');
$gateNames=['TEST_AUTH_EXECUTION_APPROVED','TEST_DB_EXECUTION_APPROVED','TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED','TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE'];
$savedGates=[];foreach($gateNames as $key)$savedGates[$key]=getenv($key);
putenv('TEST_AUTH_EXECUTION_APPROVED=true');putenv('TEST_DB_EXECUTION_APPROVED=false');putenv('TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED=true');putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=true');
draftDeleteCheck(!BookingRuntimeFeature::requesterDraftDeleteEnabled(),'requester draft deletion stays closed when DB write gate is closed');
putenv('TEST_DB_EXECUTION_APPROVED=true');putenv('TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED=false');
draftDeleteCheck(!BookingRuntimeFeature::requesterDraftDeleteEnabled(),'requester draft deletion requires its dedicated opt-in gate');
putenv('TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED=true');putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=false');
draftDeleteCheck(!BookingRuntimeFeature::requesterDraftDeleteEnabled(),'requester draft deletion requires the existing schema-active gate');
putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=true');
draftDeleteCheck(BookingRuntimeFeature::requesterDraftDeleteEnabled(),'requester draft deletion opens only when all effective switches are true');
foreach($savedGates as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
$submittedPermission=array_reduce($ownDeleteRoles,static fn(bool $allowed,string $role):bool=>$allowed&&$policy->allows([$role],'booking.submitted.delete_own'),true)
    && !$policy->allows(['unknown'],'booking.submitted.delete_own');
draftDeleteCheck(($routes['POST /my/booking-requests/delete'][2]??null)==='booking.submitted.delete_own'&&$submittedPermission,'submitted own-delete has a dedicated role-aware permission and POST route');
$submittedGateNames=['TEST_AUTH_EXECUTION_APPROVED','TEST_DB_EXECUTION_APPROVED','TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED','TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE'];
$savedSubmittedGates=[];foreach($submittedGateNames as $key)$savedSubmittedGates[$key]=getenv($key);
putenv('TEST_AUTH_EXECUTION_APPROVED=true');putenv('TEST_DB_EXECUTION_APPROVED=false');putenv('TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED=true');putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=true');
draftDeleteCheck(!BookingRuntimeFeature::requesterSubmittedDeleteEnabled(),'submitted deletion stays closed when the DB write gate is closed');
putenv('TEST_DB_EXECUTION_APPROVED=true');putenv('TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED=false');
draftDeleteCheck(!BookingRuntimeFeature::requesterSubmittedDeleteEnabled(),'submitted deletion requires its dedicated gate');
putenv('TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED=true');putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=false');
draftDeleteCheck(!BookingRuntimeFeature::requesterSubmittedDeleteEnabled(),'submitted deletion requires the schema-active gate');
putenv('TEST_BOOKING_SOFT_DELETE_SCHEMA_ACTIVE=true');
draftDeleteCheck(BookingRuntimeFeature::requesterSubmittedDeleteEnabled(),'submitted deletion opens only when every required gate is true');
foreach($savedSubmittedGates as $key=>$value){if($value===false)putenv($key);else putenv($key.'='.$value);}
$myRequestsSource=file_get_contents(dirname(__DIR__).'/app/Views/booking/my-requests.php');
draftDeleteCheck(str_contains($myRequestsSource,'ลบคำร้อง')&&str_contains($myRequestsSource,'deletableSubmittedIds')&&str_contains($myRequestsSource,'/my/booking-requests/delete'),'my-requests UI gates submitted delete controls by server-computed row eligibility');

$badCsrf=draftDeleteCall($controller,$owner,['booking_id'=>'7','booking_version'=>'4','_token'=>'bad']);
draftDeleteCheck($badCsrf[0]===419&&empty($repo->rows[7]['deleted_at']),'CSRF rejection leaves the draft untouched');
$denied=draftDeleteCall($controller,$officer,['booking_id'=>'7','booking_version'=>'4','_token'=>'draft-token']);
draftDeleteCheck($denied[0]===403&&empty($repo->rows[7]['deleted_at']),'officer role cannot delete another user draft through the own-scoped route');
$notOwner=draftDeleteCall($controller,$owner,['booking_id'=>'8','booking_version'=>'2','_token'=>'draft-token']);
draftDeleteCheck($notOwner[0]===403&&empty($repo->rows[8]['deleted_at']),'owner id is enforced from the server principal');
$stale=draftDeleteCall($controller,$owner,['booking_id'=>'7','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($stale[0]===409&&empty($repo->rows[7]['deleted_at']),'stale expected version is rejected');
$repo->rows[7]['workflow_status']='submitted';
$wrongStatus=draftDeleteCall($controller,$owner,['booking_id'=>'7','booking_version'=>'4','_token'=>'draft-token']);
draftDeleteCheck($wrongStatus[0]===409&&empty($repo->rows[7]['deleted_at']),'database draft delete rejects non-draft status');
$repo->rows[7]['workflow_status']='draft';$repo->assigned=true;
$assigned=draftDeleteCall($controller,$owner,['booking_id'=>'7','booking_version'=>'4','_token'=>'draft-token']);
draftDeleteCheck($assigned[0]===409&&empty($repo->rows[7]['deleted_at']),'assignment guard prevents deleting an assigned request');
unset($repo->assignedIds[9]);$repo->assigned=false;$repo->failAudit=true;
try{$service->deleteOwnDraft($owner,7,4);$auditFailed=false;}catch(RuntimeException){$auditFailed=true;}
draftDeleteCheck($auditFailed&&empty($repo->rows[7]['deleted_at'])&&$repo->rows[7]['version']===4,'audit failure rolls back the soft delete in the transaction');
$repo->failAudit=false;
$success=draftDeleteCall($controller,$owner,['booking_id'=>'7','booking_version'=>'4','_token'=>'draft-token']);
draftDeleteCheck($success[0]===200&&$success[1]['status']==='deleted','authorized requester can delete their own draft');
draftDeleteCheck($repo->rows[7]['workflow_status']==='draft'&&$repo->rows[7]['deleted_by']===22&&$repo->rows[7]['version']===5&&$repo->rows[7]['deletion_reason']==='requester_draft_removal','draft is soft-deleted and versioned without rewriting workflow history');
draftDeleteCheck(count($repo->history)===1&&$repo->audits===[['booking.requester_draft.deleted',7,22,5,['from_status'=>'draft','reason'=>'requester_draft_removal','expected_version'=>4]]],'soft delete retains status history and appends an allowlisted audit event');

$repo->rows[9]=['id'=>9,'requester_id'=>22,'workflow_status'=>'submitted','version'=>3,'updated_by'=>22,'deleted_at'=>null];
$repo->rows[10]=['id'=>10,'requester_id'=>23,'workflow_status'=>'submitted','version'=>3,'updated_by'=>23,'deleted_at'=>null];
$repo->rows[11]=['id'=>11,'requester_id'=>22,'workflow_status'=>'submitted','version'=>3,'updated_by'=>22,'deleted_at'=>null];
$repo->assignedIds[11]=true;
$repo->history[]=[9,22,2];$historyBefore=$repo->history;
draftDeleteCheck($service->eligibleOwnSubmittedDeletionIds($owner,[$repo->rows[9],$repo->rows[10],$repo->rows[11]])===[9],'only own submitted requests unchanged by officers and without assignments are eligible');
$badSubmittedCsrf=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'3','_token'=>'bad']);
draftDeleteCheck($badSubmittedCsrf[0]===419&&empty($repo->rows[9]['deleted_at']),'submitted delete CSRF rejection leaves request untouched');
$deniedSubmitted=submittedDeleteCall($controller,$officer,['booking_id'=>'9','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($deniedSubmitted[0]===403&&empty($repo->rows[9]['deleted_at']),'officer role cannot delete another user request through the own-scoped route');
$notOwnerSubmitted=submittedDeleteCall($controller,$owner,['booking_id'=>'10','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($notOwnerSubmitted[0]===403&&empty($repo->rows[10]['deleted_at']),'submitted delete enforces principal ownership');
$staleSubmitted=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'2','_token'=>'draft-token']);
draftDeleteCheck($staleSubmitted[0]===409&&empty($repo->rows[9]['deleted_at']),'submitted delete rejects stale expected version');
$repo->rows[9]['workflow_status']='under_review';
$laterSubmitted=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($laterSubmitted[0]===409&&empty($repo->rows[9]['deleted_at']),'requester cannot delete after workflow leaves submitted');
$repo->rows[9]['workflow_status']='submitted';$repo->rows[9]['updated_by']=24;
$officerEdited=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($officerEdited[0]===409&&empty($repo->rows[9]['deleted_at']),'officer edit marker blocks requester delete while status remains submitted');
$repo->rows[9]['updated_by']=22;$repo->assignedIds[9]=true;
$assignedSubmitted=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($assignedSubmitted[0]===409&&empty($repo->rows[9]['deleted_at']),'any existing assignment blocks requester submitted delete');
unset($repo->assignedIds[9]);$repo->assigned=false;$repo->failAudit=true;
try{$service->deleteOwnSubmittedRequest($owner,9,3);$submittedAuditFailed=false;}catch(RuntimeException){$submittedAuditFailed=true;}
draftDeleteCheck($submittedAuditFailed&&empty($repo->rows[9]['deleted_at'])&&$repo->rows[9]['version']===3&&$repo->history===$historyBefore,'audit failure rolls back submitted soft delete atomically');
$repo->failAudit=false;
$successSubmitted=submittedDeleteCall($controller,$owner,['booking_id'=>'9','booking_version'=>'3','_token'=>'draft-token']);
draftDeleteCheck($successSubmitted[0]===200&&$successSubmitted[1]['status']==='deleted','eligible requester can soft-delete own submitted request');
draftDeleteCheck($repo->rows[9]['workflow_status']==='submitted'&&$repo->rows[9]['deleted_by']===22&&$repo->rows[9]['version']===4&&$repo->rows[9]['deletion_reason']==='requester_submitted_removal'&&!array_key_exists('cancelled_at',$repo->rows[9]),'submitted delete preserves workflow status and cancellation fields while recording tombstone');
draftDeleteCheck($repo->history===$historyBefore&&end($repo->audits)===['booking.requester_submitted.deleted',9,22,4,['from_status'=>'submitted','reason'=>'requester_submitted_removal','expected_version'=>3]],'submitted soft delete preserves status history and atomically appends requester audit');

$source=file_get_contents(dirname(__DIR__).'/app/Repositories/PdoRequesterDraftRepository.php');
draftDeleteCheck(str_contains($source,"WHERE id=:id AND requester_id=:owner AND workflow_status='draft' AND version=:expected AND deleted_at IS NULL")&&str_contains($source,'SET deleted_at=UTC_TIMESTAMP(6), deleted_by=:deleted_by, deletion_reason=:reason, updated_by=:updated_by, version=version+1'),'PDO update is prepared, owner-scoped, status-scoped and version-checked');
draftDeleteCheck(str_contains($source,"'id, requester_id, workflow_status, version, updated_by'")&&str_contains($source,'FOR UPDATE')&&str_contains($source,"workflow_status='submitted' AND version=:expected AND updated_by=:owner_updated AND deleted_at IS NULL"),'submitted delete locks owner row and rechecks officer-edit marker, status, version and tombstone');
draftDeleteCheck(str_contains($source,'NOT EXISTS (SELECT 1 FROM vehicle_assignments va WHERE va.booking_request_id=b.id)')&&str_contains($source,'booking.requester_submitted.deleted'),'submitted eligibility excludes any assignment and uses an allowlisted audit action');
$submittedGrant=\App\Database\RequesterSubmittedDeletionGrantPlan::rules();
$draftGrant=\App\Database\RequesterDraftDeletionGrantPlan::rules();
draftDeleteCheck(in_array('updated_by',$submittedGrant['tables']['booking_requests']['SELECT']??[],true)
    && ($submittedGrant['tables']['booking_requests']['UPDATE']??[])===($draftGrant['tables']['booking_requests']['UPDATE']??[])
    && \App\Database\RequesterSubmittedDeletionGrantPlan::supplementalSql()==="GRANT SELECT (updated_by) ON up_van_booking_test.booking_requests TO 'up_van_auth_test'@'127.0.0.1'",
    'submitted capability proposes only the required updated_by column read grant beyond existing Draft soft-delete grants');
$submittedDeleteStart=strpos($source,'public function softDeleteSubmitted');
$submittedDeleteEnd=strpos($source,'public function appendDraftHistory',$submittedDeleteStart===false?0:$submittedDeleteStart);
$submittedDeleteSql=$submittedDeleteStart===false||$submittedDeleteEnd===false?'':substr($source,$submittedDeleteStart,$submittedDeleteEnd-$submittedDeleteStart);
draftDeleteCheck(!str_contains($submittedDeleteSql,'cancelled_')&&!str_contains($submittedDeleteSql,'SET workflow_status')&&str_contains($submittedDeleteSql,'deleted_at=UTC_TIMESTAMP(6)'),'submitted removal changes tombstone fields only and leaves cancellation/status history untouched');
$submissionSource=file_get_contents(dirname(__DIR__).'/app/Repositories/PdoBookingSubmissionRepository.php');
$controllerSource=file_get_contents(dirname(__DIR__).'/app/Controllers/RequesterBookingController.php');
$indexStart=strpos($controllerSource,'public function index(');
$deleteDraftStart=strpos($controllerSource,'public function deleteDraft(',$indexStart===false?0:$indexStart);
$indexSource=$indexStart===false||$deleteDraftStart===false?'':substr($controllerSource,$indexStart,$deleteDraftStart-$indexStart);
draftDeleteCheck(!str_contains($indexSource,"header('Location:")&&str_contains($indexSource,'$this->reader()')&&str_contains($indexSource,"View::renderWithWorkspaceLayout('booking/mine'"),
    'requester booking list reaches the database Draft list instead of redirecting to submitted requests');
$savedAuthGate=getenv('TEST_AUTH_EXECUTION_APPROVED');
putenv('TEST_AUTH_EXECUTION_APPROVED=false');
$_GET=[];http_response_code(200);ob_start();
(new App\Controllers\RequesterBookingController(null,true))->index($owner);
$closedDraftListHtml=ob_get_clean();$closedDraftListStatus=http_response_code();
if($savedAuthGate===false)putenv('TEST_AUTH_EXECUTION_APPROVED');else putenv('TEST_AUTH_EXECUTION_APPROVED='.$savedAuthGate);
draftDeleteCheck($closedDraftListStatus===503,
    'database Draft list fails closed as unavailable without redirecting or opening a DB connection when read gate is closed');
$detailStart=strpos($controllerSource,'public function detail(');
$documentStart=strpos($controllerSource,'public function document(',$detailStart===false?0:$detailStart);
$detailSource=$detailStart===false||$documentStart===false?'':substr($controllerSource,$detailStart,$documentStart-$detailStart);
$detailRead=strpos($detailSource,'$row=$drafts->detail($actor,$id)');
$detailRedirect=strpos($detailSource,"header('Location: /my/booking-requests/detail?id='");
draftDeleteCheck($detailRead!==false&&$detailRedirect!==false&&$detailRead<$detailRedirect
    &&str_contains($detailSource,'$row[\'workflow_status\'] !== \'draft\''),
    'submitted detail redirects only after an owner-scoped read while Draft detail stays in the Draft UI');
$documentEnd=strpos($controllerSource,'private function unavailable(',$documentStart===false?0:$documentStart);
$documentSource=$documentStart===false||$documentEnd===false?'':substr($controllerSource,$documentStart,$documentEnd-$documentStart);
$documentRead=strpos($documentSource,'$row=$drafts->detail($actor,$id)');
$documentRedirect=strpos($documentSource,"header('Location: /my/booking-requests/detail?id='");
draftDeleteCheck($documentRead!==false&&$documentRedirect!==false&&$documentRead<$documentRedirect
    &&str_contains($documentSource,'$row[\'workflow_status\'] !== \'draft\''),
    'Draft document remains reachable and non-Draft documents route only after owner-scoped lookup');
$editStart=strpos($submissionSource,'public function officerEditSnapshot');
$editEnd=strpos($submissionSource,'public function auditOfficerEdit',$editStart===false?0:$editStart);
$officerEditSource=$editStart===false||$editEnd===false?'':substr($submissionSource,$editStart,$editEnd-$editStart);
draftDeleteCheck(str_contains($officerEditSource,'officerEditSnapshot')&&str_contains($officerEditSource,'lockOfficerEditableRequest')
    &&str_contains($officerEditSource,'saveOfficerEdit')&&str_contains($officerEditSource,'$this->activeRequest'),
    'officer stale detail/lock/edit operations continue to filter soft-deleted requests');
$vehicleCalendarSource=file_get_contents(dirname(__DIR__).'/app/Repositories/PdoVehicleCalendarRepository.php');
$bookingCalendarSource=file_get_contents(dirname(__DIR__).'/app/Repositories/PdoBookingCalendarRepository.php');
draftDeleteCheck(str_contains($vehicleCalendarSource,'BookingSoftDelete::available')&&str_contains($bookingCalendarSource,'BookingSoftDelete::available')
    &&str_contains($vehicleCalendarSource,'deleted_at IS NULL')&&str_contains($bookingCalendarSource,'deleted_at IS NULL'),
    'both booking and vehicle calendar reads exclude tombstoned requests');
$submittedViewRow=['id'=>41,'request_number'=>'','destination'=>'fixture','workflow_status'=>'submitted','version'=>7,'submitted_at'=>null,'notified_outcome'=>null];
$submittedViewData=['rows'=>[$submittedViewRow],'page'=>1,'statusFilter'=>'all','csrfToken'=>'csrf-fixture','canDeleteOwnSubmitted'=>true,'submittedDeleteEnabled'=>true,'deletableSubmittedIds'=>[]];
ob_start();App\Core\View::render('booking/my-requests',$submittedViewData);$ineligibleSubmittedHtml=ob_get_clean();
draftDeleteCheck(str_contains($ineligibleSubmittedHtml,'disabled>ลบ</button>')&&str_contains($ineligibleSubmittedHtml,'name="booking_version" value="7"'),'submitted row without verified eligibility displays a disabled control and explanatory reason');
$submittedViewData['deletableSubmittedIds']=[41];
ob_start();App\Core\View::render('booking/my-requests',$submittedViewData);$eligibleSubmittedHtml=ob_get_clean();
draftDeleteCheck(str_contains($eligibleSubmittedHtml,'action="/my/booking-requests/delete"')&&str_contains($eligibleSubmittedHtml,'name="_token" value="csrf-fixture"')&&!str_contains($eligibleSubmittedHtml,'disabled>ลบ</button>'),'eligible submitted row renders the confirmed POST delete button with CSRF and version');
$submittedViewData['rows'][0]['workflow_status']='under_review';
ob_start();App\Core\View::render('booking/my-requests',$submittedViewData);$underReviewHtml=ob_get_clean();
draftDeleteCheck(!str_contains($underReviewHtml,'data-booking-delete-button'),'under-review row does not render a requester delete action');
$viewData=['rows'=>[['id'=>31,'request_number'=>'','destination'=>'พะเยา','workflow_status'=>'draft','version'=>6]],'page'=>1,'hasNext'=>false,'csrfToken'=>'csrf-fixture','canDeleteOwnDraft'=>true,'draftDeleteEnabled'=>false];
ob_start();App\Core\View::render('booking/mine',$viewData);$blockedDraftHtml=ob_get_clean();
draftDeleteCheck(str_contains($blockedDraftHtml,'action="/bookings/draft/delete"')&&str_contains($blockedDraftHtml,'name="booking_version" value="6"')&&str_contains($blockedDraftHtml,'ยังไม่เปิดให้ลบแบบร่าง')&&str_contains($blockedDraftHtml,'disabled'),'Draft row explains the closed gate and binds CSRF/version in a disabled control');
$viewData['draftDeleteEnabled']=true;
ob_start();App\Core\View::render('booking/mine',$viewData);$enabledDraftHtml=ob_get_clean();
draftDeleteCheck(str_contains($enabledDraftHtml,'data-requester-draft-delete-button')&&!preg_match('/<button[^>]*data-requester-draft-delete-button[^>]*\sdisabled(?:\s|>)/',$enabledDraftHtml),'Draft delete control becomes actionable only when the server gate is open');
$js=file_get_contents(dirname(__DIR__).'/public/assets/app.js');
draftDeleteCheck(str_contains($js,'data-requester-draft-delete-button')&&str_contains($js,"method:'POST'")&&str_contains($js,"await window.Swal.fire({icon:'success',title:'ลบแบบร่างแล้ว'"),'client requires SweetAlert2 confirmation and submits through POST');
echo "PASS: $checks requester Draft and Submitted soft-delete offline checks; memory repository only, no DB connection.\n";
