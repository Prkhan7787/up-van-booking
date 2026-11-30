<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/bootstrap/cli.php';
require dirname(__DIR__,2).'/app/helpers.php';

$mode = $argv[1] ?? 'queue';
$row = ['id'=>8,'requester_name'=>'ผู้ขอทดสอบ','requester_username'=>'fixture','destination'=>'เชียงใหม่',
    'workflow_status'=>'pending_approval','submitted_at'=>'2026-11-18 01:00:00'];
if ($mode === 'queue') {
    App\Core\View::renderWithWorkspaceLayout('director/approval-requests',[
        'rows'=>[$row],'page'=>1,'pageTitle'=>'ติดตามการลงนาม',
        'workspaceRoles'=>['approver'],'workspaceAuthenticated'=>true,'activeNav'=>'director-approval',
    ]);
    return;
}
if ($mode === 'owner-list') {
    App\Core\View::renderWithWorkspaceLayout('booking/my-requests', [
        'rows'=>[
            array_replace($row,['workflow_status'=>'awaiting_assignment','notified_outcome'=>null]),
            array_replace($row,['id'=>9,'workflow_status'=>'awaiting_rejection_notice','notified_outcome'=>'rejected']),
        ],
        'page'=>1,'workspaceAuthenticated'=>true,'workspaceRoles'=>['requester'],'activeNav'=>'my-requests',
    ]);
    return;
}
if (in_array($mode,['owner-wait','owner-notified','officer-result'],true)) {
    $row['workflow_status']='awaiting_rejection_notice';
    $row['a4_request_data']=App\Modules\Booking\A4RequestSnapshot::withSection3(null,'section3_decision',
        ['approval_outcome'=>'rejected','rejection_reason'=>'เหตุผลทดสอบจากผลพิจารณา']);
    $row['notified_outcome']=$mode==='owner-notified'?'rejected':null;
    App\Core\View::render('form-preview',[
        'formData'=>App\Modules\Booking\RequesterA4Presenter::formData($row, ownerView:$mode!=='officer-result'),
        'documentMode'=>true,'documentBack'=>'/my/booking-requests','ownerAwaitingResult'=>$mode==='owner-wait',
        'showNotify'=>$mode==='officer-result','notifyEnabled'=>true,'bookingId'=>8,'bookingVersion'=>6,'csrfToken'=>'fixture-token',
    ]);
    return;
}

$edit = $mode === 'officer';
$row += ['request_number'=>'TEST-8','requester_id'=>5,'version'=>6,'requested_vehicle_id'=>14];
$row['a4_request_data'] = App\Modules\Booking\A4RequestSnapshot::encode(['requester_name'=>$row['requester_name'],'destination'=>$row['destination']]);
$snapshot=json_decode($row['a4_request_data'],true);
$snapshot['circulation']=['revision'=>6,'digest'=>App\Modules\Booking\A4RequestSnapshot::documentDigest($row),'forwarded_by'=>3,'forwarded_at'=>'2030-01-01T00:00:00Z'];
if ($mode==='signed') {
    $snapshot['signatures'][6]=['actor'=>5,'revision'=>6,'name'=>$row['requester_name'],'signed_at'=>'2030-01-02T00:00:00Z','digest'=>$snapshot['circulation']['digest']];
    $row['version']++;
}
$row['a4_request_data']=json_encode($snapshot);
if ($edit) $row['workflow_status']='submitted';
App\Core\View::render('form-preview', [
    'formData'=>App\Modules\Booking\RequesterA4Presenter::formData($row),
    'sharedRow'=>$row,'documentMode'=>!$edit,'officerEditMode'=>$edit,'ownerDocument'=>$mode==='owner',
    'ownerCanSign'=>true,'formPermissions'=>['requestFields'=>$edit,'vehicleFields'=>$edit],
    'showForward'=>$edit,'forwardEnabled'=>$edit,'bookingId'=>8,'bookingVersion'=>$row['version'],'csrfToken'=>'fixture',
]);
