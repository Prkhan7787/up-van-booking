<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Core\Csrf;
use App\Models\AuthenticatedPrincipal;
use App\Modules\Booking\BookingSubmissionInput;
use App\Modules\Booking\BookingSubmissionService;
use App\Services\AuthorizationPolicy;

final class BookingSubmissionController
{
    /** @param null|callable():\DateTimeImmutable $clock Test-only clock injection keeps date validation deterministic. */
    public function __construct(private readonly ?BookingSubmissionService $service=null, ?callable $clock=null)
    {
        $this->clock = $clock === null
            ? static fn(): \DateTimeImmutable => new \DateTimeImmutable('now', new \DateTimeZone('Asia/Bangkok'))
            : \Closure::fromCallable($clock);
    }
    private readonly \Closure $clock;
    public function submit(?AuthenticatedPrincipal $actor=null): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        if($actor===null||!(new AuthorizationPolicy())->allows($actor->roles,'booking.submit_own')){$this->json(403,['error'=>'FORBIDDEN']);return;}
        if(!Csrf::valid($_POST['_token']??null)){$this->json(419,['error'=>'CSRF_INVALID']);return;}
        if($this->service===null){$this->json(503,['error'=>'SUBMISSION_GATE_CLOSED','message'=>'ระบบส่งคำร้องยังไม่เปิดใช้งาน']);return;}
        $key=$_POST['submission_key']??null;
        if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)){$this->json(422,['error'=>'SUBMISSION_KEY_INVALID']);return;}
        $payload=$_POST;unset($payload['_token'],$payload['submission_key']);ksort($payload);try{$digest=hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}catch(\JsonException){$this->json(422,['error'=>'BOOKING_PAYLOAD_INVALID']);return;}
        $receipts=$_SESSION['booking_submission_receipts']??[];
        if(isset($receipts[$key])){
            if(!hash_equals((string)$receipts[$key]['digest'],$digest)){$this->json(409,['error'=>'DUPLICATE_PAYLOAD_MISMATCH']);return;}
            $this->json(200,['status'=>'submitted','request_number'=>$receipts[$key]['request_number'],'duplicate'=>true]);return;
        }
        $createdAt=$_SESSION['booking_submission_keys'][$key]??null;
        if(!is_int($createdAt)||$createdAt<time()-7200||$createdAt>time()){$this->json(419,['error'=>'SUBMISSION_KEY_EXPIRED','message'=>'แบบฟอร์มหมดอายุ กรุณาโหลดหน้าใหม่']);return;}
        $notificationPdf = null;
        $submissionCommitted = false;
        try{
            $request = $_POST;
            foreach (['requester_signature','officer_signature','officer_printed_name','officer_day','officer_month','officer_year',
                'driver_name','driver_signature','acknowledging_driver_name','actual_return_day','actual_return_month',
                'actual_return_year','actual_return_time','document_number_prefix','request_number_suffix'] as $protected) {
                unset($request[$protected]);
            }
            $requiredLabels = [
                'requester_name'=>'ชื่อผู้ขอใช้รถ', 'requester_phone'=>'เบอร์โทรศัพท์ผู้ขอ',
                'purpose'=>'วัตถุประสงค์', 'destination'=>'สถานที่เดินทาง', 'passenger_count'=>'จำนวนผู้เดินทาง',
                'travel_type'=>'ประเภทการเดินทาง', 'expense_source'=>'แหล่งค่าใช้จ่าย',
                'departure_date'=>'วันที่ออกเดินทาง', 'departure_time'=>'เวลาออกเดินทาง',
                'return_date'=>'วันที่กลับ', 'return_time'=>'เวลากลับ',
            ];
            $fieldErrors = [];
            foreach ($requiredLabels as $field=>$label) {
                $value = $request[$field] ?? null;
                if (!is_string($value) || trim($value) === '') $fieldErrors[$field] = 'กรุณากรอก' . $label;
            }
            $vehicleId = $request['vehicle_id'] ?? null;
            if (!is_string($vehicleId) || !preg_match('/^[1-9]\d{0,9}$/D', $vehicleId)) {
                $fieldErrors['vehicle_id'] = 'กรุณากลับไปเลือกคันรถจากหน้าปฏิทิน';
            }
            if ($fieldErrors !== []) {
                $this->json(422,['error'=>'BOOKING_FIELDS_REQUIRED','message'=>'กรุณาแก้ข้อมูลในช่องที่ระบุ','field_errors'=>$fieldErrors]);
                return;
            }
            // Ignore any client-sent recipient field: recipients are resolved on the server only.
            unset($request['notify_recipient']);
            $trustedApplicationDate=$_SESSION['calendar_submission_dates'][$key]??null;
            $input=BookingSubmissionInput::fromA4($request, ($this->clock)(), false, is_string($trustedApplicationDate)?$trustedApplicationDate:null);
            $notification = [];
            if (BookingRuntimeFeature::submissionEmailEnabled()) {
                $notificationPdf = $this->storeNotificationPdf();
                if ($notificationPdf !== null) {
                    try { $notificationRecipients = \App\Modules\Notification\RecipientDirectory::allRecipients(); }
                    catch (\Throwable) { $notificationRecipients = []; }
                    $notification = ['recipients'=>$notificationRecipients,'attachment_path'=>$notificationPdf];
                }
            }
            $result=$this->service->submit($actor,$input,$notification);
            $submissionCommitted = true;
            $notificationQueued = (bool)($result['_notification_queued'] ?? false); unset($result['_notification_queued']);

            $receipts[$key]=['digest'=>$digest,'request_number'=>$result['request_number']];
            if(count($receipts)>20)$receipts=array_slice($receipts,-20,null,true);
            $_SESSION['booking_submission_receipts']=$receipts;
            unset($_SESSION['booking_submission_keys'][$key]);
            unset($_SESSION['calendar_submission_dates'][$key]);
            if (!$notificationQueued && is_string($notificationPdf)) { @unlink($notificationPdf); $notificationPdf=null; }
            $this->json(201,$result);
        }catch(AuthorizationException){$this->json(403,['error'=>'FORBIDDEN']);}
        catch(\InvalidArgumentException $error){
            $code=$error->getMessage();
            [$message,$fieldErrors]=match($code){
                'BOOKING_WINDOW_INVALID'=>['วันเวลาออกเดินทางต้องอยู่ในอนาคต และวันเวลากลับต้องอยู่หลังเวลาออกเดินทาง',['departure_date'=>'วันและเวลาออกเดินทางต้องอยู่ในอนาคต','departure_time'=>'ตรวจสอบเวลาออกเดินทาง','return_date'=>'วันและเวลากลับต้องอยู่หลังเวลาออกเดินทาง','return_time'=>'ตรวจสอบเวลากลับ']],
                'BOOKING_DATE_INVALID'=>['รูปแบบวันที่หรือเวลาไม่ถูกต้อง กรุณาตรวจช่องวันและเวลา',['departure_date'=>'ตรวจสอบรูปแบบวันที่','departure_time'=>'กรอกเวลาแบบ ชั่วโมง:นาที','return_date'=>'ตรวจสอบรูปแบบวันที่','return_time'=>'กรอกเวลาแบบ ชั่วโมง:นาที']],
                'BOOKING_COUNT_INVALID'=>['จำนวนผู้เดินทางต้องเป็นตัวเลขตั้งแต่ 1 คนขึ้นไป',['passenger_count'=>'กรอกจำนวนผู้เดินทางเป็นตัวเลขตั้งแต่ 1 คนขึ้นไป']],
                'BOOKING_CHOICE_REQUIRED'=>['กรุณาเลือกประเภทการเดินทางและแหล่งค่าใช้จ่าย',['travel_type'=>'เลือกประเภทการเดินทาง','expense_source'=>'เลือกแหล่งค่าใช้จ่าย']],
                'BOOKING_VEHICLE_REQUIRED'=>['กรุณาเลือกคันรถจากหน้าปฏิทิน',['vehicle_id'=>'กลับไปเลือกคันรถจากหน้าปฏิทิน']],
                'BOOKING_PICKUP_DATE_INVALID'=>['วันเวลารับหรือส่งไม่ถูกต้อง กรุณาตรวจส่วนรายละเอียดการเดินทาง',['pickup_day'=>'ตรวจสอบวันรับ','pickup_month'=>'ตรวจสอบเดือนรับ','pickup_year'=>'ตรวจสอบปีรับ','pickup_time'=>'ตรวจสอบเวลารับ','dropoff_day'=>'ตรวจสอบวันส่ง','dropoff_month'=>'ตรวจสอบเดือนส่ง','dropoff_year'=>'ตรวจสอบปีส่ง','dropoff_time'=>'ตรวจสอบเวลาส่ง']],
                'BOOKING_PICKUP_WINDOW_INVALID'=>['วันเวลาส่งต้องอยู่หลังวันเวลารับ',['dropoff_day'=>'วันเวลาส่งต้องอยู่หลังวันเวลารับ','dropoff_time'=>'ตรวจสอบเวลาส่ง']],
                default=>['ข้อมูลบางช่องไม่ถูกต้องหรือยาวเกินกำหนด กรุณาตรวจแบบฟอร์ม',[]],
            };
            $this->json(422,['error'=>$code,'message'=>$message,'field_errors'=>$fieldErrors]);
        }
        catch(\DomainException $error){[$message,$fieldErrors]=match($error->getMessage()){
            'BOOKING_VEHICLE_UNAVAILABLE'=>['รถที่เลือกไม่พร้อมใช้งาน กรุณากลับไปเลือกคันรถใหม่',['vehicle_id'=>'รถคันนี้ไม่พร้อมใช้งาน']],
            'BOOKING_VEHICLE_CAPACITY'=>['จำนวนผู้เดินทางเกินความจุของรถที่เลือก',['passenger_count'=>'ลดจำนวนผู้เดินทางหรือเลือกรถที่รองรับได้']],
            'BOOKING_WINDOW_CONFLICT'=>['ช่วงวันเวลาไม่ว่างแล้ว กรุณาเลือกวันหรือเวลาใหม่',['departure_date'=>'ช่วงเวลานี้มีคำร้องแล้ว','departure_time'=>'เลือกเวลาออกเดินทางใหม่','return_date'=>'ตรวจสอบวันกลับ','return_time'=>'เลือกเวลากลับใหม่']],
            default=>['ไม่สามารถส่งคำร้องได้ กรุณาตรวจข้อมูลแล้วลองอีกครั้ง',[]],
        };$this->json(409,['error'=>$error->getMessage(),'message'=>$message,'field_errors'=>$fieldErrors]);}
        catch(\Throwable){$this->json(500,['error'=>'SUBMISSION_UNAVAILABLE','message'=>'ระบบยังไม่สามารถรับคำร้องได้ในขณะนี้']);}
        finally { if (!$submissionCommitted && is_string($notificationPdf)) @unlink($notificationPdf); }
    }
    private function storeNotificationPdf(): ?string
    {
        try {
            $file = $_FILES['notification_pdf'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
                || !is_uploaded_file($file['tmp_name']) || (int)($file['size'] ?? 0) < 5 || (int)$file['size'] > 8388608) return null;
            $handle = fopen($file['tmp_name'], 'rb');
            $signature = $handle ? fread($handle, 5) : false;
            if ($handle) fclose($handle);
            if ($signature !== '%PDF-') return null;
            $directory = dirname(__DIR__, 2) . '/storage/notifications/attachments';
            if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) return null;
            $path = $directory . '/' . bin2hex(random_bytes(24)) . '.pdf';
            return move_uploaded_file($file['tmp_name'], $path) ? $path : null;
        } catch (\Throwable) { return null; }
    }
    private function json(int $status,array $body): void {http_response_code($status);echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
}
