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
    public array $rows = [], $reviews = [], $decisions = [], $history = [], $audits = [], $locks = [], $notifications = [], $officerResults = [], $assignments = [];
    public bool $conflict = false, $auditFailure = false, $vehicleActive = true;

    public function transaction(callable $operation): mixed
    {
        $before = [$this->rows,$this->reviews,$this->decisions,$this->history,$this->audits,$this->notifications,$this->officerResults,$this->assignments];
        try { return $operation(); }
        catch (Throwable $error) {
            [$this->rows,$this->reviews,$this->decisions,$this->history,$this->audits,$this->notifications,$this->officerResults,$this->assignments] = $before;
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
    public function lockDriverUser(int $userId): ?array { return $userId===77?['driver_id'=>9,'display_name'=>'นาย คนขับทดสอบ']:null; }
    public function hasDriverConflict(int $userId,string $start,string $end,?int $excludeBookingId=null): bool { return false; }
    public function createDriverAssignment(int $bookingId,int $vehicleId,int $driverId,string $startUtc,string $endUtc,int $actorId): void {
        $this->assignments[]=['booking'=>$bookingId,'vehicle'=>$vehicleId,'driver'=>$driverId,'start'=>$startUtc,'end'=>$endUtc,'actor'=>$actorId];
    }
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
    public function ownedList(int $owner, int $limit, int $offset, string $status='all'): array
    {
        return array_slice(array_filter($this->rows,fn($row)=>(int)$row['requester_id']===$owner),$offset,$limit);
    }
    public function ownedDetail(int $id, int $owner): ?array
    {
        $row = $this->rows[$id] ?? null;
        if (!$row || (int)$row['requester_id']!==$owner) return null;
        return $row + ['notified_outcome'=>$this->officerResults[$id]['outcome'] ?? $this->notifications[$id]['outcome'] ?? null];
    }
    public function decisionOutcome(int $id): ?string { return $this->decisions[$id]['outcome'] ?? null; }
    public function publishNotification(int $id, int $actorId, string $outcome): bool
    {
        if (isset($this->notifications[$id])) return false;
        $this->notifications[$id] = ['actor'=>$actorId,'outcome'=>$outcome];
        return true;
    }
    public function publishOfficerResult(int $id, int $actorId, string $outcome): bool
    {
        if (isset($this->officerResults[$id])) return false;
        $this->officerResults[$id] = ['actor'=>$actorId,'outcome'=>$outcome];
        return true;
    }
    public function auditOfficerResult(int $id, int $actorId, string $outcome, int $version): void
    {
        if ($this->auditFailure) throw new RuntimeException('fixture-audit-error');
        $this->audits[] = ['officer-result',$actorId,$outcome,$version];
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
    'driver_user_id'=>'77',
    'vehicle_id'=>'14','requester_name'=>'ทดสอบ','requester_phone'=>'0801234567','destination'=>'เชียงใหม่','purpose'=>'ประชุม',
    'travel_type'=>'outside_province','expense_source'=>'institute_budget','passenger_count'=>'4',
    'departure_date'=>'2030-01-10','departure_time'=>'08:00','return_date'=>'2030-01-10','return_time'=>'17:00',
];
$row = array_replace($row, App\Modules\Booking\BookingSubmissionInput::fromA4($post,null,true)->fields);
$repo->rows[1] = $row;

$resultRepo = new ApprovalFixture();
$resultService = new BookingApprovalService($resultRepo);
$resultRepo->rows[11] = array_replace($row, ['id'=>11,'version'=>2,'workflow_status'=>'submitted']);
$resultPost = array_replace($post, [
    'approval_outcome'=>'approved','rejection_reason'=>'','rejection_reason_continued'=>'',
    'approver_printed_name'=>'ชื่อที่ปลอมจาก POST','approver_position'=>'ผู้พิจารณา','decision_day'=>'2','decision_month'=>'ธันวาคม','decision_year'=>'2569',
]);
checkApproval(deniesApproval(fn()=>$resultService->submitOfficerResult($officer,11,2,array_replace($resultPost,['approval_outcome'=>''])),InvalidArgumentException::class,'BOOKING_OFFICER_RESULT_REQUIRED'),
    'officer result requires an explicit outcome');
$resultRepo->auditFailure=true;
checkApproval(deniesApproval(fn()=>$resultService->submitOfficerResult($officer,11,2,$resultPost),RuntimeException::class,'fixture-audit-error')
    && $resultRepo->officerResults===[] && $resultRepo->rows[11]['workflow_status']==='submitted','notification and staging roll back when audit fails');
$resultRepo->auditFailure=false;
$resultService->submitOfficerResult($officer,11,2,$resultPost);
checkApproval(count($resultRepo->assignments)===1 && $resultRepo->assignments[0]['driver']===9 && $resultRepo->assignments[0]['actor']===3,
    'approved result creates one assignment for the linked Driver profile in the same transaction');
$resultRow=$resultRepo->rows[11];
$resultSnapshot=json_decode($resultRow['a4_request_data'],true,32,JSON_THROW_ON_ERROR);
$resultOwnerForm=RequesterA4Presenter::formData($resultRepo->ownedDetail(11,5), ownerView:true);
checkApproval($resultRow['workflow_status']==='assigned' && $resultRepo->officerResults[11]['outcome']==='approved'
    && $resultOwnerForm['approval_outcome']==='approved' && $resultOwnerForm['approver_position']==='ผู้พิจารณา',
    'approved officer result publishes to requester and assigns the selected Driver');
checkApproval(($resultSnapshot['external_delivery']['status']??null)==='prepared_not_sent'
    && !isset($resultSnapshot['circulation']) && empty($resultSnapshot['signatures']) && $resultRepo->decisions===[]
    && $resultRepo->reviews===[]
    && ($resultSnapshot['section3_officer_result']['approver_printed_name']??'')==='',
    'officer result is separate from executive approval and does not fabricate a signature');
checkApproval(deniesApproval(fn()=>$resultService->submitOfficerResult($officer,11,2,$resultPost),DomainException::class)
    && count($resultRepo->officerResults)===1,'duplicate result submission is rejected');
$resultRepo->rows[12]=array_replace($row,['id'=>12,'version'=>2,'workflow_status'=>'submitted']);
checkApproval(deniesApproval(fn()=>$resultService->submitOfficerResult($officer,12,2,array_replace($resultPost,['approval_outcome'=>'rejected'])),InvalidArgumentException::class,'BOOKING_OFFICER_RESULT_REASON_REQUIRED'),
    'rejection result requires a reason');
$resultRepo->rows[12]=array_replace($row,['id'=>12,'version'=>2,'workflow_status'=>'submitted']);
$resultService->submitOfficerResult($officer,12,2,array_replace($resultPost,['approval_outcome'=>'rejected','rejection_reason'=>'จัดรถให้ไม่ได้']));
$rejectedForm=RequesterA4Presenter::formData($resultRepo->ownedDetail(12,5),ownerView:true);
checkApproval($resultRepo->rows[12]['workflow_status']==='closed_rejected'
    && $resultRepo->officerResults[12]['outcome']==='rejected'
    && $rejectedForm['approval_outcome']==='rejected' && $rejectedForm['rejection_reason']==='จัดรถให้ไม่ได้',
    'officer rejection becomes the final status and requester sees its reason directly');
$routes=require dirname(__DIR__).'/routes/web.php';
checkApproval(!isset($routes['POST /director/approval-requests/decision'])
    && !isset($routes['POST /officer/booking-requests/forward']) && !isset($routes['POST /officer/booking-requests/recall'])
    && !isset($routes['POST /executive/documents/section3-draft'])
    && $routes['GET /director/approval-requests'][1]==='legacyIndex','retired actions and safe bookmarks');
$policy=new App\Services\AuthorizationPolicy();
foreach(['requester','vehicle_officer','approver','driver','admin'] as $role){
    checkApproval($policy->allows([$role],'travel_estimate.view')===in_array($role,['vehicle_officer','approver','admin'],true),'calculator role '.$role);
    checkApproval(!$policy->allows([$role],'booking.decision'),'internal decision disabled for '.$role);
}
foreach($routes as $path=>$route){
    if(str_starts_with($path,'GET ') && isset($route[2])) checkApproval($policy->allows(['admin'],$route[2]),'admin read permission '.$path);
}
foreach(['vehicle_officer','approver','admin'] as $role) checkApproval($policy->allows([$role],'driver.dashboard.view') && $policy->allows([$role],'driver.schedule.view'),$role.' may access driver dashboard and schedule');
checkApproval(!$policy->allows(['requester'],'driver.dashboard.view') && !$policy->allows(['requester'],'driver.schedule.view') && $policy->allows(['driver'],'driver.schedule.view'),'Requester stays denied while Driver keeps own-schedule permission');
echo "PASS: $checks workflow checks\n";
