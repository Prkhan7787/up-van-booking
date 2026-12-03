<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\AuthorizationException;
use App\Core\View;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\RequesterA4Presenter;
use App\Modules\Booking\RequesterDraftService;
use App\Modules\Booking\BookingRequestDeletionService;
use App\Modules\Booking\BookingCalendarWindow;
use App\Modules\Booking\BangchakPriceFeed;
use App\Modules\Booking\RoadRouteGeometry;
use App\Modules\Booking\VehicleCalendarService;
use App\Services\AuthorizationPolicy;
use App\Services\RequesterBookingReadFactory;
use App\Services\VehicleCalendarFactory;
use App\Core\RequesterBookingUnavailableException;
use App\Core\BookingRuntimeFeature;
use App\Core\Csrf;
use App\Core\ErrorReporter;

/** Test-gated requester booking read and mutation endpoints. */
final class RequesterBookingController
{
    private const TRAVEL_ORIGIN='สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา';
    public function __construct(private readonly ?RequesterDraftService $drafts=null,private readonly bool $runtimeReadsEnabled=false,private readonly ?VehicleCalendarService $vehicleCalendar=null,private readonly ?RoadRouteGeometry $routeGeometry=null,private readonly ?BookingRequestDeletionService $allStatusDeleteService=null) {}
    public function calendarRouteGeometry(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'calendar.view')) throw new AuthorizationException();
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');
        try {
            $geometry=($this->routeGeometry ?? new RoadRouteGeometry())->between($_GET['origin_lat']??null,$_GET['origin_lng']??null,$_GET['destination_lat']??null,$_GET['destination_lng']??null);
            echo json_encode(['geometry'=>$geometry],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch (\InvalidArgumentException) {
            http_response_code(422);echo '{"error":"ROUTE_COORDINATES_INVALID"}';
        } catch (\Throwable) {
            http_response_code(503);echo '{"error":"ROAD_ROUTE_UNAVAILABLE"}';
        }
    }
    public function travelEstimate(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'travel_estimate.view')) throw new AuthorizationException();
        $selection=null;$selectedVehicle=null;$error=null;
        if ($_GET !== []) try {
            $selection=BookingCalendarWindow::fromTravelQuery($_GET);
            if (substr($selection->startLocal,0,10)<(new \DateTimeImmutable('now',new \DateTimeZone('Asia/Bangkok')))->format('Y-m-d')) throw new \InvalidArgumentException('BOOKING_DATE_IN_PAST');
            $raw=$_GET['vehicle_id'] ?? null;
            if (!is_string($raw) || !ctype_digit($raw) || strlen($raw)>10 || (int)$raw<1) throw new \InvalidArgumentException();
            $vehicleService=$this->vehicleCalendar ?? VehicleCalendarFactory::create();
            $selectedVehicle=$vehicleService->vehicle($actor,(int)$raw);
        } catch (\InvalidArgumentException) {http_response_code(422);$error='รถหรือช่วงวันเวลาไม่ถูกต้อง';}
        catch (\Throwable) {http_response_code(503);$error='ยังอ่านข้อมูลรถจากฐานทดสอบไม่ได้';}
        $policy=new AuthorizationPolicy();
        View::renderWithWorkspaceLayout('booking/travel-estimate',self::layout($actor,'แผนที่และคำนวณค่าเดินทาง')+['selection'=>$selection,'selectedVehicle'=>$selectedVehicle,'travelError'=>$error,'originLabel'=>self::TRAVEL_ORIGIN,'canPrepareBooking'=>$policy->allows($actor->roles,'booking.submit_own'),'canOpenBookingForm'=>$selection!==null && $selectedVehicle!==null && $policy->allows($actor->roles,'travel_estimate.view')]);
    }
    public function fuelPrices(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'travel_estimate.view')) throw new AuthorizationException();
        header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: private, no-store');
        try {
            $result=BangchakPriceFeed::read(dirname(__DIR__,2).'/storage/cache/bangchak-oil-price.json');
            echo json_encode(['status'=>'PASS']+$result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            http_response_code(503);echo '{"status":"UNAVAILABLE","code":"FUEL_PRICE_SOURCE_UNAVAILABLE"}';
        }
    }
    public function index(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.view_own')) throw new AuthorizationException();
        $page=self::positive($_GET['page'] ?? '1',10000);
        try {$drafts=$this->reader();} catch (RequesterBookingUnavailableException) {$this->unavailable($actor);return;}
        $rows=$drafts->listOwn($actor,$page);
        $hasNext=count($rows)>25;
        $policy=new AuthorizationPolicy();
        View::renderWithWorkspaceLayout('booking/mine',self::layout($actor,'คำขอของฉัน')+[
            'rows'=>array_slice($rows,0,25),'page'=>$page,'hasNext'=>$hasNext,
            'canDeleteOwnDraft'=>$policy->allows($actor->roles,'booking.draft.delete_own'),
            'draftDeleteEnabled'=>$policy->allows($actor->roles,'booking.draft.delete_own') && BookingRuntimeFeature::requesterDraftDeleteEnabled(),
            'canDeleteOwnRequest'=>$policy->allows($actor->roles,'booking.request.delete_own'),
            'allStatusDeleteEnabled'=>$policy->allows($actor->roles,'booking.request.delete_own') && $this->allStatusDeleteReady(),
            'csrfToken'=>Csrf::token(),
        ]);
    }
    public function deleteDraft(AuthenticatedPrincipal $actor): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.draft.delete_own')) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'บัญชีนี้ไม่มีสิทธิ์ลบแบบร่าง']);
            return;
        }
        if (!Csrf::valid($_POST['_token']??null)) {
            $this->mutationJson(419,['status'=>'error','code'=>'CSRF_INVALID','message'=>'คำขอหมดอายุ กรุณาโหลดหน้าใหม่']);
            return;
        }
        $id=self::positiveInt($_POST['booking_id']??null);
        $version=self::positiveInt($_POST['booking_version']??null);
        if ($id===null || $version===null) {
            $this->mutationJson(422,['status'=>'error','code'=>'BOOKING_VERSION_INVALID','message'=>'ข้อมูลแบบร่างไม่ถูกต้อง']);
            return;
        }
        try {
            $service=$this->drafts ?? BookingRuntimeFeature::requesterDraftDeleteService();
            if ($service===null) {
                $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_DRAFT_DELETE_GATE_CLOSED','message'=>'ระบบยังไม่เปิดให้ลบแบบร่าง']);
                return;
            }
            $service->deleteOwnDraft($actor,$id,$version);
            $this->mutationJson(200,['status'=>'deleted','message'=>'ลบแบบร่างแล้ว']);
        } catch (AuthorizationException) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'ไม่พบแบบร่างที่มีสิทธิ์จัดการ']);
        } catch (\DomainException) {
            $this->mutationJson(409,['status'=>'error','code'=>'BOOKING_DRAFT_DELETE_CONFLICT','message'=>'แบบร่างเปลี่ยนสถานะหรือถูกแก้ไขแล้ว กรุณาโหลดรายการใหม่']);
        } catch (\Throwable $error) {
            ErrorReporter::report($error);
            $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_DRAFT_DELETE_UNAVAILABLE','message'=>'ยังลบแบบร่างไม่ได้ กรุณาลองใหม่ภายหลัง']);
        }
    }
    public function deleteSubmittedRequest(AuthenticatedPrincipal $actor): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.submitted.delete_own')) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'ลบได้เฉพาะเจ้าของคำร้อง']);
            return;
        }
        if (!Csrf::valid($_POST['_token']??null)) {
            $this->mutationJson(419,['status'=>'error','code'=>'CSRF_INVALID','message'=>'คำขอหมดอายุ กรุณาโหลดหน้าใหม่']);
            return;
        }
        $id=self::positiveInt($_POST['booking_id']??null);
        $version=self::positiveInt($_POST['booking_version']??null);
        if ($id===null || $version===null) {
            $this->mutationJson(422,['status'=>'error','code'=>'BOOKING_VERSION_INVALID','message'=>'ข้อมูลคำร้องไม่ถูกต้อง']);
            return;
        }
        try {
            $service=$this->drafts ?? BookingRuntimeFeature::requesterSubmittedDeleteService();
            if ($service===null) {
                $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_SUBMITTED_DELETE_GATE_CLOSED','message'=>'ระบบยังไม่เปิดให้ลบคำร้อง']);
                return;
            }
            $service->deleteOwnSubmittedRequest($actor,$id,$version);
            $this->mutationJson(200,['status'=>'deleted','message'=>'ลบคำร้องแล้ว']);
        } catch (AuthorizationException) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'ไม่พบคำร้องที่มีสิทธิ์จัดการ']);
        } catch (\DomainException $error) {
            $message=$error->getMessage()==='BOOKING_SUBMITTED_DELETE_CONFLICT'
                ? 'คำร้องเปลี่ยนสถานะ/เวอร์ชัน หรือเจ้าหน้าที่เริ่มดำเนินการแล้ว จึงลบไม่ได้ กรุณาโหลดรายการใหม่'
                : 'ไม่สามารถลบคำร้องในสถานะปัจจุบันได้';
            $this->mutationJson(409,['status'=>'error','code'=>'BOOKING_SUBMITTED_DELETE_CONFLICT','message'=>$message]);
        } catch (\Throwable $error) {
            ErrorReporter::report($error);
            $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_SUBMITTED_DELETE_UNAVAILABLE','message'=>'ระบบยังไม่พร้อมให้ลบคำร้อง กรุณาติดต่อผู้ดูแลระบบ']);
        }
    }
    public function adminIndex(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.view_all')) throw new AuthorizationException();
        $page=self::positive($_GET['page'] ?? '1',10000);
        try {$drafts=$this->reader();} catch (RequesterBookingUnavailableException) {$this->unavailable($actor);return;}
        $rows=$drafts->listAll($actor,$page);
        $policy=new AuthorizationPolicy();
        View::renderWithWorkspaceLayout('booking/mine',self::layout($actor,'คำขอทั้งหมด')+[
            'rows'=>array_slice($rows,0,25),'page'=>$page,'hasNext'=>count($rows)>25,'listTitle'=>'คำขอทั้งหมด','listPath'=>'/bookings/admin',
            'canDeleteAnyRequest'=>$policy->allows($actor->roles,'booking.officer_request.delete'),
            'allStatusDeleteEnabled'=>$policy->allows($actor->roles,'booking.officer_request.delete') && $this->allStatusDeleteReady(),
            'csrfToken'=>Csrf::token(),
        ]);
    }

    public function deleteOwnAllStatus(AuthenticatedPrincipal $actor): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: private, no-store');
        if (!(new AuthorizationPolicy())->allows($actor->roles,'booking.request.delete_own')) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'ไม่มีสิทธิ์ลบคำร้องนี้']); return;
        }
        if (!Csrf::valid($_POST['_token']??null)) {
            $this->mutationJson(419,['status'=>'error','code'=>'CSRF_INVALID','message'=>'คำขอหมดอายุ กรุณาโหลดหน้าใหม่']); return;
        }
        $id=self::positiveInt($_POST['booking_id']??null);
        $version=self::positiveInt($_POST['booking_version']??null);
        if ($id===null || $version===null) {
            $this->mutationJson(422,['status'=>'error','code'=>'BOOKING_VERSION_INVALID','message'=>'ข้อมูลคำร้องไม่ถูกต้อง']); return;
        }
        try {
            $service=$this->allStatusDeleteService ?? BookingRuntimeFeature::allStatusDeleteService();
            if ($service===null) {
                $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_ALL_STATUS_DELETE_GATE_CLOSED','message'=>'การลบทุกสถานะยังไม่พร้อมใช้งาน']); return;
            }
            $result=$service->deleteOwn($actor,$id,$version);
            $this->mutationJson(200,['status'=>$result,'message'=>$result==='archived'
                ? 'นำคำร้องออกจากรายการส่วนตัวแล้ว งานยังคงอยู่ในรายการปฏิบัติงานของเจ้าหน้าที่'
                : 'ลบคำร้องแล้ว']);
        } catch (AuthorizationException) {
            $this->mutationJson(403,['status'=>'error','code'=>'FORBIDDEN','message'=>'ไม่พบคำร้องที่คุณมีสิทธิ์จัดการ']);
        } catch (\DomainException $error) {
            $message=$error->getMessage()==='BOOKING_DELETE_ASSIGNMENT_IN_PROGRESS'
                ? 'คำร้องนี้มีการเดินทางที่เริ่มแล้วหรือคนขับรับทราบ จึงยังลบไม่ได้'
                : 'คำร้องเปลี่ยนแปลงแล้ว กรุณาโหลดรายการใหม่';
            $this->mutationJson(409,['status'=>'error','code'=>$error->getMessage(),'message'=>$message]);
        } catch (\Throwable $error) {
            ErrorReporter::report($error);
            $this->mutationJson(503,['status'=>'error','code'=>'BOOKING_DELETE_UNAVAILABLE','message'=>'ระบบยังไม่พร้อมลบคำร้อง']);
        }
    }
    public function detail(AuthenticatedPrincipal $actor): void
    {
        $policy=new AuthorizationPolicy();
        if (!$policy->allows($actor->roles,'booking.view_own') && !$policy->allows($actor->roles,'booking.view_all')) throw new AuthorizationException();
        $id=self::positive($_GET['id'] ?? null);
        try {$drafts=$this->reader();} catch (RequesterBookingUnavailableException) {$this->unavailable($actor);return;}
        $row=$drafts->detail($actor,$id);
        if ($this->runtimeReadsEnabled && $this->drafts === null && $row['workflow_status'] !== 'draft'
            && !$policy->allows($actor->roles, 'booking.view_all')) {
            header('Location: /my/booking-requests/detail?id=' . $id, true, 303);
            return;
        }
        View::renderWithWorkspaceLayout('booking/detail',self::layout($actor,'รายละเอียดคำขอ')+['booking'=>$row,'backPath'=>(new AuthorizationPolicy())->allows($actor->roles,'booking.view_own') ? '/bookings' : '/bookings/admin']);
    }
    public function document(AuthenticatedPrincipal $actor): void
    {
        $policy=new AuthorizationPolicy();
        if (!$policy->allows($actor->roles,'booking.view_own') && !$policy->allows($actor->roles,'booking.view_all')) throw new AuthorizationException();
        $id=self::positive($_GET['id'] ?? null);
        try {$drafts=$this->reader();} catch (RequesterBookingUnavailableException) {$this->unavailable($actor);return;}
        $row=$drafts->detail($actor,$id);
        if ($this->runtimeReadsEnabled && $this->drafts === null && $row['workflow_status'] !== 'draft') {
            if ($policy->allows($actor->roles, 'booking.officer_queue.view')) {
                header('Location: /officer/booking-requests/detail?id=' . $id, true, 303);
                return;
            }
            if (!$policy->allows($actor->roles, 'booking.view_all')) {
                header('Location: /my/booking-requests/detail?id=' . $id, true, 303);
                return;
            }
        }
        View::render('form-preview',['formData'=>RequesterA4Presenter::formData($row),'example'=>'','documentMode'=>true,'sharedRow'=>$row,'documentBack'=>(new AuthorizationPolicy())->allows($actor->roles,'booking.view_own') ? '/bookings' : '/bookings/admin']);
    }
    private function unavailable(AuthenticatedPrincipal $actor): void
    {
        http_response_code(503);
        View::renderWithWorkspaceLayout('booking/unavailable',self::layout($actor,'คำขอยังไม่พร้อมใช้งาน'));
    }
    private function reader(): RequesterDraftService
    {
        if ($this->drafts!==null) return $this->drafts;
        if (!$this->runtimeReadsEnabled) throw new RequesterBookingUnavailableException();
        return RequesterBookingReadFactory::create();
    }
    private function allStatusDeleteReady(): bool
    {
        try { return BookingRuntimeFeature::allStatusDeleteService() !== null; }
        catch (\Throwable) { return false; }
    }
    private static function positive(mixed $value,int $maximum=2147483647): int
    {
        if (!is_string($value) || !ctype_digit($value) || strlen($value)>10 || (int)$value<1 || (int)$value>$maximum) throw new AuthorizationException();
        return (int)$value;
    }
    private static function positiveInt(mixed $value): ?int
    {
        $parsed=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>4294967295]]);
        return is_int($parsed) ? $parsed : null;
    }
    private function mutationJson(int $status,array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    private static function layout(AuthenticatedPrincipal $actor,string $title): array
    {
        return ['pageTitle'=>$title,'activeNav'=>'booking','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles];
    }
}
