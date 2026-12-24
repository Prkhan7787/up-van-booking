<?php
declare(strict_types=1);
namespace App\Services\Notifications;

final class MailTemplateRenderer
{
    /** @param array<string,scalar|null> $data */
    public static function bookingSubmitted(array $data, string $appUrl): array
    {
        $e = static fn(string $key): string => htmlspecialchars((string)($data[$key] ?? 'ไม่ระบุ'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $id = rawurlencode((string)($data['booking_id'] ?? ''));
        $link = rtrim($appUrl, '/') . '/officer/booking-requests/detail?id=' . $id;
        $safeLink = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $subject = 'มีคำร้องขอใช้รถตู้ใหม่ กรุณาตรวจสอบ';
        $html = '<!doctype html><html lang="th"><meta charset="utf-8"><body style="font-family:Tahoma,Arial,sans-serif;color:#241b35">'
            . '<h2>มีคำร้องขอใช้รถตู้ใหม่ กรุณาตรวจสอบ</h2><table cellpadding="6" cellspacing="0" style="border-collapse:collapse">'
            . '<tr><th align="left">เลขที่คำร้อง</th><td>' . $e('request_number') . '</td></tr>'
            . '<tr><th align="left">ชื่อผู้ขอใช้รถ</th><td>' . $e('requester_name') . '</td></tr>'
            . '<tr><th align="left">หน่วยงาน</th><td>' . $e('requester_affiliation') . '</td></tr>'
            . '<tr><th align="left">วัตถุประสงค์</th><td>' . $e('purpose') . '</td></tr>'
            . '<tr><th align="left">สถานที่เดินทาง</th><td>' . $e('destination') . '</td></tr>'
            . '<tr><th align="left">เดินทางไป</th><td>' . $e('departure_date') . ' ' . $e('departure_time') . '</td></tr>'
            . '<tr><th align="left">เดินทางกลับ</th><td>' . $e('return_date') . ' ' . $e('return_time') . '</td></tr>'
            . '<tr><th align="left">จำนวนผู้โดยสาร</th><td>' . $e('passenger_count') . '</td></tr></table>'
            . '<p><a href="' . $safeLink . '" style="display:inline-block;padding:10px 16px;background:#4c1d95;color:#fff;text-decoration:none">เปิดหน้าตรวจสอบคำร้อง</a></p>'
            . '</body></html>';
        return ['subject'=>$subject, 'body_html'=>$html];
    }
}
