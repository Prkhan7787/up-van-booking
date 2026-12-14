<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap/cli.php';

use App\Database\ConnectionFactory;
use App\Modules\Booking\BookingCalendarWindow;
use App\Modules\Booking\BookingSubmissionRepository;
use App\Modules\Booking\VehicleCalendarService;
use App\Models\AuthenticatedPrincipal;
use App\Repositories\PdoBookingSubmissionRepository;
use App\Repositories\PdoVehicleCalendarRepository;

function overlapCheck(bool $condition,string $message):void {if(!$condition)throw new RuntimeException('FAIL: '.$message);}
function toUtc(string $local):string {$date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$local,new DateTimeZone('Asia/Bangkok'));if($date===false||$date->format('Y-m-d\TH:i')!==$local)throw new RuntimeException('fixture date rejected');return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');}

if(($argv[1]??'')==='--worker') {
    [,,$vehicleId,$start,$end,$signal]=$argv;
    file_put_contents($signal,'connecting');
    $db=ConnectionFactory::connect('auth_test');
    $repo=new PdoBookingSubmissionRepository($db);
    file_put_contents($signal,'waiting');
    $conflict=$repo->transaction(function()use($repo,$vehicleId,$start,$end):bool {
        if($repo->lockVehicle((int)$vehicleId)===null)throw new RuntimeException('fixture vehicle disappeared');
        return $repo->hasRequestConflict((int)$vehicleId,$start,$end);
    });
    echo $conflict?'CONFLICT':'FREE';
    exit($conflict?0:1);
}

$writer=ConnectionFactory::connect('test');
$reader=ConnectionFactory::connect('auth_test');
$identity=$writer->query('SELECT DATABASE() AS db_name,CURRENT_USER() AS account_name')->fetch(PDO::FETCH_ASSOC);
$readerIdentity=$reader->query('SELECT DATABASE() AS db_name,CURRENT_USER() AS account_name')->fetch(PDO::FETCH_ASSOC);
overlapCheck(($identity['db_name']??'')==='up_van_booking_test'&&($identity['account_name']??'')==='up_van_test@127.0.0.1','fixture writer identity');
overlapCheck(($readerIdentity['db_name']??'')==='up_van_booking_test'&&($readerIdentity['account_name']??'')==='up_van_auth_test@127.0.0.1','runtime reader identity');
$vehicleId=(int)$writer->query('SELECT id FROM vehicles WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();
$actorId=(int)$writer->query('SELECT id FROM users ORDER BY id LIMIT 1')->fetchColumn();
overlapCheck($vehicleId>0&&$actorId>0,'test vehicle and fixture actor exist');
$softDeleteColumn=$writer->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
$softDeleteColumn->execute(['booking_requests','deleted_at']);
overlapCheck((int)$softDeleteColumn->fetchColumn()===1,'soft-delete schema exists');
$submissionRepo=new PdoBookingSubmissionRepository($reader);
$calendarRepo=new PdoVehicleCalendarRepository($reader);
$calendar=new VehicleCalendarService($calendarRepo);
$prefix='CALENDAR-OVERLAP-'.bin2hex(random_bytes(8)).'-';
$fixtureRows=[];$signal=tempnam(sys_get_temp_dir(),'upvan-calendar-lock-');$worker=null;$pipes=[];$checks=0;
$insert=$writer->prepare('INSERT INTO booking_requests (requester_id,requested_vehicle_id,request_number,requested_start_at,requested_end_at,workflow_status,submitted_at,created_by,updated_by,deleted_at,deleted_by,deletion_reason) VALUES (:actor,:vehicle,:number,:start,:end,:status,:submitted,:actor2,:actor3,:deleted,:deleted_by,:reason)');
$insertFixture=static function(string $status,string $start,string $end,bool $deleted=false)use($insert,$actorId,$vehicleId,$prefix,&$fixtureRows):void {
    $number=$prefix.count($fixtureRows).'-'.bin2hex(random_bytes(3));
    $insert->execute(['actor'=>$actorId,'vehicle'=>$vehicleId,'number'=>$number,'start'=>toUtc($start),'end'=>toUtc($end),'status'=>$status,'submitted'=>gmdate('Y-m-d H:i:s.u'),'actor2'=>$actorId,'actor3'=>$actorId,'deleted'=>$deleted?gmdate('Y-m-d H:i:s.u'):null,'deleted_by'=>$deleted?$actorId:null,'reason'=>$deleted?App\Database\BookingSoftDelete::REQUESTER_SUBMITTED_REASON:null]);
    $fixtureRows[]=$number;
};
$isConflict=static function(string $start,string $end)use($submissionRepo,$vehicleId):bool {
    return $submissionRepo->transaction(function()use($submissionRepo,$vehicleId,$start,$end):bool {
        if($submissionRepo->lockVehicle($vehicleId)===null)throw new RuntimeException('fixture vehicle disappeared');
        return $submissionRepo->hasRequestConflict($vehicleId,toUtc($start),toUtc($end));
    });
};
try {
    $writer->beginTransaction();
    $insertFixture('submitted','2099-12-05T08:00','2099-12-05T10:00');
    $insertFixture('under_review','2099-12-05T20:00','2099-12-05T21:00');
    $insertFixture('awaiting_assignment','2099-12-05T11:00','2099-12-05T12:00');
    $insertFixture('closed_rejected','2099-12-05T13:00','2099-12-05T15:00');
    $insertFixture('closed_rejected','2099-12-05T18:00','2099-12-05T19:00',true);
    $insertFixture('submitted','2099-12-31T23:00','2100-01-01T01:00');
    $writer->commit();

    foreach([
        ['2099-12-05T07:00','2099-12-05T08:00',false,'adjacent before request is available'],
        ['2099-12-05T08:00','2099-12-05T09:00',true,'same-start overlap is blocked'],
        ['2099-12-05T09:00','2099-12-05T11:00',true,'interior overlap is blocked'],
        ['2099-12-05T10:00','2099-12-05T11:00',false,'adjacent after request is available'],
        ['2099-12-05T11:00','2099-12-05T12:00',true,'approved interval is blocked'],
        ['2099-12-05T13:00','2099-12-05T14:00',true,'rejected interval is blocked'],
        ['2099-12-05T15:00','2099-12-05T17:00',false,'time after rejected interval is available'],
        ['2099-12-05T18:00','2099-12-05T19:00',false,'soft-deleted interval is ignored'],
        ['2099-12-05T20:00','2099-12-05T21:00',true,'under-review interval is blocked'],
        ['2100-01-01T00:30','2100-01-01T01:30',true,'cross-month midnight overlap is blocked'],
        ['2100-01-01T01:00','2100-01-01T02:00',false,'cross-month adjacent interval is available'],
    ] as [$start,$end,$expected,$label]) {overlapCheck($isConflict($start,$end)===$expected,$label);$checks++;}

    $day=$calendar->month(new AuthenticatedPrincipal($actorId,1,['admin']),$vehicleId,'2099-12')['days'][4]['requests'];
    overlapCheck(count($day)===4,'calendar shows only active requests for the selected vehicle/day');$checks++;
    overlapCheck(array_column($day,'start_time')===['08:00','11:00','13:00','20:00']&&array_column($day,'end_time')===['10:00','12:00','15:00','21:00'],'calendar popup has sorted Bangkok intervals and omits the deleted fixture');$checks++;
    $dec31=$calendar->month(new AuthenticatedPrincipal($actorId,1,['admin']),$vehicleId,'2099-12')['days'][30]['requests'];
    $jan1=$calendar->month(new AuthenticatedPrincipal($actorId,1,['admin']),$vehicleId,'2100-01')['days'][0]['requests'];
    overlapCheck(count($dec31)===1&&$dec31[0]['start_time']==='23:00'&&$dec31[0]['end_time']==='24:00'&&count($jan1)===1&&$jan1[0]['start_time']==='00:00'&&$jan1[0]['end_time']==='01:00','calendar clips cross-month booking on each local day');$checks++;
    overlapCheck(!$calendarRepo->available($vehicleId,BookingCalendarWindow::fromQuery(['start'=>'2099-12-05T08:00','end'=>'2099-12-05T09:00'])),'calendar availability blocks overlapping submission');$checks++;
    overlapCheck($calendarRepo->available($vehicleId,BookingCalendarWindow::fromQuery(['start'=>'2099-12-05T18:00','end'=>'2099-12-05T19:00'])),'calendar availability ignores soft-deleted submission');$checks++;

    $raceStart=toUtc('2099-12-06T10:00');$raceEnd=toUtc('2099-12-06T11:00');
    $writer->beginTransaction();
    $lock=$writer->prepare('SELECT id FROM vehicles WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$vehicleId]);
    $worker=proc_open([PHP_BINARY,__FILE__,'--worker',(string)$vehicleId,$raceStart,$raceEnd,$signal],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));
    if(!is_resource($worker))throw new RuntimeException('concurrency worker did not start');
    fclose($pipes[0]);
    $deadline=microtime(true)+8;
    do {$workerState=@file_get_contents($signal);if($workerState==='waiting')break;usleep(10000);}while(microtime(true)<$deadline);
    if($workerState!=='waiting')throw new RuntimeException('concurrency worker did not reach the vehicle lock');
    usleep(200000);
    $insertFixture('submitted','2099-12-06T10:00','2099-12-06T11:00');
    $writer->commit();
    $stdout=stream_get_contents($pipes[1]);$stderr=isset($pipes[2])?stream_get_contents($pipes[2]):'';
    if(isset($pipes[1]))fclose($pipes[1]);if(isset($pipes[2]))fclose($pipes[2]);
    $exit=proc_close($worker);$worker=null;
    overlapCheck($exit===0&&$stdout==='CONFLICT','concurrent submission waits for vehicle lock and then sees committed conflict');$checks++;
} finally {
    if($writer->inTransaction())$writer->rollBack();
    if(is_resource($worker)) {proc_terminate($worker);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($worker);}
    $cleanup=$writer->prepare('DELETE FROM booking_requests WHERE request_number LIKE :prefix');
    $cleanup->execute(['prefix'=>$prefix.'%']);
    if($signal!==false&&is_file($signal))@unlink($signal);
}
echo "PASS: $checks database overlap, soft-delete, popup interval, cross-month, and serialized-submission checks; fixture rows cleaned.\n";
