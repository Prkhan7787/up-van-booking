<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';
putenv('TEST_AUTH_EXECUTION_APPROVED=false');
putenv('TEST_DB_EXECUTION_APPROVED=false');
putenv('TEST_BOOKING_SUBMISSION_APPROVED=false');
ob_start();

function previewCheck(bool $condition,string $message):void {if(!$condition){fwrite(STDERR,"FAIL: $message\n");throw new RuntimeException($message);}echo "PASS: $message\n";}
function previewHtml(array $roles,array $query):string {
    $_GET=$query;http_response_code(200);ob_start();
    try {(new App\Controllers\FormPreviewController())->index(new App\Models\AuthenticatedPrincipal(42,1,$roles));}
    catch(Throwable $e){ob_end_clean();throw $e;}
    return (string)ob_get_clean();
}

$policy=new App\Services\AuthorizationPolicy();
previewCheck($policy->allows(['requester'],'form.preview.view') && $policy->allows(['vehicle_officer'],'form.preview.view') && $policy->allows(['approver'],'form.preview.view') && $policy->allows(['admin'],'form.preview.view'),'all four known workspace roles can open the same authenticated A4 preview');
previewCheck($policy->allows(['requester'],'form.preview.fields.edit') && $policy->allows(['vehicle_officer'],'form.preview.fields.edit') && $policy->allows(['approver'],'form.preview.fields.edit') && $policy->allows(['admin'],'form.preview.fields.edit'),'all authenticated roles can edit preview fields');
previewCheck($policy->allows(['requester'],'form.vehicle_fields.edit') && $policy->allows(['vehicle_officer'],'form.vehicle_fields.edit') && $policy->allows(['approver'],'form.vehicle_fields.edit') && $policy->allows(['admin'],'form.vehicle_fields.edit') && $policy->allows(['driver'],'form.vehicle_fields.edit'),'all workspace and driver roles can edit vehicle fields in profile context');
previewCheck(!$policy->allows(['requester','vehicle_officer'],'booking.decision') && !$policy->allows(['approver'],'booking.decision'),'Preview editing stays separate from real approval authority');
previewCheck(!$policy->allows(['admin'],'booking.decision') && $policy->allows(['admin'],'booking.submit_own'),'Admin can submit their own request and cannot approve internally');

$_GET=[];
$denied=false;try{(new App\Controllers\FormPreviewController())->index();}catch(App\Core\AuthorizationException){$denied=true;}
previewCheck($denied,'backend rejects unauthenticated direct controller access');

$requester=previewHtml(['requester'],['example'=>'rejected','role'=>'admin','approval_outcome'=>'approved']);
previewCheck(str_contains($requester,'<textarea name="destination"') && !str_contains($requester,'id="destination" aria-label="สถานที่เดินทาง" rows="1" autocomplete="off" spellcheck="false" readonly'),'Requester can edit the travel destination without a silent character cap');
previewCheck(preg_match('/<input class="circle" id="approval-outcome-approved"[^>]*disabled/',$requester)===1 && preg_match('/<input class="circle" id="approval-outcome-rejected"[^>]*disabled/',$requester)===1 && preg_match('/<input type="text" name="approver_printed_name"[^>]*readonly/',$requester)===1,'Requester cannot edit any Section 3 decision or signature fields');
previewCheck(preg_match('/id="approval-outcome-rejected"[^>]*checked/',$requester)===0,'Requester does not receive Section 3 fixture decisions');
$approverSample=previewHtml(['approver'],['example'=>'rejected','approval_outcome'=>'approved','rejection_reason'=>'URL tamper']);
previewCheck(preg_match('/id="approval-outcome-rejected"[^>]*checked/',$approverSample)===0 && preg_match('/id="approval-outcome-approved"[^>]*checked/',$approverSample)===0 && !str_contains($approverSample,'URL tamper'),'Director/Delegate sample decision remains fixture-owned and URL decision values are ignored');
previewCheck(preg_match('/name="document_number_prefix"[^>]*readonly/',$requester)===1 && preg_match('/<input type="text" name="vehicle_registration"[^>]*readonly/',$requester)===0 && preg_match('/name="driver_signature"[^>]*readonly/',$requester)===1 && str_contains($requester,'action="/bookings/submit"') && preg_match('/<button[^>]*id="submit-booking-request"[^>]*disabled/',$requester)===1,'requester can edit request fields while document number and driver fields stay protected and submission stays disabled');

$officer=previewHtml(['vehicle_officer'],['example'=>'blank']);
previewCheck(preg_match('/<input type="text" name="vehicle_registration"[^>]*readonly/',$officer)===0 && preg_match('/<input type="text" name="requester_name"[^>]*readonly/',$officer)===0,'Vehicle Officer can edit request and Section 2 preview fields');
previewCheck(preg_match('/<input class="circle" id="approval-outcome-approved"[^>]*disabled/',$officer)===1 && preg_match('/<input type="text" name="decision_day"[^>]*readonly/',$officer)===1,'Vehicle Officer cannot edit Section 3');

foreach(['approver','admin'] as $role){
    $html=previewHtml([$role],['example'=>'rejected','approval_outcome'=>'approved','rejection_reason'=>'URL tamper']);
    previewCheck(preg_match('/<input type="text" name="requester_name"[^>]*readonly/',$html)===0 && preg_match('/<input class="square" type="radio" name="travel_type"[^>]*disabled/',$html)===0 && preg_match('/<input type="text" name="vehicle_registration"[^>]*readonly/',$html)===0 && preg_match('/name="driver_signature"[^>]*readonly/',$html)===1,'all A4 inputs are editable for '.$role.' in Preview');
    $canDecide=false;
    previewCheck((preg_match('/<input class="circle" id="approval-outcome-approved"[^>]*disabled/',$html)===0)===$canDecide && (preg_match('/<input class="circle" id="approval-outcome-rejected"[^>]*disabled/',$html)===0)===$canDecide,'Section 3 decision controls follow Director/Delegate authority for '.$role);
    previewCheck(str_contains($html,'โหมดตัวอย่าง · การกรอกข้อมูลไม่บันทึกคำขอหรือการอนุมัติ'),'all editors remain explicitly in Preview for '.$role);
    previewCheck(str_contains($html,'action="/bookings/submit"') && preg_match('/<button[^>]*id="submit-booking-request"[^>]*disabled/',$html)===1,'authenticated role sees its own gated submission form');
    previewCheck((preg_match('/<input type="text" name="rejection_reason"[^>]*required aria-required="true"/',$html)===1)===$canDecide,'rejection reason is required only in the authorized Director/Delegate preview');
    if(!$canDecide)previewCheck(preg_match('/<input type="text" name="approver_printed_name"[^>]*readonly/',$html)===1 && preg_match('/<input type="text" name="decision_day"[^>]*readonly/',$html)===1,'Admin cannot edit approver name or date in Section 3');
}

foreach(['requester','vehicle_officer','approver','admin'] as $role){
    $sample=previewHtml([$role],['example'=>'completed']);
    previewCheck(str_contains($sample,'data-form-state="sample-readonly"') && preg_match('/<input type="text" name="requester_name"[^>]*readonly/',$sample)===1 && preg_match('/<textarea name="destination"[^>]*readonly/',$sample)===1,'sample text fields are server-rendered read-only for '.$role);
    previewCheck(preg_match('/<input[^>]*type="radio"[^>]*disabled/',$sample)===1 && !str_contains($sample,'action="/bookings/submit"'),'sample choices are disabled and cannot be submitted for '.$role);
}

$routes=require dirname(__DIR__).'/routes/web.php';
previewCheck(($routes['GET /form-preview'][2]??null)==='form.preview.view' && !isset($routes['POST /form-preview'],$routes['POST /bookings'],$routes['POST /bookings/new']) && ($routes['POST /bookings/submit'][2]??null)==='booking.submit_own','A4 uses the existing fail-closed own-submission route');
$view=file_get_contents(dirname(__DIR__).'/app/Views/form-preview.php');
$controller=file_get_contents(dirname(__DIR__).'/app/Controllers/FormPreviewController.php');
previewCheck(str_contains($controller,"\$_GET['example']") && !str_contains($controller,"\$_GET['role']") && str_contains($controller,'SECTION3_FIELDS'),'URL role or decision parameters cannot grant Section 3 editing or set decisions');
previewCheck(str_contains($view,'data-approval-decision="rejected"') && str_contains($view,'data-approval-reason'),'rejection reason validation hooks are rendered for the authorized preview only');
$script=file_get_contents(dirname(__DIR__).'/public/assets/form-preview.js');
$css=file_get_contents(dirname(__DIR__).'/public/assets/form-preview.css');
previewCheck(str_contains($view,"'data-document-destination', true") && str_contains($script,'measureText(line ||') && str_contains($script,'const maxPt = 15') && str_contains($script,'const minPt = 9.375'),'destination uses real rendered text measurement at the A4 normal size with a readable minimum');
previewCheck(str_contains($css,'overflow-wrap: anywhere') && str_contains($css,'.field textarea {') && str_contains($css,'.field input, .field textarea { display: none; }'),'destination supports wrapping on screen and in print instead of clipping or ellipsis');
previewCheck(str_contains($view,'data-booking-validation-summary') && str_contains($script,"label: 'ชื่อผู้ขอใช้รถ'") && str_contains($script,"label: 'แหล่งค่าใช้จ่าย'") && str_contains($script,'ข้อมูลที่ยังไม่ครบ'),'requester submission renders a dedicated accessible validation summary and required-field guidance');
previewCheck(str_contains($script,'booking-field-invalid') && str_contains($script,"departure_date: 'วันที่ออกเดินทาง'") && str_contains($css,'outline: 2px solid #dc2626') && str_contains($script,"window.location.assign('/my/booking-requests')"),'missing fields are highlighted with explanations and successful submission returns to own requests');

echo "PASS: Role-aware A4 preview offline checks; no database connection.\n";

$draftVehicleRepo=new class implements App\Modules\Booking\VehicleCalendarRepository {
    public function activeVehicles():array{return [];}
    public function activeDriverAccounts():array{return [['user_id'=>77,'display_name'=>'นาย คนขับทดสอบ']];}
    public function activeAccountDisplayName(int $userId):?string{return null;}
    public function activeVehicle(int $id):?array{return null;}
    public function monthWindows(int $vehicleId,string $startUtc,string $endUtc):array{return ['pending'=>[],'confirmed'=>[]];}
    public function available(int $vehicleId,App\Modules\Booking\BookingCalendarWindow $window):bool{return false;}
    public function pending(int $vehicleId,App\Modules\Booking\BookingCalendarWindow $window):int{return 0;}
};
$draftController=new App\Controllers\FormPreviewController(new App\Modules\Booking\VehicleCalendarService($draftVehicleRepo));
$owner = new App\Models\AuthenticatedPrincipal(42,1,['requester']);
$_SESSION = ['csrf_token'=>str_repeat('a',64)];
$_POST = ['_token'=>'invalid','draft_version'=>'0','driver_user_id'=>'77','requester_name'=>'Draft owner'];
$draftController->saveDraft($owner);
previewCheck(http_response_code()===419 && !isset($_SESSION['request_form_draft']),'draft rejects missing CSRF without saving');
$_POST['_token']=$_SESSION['csrf_token'];
$_POST['travel_context']=['origin'=>'Campus','origin_lat'=>'19.031572','origin_lng'=>'99.893832','destination'=>'Lampang','destination_source'=>'search','destination_lat'=>'18.2888','destination_lng'=>'99.4921'];
http_response_code(200);
ob_start();$draftController->saveDraft($owner);ob_end_clean();
previewCheck($_SESSION['request_form_draft'][42]['version']===1 && $_SESSION['request_form_draft'][42]['travel_context']['origin_lat']===19.031572 && $_SESSION['request_form_draft'][42]['driver_user_id']===77,'validated travel locations and selected driver are retained with the owner session draft');
$_GET=['resume'=>'1'];ob_start();$draftController->index($owner);$resumedDraft=ob_get_clean();
previewCheck(str_contains($resumedDraft,'name="travel_context[origin_lat]"') && str_contains($resumedDraft,'value="19.031572"'),'resuming a booking draft restores route context outside the visible A4 document');
$_GET=[];
ob_start();$draftController->saveDraft($owner);ob_end_clean();
previewCheck(http_response_code()===409 && $_SESSION['request_form_draft'][42]['version']===1,'stale tab cannot overwrite draft');
previewCheck(!isset($_SESSION['request_form_draft'][43]),'draft isolated by owner');
$config = require dirname(__DIR__).'/config/integrations.php';
previewCheck($config['up_dms']['enabled']===false && $config['up_dms']['adapter']===null,'UP-DMS disabled without adapter');
ob_end_flush();
