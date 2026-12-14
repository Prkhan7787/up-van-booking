<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\View;
use App\Core\AuthorizationException;
use App\Modules\Booking\BookingCalendarWindow;
use App\Modules\Booking\FuelTypeCatalog;
use App\Modules\Booking\TravelSnapshot;
use App\Modules\Booking\VehicleRegistrationDisplay;
use App\Models\AuthenticatedPrincipal;
use App\Services\AuthorizationPolicy;

/** Authenticated role-aware A4 preview. It contains no save or approval action. */
final class FormPreviewController
{
    public function __construct(private readonly ?\App\Modules\Booking\VehicleCalendarService $vehicleCalendar=null) {}

    private const SECTION3_FIELDS=['approval_outcome','rejection_reason','rejection_reason_continued','approver_printed_name','approver_position','decision_day','decision_month','decision_year'];

    public function index(?AuthenticatedPrincipal $actor=null): void
    {
        $policy=new AuthorizationPolicy();
        if($actor===null || !$policy->allows($actor->roles,'form.preview.view'))throw new AuthorizationException();
        $canEditPreview=$policy->allows($actor->roles,'form.preview.fields.edit');
        $formPermissions=[
            'requestFields'=>$canEditPreview,
            'vehicleFields'=>false,
            'section3'=>false,
            'canSubmit'=>$policy->allows($actor->roles,'booking.submit_own'),
            'previewNotice'=>'โหมดตัวอย่าง · การกรอกข้อมูลไม่บันทึกคำขอหรือการอนุมัติ',
        ];
        $examples = require dirname(__DIR__, 2) . '/resources/fixtures/form-preview.php';
        $example = $_GET['example'] ?? 'blank';
        if (!is_string($example) || !isset($examples[$example])) $example = 'blank';
        $contextKeys=['vehicle_id','vehicle_label','vehicle_registration','driver_user_id','start','end','origin','destination','origin_source','destination_source','origin_lat','origin_lng','destination_lat','destination_lng','route_outbound_m','route_return_m','route_duration_ms','route_return_duration_ms'];
        $hasTransfer=!isset($_GET['resume']) && array_intersect($contextKeys,array_keys($_GET))!==[];
        if($hasTransfer)$formPermissions['previewNotice']='';
        $hasCalculationTransfer=array_intersect(['route_outbound_m','route_return_m','route_duration_ms','route_return_duration_ms'],array_keys($_GET))!==[];
        if($hasCalculationTransfer && !$policy->allows($actor->roles,'travel_estimate.view'))throw new AuthorizationException();
        // The one user-facing sample action points to the completed fixture.
        $exampleReadOnly=!$hasTransfer && $example==='completed';
        // Sample fixtures are for viewing/printing only; never expose a submit action or key.
        $formPermissions['canSubmit']=$formPermissions['canSubmit'] && !$exampleReadOnly;
        $formData=$hasTransfer?[]:$examples[$example];$transferContext=null;$travelSnapshot=null;$travelContext=null;$transferError=null;$driverAccounts=[];$selectedDriverId=null;
        if ($hasTransfer) {
            try {
                $vehicleId=$_GET['vehicle_id']??null;
                if(!is_string($vehicleId) || !ctype_digit($vehicleId) || strlen($vehicleId)>10 || (int)$vehicleId<1)throw new \InvalidArgumentException('VEHICLE_ID_INVALID');
                $vehicles=$this->vehicleCalendar??\App\Services\VehicleCalendarFactory::create();
                $vehicle=$vehicles->vehicle($actor,(int)$vehicleId);
                $vehicleLabel=(string)$vehicle['label'];
                $vehicleRegistration=VehicleRegistrationDisplay::format($vehicle['registration_number']??null,$vehicle['registration_province']??null);
                $vehicleProvince=(string)($vehicle['registration_province']??'');
                $rawDriver=$_GET['driver_user_id']??null;
                if(!is_string($rawDriver)||!ctype_digit($rawDriver)||strlen($rawDriver)>10||(int)$rawDriver<1)throw new \InvalidArgumentException('DRIVER_ID_INVALID');
                $selectedDriverId=(int)$rawDriver;$driverAccounts=$vehicles->drivers($actor);$driverName=null;
                foreach($driverAccounts as $driverAccount)if((int)$driverAccount['user_id']===$selectedDriverId){$driverName=(string)$driverAccount['display_name'];break;}
                if($driverName===null)throw new \InvalidArgumentException('DRIVER_UNAVAILABLE');
                $requesterName=$vehicles->accountDisplayName($actor,$actor->userId);
                if($requesterName===null)throw new \InvalidArgumentException('REQUESTER_UNAVAILABLE');
                $formData=['vehicle_registration'=>$vehicleRegistration,'requester_name'=>$requesterName,'driver_name'=>$driverName];
                $transferContext=['vehicle_id'=>(int)$vehicleId,'driver_user_id'=>$selectedDriverId,'vehicle_label'=>$vehicleLabel,'vehicle_registration'=>$vehicleRegistration,'vehicle_province'=>$vehicleProvince];
                if($hasCalculationTransfer) {
                    $window=BookingCalendarWindow::fromTravelQuery($_GET);
                    if(substr($window->startLocal,0,10)<(new \DateTimeImmutable('now',new \DateTimeZone('Asia/Bangkok')))->format('Y-m-d'))throw new \InvalidArgumentException('TRAVEL_DATE_IN_PAST');
                    $fuelType=$_GET['fuel_type']??'';
                    if(!is_string($fuelType) || ($fuelType!=='' && !FuelTypeCatalog::contains($fuelType)))throw new \InvalidArgumentException('FUEL_TYPE_INVALID');
                    $travelSnapshot=TravelSnapshot::preview($_GET,$fuelType);
                    if($travelSnapshot===null)throw new \InvalidArgumentException('TRAVEL_PREVIEW_INVALID');
                    $travelContext=TravelSnapshot::requestContext($_GET);
                    $startDate=substr($window->startLocal,0,10);$endDate=substr($window->endLocal,0,10);
                    $formData=[
                        'vehicle_registration'=>$vehicleRegistration,
                        'destination'=>$travelSnapshot['destination'],
                        'departure_date'=>self::thaiDate($startDate),'departure_time'=>substr($window->startLocal,11,5),
                        'return_date'=>self::thaiDate($endDate),'return_time'=>substr($window->endLocal,11,5),
                    ];
                    $transferContext=['vehicle_id'=>(int)$vehicleId,'driver_user_id'=>$selectedDriverId,'vehicle_label'=>$vehicleLabel,'vehicle_registration'=>$vehicleRegistration,'vehicle_province'=>$vehicleProvince,
                        'origin'=>$travelSnapshot['origin'],'start'=>$window->startLocal,'end'=>$window->endLocal];
                } elseif(isset($_GET['start'],$_GET['end'],$_GET['origin'],$_GET['destination'],$_GET['origin_lat'],$_GET['origin_lng'],$_GET['destination_lat'],$_GET['destination_lng'])) {
                    $window=BookingCalendarWindow::fromTravelQuery($_GET);
                    foreach(['origin_lat'=>[-90,90],'destination_lat'=>[-90,90],'origin_lng'=>[-180,180],'destination_lng'=>[-180,180]] as $key=>[$min,$max]) { $v=$_GET[$key]; if(!is_string($v)||!is_numeric($v)||(float)$v<$min||(float)$v>$max) throw new \InvalidArgumentException('LOCATION_INVALID'); }
                    if(substr($window->startLocal,0,10)<(new \DateTimeImmutable('now',new \DateTimeZone('Asia/Bangkok')))->format('Y-m-d'))throw new \InvalidArgumentException('CALENDAR_DATE_IN_PAST');
                    $origin=self::transferLocation($_GET['origin'],$_GET['origin_source']??null,160); $destination=self::transferLocation($_GET['destination'],$_GET['destination_source']??null,500);
                    $travelContext=TravelSnapshot::requestContext($_GET);
                    $formData=['vehicle_registration'=>$vehicleRegistration,'destination'=>$destination,'departure_date'=>self::thaiDate(substr($window->startLocal,0,10)),'departure_time'=>substr($window->startLocal,11,5),'return_date'=>self::thaiDate(substr($window->endLocal,0,10)),'return_time'=>substr($window->endLocal,11,5)];
                    $transferContext=['vehicle_id'=>(int)$vehicleId,'driver_user_id'=>$selectedDriverId,'vehicle_label'=>$vehicleLabel,'vehicle_registration'=>$vehicleRegistration,'vehicle_province'=>$vehicleProvince,'origin'=>$origin,'start'=>$window->startLocal,'end'=>$window->endLocal];
                } else throw new \InvalidArgumentException('TRANSFER_SELECTION_REQUIRED');
                $formData['requester_name'] = $requesterName;
                $formData['driver_name'] = $driverName;
            } catch (\InvalidArgumentException) {
                http_response_code(422);$formData=[];$transferContext=null;$travelSnapshot=null;$travelContext=null;$transferError='ข้อมูลรถ วันเวลา หรือสถานที่ใน URL ไม่ครบหรือไม่ถูกต้อง โปรดกลับไปเลือกข้อมูลจากขั้นตอนก่อนหน้า';
            } catch (\Throwable) {
                http_response_code(422);$formData=[];$travelSnapshot=null;$transferContext=null;$travelContext=null;$transferError='ข้อมูลรถ วันเวลา หรือสถานที่ไม่ถูกต้อง โปรดกลับไปเลือกข้อมูลใหม่';
            }
        }
        // Approval fields are fixture-owned, never URL-owned, and are omitted for roles without decision authority.
        if(!$formPermissions['section3'])foreach(self::SECTION3_FIELDS as $key)$formData[$key]='';
        $csrfToken=session_status()===PHP_SESSION_ACTIVE?\App\Core\Csrf::token():'';
        $submissionKey='';
        if($formPermissions['canSubmit']&&session_status()===PHP_SESSION_ACTIVE){
            $submissionKey=bin2hex(random_bytes(32));
            $_SESSION['booking_submission_keys'][$submissionKey]=time();
            $_SESSION['booking_submission_keys']=array_slice($_SESSION['booking_submission_keys'],-20,null,true);
        }
        $draft = $_SESSION['request_form_draft'][$actor->userId] ?? null;
        $draftVersion = (int)($draft['version'] ?? 0);
        if (!$exampleReadOnly && isset($_GET['resume']) && $draft && !$transferError) {
            $formData = array_replace($formData, $draft['fields']);
            if(is_array($draft['travel_context']??null))$travelContext=TravelSnapshot::requestContext($draft['travel_context']);
            $draftDriverId=$draft['driver_user_id']??null;
            if(is_int($draftDriverId)&&$draftDriverId>0) {
                try {
                    $vehicles=$this->vehicleCalendar??\App\Services\VehicleCalendarFactory::create();
                    $driverAccounts=$vehicles->drivers($actor);$driverName=null;
                    foreach($driverAccounts as $driverAccount)if((int)$driverAccount['user_id']===$draftDriverId){$driverName=(string)$driverAccount['display_name'];break;}
                    if($driverName!==null){$selectedDriverId=$draftDriverId;$formData['driver_name']=$driverName;$transferContext=['vehicle_id'=>(int)($draft['vehicle_id']??0),'driver_user_id'=>$draftDriverId];}
                } catch (\Throwable) { $selectedDriverId=null; }
            }
        }
        View::render('form-preview', ['draftVersion'=>$draftVersion,'draftVehicle'=>$draft['vehicle_id'] ?? '', 'driverAccounts'=>$driverAccounts,'selectedDriverId'=>$selectedDriverId,'formData'=>$formData,'example'=>$hasTransfer?'':$example,'exampleReadOnly'=>$exampleReadOnly,'transferContext'=>$transferContext,'travelSnapshot'=>$travelSnapshot,'travelContext'=>$travelContext,'transferError'=>$transferError,'formPermissions'=>$formPermissions,'documentBack'=>$policy->landingPath($actor->roles),'submissionGateOpen'=>\App\Core\BookingRuntimeFeature::submissionEnabled(),'canClearSessionDraft'=>(new AuthorizationPolicy())->allows($actor->roles,'booking.draft.clear_own') && $draftVersion>0 && !$exampleReadOnly,'csrfToken'=>$csrfToken,'submissionKey'=>$submissionKey]);
    }

    public function saveDraft(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles, 'booking.submit_own')) throw new AuthorizationException();
        if (!\App\Core\Csrf::valid($_POST['_token'] ?? null)) { http_response_code(419); return; }
        $current = $_SESSION['request_form_draft'][$actor->userId]['version'] ?? 0;
        if ((string)$current !== ($_POST['draft_version'] ?? null)) { http_response_code(409); return; }
        try {
            $fields = \App\Modules\Booking\A4RequestSnapshot::restore(\App\Modules\Booking\A4RequestSnapshot::encode($_POST));
            $vehicle = $_POST['vehicle_id'] ?? '';
            if (!is_string($vehicle) || !preg_match('/^\d{0,10}$/D', $vehicle)) throw new \InvalidArgumentException();
            $travelContext=null;
            if(array_key_exists('travel_context',$_POST)){
                if(!is_array($_POST['travel_context']))throw new \InvalidArgumentException();
                $travelContext=TravelSnapshot::requestContext($_POST['travel_context']);
                if($travelContext===null)throw new \InvalidArgumentException();
            }
            $rawDriver=$_POST['driver_user_id']??null;
            if(!is_string($rawDriver)||!ctype_digit($rawDriver)||strlen($rawDriver)>10||(int)$rawDriver<1)throw new \InvalidArgumentException();
            $driverId=(int)$rawDriver;$vehicles=$this->vehicleCalendar??\App\Services\VehicleCalendarFactory::create();
            $available=false;foreach($vehicles->drivers($actor) as $driver)if((int)$driver['user_id']===$driverId){$available=true;break;}
            if(!$available)throw new \InvalidArgumentException();
        } catch (\InvalidArgumentException|\RuntimeException) { http_response_code(422); return; }
        $_SESSION['request_form_draft'][$actor->userId] = ['fields'=>$fields, 'vehicle_id'=>$vehicle, 'driver_user_id'=>$driverId, 'travel_context'=>$travelContext, 'version'=>$current+1];
        header('Content-Type: application/json');
        echo json_encode(['version'=>$current+1], JSON_THROW_ON_ERROR);
    }

    public function clearSessionDraft(AuthenticatedPrincipal $actor): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        if (!(new AuthorizationPolicy())->allows($actor->roles, 'booking.draft.clear_own')) {
            http_response_code(403);
            echo json_encode(['status'=>'error','code'=>'FORBIDDEN'], JSON_THROW_ON_ERROR);
            return;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            http_response_code(503);
            echo json_encode(['status'=>'error','code'=>'SESSION_UNAVAILABLE'], JSON_THROW_ON_ERROR);
            return;
        }
        if (!\App\Core\Csrf::valid($_POST['_token'] ?? null)) {
            http_response_code(419);
            echo json_encode(['status'=>'error','code'=>'CSRF_INVALID'], JSON_THROW_ON_ERROR);
            return;
        }
        unset($_SESSION['request_form_draft'][$actor->userId]);
        if (empty($_SESSION['request_form_draft'])) unset($_SESSION['request_form_draft']);
        echo json_encode(['status'=>'cleared'], JSON_THROW_ON_ERROR);
    }

    private static function text(mixed $value,int $limit,bool $required): string
    {
        if(!is_string($value) || self::length($value)>$limit || ($required && trim($value)===''))throw new \InvalidArgumentException('TRAVEL_TEXT_INVALID');
        return trim($value);
    }

    private static function transferLocation(mixed $label,mixed $source,int $limit): string
    {
        $clean=self::text($label,$limit,false);
        if($source===null)$source=$clean===''?'map':'named';
        if(!is_string($source)||!in_array($source,['map','search','preset','named'],true))throw new \InvalidArgumentException('LOCATION_SOURCE_INVALID');
        if(($source==='map'&&$clean!=='')||($source!=='map'&&$clean===''))throw new \InvalidArgumentException('LOCATION_LABEL_SOURCE_MISMATCH');
        return $clean;
    }

    private static function length(string $value): int
    {
        if(function_exists('mb_strlen'))return mb_strlen($value);
        $matches=preg_match_all('/./us',$value);
        return $matches===false?PHP_INT_MAX:$matches;
    }
    private static function thaiDate(string $date): string
    {
        $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('Asia/Bangkok'));
        if(!$parsed || $parsed->format('Y-m-d')!==$date)throw new \InvalidArgumentException('TRAVEL_DATE_INVALID');
        $months=['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
        return $parsed->format('j').' '.$months[(int)$parsed->format('n')-1].' '.((int)$parsed->format('Y')+543);
    }
}
