<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Modules\Booking\A4RequestSnapshot;
use App\Modules\Booking\BookingApprovalService;
use App\Core\Csrf;
use App\Core\View;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\BookingSubmissionService;
use App\Modules\Booking\OfficerBookingDeletionService;
use App\Modules\Booking\BookingRequestDeletionService;
use App\Modules\Booking\RequesterA4Presenter;
use App\Services\AuthorizationPolicy;

final class OfficerBookingController
{
    public function __construct(
        private readonly ?BookingSubmissionService $service=null,
        private readonly ?BookingSubmissionService $editService=null,
        private readonly ?OfficerBookingDeletionService $deleteService=null,
        private readonly ?BookingRequestDeletionService $allStatusDeleteService=null,
    ) {}
    public function index(?AuthenticatedPrincipal $actor=null): void
    {
        $this->authorize($actor);
        if($this->service===null){http_response_code(503);View::renderWithWorkspaceLayout('booking/unavailable',$this->layout($actor,'คำร้องทั้งหมด')+['message'=>'หน้ายังไม่พร้อมใช้งาน ต้องอนุมัติ Read Capability และตรวจ Runtime Grants ก่อน']);return;}
        $page=$this->pageNumber($_GET['page']??'1');
        $statusFilter=$_GET['status']??'all';
        if(!is_string($statusFilter)||!in_array($statusFilter,['all','approved','rejected','pending'],true))$statusFilter='all';
        $policy = new AuthorizationPolicy();
        $canViewSummary = $policy->allows($actor->roles, 'reports.view');
        $reportCounts = ['total'=>0,'approved'=>0,'pending'=>0,'rejected'=>0];
        $reportsAvailable = false;
        if ($canViewSummary && BookingRuntimeFeature::officerReadEnabled()) {
            try {
                foreach ((new \App\Services\BookingReportService())->statusTotals() as $row) {
                    $status = (string)$row['workflow_status'];
                    $total = (int)$row['total'];
                    $reportCounts['total'] += $total;
                    if (in_array($status, ['awaiting_assignment','assigned','completed'], true)) {
                        $reportCounts['approved'] += $total;
                    } elseif (in_array($status, ['submitted','under_review'], true)) {
                        $reportCounts['pending'] += $total;
                    } elseif ($status === 'closed_rejected') {
                        $reportCounts['rejected'] += $total;
                    }
                }
                $reportsAvailable = true;
            } catch (\Throwable) {
                // An unavailable summary stays distinct from a real zero count.
            }
        }
        $activeVehicleCount = null;
        $activeDriverCount = null;
        if ($canViewSummary) {
            try {
                $vehicleCalendar = \App\Services\VehicleCalendarFactory::create();
                $activeVehicleCount = count($vehicleCalendar->vehicles($actor));
                $activeDriverCount = count($vehicleCalendar->drivers($actor));
            } catch (\Throwable) {
                // Keep unavailable resource reads distinct from a real zero count.
            }
        }
        $canDelete = $policy->allows($actor->roles, 'booking.officer_request.delete');
        $canRecall = $policy->allows($actor->roles, 'booking.officer_request.recall');
        $recallEnabled = $canRecall && BookingRuntimeFeature::officerReadEnabled() && BookingRuntimeFeature::officerEditEnabled();
        View::renderWithWorkspaceLayout('officer/booking-requests',$this->layout($actor,'คำร้องทั้งหมด')+[
            'rows'=>$this->service->officerList($actor,$page,$statusFilter),'page'=>$page,'statusFilter'=>$statusFilter,'canDelete'=>$canDelete,
            'canViewSummary'=>$canViewSummary,'reportCounts'=>$reportCounts,'reportsAvailable'=>$reportsAvailable,
            'activeVehicleCount'=>$activeVehicleCount,'activeDriverCount'=>$activeDriverCount,
            'canRecall'=>$canRecall,'recallEnabled'=>$recallEnabled,'recallCsrf'=>$recallEnabled ? Csrf::token() : '',
            'deleteEnabled'=>$canDelete && $this->deleteService!==null,
            'deleteCsrf'=>$canDelete && $this->deleteService!==null ? Csrf::token() : '',
            'allStatusDeleteEnabled'=>$canDelete && $this->allStatusDeleteService!==null,
            'allStatusDeleteCsrf'=>$canDelete && $this->allStatusDeleteService!==null ? Csrf::token() : '',
        ]);
    }
    public function detail(?AuthenticatedPrincipal $actor=null): void
    {
        $this->authorize($actor);
        if($this->service===null){http_response_code(503);View::renderWithWorkspaceLayout('booking/unavailable',$this->layout($actor,'รายละเอียดคำร้อง')+['message'=>'หน้ายังไม่พร้อมใช้งาน ต้องอนุมัติ Read Capability และตรวจ Runtime Grants ก่อน']);return;}
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!is_int($id))throw new AuthorizationException();
        $row=$this->service->officerDetail($actor,$id);
        $editable = in_array($row['workflow_status'], BookingApprovalService::EDITABLE, true);
        $canEdit = $editable && $this->editService !== null;
        $formData = RequesterA4Presenter::formData($row);
        $officerResult = A4RequestSnapshot::section3($row['a4_request_data'] ?? null, 'section3_officer_result');
        $section3 = $officerResult;
        if ($section3 === []) $section3 = A4RequestSnapshot::section3($row['a4_request_data'] ?? null, 'section3_draft');
        if ($section3 === []) $section3 = A4RequestSnapshot::section3($row['a4_request_data'] ?? null, 'section3_decision');
        $formData = array_replace($formData, $section3);
        $resultAlreadyRecorded = $officerResult !== []
            || in_array($row['workflow_status'] ?? '', ['awaiting_assignment', 'assigned', 'completed', 'closed_rejected'], true);
        if (!$resultAlreadyRecorded) {
            $openedAt = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Bangkok'));
            $formData['officer_printed_name'] = trim((string)($actor->displayName ?? ''));
            $formData['officer_day'] = $openedAt->format('j');
            $formData['officer_month'] = $openedAt->format('n');
            $formData['officer_year'] = (string)((int)$openedAt->format('Y') + 543);
        }
        $driverAccounts=[];$selectedDriverId=A4RequestSnapshot::driverUserId($row['a4_request_data']??null);
        if($canEdit) {
            try {$driverAccounts=\App\Services\VehicleCalendarFactory::create()->drivers($actor);}
            catch (\Throwable) {$driverAccounts=[];}
        }
        View::render('form-preview', [
            'formData'=>$formData, 'documentMode'=>!$canEdit, 'officerEditMode'=>$canEdit, 'officerDetailMode'=>true,
            'driverAccounts'=>$driverAccounts,'selectedDriverId'=>$selectedDriverId,
            'showForward'=>$editable,
            'sharedRow'=>$row,
            'forwardEnabled'=>$canEdit && BookingRuntimeFeature::officerReadEnabled(),
            'formPermissions'=>['requestFields'=>$canEdit,'vehicleFields'=>$canEdit,'section3'=>$canEdit],
            'documentBack'=>'/officer/booking-requests', 'officerRequestMeta'=>self::metadata($row),
            'csrfToken'=>Csrf::token(), 'bookingId'=>(int)$row['id'], 'bookingVersion'=>(int)$row['version'],
            'dmsPanel'=>$this->dmsPanel($actor,$row),
        ]);
    }

    /** Officer page that renders the saved document, builds its PDF in the browser and hands it to UP DMS. */
    public function dmsPrepare(?AuthenticatedPrincipal $actor=null): void
    {
        $this->authorize($actor);
        if($this->service===null)throw new AuthorizationException();
        $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!is_int($id))throw new AuthorizationException();
        $row=$this->service->officerDetail($actor,$id);
        $panel=$this->dmsPanel($actor,$row);
        if(empty($panel['canSend'])){
            http_response_code(409);
            View::renderWithWorkspaceLayout('booking/unavailable',$this->layout($actor,'เสนอเข้า DMS')+['message'=>(string)($panel['reason']??'ยังเสนอคำร้องนี้เข้า DMS ไม่ได้')]);
            return;
        }
        $formData=RequesterA4Presenter::formData($row);
        $section3=A4RequestSnapshot::section3($row['a4_request_data']??null,'section3_officer_result');
        if($section3!==[])$formData=array_replace($formData,$section3);
        View::render('form-preview', [
            'formData'=>$formData, 'documentMode'=>true, 'sharedRow'=>$row,
            'documentBack'=>'/officer/booking-requests/detail?id='.$id, 'officerRequestMeta'=>self::metadata($row),
            'csrfToken'=>Csrf::token(), 'bookingId'=>$id, 'bookingVersion'=>(int)$row['version'],
            'dmsPanel'=>['handoff'=>true,'checkOnly'=>($_GET['check']??'')==='1','state'=>$panel['state']??null],
        ]);
    }

    /** Receives the PDF built by dmsPrepare, freezes it for DMS to pull and returns the DMS hand-off URL. */
    public function dmsUpload(?AuthenticatedPrincipal $actor=null): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $approvalSaved=false;
        try {
            $this->authorize($actor);
            if($this->service===null)throw new AuthorizationException();
            if(!Csrf::valid($_POST['_token']??null)){$this->json(419,['error'=>'CSRF_INVALID']);return;}
            $id=filter_var($_POST['booking_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $version=filter_var($_POST['booking_version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!is_int($id)||!is_int($version)){$this->json(422,['error'=>'INVALID_INPUT']);return;}
            $row=$this->service->officerDetail($actor,$id);
            $panel=$this->dmsPanel($actor,$row);
            if(empty($panel['canSend'])){$this->json(409,['error'=>'NOT_SENDABLE','message'=>(string)($panel['reason']??'')]);return;}
            if((int)$row['version']!==$version){$this->json(409,['error'=>'VERSION_CONFLICT','message'=>'คำร้องถูกแก้ไขระหว่างเตรียมไฟล์ กรุณาลองใหม่']);return;}
            $file=$_FILES['pdf']??null;
            if(!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)$file['tmp_name'])){$this->json(422,['error'=>'PDF_MISSING']);return;}
            if((int)$file['size']>\App\Services\Dms\DmsDocumentStore::MAX_PDF_BYTES){$this->json(413,['error'=>'PDF_TOO_LARGE']);return;}
            $pdf=(string)file_get_contents((string)$file['tmp_name']);
            if(strlen($pdf)<800||!str_starts_with($pdf,'%PDF-')){$this->json(422,['error'=>'PDF_INVALID']);return;}
            $alreadyApproved=$this->isApprovedAssignment($row);
            $approvalSaved=$alreadyApproved;
            if(!$alreadyApproved){
                $approvalError=$this->approveForDms($actor,$row,$version,$_POST);
                if($approvalError!==null){
                    $this->json(409,['error'=>'APPROVE_FAILED','message'=>$approvalError]);
                    return;
                }
                $approvalSaved=true;
            }
            // Approval/assignment is committed once before handoff storage. A storage failure can then be retried
            // from the assigned request without creating a second assignment or publishing another decision.
            $store=new \App\Services\Dms\DmsDocumentStore();
            try{$state=$store->storePdf($id,$pdf,$actor->userId,$version);}
            catch(\RuntimeException $error){
                error_log('DMS upload storage failed after officer result for booking '.$id.': '.$error->getMessage());
                $this->json(500,['error'=>'STORAGE_FAILED','approval_saved'=>true,'retry_url'=>app_url('/officer/booking-requests/dms?id='.$id),'message'=>'บันทึกผลอนุญาตและจัดงานแล้ว แต่เก็บไฟล์ส่งต่อไม่สำเร็จ']);
                return;
            }
            try {
                (new \App\Services\AuditLogger(\App\Core\Database::connect()))->record($actor->userId,'booking.dms.sent','booking_request',(string)$id,
                    ['ref'=>$state['ref'],'con'=>$state['con'],'sub'=>$state['sub'],'booking_version'=>$version,'sha256'=>$state['sha256'],'send_count'=>$state['send_count']]);
            } catch (\Throwable) {
                // The PDF is already frozen; a failed audit write must not strand the officer before DMS.
            }
            @file_put_contents(dirname(__DIR__,2).'/storage/logs/dms.log', json_encode(['at'=>date('c'),'event'=>'dms.handoff','booking_id'=>$id,'actor'=>$actor->userId,'ref'=>$state['ref'],'bytes'=>$state['bytes']],JSON_UNESCAPED_SLASHES).PHP_EOL, FILE_APPEND|LOCK_EX);
            $this->json(200,['status'=>'stored','ref'=>$state['ref'],'handoff_url'=>\App\Services\Dms\DmsConfig::handoffUrl($id)]);
        } catch (AuthorizationException) {
            $this->json(403,['error'=>'FORBIDDEN']);
        } catch (\InvalidArgumentException) {
            $this->json(422,['error'=>'PDF_INVALID']);
        } catch (\RuntimeException $error) {
            error_log('DMS upload storage failed: '.$error->getMessage());
            $this->json(500,['error'=>'STORAGE_FAILED','approval_saved'=>$approvalSaved,'retry_url'=>$approvalSaved?app_url('/officer/booking-requests/dms?id='.$id):null,'message'=>$approvalSaved?'ผลอนุญาตและการจัดงานถูกบันทึกแล้ว แต่ส่งต่อเอกสารไม่สำเร็จ':'ส่งต่อเอกสารไม่สำเร็จ']);
        } catch (\Throwable $error) {
            error_log('DMS hand-off failed after validation: '.$error->getMessage());
            $this->json(500,['error'=>'HANDOFF_FAILED','approval_saved'=>$approvalSaved,'retry_url'=>$approvalSaved?app_url('/officer/booking-requests/dms?id='.$id):null,'message'=>$approvalSaved?'ผลอนุญาตและการจัดงานถูกบันทึกแล้ว แต่ส่งต่อเอกสารไม่สำเร็จ':'ไม่สามารถดำเนินการได้']);
        }
    }

    /** Approves the request as the officer would with "อนุญาต"; returns a Thai error message, or null on success. */
    private function approveForDms(AuthenticatedPrincipal $actor, array $row, int $version, array $post): ?string
    {
        $approval=BookingRuntimeFeature::approvalService('officer_result');
        if($approval===null)return 'ระบบยังไม่เปิดให้บันทึกผลอนุมัติ';
        // The browser PDF and this decision use the same latest submitted form values.
        $post['approval_outcome']='approved';
        $post['rejection_reason']=$post['rejection_reason_continued']='';
        try {
            $approval->submitOfficerResult($actor,(int)$row['id'],$version,$post);
            return null;
        } catch (\DomainException|\InvalidArgumentException $error) {
            error_log('Officer approval failed for booking '.(int)$row['id'].': '.$error->getMessage());
            return match ($error->getMessage()) {
                'BOOKING_DRIVER_REQUIRED'=>'กรุณาเลือกพนักงานขับรถก่อนเสนอเข้า DMS',
                'BOOKING_DRIVER_UNAVAILABLE'=>'พนักงานขับรถที่เลือกไม่มีบัญชีที่ใช้งานได้',
                'BOOKING_DRIVER_WINDOW_CONFLICT'=>'พนักงานขับรถมีงานในช่วงเวลานี้แล้ว',
                'BOOKING_DRIVER_SCHEDULE_REQUIRED'=>'คำร้องนี้ไม่มีช่วงเวลาเดินทางที่ใช้จัดงานได้',
                'BOOKING_VEHICLE_UNAVAILABLE'=>'รถที่เลือกไม่พร้อมใช้งาน',
                'BOOKING_VEHICLE_CAPACITY'=>'จำนวนผู้เดินทางเกินความจุรถ',
                'BOOKING_WINDOW_CONFLICT'=>'ช่วงเวลาทับซ้อนกับคำร้องหรือการจัดรถอื่น',
                'BOOKING_FORWARD_FIELDS_BLANK','BOOKING_INFORMATION_INCOMPLETE'=>'ข้อมูลในคำร้องยังไม่ครบ กรุณาตรวจและบันทึกก่อน',
                'BOOKING_VERSION_CONFLICT'=>'คำร้องถูกแก้ไขระหว่างเตรียมไฟล์ กรุณาลองใหม่',
                default=>'บันทึกผลอนุมัติไม่สำเร็จ ('.$error->getMessage().')',
            };
        }
    }

    /** What the DMS panel on a request shows: its DMS state, and whether this officer can send it now. */
    private function dmsPanel(AuthenticatedPrincipal $actor, array $row): array
    {
        $id=(int)$row['id'];
        $state=(new \App\Services\Dms\DmsDocumentStore())->state($id);
        $panel=['state'=>$state,'canSend'=>false,'reason'=>null];
        if(!\App\Services\Dms\DmsConfig::enabled()){$panel['reason']='ยังไม่ได้ตั้งค่าการเชื่อมต่อ UP DMS';return $panel;}
        if(!(new AuthorizationPolicy())->allows($actor->roles,'booking.officer_request.forward')){$panel['reason']=null;return $panel;}
        if(($state['status']??'')==='approved'){$panel['reason']=null;return $panel;}
        if(!in_array($row['workflow_status'],BookingApprovalService::EDITABLE,true)&&!$this->isApprovedAssignment($row)){$panel['reason']='เสนอเข้า DMS ได้เฉพาะคำร้องที่รอพิจารณาหรืออนุมัติแล้ว';return $panel;}
        $panel['canSend']=true;
        return $panel;
    }

    /** True only after the officer's approval transaction has already created the assignment. */
    private function isApprovedAssignment(array $row): bool
    {
        if(($row['workflow_status']??'')!=='assigned')return false;
        $decision=A4RequestSnapshot::section3($row['a4_request_data']??null,'section3_officer_result');
        return ($decision['approval_outcome']??'')==='approved';
    }

    public static function metadata(array $row): array
    {
        $status = $row['workflow_status'];
        return [
            'request_number'=>$row['request_number'], 'vehicle_label'=>$row['requested_vehicle_label'] ?? '',
            'vehicle_registration'=>$row['requested_vehicle_registration'] ?? '', 'vehicle_province'=>$row['requested_vehicle_province'] ?? '',
            'submitted_at'=>$row['submitted_at'], 'status'=>$status,
            'information_incomplete'=>\App\Modules\Booking\BookingRequestCompleteness::missing($row) !== [],
            'schedule_reserved'=>\App\Modules\Booking\BookingRequestCompleteness::hasSchedule($row)
                && in_array($status, ['submitted','under_review','awaiting_assignment','assigned'], true),
            'requested_start_at'=>$row['requested_start_at'] ?? null, 'requested_end_at'=>$row['requested_end_at'] ?? null,
            'destination'=>$row['destination'] ?? '',
        ];
    }
    public function update(?AuthenticatedPrincipal $actor=null):void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if($actor===null||!(new AuthorizationPolicy())->allows($actor->roles,'booking.officer_request.edit')){$this->json(403,['error'=>'FORBIDDEN']);return;}
        if(!Csrf::valid($_POST['_token']??null)){$this->json(419,['error'=>'CSRF_INVALID']);return;}
        if($this->editService===null){$this->json(503,['error'=>'OFFICER_EDIT_GATE_CLOSED','message'=>'การบันทึกการแก้ไขยังไม่เปิดใช้งาน']);return;}
        $id=filter_var($_POST['booking_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $version=filter_var($_POST['booking_version']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!is_int($id)||!is_int($version)){$this->json(422,['error'=>'BOOKING_VERSION_INVALID']);return;}
        try{$result=$this->editService->updateOfficerRequest($actor,$id,$version,$_POST);$this->json(200,['status'=>'updated']+$result);}
        catch(AuthorizationException){$this->json(403,['error'=>'FORBIDDEN']);}
        catch(\InvalidArgumentException $error){$this->json(422,['error'=>$error->getMessage(),'message'=>'กรุณาตรวจข้อมูลคำร้องและวันเวลา']);}
        catch(\DomainException $error){$message=match($error->getMessage()){'BOOKING_VEHICLE_UNAVAILABLE'=>'รถที่เลือกไม่พร้อมใช้งาน','BOOKING_VEHICLE_CAPACITY'=>'จำนวนผู้เดินทางเกินความจุรถ','BOOKING_WINDOW_CONFLICT'=>'ช่วงเวลาทับซ้อนกับคำร้องหรือการจัดรถอื่น','BOOKING_VERSION_CONFLICT'=>'คำร้องถูกแก้ไขแล้ว กรุณาโหลดข้อมูลใหม่',default=>'ไม่สามารถบันทึกการแก้ไขได้'};$this->json(409,['error'=>$error->getMessage(),'message'=>$message]);}
        catch(\Throwable){$this->json(500,['error'=>'OFFICER_EDIT_UNAVAILABLE','message'=>'ระบบยังไม่สามารถบันทึกการแก้ไขได้']);}
    }
    private function authorize(?AuthenticatedPrincipal $actor): void {if($actor===null||!(new AuthorizationPolicy())->allows($actor->roles,'booking.officer_queue.view'))throw new AuthorizationException();}
    public function delete(?AuthenticatedPrincipal $actor=null): void
    {
        if ($actor===null || !(new AuthorizationPolicy())->allows($actor->roles,'booking.officer_request.delete')) {
            $this->json(403,['error'=>'FORBIDDEN']); return;
        }
        if (!Csrf::valid($_POST['_token'] ?? null)) {
            $this->json(419,['error'=>'CSRF_INVALID']); return;
        }
        if ($this->allStatusDeleteService===null && $this->deleteService===null) {
            $this->json(503,['error'=>'OFFICER_DELETE_GATE_CLOSED','message'=>'ระบบยังไม่เปิดให้ลบคำร้อง']); return;
        }
        $id=filter_var($_POST['booking_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $version=filter_var($_POST['booking_version'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!is_int($id) || !is_int($version)) {
            $this->json(422,['error'=>'BOOKING_VERSION_INVALID','message'=>'ข้อมูลคำร้องไม่ถูกต้อง']); return;
        }
        try {
            if ($this->allStatusDeleteService!==null) $result=$this->allStatusDeleteService->deleteAny($actor,$id,$version);
            else {$this->deleteService->delete($actor,$id,$version);$result='deleted';}
            $this->json(200,['status'=>$result,'message'=>'ลบคำร้องแล้ว']);
        } catch (AuthorizationException) {
            $this->json(403,['error'=>'FORBIDDEN']);
        } catch (\DomainException $error) {
            $this->json(409,['error'=>$error->getMessage(),'message'=>'คำร้องเปลี่ยนสถานะหรือมีการจัดรถแล้ว กรุณาโหลดรายการใหม่']);
        } catch (\Throwable) {
            $this->json(500,['error'=>'BOOKING_DELETE_UNAVAILABLE','message'=>'ลบคำร้องไม่สำเร็จ กรุณาตรวจรายการก่อนลองใหม่']);
        }
    }
    private function layout(AuthenticatedPrincipal $actor,string $title): array {return ['pageTitle'=>$title,'workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'workspaceDisplayName'=>$actor->displayName,'activeNav'=>'booking-officer'];}
    private function pageNumber(mixed $value): int {if(!is_string($value)||!ctype_digit($value)||strlen($value)>5)return 1;return max(1,min(10000,(int)$value));}
    private function json(int $status,array $body):void{if(!headers_sent())header('Content-Type: application/json; charset=UTF-8');http_response_code($status);echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
}
