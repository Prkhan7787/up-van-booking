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
        $db = \App\Database\ConnectionFactory::connect('driver_auth_test');
        $where = \App\Database\BookingSoftDelete::available($db) ? ' WHERE deleted_at IS NULL' : '';
        $query = $db->prepare('SELECT workflow_status, COUNT(*) AS total FROM booking_requests'.$where.' GROUP BY workflow_status ORDER BY workflow_status');
        $query->execute();
        View::renderWithWorkspaceLayout('booking/report', ['pageTitle'=>'รายงานคำร้อง','activeNav'=>'reports',
            'workspaceRoles'=>$actor->roles,'workspaceAuthenticated'=>true,'rows'=>$query->fetchAll(\PDO::FETCH_ASSOC)]);
    }

    public function index(AuthenticatedPrincipal $actor): void
    {
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>10000]]) ?: 1;
        $service = BookingRuntimeFeature::approvalService('read');
        $layout = ['pageTitle'=>'ติดตามการลงนาม','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'activeNav'=>'director-approval'];
        if ($service === null) {
            http_response_code(503);
            View::renderWithWorkspaceLayout('booking/unavailable', $layout + ['message'=>'ระบบยังไม่เปิดอ่านคำร้อง']);
            return;
        }
        View::renderWithWorkspaceLayout('director/approval-requests', $layout + ['rows'=>$service->pendingList($actor, $page),'page'=>$page]);
    }

    public function detail(AuthenticatedPrincipal $actor): void
    {
        $id = self::positiveInt($_GET['id'] ?? null);
        $service = BookingRuntimeFeature::approvalService('read');
        if ($service === null) {
            http_response_code(503);
            echo 'ระบบยังไม่เปิดอ่านคำร้อง';
            return;
        }
        if ($id === null) throw new AuthorizationException();
        $row = $service->pendingDetail($actor, $id);
        View::render('form-preview', [
            'formData'=>RequesterA4Presenter::formData($row), 'documentMode'=>true, 'sharedRow'=>$row,
            'documentBack'=>'/executive/documents',
        ]);
    }

    public function legacyIndex(): void
    {
        header('Location: /executive/documents', true, 303);
    }

    public function legacyDetail(): void
    {
        $id = self::positiveInt($_GET['id'] ?? null);
        header('Location: /executive/documents' . ($id ? '/detail?id='.$id : ''), true, 303);
    }

    public function myRequests(AuthenticatedPrincipal $actor): void
    {
        $service = BookingRuntimeFeature::approvalService('read');
        $layout = ['pageTitle'=>'คำร้องของฉัน','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'activeNav'=>'my-requests'];
        if ($service === null) {
            http_response_code(503);
            View::renderWithWorkspaceLayout('booking/unavailable',$layout + ['message'=>'ระบบยังไม่เปิดอ่านคำร้อง']);
            return;
        }
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>10000]]) ?: 1;
        View::renderWithWorkspaceLayout('booking/my-requests', $layout + ['rows'=>$service->ownedList($actor,$page),'page'=>$page]);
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
    public function forward(AuthenticatedPrincipal $actor): void { $this->write($actor, 'forward'); }
    public function recall(AuthenticatedPrincipal $actor): void { $this->write($actor, 'recall'); }

    private function write(AuthenticatedPrincipal $actor, string $capability): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        $permission = match ($capability) {
            'forward'=>'booking.officer_request.forward',
            'sign'=>'booking.signature.own',
            'recall'=>'booking.officer_request.recall',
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
            $service = BookingRuntimeFeature::approvalService($capability === 'recall' ? 'forward' : $capability);
            if ($service === null) {
                $this->json(503, 'BOOKING_GATE_CLOSED', 'ระบบยังไม่เปิดให้ทำรายการนี้');
                return;
            }
            match ($capability) {
                'forward'=>$service->forward($actor, $id, $version, $_POST),
                'recall'=>$service->recall($actor, $id, $version),
                'sign'=>$service->sign($actor,$id,$version,is_string($_POST['signer_name'] ?? null) ? trim($_POST['signer_name']) : ''),
            };
            echo json_encode(['status'=>'saved'], JSON_THROW_ON_ERROR);
        } catch (AuthorizationException) {
            $this->json(403, 'FORBIDDEN', 'บัญชีนี้ไม่มีสิทธิ์ทำรายการ');
        } catch (\InvalidArgumentException $error) {
            $this->json(422, $error->getMessage(), 'บันทึกข้อมูลเอกสารไม่ได้');
        } catch (\DomainException $error) {
            $message = match ($error->getMessage()) {
                'BOOKING_NOTIFICATION_ALREADY_PUBLISHED'=>'คำร้องนี้แจ้งผลให้ผู้ขอแล้ว',
                'BOOKING_NOTIFICATION_NO_DECISION'=>'คำร้องนี้ยังไม่มีผลพิจารณาที่แจ้งได้',
                'BOOKING_FORWARD_FIELDS_BLANK'=>'กรุณากรอกข้อมูลในช่องที่มีกรอบสีแดง',
                'BOOKING_INFORMATION_INCOMPLETE'=>'ข้อมูลที่ต้องใช้พิจารณาอนุมัติยังไม่ครบ',
                'BOOKING_VEHICLE_UNAVAILABLE'=>'รถที่เลือกไม่พร้อมใช้งาน',
                'BOOKING_VEHICLE_CAPACITY'=>'จำนวนผู้เดินทางเกินความจุรถ',
                'BOOKING_WINDOW_CONFLICT'=>'ช่วงเวลาทับซ้อนกับคำร้องหรือการจัดรถอื่น',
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
