<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/app.php';
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$previous=\App\Core\Env::get('GRAPH_MODE','dry_run');
if($previous!=='dry_run'){fwrite(STDERR,"Dry-run refused because GRAPH_MODE is not dry_run. No network request was made.\n");exit(2);}
$directory=dirname(__DIR__).'/storage/notifications/attachments';
if(!is_dir($directory)&&!mkdir($directory,0770,true)&&!is_dir($directory)){fwrite(STDERR,"Dry-run fixture directory unavailable.\n");exit(1);}
$pdf=$directory.'/dry-run-fixture-'.bin2hex(random_bytes(8)).'.pdf';
$bytes="%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
if(file_put_contents($pdf,$bytes,LOCK_EX)===false){fwrite(STDERR,"Dry-run fixture could not be written.\n");exit(1);}
try{
    $data=['booking_id'=>0,'request_number'=>'DRY-RUN-001','requester_name'=>'ผู้ขอจำลอง','requester_affiliation'=>'หน่วยงานตัวอย่าง','purpose'=>'ทดสอบโหมดซ้อม','destination'=>'สถานที่จำลอง','departure_date'=>'01/01/2027','departure_time'=>'09:00','return_date'=>'01/01/2027','return_time'=>'17:00','passenger_count'=>3];
    $template=App\Services\Notifications\MailTemplateRenderer::bookingSubmitted($data,(string)\App\Core\Env::get('APP_URL','https://example.invalid'));
    $result=(new App\Services\Notifications\GraphClient())->sendMail(['to'=>'mock@example.invalid','subject'=>$template['subject'],'body_html'=>$template['body_html'],'attachment_path'=>$pdf]);
    if(!$result['ok']||$result['code']!=='SIMULATED'){fwrite(STDERR,"Dry-run failed: ".$result['code']."\n");exit(1);}
    echo "DRY_RUN_PASS: rendered mock email and PDF attachment; no network request was made.\n";
}finally{@unlink($pdf);}
