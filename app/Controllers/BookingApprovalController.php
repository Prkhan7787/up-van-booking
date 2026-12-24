<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Core\Csrf;
use App\Core\View;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\A4RequestSnapshot;
use App\Modules\Booking\RequesterA4Presenter;
use App\Services\AuthorizationPolicy;

final class BookingApprovalController
{
    public function reports(AuthenticatedPrincipal $actor): void
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles, 'reports.view')) throw new AuthorizationException();
        if (!BookingRuntimeFeature::officerReadEnabled()) { http_response_code(503); echo 'ระบบยังไม่เปิดอ่านรายงาน'; return; }
        View::renderWithWorkspaceLayout('booking/report', ['pageTitle'=>'รายงานคำร้อง','activeNav'=>'reports',
            'workspaceRoles'=>$actor->roles,'workspaceAuthenticated'=>true,'workspaceDisplayName'=>$actor->displayName,'rows'=>(new \App\Services\BookingReportService())->statusTotals()]);
    }

    public function index(AuthenticatedPrincipal $actor): void
    {
        header('Location: '.app_url('/officer/booking-requests'), true, 303);
    }

    public function detail(AuthenticatedPrincipal $actor): void
    {
        header('Location: '.app_url('/officer/booking-requests'), true, 303);
    }

    public function legacyIndex(): void
    {
        header('Location: '.app_url('/officer/booking-requests'), true, 303);
    }

    public function legacyDetail(): void
    {
        $id = self::positiveInt($_GET['id'] ?? null);
        header('Location: '.app_url('/officer/booking-requests'), true, 303);
    }

    public function myRequests(AuthenticatedPrincipal $actor): void
    {
        $service = BookingRuntimeFeature::approvalService('read');
        $layout = ['pageTitle'=>'คำร้องของฉัน','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'workspaceDisplayName'=>$actor->displayName,'activeNav'=>'my-requests'];
        if ($service === null) {
            http_response_code(503);
            View::renderWithWorkspaceLayout('booking/unavailable',$layout + ['message'=>'ระบบยังไม่เปิดอ่านคำร้อง']);
            return;
        }
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>10000]]) ?: 1;
        $statusFilter=$_GET['status']??'all';
        if(!is_string($statusFilter)||!in_array($statusFilter,['all','approved','rejected','pending'],true))$statusFilter='all';
        $policy = new AuthorizationPolicy();
        $canDeleteOwnSubmitted = $policy->allows($actor->roles,'booking.submitted.delete_own');
        $canDeleteOwnAny = $policy->allows($actor->roles,'booking.request.delete_own');
        $rows=$service->ownedList($actor,$page,$statusFilter);
        $allStatusDeleteEnabled=$canDeleteOwnAny && BookingRuntimeFeature::allStatusDeleteService()!==null;
        $submittedDeleteEnabled=false;
        $deletableSubmittedIds=[];
        if ($canDeleteOwnSubmitted && BookingRuntimeFeature::requesterSubmittedDeleteEnabled()) {
            try {
                $deleteService=BookingRuntimeFeature::requesterSubmittedDeleteService();
                if ($deleteService!==null) {
                    $deletableSubmittedIds=$deleteService->eligibleOwnSubmittedDeletionIds($actor,$rows);
                    $submittedDeleteEnabled=true;
                }
            } catch (\App\Core\RequesterBookingUnavailableException) {
                // Missing grants, wrong target identity, or unverified schema keeps controls closed.
            }
        }
        View::renderWithWorkspaceLayout('booking/my-requests', $layout + [
            'rows'=>$rows,'page'=>$page,'statusFilter'=>$statusFilter,
            'csrfToken'=>Csrf::token(),
            'canDeleteOwnSubmitted'=>$canDeleteOwnSubmitted,
            'submittedDeleteEnabled'=>$submittedDeleteEnabled,
            'deletableSubmittedIds'=>$deletableSubmittedIds,
            'canDeleteOwnRequest'=>$canDeleteOwnAny,
            'allStatusDeleteEnabled'=>$allStatusDeleteEnabled,
        ]);
    }

    public function myDetail(AuthenticatedPrincipal $actor): void
    {
        $id = self::positiveInt($_GET['id'] ?? null);
        if ($id === null) throw new AuthorizationException();
        $service = BookingRuntimeFeature::approvalService('read');
        if ($service === null) {
            http_response_code(503);
            echo 'ระบบยังไม่เปิดอ่านคำร้อง';
            return;
        }
        $row = $service->ownedDetail($actor,$id);
        View::render('form-preview', [
            'formData'=>RequesterA4Presenter::formData($row, ownerView:true),
            'documentMode'=>true, 'documentBack'=>'/my/booking-requests',
            'sharedRow'=>$row, 'csrfToken'=>Csrf::token(),
            'ownerCanSign'=>BookingRuntimeFeature::officerReadEnabled() && \App\Core\Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
                && \App\Core\Env::get('TEST_BOOKING_SIGNATURE_APPROVED') === 'true',
            'ownerDocument'=>true,
        ]);
    }

    public function sign(AuthenticatedPrincipal $actor): void { $this->write($actor, 'sign'); }
    public function officerResult(AuthenticatedPrincipal $actor): void { $this->write($actor, 'officer_result'); }

    private function write(AuthenticatedPrincipal $actor, string $capability): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $permission = match ($capability) {
            'officer_result'=>'booking.officer_request.forward',
            'sign'=>'booking.signature.own',
        };
        if (!(new AuthorizationPolicy())->allows($actor->roles, $permission)) {
            $this->json(403, 'FORBIDDEN', 'บัญชีนี้ไม่มีสิทธิ์ทำรายการ');
            return;
        }
        if (!Csrf::valid($_POST['_token'] ?? null)) {
            $this->json(419, 'CSRF_INVALID', 'คำขอหมดอายุ กรุณาโหลดหน้าใหม่');
            return;
        }
        $id = self::positiveInt($_POST['booking_id'] ?? null);
        $version = self::positiveInt($_POST['booking_version'] ?? null);
        if ($id === null || $version === null) {
            $this->json(422, 'BOOKING_VERSION_INVALID', 'ข้อมูลคำร้องไม่ถูกต้อง');
            return;
        }
        try {
            $service = BookingRuntimeFeature::approvalService($capability);
            if ($service === null) {
                $this->json(503, 'BOOKING_GATE_CLOSED', 'ระบบยังไม่เปิดให้ทำรายการนี้');
                return;
            }
            match ($capability) {
                'officer_result'=>$service->submitOfficerResult($actor, $id, $version, $_POST),
                'sign'=>$service->sign($actor,$id,$version,is_string($_POST['signer_name'] ?? null) ? trim($_POST['signer_name']) : ''),
            };
            echo json_encode(['status'=>'saved'], JSON_THROW_ON_ERROR);
        } catch (AuthorizationException) {
            $this->json(403, 'FORBIDDEN', 'บัญชีนี้ไม่มีสิทธิ์ทำรายการ');
        } catch (\InvalidArgumentException $error) {
            $message = match ($error->getMessage()) {
                'BOOKING_OFFICER_RESULT_REQUIRED'=>'กรุณาเลือกผลในส่วนที่ 3',
                'BOOKING_OFFICER_RESULT_REASON_REQUIRED'=>'กรุณาระบุเหตุผลที่ไม่สามารถจัดรถให้ได้',
                'SIGNER_NAME_MISMATCH'=>'ชื่อผู้ลงนามไม่ตรงกับชื่อผู้ขอในเอกสาร',
                default=>'บันทึกข้อมูลเอกสารไม่ได้',
            };
            $this->json(422, $error->getMessage(), $message);
        } catch (\DomainException $error) {
            $message = match ($error->getMessage()) {
                'BOOKING_NOTIFICATION_ALREADY_PUBLISHED'=>'คำร้องนี้แจ้งผลให้ผู้ขอแล้ว',
                'BOOKING_NOTIFICATION_NO_DECISION'=>'คำร้องนี้ยังไม่มีผลพิจารณาที่แจ้งได้',
                'BOOKING_OFFICER_RESULT_REQUIRED'=>'กรุณาเลือกผลในส่วนที่ 3',
                'BOOKING_OFFICER_RESULT_REASON_REQUIRED'=>'กรุณาระบุเหตุผลที่ไม่สามารถจัดรถให้ได้',
                'BOOKING_OFFICER_RESULT_ALREADY_PUBLISHED'=>'คำร้องนี้แจ้งผลแก่ผู้ร้องแล้ว',
                'BOOKING_FORWARD_FIELDS_BLANK'=>'กรุณากรอกข้อมูลในช่องที่มีกรอบสีแดง',
                'BOOKING_INFORMATION_INCOMPLETE'=>'ข้อมูลที่ต้องใช้พิจารณาอนุมัติยังไม่ครบ',
                'BOOKING_VEHICLE_UNAVAILABLE'=>'รถที่เลือกไม่พร้อมใช้งาน',
                'BOOKING_VEHICLE_CAPACITY'=>'จำนวนผู้เดินทางเกินความจุรถ',
                'BOOKING_WINDOW_CONFLICT'=>'ช่วงเวลาทับซ้อนกับคำร้องหรือการจัดรถอื่น',
                'BOOKING_DRIVER_REQUIRED'=>'กรุณาเลือกพนักงานขับรถก่อนอนุมัติ',
                'BOOKING_DRIVER_UNAVAILABLE'=>'พนักงานขับรถที่เลือกไม่มีบัญชีที่ใช้งานได้',
                'BOOKING_DRIVER_WINDOW_CONFLICT'=>'พนักงานขับรถมีงานในช่วงเวลานี้แล้ว',
                'BOOKING_DRIVER_SCHEDULE_REQUIRED'=>'คำร้องนี้ไม่มีช่วงเวลาเดินทางที่ใช้จัดงานได้',
                default=>'คำร้องเปลี่ยนสถานะหรือถูกแก้ไขแล้ว กรุณาโหลดข้อมูลใหม่',
            };
            $this->json(409, $error->getMessage(), $message);
        } catch (\Throwable $error) {
            \App\Core\ErrorReporter::report($error);
            $this->json(503, 'BOOKING_ACTION_UNAVAILABLE', 'ระบบยังไม่พร้อมทำรายการ กรุณาตรวจสถานะคำร้อง');
        }
    }

    private static function positiveInt(mixed $value): ?int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        return is_int($parsed) ? $parsed : null;
    }

    private function json(int $status, string $error, string $message, array $fields=[]): void
    {
        http_response_code($status);
        echo json_encode(['error'=>$error,'message'=>$message,'fieldErrors'=>(object)$fields], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
