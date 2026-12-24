<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\AuthorizationException;
use App\Core\Csrf;
use App\Core\View;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\BookingCalendarService;
use App\Modules\Booking\BookingCalendarWindow;
use App\Modules\Booking\VehicleCalendarService;
use App\Modules\Booking\TravelSnapshot;
use App\Services\AuthorizationPolicy;
use App\Services\BookingCalendarFactory;
use App\Services\VehicleCalendarFactory;
use DateTimeImmutable;
use DateTimeZone;

final class BookingCalendarController
{
    private const CALENDAR_MAP_ENABLED = false;

    public function __construct(private readonly ?BookingCalendarService $calendar=null,private readonly ?VehicleCalendarService $vehicleCalendar=null) {}
    /** Store the validated calendar form in this user's session; personal data never enters the URL. */
    public function preview(AuthenticatedPrincipal $actor): void
    {
        $expectsJson=($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='XMLHttpRequest' && str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json');
        if($expectsJson)header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.submit_own')) { if(!$expectsJson){if(session_status()===PHP_SESSION_ACTIVE)$_SESSION['calendar_form_error']='ไม่มีสิทธิ์ดำเนินการ';http_response_code(303);header('Location: '.\app_url('/bookings/calendar'));return;}http_response_code(403);echo json_encode(['error'=>'FORBIDDEN']);return; }
        if (!Csrf::valid($_POST['_token']??null)) { if(!$expectsJson){if(session_status()===PHP_SESSION_ACTIVE)$_SESSION['calendar_form_error']='เซสชันหมดอายุ กรุณาลองส่งอีกครั้ง';http_response_code(303);header('Location: '.\app_url('/bookings/calendar'));return;}http_response_code(419);echo json_encode(['error'=>'CSRF_INVALID']);return; }
        if (session_status()!==PHP_SESSION_ACTIVE) { if(!$expectsJson){http_response_code(303);header('Location: '.\app_url('/bookings/calendar'));return;}http_response_code(503);echo json_encode(['error'=>'SESSION_UNAVAILABLE']);return; }
        try {
            $post=$_POST;
            $id=$post['vehicle_id']??null;$driverId=$post['driver_user_id']??null;
            if(!is_string($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||!is_string($driverId)||!preg_match('/^[1-9][0-9]{0,9}$/D',$driverId))throw new \InvalidArgumentException();
            $window=BookingCalendarWindow::fromTravelQuery($post);
            if(substr($window->startLocal,0,10)<(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format('Y-m-d'))throw new \InvalidArgumentException();
            $travel=self::CALENDAR_MAP_ENABLED?TravelSnapshot::requestContext($post):null;
            if(self::CALENDAR_MAP_ENABLED && $travel===null)throw new \InvalidArgumentException();
            $vehicles=$this->vehicleCalendar??VehicleCalendarFactory::create();
            $vehicle=$vehicles->vehicle($actor,(int)$id);
            $driverName=null;
            foreach($vehicles->drivers($actor) as $driver)if((int)$driver['user_id']===(int)$driverId){$driverName=(string)$driver['display_name'];break;}
            if($driverName===null)throw new \InvalidArgumentException();
            $count=$post['passenger_count']??null;
            if(!is_string($count)||!preg_match('/^[1-9][0-9]{0,4}$/D',$count)||(int)$count>(int)$vehicle['passenger_capacity'])throw new \InvalidArgumentException('CAPACITY');
            $quote=$vehicles->quote($actor,(int)$id,$window);
            if(($quote['availability_confirmed']??false)!==true||($quote['available']??0)<1)throw new \InvalidArgumentException('UNAVAILABLE');
            $name=$vehicles->accountDisplayName($actor,$actor->userId);
            if($name===null)throw new \InvalidArgumentException();
            $text=static function(string $key,int $limit,bool $required=false)use($post):string {
                $value=$post[$key]??'';
                if(!is_string($value))throw new \InvalidArgumentException();
                $length=function_exists('mb_strlen')?mb_strlen($value,'UTF-8'):preg_match_all('/./us',$value);
                if($length===false||preg_match('/[\x00-\x1F\x7F]/',$value)||$length>$limit||($required&&trim($value)===''))throw new \InvalidArgumentException();
                return trim($value);
            };
            $type=$text('travel_type',30,true);$expense=$text('expense_source',30,true);
            if(!in_array($type,['within_province','outside_province'],true)||!in_array($expense,['institute_budget','project_budget','other_expenses','driver_extra_pay'],true))throw new \InvalidArgumentException();
            if(self::CALENDAR_MAP_ENABLED){
                $origin=(string)($travel['origin']??'');
                $destination=$text('a4_destination',500,true);
            } else {
                $origin=$text('origin',160,true);
                $destination=$text('destination',500,true);
            }
            $fields=['requester_name'=>$name,'requester_printed_name'=>$name,
                'requester_position'=>$text('requester_position',150),'requester_affiliation'=>$text('requester_affiliation',255),
                'requester_phone'=>$text('requester_phone',30,true),'destination'=>$destination,'purpose'=>$text('purpose',5000,true),
                'passenger_count'=>$count,'travel_type'=>$type,'expense_source'=>$expense,
                'project_expense_details'=>$expense==='project_budget'?$text('project_expense_details',5000,true):'',
                'expense_source_details'=>in_array($expense,['other_expenses','driver_extra_pay'],true)?$text('expense_source_details',5000):'',
                'departure_date'=>self::thaiDate(substr($window->startLocal,0,10)),'departure_time'=>substr($window->startLocal,11,5),
                'return_date'=>self::thaiDate(substr($window->endLocal,0,10)),'return_time'=>substr($window->endLocal,11,5)];
            $priorDate=$_SESSION['calendar_form_transfer'][$actor->userId]['application_date']??null;
            $application=is_string($priorDate)?DateTimeImmutable::createFromFormat('!Y-m-d',$priorDate,new DateTimeZone('Asia/Bangkok')):false;
            if($application===false)$application=new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok'));
            $months=[1=>'มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
            $fields['application_day']=$application->format('j');$fields['application_month']=$months[(int)$application->format('n')];$fields['application_year']=(string)((int)$application->format('Y')+543);
            $optional=isset($post['additional_info_enabled'])&&$post['additional_info_enabled']==='1';
            $pickupLocation=$optional?$text('pickup_location',500):'';
            $fields['pickup_location']=$pickupLocation!==''?$pickupLocation:$origin;
            foreach(['pickup_person_name'=>150,'pickup_person_phone'=>30,'dropoff_location'=>500,'coordinator_name'=>150,'coordinator_phone'=>30] as $key=>$limit)$fields[$key]=$optional?$text($key,$limit):'';
            foreach(['pickup','dropoff'] as $stop){
                $date=$optional?$text($stop.'_date',10):'';$time=$optional?$text($stop.'_time',5):'';
                if($date!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||($parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Asia/Bangkok')))===false||$parsed->format('Y-m-d')!==$date))throw new \InvalidArgumentException();
                if($time!==''&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time))throw new \InvalidArgumentException();
                $fields[$stop.'_day']=$date!==''?$parsed->format('j'):'';$fields[$stop.'_month']=$date!==''?$months[(int)$parsed->format('n')]:'';$fields[$stop.'_year']=$date!==''?(string)((int)$parsed->format('Y')+543):'';$fields[$stop.'_time']=$time;
            }
            $query=[];
            $transferKeys=self::CALENDAR_MAP_ENABLED
                ?['vehicle_id','driver_user_id','start','end','start_date','start_time','end_date','end_time','origin','origin_source','origin_lat','origin_lng','destination','destination_source','destination_lat','destination_lng']
                :['vehicle_id','driver_user_id','start','end','start_date','start_time','end_date','end_time','origin','destination'];
            foreach($transferKeys as $key)if(isset($post[$key])&&is_string($post[$key]))$query[$key]=$post[$key];
            $_SESSION['calendar_form_transfer'][$actor->userId]=['query'=>$query,'fields'=>$fields,'optional_dates'=>['pickup_date'=>$optional?($post['pickup_date']??''):'','dropoff_date'=>$optional?($post['dropoff_date']??''):''],'optional_info_enabled'=>$optional,'travel_context'=>$travel,'application_date'=>$application->format('Y-m-d'),'baseline_draft_version'=>(int)($_SESSION['request_form_draft'][$actor->userId]['version']??0)];
            $next=\app_url('/form-preview?calendar=1');
            if(!$expectsJson){http_response_code(303);header('Location: '.$next);return;}
            echo json_encode(['status'=>'ready','next'=>$next],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(\InvalidArgumentException $error) {
            $code=$error->getMessage()==='CAPACITY'?'CAPACITY':($error->getMessage()==='UNAVAILABLE'?'UNAVAILABLE':'INVALID_FORM');
            if(!$expectsJson){$_SESSION['calendar_form_error']='กรุณาตรวจข้อมูล จำนวนผู้โดยสาร และช่วงเวลารถอีกครั้ง';http_response_code(303);header('Location: '.\app_url('/bookings/calendar'));return;}
            http_response_code(422);echo json_encode(['error'=>$code,'message'=>'กรุณาตรวจข้อมูลและช่วงเวลารถอีกครั้ง'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(\Throwable $failure) {
            \App\Core\ErrorReporter::report($failure);
            if(!$expectsJson){$_SESSION['calendar_form_error']='ยังเปิดเอกสารไม่ได้ กรุณาลองใหม่';http_response_code(303);header('Location: '.\app_url('/bookings/calendar'));return;}
            http_response_code(503);echo json_encode(['error'=>'PREVIEW_UNAVAILABLE','message'=>'ยังเปิดเอกสารไม่ได้ กรุณาลองใหม่'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
    }
    private static function thaiDate(string $value): string
    {
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Bangkok'));
        if($date===false||$date->format('Y-m-d')!==$value)throw new \InvalidArgumentException();
        $months=[1=>'มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
        return $date->format('j').' '.$months[(int)$date->format('n')].' '.((int)$date->format('Y')+543);
    }
    public function availability(AuthenticatedPrincipal $actor): void
    {
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');
        try {
            if (!(new AuthorizationPolicy())->allows($actor->roles,'calendar.view')) throw new AuthorizationException();
            $rawVehicle=$_GET['vehicle_id']??null;$start=$_GET['start']??null;$end=$_GET['end']??null;
            if(!is_string($rawVehicle) || !ctype_digit($rawVehicle) || strlen($rawVehicle)>10 || (int)$rawVehicle<1) throw new \InvalidArgumentException('VEHICLE_ID_INVALID');
            $window=BookingCalendarWindow::fromQuery(['start'=>$start,'end'=>$end]);
            $service=$this->vehicleCalendar ?? VehicleCalendarFactory::create();
            $quote=$service->quote($actor,(int)$rawVehicle,$window);
            $available=($quote['availability_confirmed']??false)===true && ($quote['available']??0)>0;
            http_response_code(200);echo json_encode(['available'=>$available],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch (AuthorizationException) {
            http_response_code(403);echo json_encode(['error'=>'FORBIDDEN'],JSON_THROW_ON_ERROR);
        } catch (\InvalidArgumentException) {
            http_response_code(422);echo json_encode(['error'=>'SELECTION_INVALID'],JSON_THROW_ON_ERROR);
        } catch (\Throwable $failure) {
            \App\Core\ErrorReporter::report($failure);
            http_response_code(503);echo json_encode(['error'=>'AVAILABILITY_UNAVAILABLE'],JSON_THROW_ON_ERROR);
        }
    }
    public function index(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'calendar.view')) throw new AuthorizationException();
        $defaultMonth=(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format('Y-m');
        $month=$_GET['month'] ?? $defaultMonth;
        $error=$_SESSION['calendar_form_error']??null;unset($_SESSION['calendar_form_error']);$days=[];$quote=null;$window=null;$showCounts=false;$vehicles=[];$selectedVehicle=null;$vehicleUnavailable=false;$drivers=[];
        $vehicleId=null;$selectedDriverId=null;
        // Real editable defaults, rather than time placeholders that look filled.
        $dates=['start_date'=>'','end_date'=>'','start_time'=>'08:00','end_time'=>'17:00'];
        $storedCalendarTransfer=$_SESSION['calendar_form_transfer'][$actor->userId]??null;
        $calendarResume=(($_GET['restore_form']??null)==='1'&&is_array($storedCalendarTransfer));
        $calendarTransfer=$calendarResume?$storedCalendarTransfer:null;
        unset($_SESSION['calendar_form_transfer'][$actor->userId]);
        $calendarFields=is_array($calendarTransfer['fields']??null)?$calendarTransfer['fields']:[];
        $calendarOptionalDates=is_array($calendarTransfer['optional_dates']??null)?$calendarTransfer['optional_dates']:[];
        $savedDraft=$_SESSION['request_form_draft'][$actor->userId]??null;
        if(is_array($calendarTransfer) && is_array($savedDraft['fields']??null) && (int)($savedDraft['version']??0)>(int)($calendarTransfer['baseline_draft_version']??PHP_INT_MAX)){
            $calendarFields=array_replace($calendarFields,$savedDraft['fields']);
            foreach(['pickup','dropoff'] as $stop){
                $monthNames=['มกราคม'=>1,'กุมภาพันธ์'=>2,'มีนาคม'=>3,'เมษายน'=>4,'พฤษภาคม'=>5,'มิถุนายน'=>6,'กรกฎาคม'=>7,'สิงหาคม'=>8,'กันยายน'=>9,'ตุลาคม'=>10,'พฤศจิกายน'=>11,'ธันวาคม'=>12];
                $day=(int)($calendarFields[$stop.'_day']??0);$travelMonthNumber=$monthNames[$calendarFields[$stop.'_month']??'']??0;$year=(int)($calendarFields[$stop.'_year']??0)-543;
                $calendarOptionalDates[$stop.'_date']=checkdate($travelMonthNumber,$day,$year)?sprintf('%04d-%02d-%02d',$year,$travelMonthNumber,$day):'';
            }
        }
        $savedQuery=is_array($calendarTransfer['query']??null)?$calendarTransfer['query']:[];
        $calendarOptionalInfoEnabled=is_bool($calendarTransfer['optional_info_enabled']??null)
            ?$calendarTransfer['optional_info_enabled']
            :(array_filter(array_map(static fn($k)=>$calendarFields[$k]??'', ['pickup_person_name','pickup_person_phone','pickup_location','dropoff_location','coordinator_name','coordinator_phone']))!==[]||array_filter($calendarOptionalDates)!==[]);
        if(!self::CALENDAR_MAP_ENABLED && is_string($calendarFields['destination']??null))$savedQuery['destination']=$calendarFields['destination'];
        if(!isset($_GET['start_date']) && $savedQuery!==[]){
            foreach($dates as $key=>$_)if(is_string($savedQuery[$key]??null))$dates[$key]=$savedQuery[$key];
            if(is_string($savedQuery['vehicle_id']??null))$_GET['vehicle_id']=$savedQuery['vehicle_id'];
            if(is_string($savedQuery['driver_user_id']??null))$_GET['driver_user_id']=$savedQuery['driver_user_id'];
            if(is_string($savedQuery['start_date']??null))$month=substr($savedQuery['start_date'],0,7);
        }
        foreach ($dates as $key=>$_) {
            if (is_string($_GET[$key] ?? null) && ($_GET[$key]!=='' || !in_array($key,['start_time','end_time'],true))) $dates[$key]=$_GET[$key];
        }
        $monthValid=is_string($month)&&preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D',$month)===1;
        if(!$monthValid){$month=$defaultMonth;http_response_code(422);$error='เดือน วันที่ หรือเวลาไม่ถูกต้อง';}
        if($dates['start_date']!==''&&$dates['end_date']!==''&&$dates['start_time']!==''&&$dates['end_time']!==''){
            try{$window=BookingCalendarWindow::fromQuery(['start'=>$dates['start_date'].'T'.$dates['start_time'],'end'=>$dates['end_date'].'T'.$dates['end_time']]);}
            catch(\InvalidArgumentException){http_response_code(422);$error='เดือน วันที่ หรือเวลาไม่ถูกต้อง';}
        }
        $driverUnavailable=false;$vehicleReadSucceeded=false;$driverReadSucceeded=false;$vehicleService=$this->vehicleCalendar;
        if($vehicleService===null){
            try{$vehicleService=VehicleCalendarFactory::create();}
            catch(\Throwable $failure){$vehicleUnavailable=true;$driverUnavailable=true;\App\Core\ErrorReporter::report($failure);http_response_code(503);$error='ยังอ่านข้อมูลปฏิทินจากฐานข้อมูลไม่ได้ [VEHICLE_CALENDAR_NOT_READY] ต้องตรวจสิทธิ์อ่านและ Schema';}
        }
        if($vehicleService!==null&&!$vehicleUnavailable){
            try{$vehicles=$vehicleService->vehicles($actor);$vehicleReadSucceeded=true;}
            catch(\Throwable $failure){$vehicleUnavailable=true;$driverUnavailable=true;\App\Core\ErrorReporter::report($failure);http_response_code(503);$error='ยังอ่านข้อมูลปฏิทินจากฐานข้อมูลไม่ได้ [CALENDAR_READ_FAILED] ต้องตรวจสิทธิ์อ่านและ Schema';}
            if($vehicleReadSucceeded){
                try{$drivers=$vehicleService->drivers($actor);$driverReadSucceeded=true;}
                catch(\Throwable $failure){$driverUnavailable=true;\App\Core\ErrorReporter::report($failure);http_response_code(503);$error='ยังอ่านข้อมูลปฏิทินจากฐานข้อมูลไม่ได้ [CALENDAR_READ_FAILED] ต้องตรวจสิทธิ์อ่านและ Schema';}
            }
        }
        if($vehicleReadSucceeded){
            $rawDriver=$_GET['driver_user_id']??'';
            if(is_string($rawDriver)&&ctype_digit($rawDriver)&&strlen($rawDriver)<=10&&(int)$rawDriver>0){
                foreach($drivers as $driver)if((int)$driver['user_id']===(int)$rawDriver){$selectedDriverId=(int)$rawDriver;break;}
            }
            if($selectedDriverId===null&&$drivers!==[])$selectedDriverId=(int)$drivers[0]['user_id'];
            if($vehicles!==[]){
                $rawVehicle=$_GET['vehicle_id']??'';
                $requestedVehicleId=is_string($rawVehicle)&&ctype_digit($rawVehicle)&&strlen($rawVehicle)<=10&&(int)$rawVehicle>0?(int)$rawVehicle:null;
                $selectedVehicle=$vehicles[0];
                foreach($vehicles as $vehicle)if((int)$vehicle['id']===$requestedVehicleId){$selectedVehicle=$vehicle;break;}
                $vehicleId=(int)$selectedVehicle['id'];
                if($monthValid){
                    try{$result=$vehicleService->month($actor,$vehicleId,$month);if($window!==null)$quote=$vehicleService->quote($actor,$vehicleId,$window);$days=$result['days'];$showCounts=$result['showCounts'];}
                    catch(\Throwable $failure){\App\Core\ErrorReporter::report($failure);http_response_code(503);$error='ยังอ่านข้อมูลปฏิทินจากฐานข้อมูลไม่ได้ [CALENDAR_READ_FAILED] ต้องตรวจสิทธิ์อ่านและ Schema';}
                }
            }
        }
        // Render unknown days after a failed read; never turn a query failure into an empty/free schedule.
        if($days===[] && $selectedVehicle!==null && is_string($month)) {
            $first=DateTimeImmutable::createFromFormat('!Y-m-d',$month.'-01',new DateTimeZone('Asia/Bangkok'));
            if($first!==false && $first->format('Y-m')===$month) {
                $last=$first->modify('first day of next month');
                for($day=$first;$day<$last;$day=$day->modify('+1 day'))$days[]=['date'=>$day->format('Y-m-d'),'status'=>'unchecked','pending'=>0,'confirmed'=>0];
            }
        }
        View::renderWithWorkspaceLayout('booking/calendar',[
            'pageTitle'=>'ปฏิทินการใช้รถ','activeNav'=>'booking-calendar','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'workspaceDisplayName'=>$actor->displayName,
            'month'=>is_string($month)?$month:$defaultMonth,'days'=>$days,'showCounts'=>$showCounts,'quote'=>$quote,'window'=>$window,'dates'=>$dates,'error'=>$error,
            'vehicles'=>$vehicles,'selectedVehicle'=>$selectedVehicle,'vehicleId'=>$vehicleId,'vehicleUnavailable'=>$vehicleUnavailable,'drivers'=>$drivers,'selectedDriverId'=>$selectedDriverId,'driverUnavailable'=>$driverUnavailable,
            'canPrepareForm'=>(new AuthorizationPolicy())->allows($actor->roles,'booking.submit_own'),
            'calendarFields'=>$calendarFields,'calendarQuery'=>$savedQuery,'calendarOptionalDates'=>$calendarOptionalDates,'calendarOptionalInfoEnabled'=>$calendarOptionalInfoEnabled,'calendarMapEnabled'=>self::CALENDAR_MAP_ENABLED,'calendarResume'=>$calendarResume,'csrfToken'=>Csrf::token(),
        ]);
    }
}
