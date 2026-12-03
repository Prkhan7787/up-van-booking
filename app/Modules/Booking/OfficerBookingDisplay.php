<?php
declare(strict_types=1);
namespace App\Modules\Booking;

final class OfficerBookingDisplay
{
    public static function status(string $workflow): array
    {
        return match ($workflow) {
            'submitted', 'under_review' => ['รอตรวจสอบ', 'bg-yellow-500'],
            'awaiting_assignment', 'assigned', 'completed' => ['อนุมัติแล้ว', 'bg-green-600'],
            'closed_rejected' => ['ไม่อนุมัติ', 'bg-red-600'],
            'cancelled' => ['ยกเลิก', 'bg-slate-500'],
            'draft' => ['ฉบับร่าง', 'bg-slate-500'],
            default => ['ไม่ทราบสถานะ', 'bg-slate-500'],
        };
    }

    public static function notification(string $workflow, bool $notified): string
    {
        if ($notified) return 'แจ้งผู้ขอแล้ว';
        return in_array($workflow, BookingApprovalService::RESULT_STATUSES, true) ? 'ยังไม่แจ้งผล' : '—';
    }

    public static function date(mixed $value): string
    {
        if (!is_string($value) || $value === '') return '—';
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))
                ->setTimezone(new \DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i');
        } catch (\Exception) {
            return '—';
        }
    }
}
