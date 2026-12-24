<?php
declare(strict_types=1);
namespace App\Modules\Notification;

use App\Services\Notifications\MailTemplateRenderer;

final class BookingSubmitNotifier
{
    /** @param list<string> $recipients @param array<string,mixed> $fields */
    public static function enqueueInTransaction(object $repo,int $bookingId,string $requestNumber,array $fields,array $recipients,?string $attachmentPath):bool
    {
        if(!$repo instanceof TransactionalNotificationOutbox)return false;
        if($attachmentPath===null||!is_file($attachmentPath)){error_log('BOOKING_NOTIFY_SKIPPED: A4 PDF unavailable');return false;}
        if($recipients===[]){error_log('BOOKING_NOTIFY_SKIPPED: no recipients');return false;}
        try{
            $appUrl=rtrim((string)\App\Core\Env::get('APP_URL',''),' /');
            if($appUrl===''&&\App\Core\Env::get('GRAPH_MODE','dry_run')==='live'){error_log('BOOKING_NOTIFY_SKIPPED: APP_URL missing');return false;}
            $data=['booking_id'=>$bookingId,'request_number'=>$requestNumber,'requester_name'=>$fields['requester_name']??null,
                'requester_affiliation'=>$fields['requester_affiliation']??null,'purpose'=>$fields['purpose']??null,'destination'=>$fields['destination']??null,
                'departure_date'=>$fields['departure_date']??null,'departure_time'=>$fields['departure_time']??null,'return_date'=>$fields['return_date']??null,
                'return_time'=>$fields['return_time']??null,'passenger_count'=>$fields['passenger_count']??null];
            $template=MailTemplateRenderer::bookingSubmitted($data,$appUrl);$queued=false;
            foreach(array_unique(array_map('strtolower',$recipients)) as $normalized){
                $to=null;foreach($recipients as $candidate){if(strtolower($candidate)===$normalized){$to=$candidate;break;}}if($to===null)continue;
                $payload=['to'=>$to,'subject'=>$template['subject'],'body_html'=>$template['body_html'],'attachment_path'=>$attachmentPath];
                $queued=$repo->enqueueEmail($bookingId,'booking:'.$bookingId.':submitted:'.hash('sha256',$normalized),$payload)||$queued;
            }
            return $queued;
        }catch(\Throwable){error_log('BOOKING_NOTIFY_ENQUEUE_FAILED');return false;}
    }
}
