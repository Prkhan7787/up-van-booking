<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';

use App\Modules\Booking\BookingCalendarWindow;
use App\Modules\Booking\BookingSubmissionInput;

$checks=0;
function timeCheck(bool $ok,string $name):void {global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$name);$checks++;}
function timeRejected(callable $work):bool {try{$work();}catch(InvalidArgumentException){return true;}return false;}

$a4=static fn(string $startDate,string $startTime,string $endDate,string $endTime):BookingSubmissionInput=>BookingSubmissionInput::fromA4([
    'vehicle_id'=>'7','departure_date'=>$startDate,'departure_time'=>$startTime,
    'return_date'=>$endDate,'return_time'=>$endTime,
],null,true);

$midnight=$a4('3 ธันวาคม 2569','00:00','3 ธันวาคม 2569','23:59');
timeCheck($midnight->fields['requested_start_at']==='2026-12-02 17:00:00','00:00 is a valid start, stored in UTC without changing meaning');
timeCheck($midnight->fields['requested_end_at']==='2026-12-03 16:59:00','23:59 is valid and stored in UTC');

$overnight=$a4('3 ธันวาคม 2569','23:59','4 ธันวาคม 2569','00:00');
timeCheck($overnight->fields['requested_end_at']>$overnight->fields['requested_start_at'],'overnight end is after start by full date and time');
$multiDay=$a4('3 ธันวาคม 2569','00:00','6 ธันวาคม 2569','08:00');
timeCheck($multiDay->fields['requested_end_at']>$multiDay->fields['requested_start_at'],'multi-day interval remains ordered');

timeCheck(timeRejected(fn()=>$a4('3 ธันวาคม 2569','24:00','4 ธันวาคม 2569','00:00')),'24:00 is rejected');
timeCheck(timeRejected(fn()=>$a4('3 ธันวาคม 2569','00:00','3 ธันวาคม 2569','00:00')),'equal start and end are rejected');
timeCheck(timeRejected(fn()=>$a4('4 ธันวาคม 2569','00:00','3 ธันวาคม 2569','23:59')),'end before start is rejected across dates');

$window=BookingCalendarWindow::fromTravelQuery([
    'start_date'=>'2026-12-03','start_time'=>'23:59','end_date'=>'2026-12-04','end_time'=>'00:00',
]);
timeCheck($window->startUtc==='2026-12-03 16:59:00' && $window->endUtc==='2026-12-03 17:00:00','availability window converts the cross-midnight interval from Bangkok to UTC');
timeCheck(timeRejected(fn()=>BookingCalendarWindow::fromTravelQuery([
    'start_date'=>'2026-12-03','start_time'=>'00:00','end_date'=>'2026-12-04','end_time'=>'24:00',
])),'calendar rejects 24:00');

echo 'PASS: ',$checks,' 24-hour/timezone/midnight/offline checks; no database access.',PHP_EOL;
