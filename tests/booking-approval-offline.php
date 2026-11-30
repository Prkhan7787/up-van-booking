<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';

use App\Controllers\BookingApprovalController;
use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\{A4RequestSnapshot,BookingApprovalRepository,BookingApprovalService,BookingState,RequesterA4Presenter};

final class ApprovalFixture implements BookingApprovalRepository
{
    public array $rows = [], $reviews = [], $decisions = [], $history = [], $audits = [], $locks = [], $notifications = [];
    public bool $conflict = false, $auditFailure = false, $vehicleActive = true;

    public function transaction(callable $operation): mixed
    {
        $before = [$this->rows,$this->reviews,$this->decisions,$this->history,$this->audits,$this->notifications];
        try { return $operation(); }
        catch (Throwable $error) {
            [$this->rows,$this->reviews,$this->decisions,$this->history,$this->audits,$this->notifications] = $before;
            throw $error;
        }
    }
    public function lockVehicle(int $id): ?array
    {
        $this->locks[] = 'vehicle';
        return ['id'=>$id,'is_active'=>$this->vehicleActive,'passenger_capacity'=>12];
    }
    public function hasRequestConflict(int $id, string $start, string $end, ?int $excludeBookingId = null): bool { return $this->conflict; }
    public function hasAssignmentConflict(int $id, string $start, string $end): bool { return false; }
    public function officerDetail(int $id): ?array { return $this->rows[$id] ?? null; }
    public function officerEditSnapshot(int $id): ?array { return $this->officerDetail($id); }
    public function lockOfficerEditableRequest(int $id): ?array { $this->locks[] = 'request'; return $this->officerDetail($id); }
    public function saveOfficerEdit(int $id, int $expectedVersion, int $actorId, ?int $vehicleId, array $fields): bool
    {
        if ($this->rows[$id]['version'] !== $expectedVersion) return false;
        $this->rows[$id] = array_replace($this->rows[$id], $fields, ['requested_vehicle_id'=>$vehicleId, 'version'=>$expectedVersion+1]);
        return true;
    }
    public function auditOfficerEdit(int $id, int $actorId, array $changedFields, int $fromVersion, int $toVersion): void
    {
        $this->audits[] = ['edit', $actorId, $changedFields];
    }
    public function approvalList(int $limit, int $offset): array
    {
        return array_slice(array_filter($this->rows, fn($row)=>$row['workflow_status']==='pending_approval'), $offset, $limit);
    }
    public function recordProposal(int $id, int $actorId): void { $this->reviews[$id] = $actorId; }
    public function ownedList(int $owner, int $limit, int $offset): array
    {
        return array_slice(array_filter($this->rows,fn($row)=>(int)$row['requester_id']===$owner),$offset,$limit);
    }
    public function ownedDetail(int $id, int $owner): ?array
    {
        $row = $this->rows[$id] ?? null;
        if (!$row || (int)$row['requester_id']!==$owner) return null;
        return $row + ['notified_outcome'=>$this->notifications[$id]['outcome'] ?? null];
    }
    public function decisionOutcome(int $id): ?string { return $this->decisions[$id]['outcome'] ?? null; }
    public function publishNotification(int $id, int $actorId, string $outcome): bool
    {
        if (isset($this->notifications[$id])) return false;
        $this->notifications[$id] = ['actor'=>$actorId,'outcome'=>$outcome];
        return true;
    }
    public function recordDecision(int $id, int $actorId, array $authority, string $outcome, ?string $reason): void
    {
        $this->decisions[$id] = compact('actorId','authority','outcome','reason');
    }
    public function saveApprovalState(BookingState $before, BookingState $after, int $actorId, ?string $snapshot = null): bool
    {
        if ($this->rows[$before->id]['version'] !== $before->version) return false;
        $this->rows[$before->id]['workflow_status'] = $after->status;
        $this->rows[$before->id]['version'] = $after->version;
        $this->rows[$before->id]['updated_by'] = $actorId;
        if ($snapshot !== null) $this->rows[$before->id]['a4_request_data'] = $snapshot;
        return true;
    }
    public function saveSection3(int $id, int $version, int $actorId, string $snapshot): bool
    {
        if ($this->rows[$id]['version'] !== $version) return false;
        $this->rows[$id]['a4_request_data'] = $snapshot;
        $this->rows[$id]['version']++;
        return true;
    }
    public function appendHistory(int $actor, BookingState $before, BookingState $after): void
    {
        $this->history[] = [$actor,$before->status,$after->status,$after->version];
    }
    public function audit(string $event, int $actor, BookingState $before, BookingState $after): void
    {
        if ($this->auditFailure) throw new RuntimeException('fixture-audit-error');
        $this->audits[] = [$event,$actor,$after->version];
    }
    public function auditSection3(int $id, int $actorId, int $version): void
    {
        if ($this->auditFailure) throw new RuntimeException('fixture-audit-error');
        $this->audits[] = ['draft',$actorId,$version];
    }
}

$checks = 0;
function checkApproval(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function deniesApproval(callable $operation, string $type, ?string $message = null): bool
{
    try { $operation(); }
    catch (Throwable $error) { return $error instanceof $type && ($message === null || $message === $error->getMessage()); }
    return false;
}
$repo = new ApprovalFixture();
$service = new BookingApprovalService($repo, [1=>['kind'=>'director'],4=>['kind'=>'delegate','reference'=>'Order A'],2=>['kind'=>'director'],7=>['kind'=>'delegate']]);
$director = new AuthenticatedPrincipal(1,1,['approver']);
$admin = new AuthenticatedPrincipal(2,1,['admin']);
$officer = new AuthenticatedPrincipal(3,1,['vehicle_officer']);
$delegate = new AuthenticatedPrincipal(4,1,['approver','admin']);
$requester = new AuthenticatedPrincipal(5,1,['requester']);
$unassigned = new AuthenticatedPrincipal(7,1,['approver']);
$approverWithoutAuthority = new AuthenticatedPrincipal(8,1,['approver']);
$row = [
    'id'=>1,'requester_id'=>5,'version'=>2,'workflow_status'=>'submitted','requested_vehicle_id'=>14,
    'requested_start_at'=>'2030-01-10 01:00:00','requested_end_at'=>'2030-01-10 10:00:00','passenger_count'=>4,
    'destination'=>'เชียงใหม่','purpose'=>'ประชุม','requester_name'=>'ทดสอบ','requester_phone'=>'0801234567',
    'travel_type'=>'outside_province','expense_source'=>'institute_budget','a4_request_data'=>A4RequestSnapshot::encode(['destination'=>'เชียงใหม่']),
];
$post = [
    'vehicle_id'=>'14','requester_name'=>'ทดสอบ','requester_phone'=>'0801234567','destination'=>'เชียงใหม่','purpose'=>'ประชุม',
    'travel_type'=>'outside_province','expense_source'=>'institute_budget','passenger_count'=>'4',
    'departure_date'=>'2030-01-10','departure_time'=>'08:00','return_date'=>'2030-01-10','return_time'=>'17:00',
];
$row = array_replace($row, App\Modules\Booking\BookingSubmissionInput::fromA4($post,null,true)->fields);
$repo->rows[1] = $row;
checkApproval(deniesApproval(fn()=>$service->forward($requester,1,2,$post),AuthorizationException::class),'requester cannot forward');
foreach ([[], ['destination'=>'ลำปาง', 'departure_date'=>'2030-01-10'], array_replace($post,['destination'=>"\u{00A0}"])] as $document) {
    checkApproval(deniesApproval(fn()=>$service->forward($officer,1,2,$document),DomainException::class,'BOOKING_FORWARD_FIELDS_BLANK')
        && $repo->rows[1]===$row && $repo->history===[], 'missing required text stops forwarding without writes');
}
foreach ([
    8=>array_replace($post,['departure_date'=>'31/02/2569','departure_time'=>'เวลาเช้า','passenger_count'=>'หลายคน','vehicle_registration'=>'รอตรวจทะเบียน']),
    9=>$post,
    10=>$post,
] as $id=>$document) {
    $repo->rows[$id] = array_replace($row, ['id'=>$id,'requested_vehicle_id'=>$id===9?null:14]);
    $repo->vehicleActive = $id !== 10;
    $service->forward($officer,$id,2,$document);
    $forwarded = $repo->rows[$id];
    $form = RequesterA4Presenter::formData($forwarded);
    checkApproval($forwarded['workflow_status']==='pending_approval'
        && $forwarded['requested_start_at']===null && $forwarded['requested_end_at']===null,
        'nonempty malformed, vehicle-less or inactive-vehicle A4 forwards without reserving time');
    checkApproval($form['destination']===($document['destination']??'') && $form['departure_date']===($document['departure_date']??''),
        'A4 retains entered text');
    if ($id===8) checkApproval($forwarded['passenger_count']===null && $form['passenger_count']==='หลายคน'
        && $form['vehicle_registration']==='รอตรวจทะเบียน' && $form['departure_time']==='เวลาเช้า','malformed values survive as document text only');
    unset($repo->rows[$id]);
}
$repo->vehicleActive = true;
$repo->history=[]; $repo->audits=[]; $repo->reviews=[];
$repo->conflict = true;
checkApproval(deniesApproval(fn()=>$service->forward($admin,1,2,$post),DomainException::class,'BOOKING_WINDOW_CONFLICT'),'valid overlapping window still blocks forward');
$repo->conflict = false;
$edited = array_replace($post, ['purpose'=>'แก้ไขก่อนส่ง','vehicle_registration'=>'ทะเบียนบน A4 พะเยา','vehicle_id'=>'999','approval_outcome'=>'rejected','rejection_reason'=>'ร่างโดย Admin']);
$repo->rows[3] = array_replace($row,['id'=>3]);
$beforeRollback = [$repo->rows,$repo->history,$repo->reviews,$repo->audits];
$repo->auditFailure = true;
checkApproval(deniesApproval(fn()=>$service->forward($admin,3,2,$edited),RuntimeException::class,'fixture-audit-error')
    && [$repo->rows,$repo->history,$repo->reviews,$repo->audits] === $beforeRollback,'edit and draft roll back on workflow failure');
$repo->auditFailure = false;
$service->forward($admin,3,2,$edited);
checkApproval($repo->rows[3]['requested_vehicle_id']===14 && RequesterA4Presenter::formData($repo->rows[3])['vehicle_registration']==='ทะเบียนบน A4 พะเยา','document text persisted independently of forged vehicle ID');
checkApproval($repo->rows[3]['purpose']===$edited['purpose'] && $repo->rows[3]['workflow_status']==='pending_approval' && $repo->rows[3]['requested_start_at']==='2030-01-10 01:00:00'
    && empty(A4RequestSnapshot::section3($repo->rows[3]['a4_request_data'],'section3_decision'))
    && $repo->decisions===[], 'forward saves edits and records no decision');
unset($repo->rows[3]);
$repo->history=[]; $repo->audits=[];
$repo->locks = [];

$service->forward($officer,1,2,$post);
$forwarded=$service->pendingDetail($director,1);
$revision=$forwarded['version'];
checkApproval($service->ownedDetail($requester,1)['version']===$revision && count($service->pendingList($director,1))===1,'one forward opens the same revision to both signers');
checkApproval(deniesApproval(fn()=>$service->forward($officer,1,2,$post),DomainException::class),'duplicate forward rejected');
checkApproval(deniesApproval(fn()=>$service->sign($admin,1,$revision,$post['requester_name']),AuthorizationException::class),'admin cannot sign for another owner');
checkApproval(deniesApproval(fn()=>$service->ownedDetail($admin,1),AuthorizationException::class),'owner path checks actual owner');
checkApproval(deniesApproval(fn()=>$service->sign($requester,1,$revision,'another name'),InvalidArgumentException::class),'signed name must match');
$repo->auditFailure=true;
checkApproval(deniesApproval(fn()=>$service->sign($requester,1,$revision,$post['requester_name']),RuntimeException::class)
    && $repo->rows[1]['version']===$revision,'audit failure rolls signature back');
$repo->auditFailure=false;
$service->sign($requester,1,$revision,$post['requester_name']);
$signed=$service->pendingDetail($director,1);
$snapshot=json_decode($signed['a4_request_data'],true,32,JSON_THROW_ON_ERROR);
checkApproval($snapshot['signatures'][$revision]['actor']===5 && $snapshot['signatures'][$revision]['revision']===$revision,'signed by current owner and revision recorded');
checkApproval(isset($snapshot['signatures'][$revision]['signed_at']) && $snapshot['circulation']['executive_evidence']===null && $repo->decisions===[],'requester signing does not invent executive evidence');
checkApproval(deniesApproval(fn()=>$service->sign($requester,1,$signed['version'],$post['requester_name']),DomainException::class),'cannot sign twice');
$service->recall($officer,1,$signed['version']);
$service->forward($officer,1,$repo->rows[1]['version'],array_replace($post,['purpose'=>'แก้ไขเอกสาร']));
$new=json_decode($repo->rows[1]['a4_request_data'],true,32,JSON_THROW_ON_ERROR);
checkApproval(isset($new['signatures'][$revision]) && !isset($new['signatures'][$new['circulation']['revision']])
    && $new['circulation']['digest']!==$snapshot['circulation']['digest'],'old signature retained but does not certify revision');
$routes=require dirname(__DIR__).'/routes/web.php';
checkApproval(!isset($routes['POST /director/approval-requests/decision']) && $routes['GET /director/approval-requests'][1]==='legacyIndex','retired actions and safe bookmarks');
$policy=new App\Services\AuthorizationPolicy();
foreach(['requester','vehicle_officer','approver','driver','admin'] as $role){
    checkApproval($policy->allows([$role],'travel_estimate.view')===in_array($role,['vehicle_officer','admin'],true),'calculator role '.$role);
    checkApproval(!$policy->allows([$role],'booking.decision'),'internal decision disabled for '.$role);
}
foreach($routes as $path=>$route){
    if(str_starts_with($path,'GET ') && isset($route[2])) checkApproval($policy->allows(['admin'],$route[2]),'admin read permission '.$path);
}
echo "PASS: $checks workflow checks\n";
