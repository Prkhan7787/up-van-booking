<?php
declare(strict_types=1);
$calendarMapEnabled=($calendarMapEnabled??false)===true;
$offset=$days!==[] ? (int)(new DateTimeImmutable($days[0]['date']))->format('w') : 0;
$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
$monthDate=DateTimeImmutable::createFromFormat('!Y-m-d',$month.'-01',new DateTimeZone('Asia/Bangkok'));
$monthDate=$monthDate!==false && $monthDate->format('Y-m')===$month ? $monthDate : new DateTimeImmutable('first day of this month',new DateTimeZone('Asia/Bangkok'));
$toDisplayDate=static function(string $iso):string {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$iso)) return '';
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$iso,new DateTimeZone('Asia/Bangkok'));
    return $date!==false && $date->format('Y-m-d')===$iso ? $date->format('d/m/Y') : '';
};
$toIsoDate=static fn(string $iso):string=>$toDisplayDate($iso)!==''?$iso:'';
$toTime=static fn(string $time):string=>preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)?$time:'';
$monthUrl=static fn(string $value):string=>app_url('/bookings/calendar').'?'.http_build_query(['month'=>$value]+($vehicleId!==null?['vehicle_id'=>$vehicleId]:[])+(($selectedDriverId??null)!==null?['driver_user_id'=>$selectedDriverId]:[]));
?>
<section class="booking-calendar-page overflow-hidden rounded-2xl border border-up-100 bg-white shadow-sm">
    <div class="border-b border-up-100 bg-gradient-to-r from-up-50 via-white to-white px-4 py-5 sm:px-7 sm:py-7">
        <p class="text-sm font-bold tracking-[0.12em] text-[#775A00]">UP CAR BOOKING</p>
        <div class="mt-2 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h1 class="workspace-page-title">ปฏิทินการใช้รถ</h1>
            </div>
        </div>
    </div>
    <div class="px-3 py-5 sm:px-6 lg:px-8">
        <div class="mb-5 grid grid-cols-1 gap-4 rounded-xl border border-up-100 bg-up-50 p-4 md:grid-cols-2">
        <form action="<?= e(app_base()) ?>/bookings/calendar" method="get" data-vehicle-filter class="min-w-0">
            <input type="hidden" name="month" value="<?= e($month) ?>">
            <?php if (($selectedDriverId??null)!==null): ?><input type="hidden" name="driver_user_id" value="<?= e((string)$selectedDriverId) ?>" data-preserve-driver><?php endif; ?>
            <?php foreach ($dates as $key=>$value): if ($value!==''): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endif; endforeach; ?>
            <label class="min-w-0 flex-1 text-sm font-semibold text-up">เลือกรถตามหมายเลขทะเบียน
                <select name="vehicle_id" data-vehicle-filter-select <?= ($vehicleUnavailable || $vehicles===[]) ? 'disabled' : '' ?> class="mt-2 min-h-11 w-full rounded-xl border border-up-200 bg-white px-3 text-base text-slate-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
                    <?php foreach ($vehicles as $vehicle): ?><option value="<?= e((string)$vehicle['id']) ?>" <?= $vehicleId===(int)$vehicle['id'] ? 'selected' : '' ?>><?= e((string)$vehicle['label'].' · '.(string)$vehicle['registration_number'].(!empty($vehicle['registration_province'])?' · '.(string)$vehicle['registration_province']:'')) ?></option><?php endforeach; ?>
                </select>
            </label>
        </form>
        <label class="block min-w-0 text-sm font-semibold text-up">เลือกพนักงานขับรถ
            <select name="driver_user_id" form="calendar-request-form" data-calendar-driver required <?= empty($drivers) ? 'disabled' : '' ?> class="mt-2 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-base text-slate-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
                <?php if (empty($drivers)): ?><option value="" selected><?= $driverUnavailable ? 'โหลดรายชื่อพนักงานขับรถไม่ได้' : 'ไม่มีพนักงานขับรถที่เปิดใช้งาน' ?></option><?php else: ?>
                    <?php foreach ($drivers as $driver): ?><option value="<?= e((string)$driver['user_id']) ?>" <?= (int)($selectedDriverId??0)===(int)$driver['user_id']?'selected':'' ?>><?= e((string)$driver['display_name']) ?></option><?php endforeach; ?>
                <?php endif; ?>
            </select>
        </label>
        <?php if (empty($drivers) && !$driverUnavailable): ?><p role="status" class="mt-2 text-sm text-amber-800">ยังไม่มีบัญชีพนักงานขับรถที่เปิดใช้งานและเชื่อมโยงครบ</p><?php endif; ?>
        </div>
        <?php if ($vehicles===[] && !$vehicleUnavailable): ?><p class="mb-4 text-sm text-slate-700">ยังไม่มีรถตู้ในระบบ</p><?php endif; ?>
        <?php if ($vehicleUnavailable): ?><p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">เกิดข้อผิดพลาดระหว่างโหลดข้อมูลรถ กรุณาตรวจสอบการเชื่อมต่อและสิทธิ์อ่านฐานข้อมูล</p><?php endif; ?>
        <?php if ($selectedVehicle!==null): ?><p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">คำขอที่ยื่นแล้วกันช่วงเวลาของรถคันนี้ชั่วคราวจนกว่าจะมีผลพิจารณา</p><?php endif; ?>
        <?php if ($selectedVehicle!==null): ?><p class="mb-4 text-sm font-semibold text-up">กำลังดู <?= e((string)$selectedVehicle['label'].' · '.(string)$selectedVehicle['registration_number'].(!empty($selectedVehicle['registration_province'])?' · '.(string)$selectedVehicle['registration_province']:'')) ?> · รองรับ <?= e((string)$selectedVehicle['passenger_capacity']) ?> คน</p><?php endif; ?>
        <div class="flex flex-wrap gap-x-4 gap-y-2 rounded-full border border-slate-200 bg-slate-50 px-4 py-2 text-xs font-semibold text-slate-800 sm:text-sm" aria-label="คำอธิบายสีสถานะ">
            <?php foreach (['submitted','awaiting_assignment','closed_rejected'] as $workflow): ?>
            <?php [$label,$dot]=\App\Modules\Booking\OfficerBookingDisplay::status($workflow); ?>
            <span class="inline-flex items-center gap-2"><span class="size-3 rounded-full <?= e($dot) ?>" aria-hidden="true"></span><?= e($label) ?></span>
            <?php endforeach; ?>
        </div>
        <?php if ($error!==null): ?><p role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900"><?= e($error) ?></p><?php endif; ?>
        <form id="calendar-month-form" action="<?= e(app_base()) ?>/bookings/calendar" method="get"></form>
        <?php if (($selectedDriverId??null)!==null): ?><input type="hidden" form="calendar-month-form" name="driver_user_id" value="<?= e((string)$selectedDriverId) ?>" data-preserve-driver><?php endif; ?>
        <form id="calendar-request-form" action="<?= e(app_base()) ?>/bookings/calendar/preview" method="post" data-booking-form-link data-calendar-today="<?= e($today) ?>" data-booking-can-submit="<?= $canPrepareForm ? 'true' : 'false' ?>" data-calendar-resume="<?= !empty($calendarResume) ? 'true' : 'false' ?>" data-calendar-default-origin-name="สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา" <?= $calendarMapEnabled ? 'data-calendar-default-origin-lat="19.031572" data-calendar-default-origin-lng="99.893832"' : '' ?> autocomplete="off" data-vehicle-capacity="<?= e((string)($selectedVehicle['passenger_capacity']??0)) ?>" class="mt-5">
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <?php if ($vehicleId!==null): ?><input type="hidden" name="vehicle_id" value="<?= e((string)$vehicleId) ?>"><?php endif; ?>
        <input type="hidden" name="start" value="" data-booking-start>
        <input type="hidden" name="end" value="" data-booking-end>
        <section id="availability-form" class="mt-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-7">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h2 class="shrink-0 whitespace-nowrap text-xl font-bold text-up">จองรถตู้</h2>
            <div class="flex w-full justify-start sm:w-auto sm:justify-end">
                <div class="inline-flex max-w-full items-end gap-2" style="display:inline-flex">
                <a class="ux-month-nav min-h-11 rounded-xl border border-up-200 px-3 py-2 font-semibold text-up" href="<?= e($monthUrl($monthDate->modify('-1 month')->format('Y-m'))) ?>" aria-label="เดือนก่อนหน้า">‹</a>
                <?php if ($vehicleId!==null): ?><input type="hidden" form="calendar-month-form" name="vehicle_id" value="<?= e((string)$vehicleId) ?>"><?php endif; ?>
                <label class="min-w-0 text-sm font-semibold text-slate-800">เดือนที่ต้องการดู
                    <input type="month" form="calendar-month-form" name="month" value="<?= e($month) ?>" required data-calendar-month class="mt-1 block min-h-11 w-[14rem] max-w-[calc(100vw-8.5rem)] rounded-xl border border-slate-300 bg-white px-3 py-2 text-base focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
                </label>
                <?php foreach ($dates as $key=>$value): if ($value!==''): ?><input type="hidden" form="calendar-month-form" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endif; endforeach; ?>
                <a class="ux-month-nav min-h-11 rounded-xl border border-up-200 px-3 py-2 font-semibold text-up" href="<?= e($monthUrl($monthDate->modify('+1 month')->format('Y-m'))) ?>" aria-label="เดือนถัดไป">›</a>
                </div>
            </div>
        </div>
        <p class="mt-1 text-sm leading-6 text-slate-600">เลือกวันและเวลาเดินทาง เพื่อไปสู่แบบฟอร์มยื่นคำขอ</p>
        <?php if ($days!==[]): ?>
        <div class="mt-5 rounded-2xl border-2 border-up bg-white p-2 sm:p-4">
        <div class="grid grid-cols-7 gap-1 text-center text-xs font-bold text-slate-600 sm:gap-1.5" aria-hidden="true"><?php foreach (['อา','จ','อ','พ','พฤ','ศ','ส'] as $weekday): ?><span class="py-2"><?= e($weekday) ?></span><?php endforeach; ?></div>
        <div class="grid grid-cols-7 gap-1 sm:gap-1.5" aria-label="วันในปฏิทิน">
            <?php for ($i=0;$i<$offset;$i++): ?><span aria-hidden="true"></span><?php endfor; ?>
            <?php foreach ($days as $day): ?>
            <?php
                $isPast=$day['date']<$today;
                $description='';
                if($isPast)$description.=' · วันที่ผ่านมาแล้ว ไม่สามารถเลือกจองได้';
                $dayColor=$isPast ? 'cursor-not-allowed border-slate-300 bg-up-100 text-slate-600' : 'border-slate-200 bg-white text-slate-700 hover:border-up-300';
                $dayNumberClass=$isPast ? 'font-medium text-slate-500' : '';
                $selectedDay=!$isPast && $dates['start_date']!=='' && $dates['end_date']!=='' && $day['date']>=$dates['start_date'] && $day['date']<=$dates['end_date'];
                $params=['month'=>$month,'start_date'=>$day['date'],'end_date'=>$day['date'],'start_time'=>$dates['start_time'],'end_time'=>$dates['end_time']];
                if ($vehicleId!==null) $params['vehicle_id']=$vehicleId;
                if (($selectedDriverId??null)!==null) $params['driver_user_id']=$selectedDriverId;
                $requestEvents=[];$statusCounts=[];
                foreach($day['requests']??[] as $request) {
                    [$statusLabel, $dot]=\App\Modules\Booking\OfficerBookingDisplay::status((string)($request['workflow_status']??''));
                    if(!isset($statusCounts[$statusLabel]))$statusCounts[$statusLabel]=['color'=>$dot,'count'=>0];
                    $statusCounts[$statusLabel]['count']++;
                    $requesterName=trim((string)($request['requester_name']??''));
                    $requesterParts=is_array($request['requester_parts']??null)?$request['requester_parts']:[];
                    if(isset($request['start_time'],$request['end_time']))$requestEvents[]=['color'=>$dot,'status'=>$statusLabel,'name'=>$requesterName,'prefix'=>(string)($requesterParts['prefix']??''),'first_name'=>(string)($requesterParts['first_name']??''),'last_name'=>(string)($requesterParts['last_name']??''),'start'=>(string)$request['start_time'],'end'=>(string)$request['end_time']];
                }
                $countParts=[];
                foreach($statusCounts as $statusLabel=>$info)$countParts[]=$statusLabel.' '.$info['count'].' รายการ';
                if($countParts!==[])$description.=' · '.implode(', ',$countParts);
                $requestEventsJson=json_encode($requestEvents,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_THROW_ON_ERROR);
            ?>
            <a role="link" data-calendar-day="<?= e($day['date']) ?>" data-calendar-today="<?= e($today) ?>" data-calendar-requests="<?= e($requestEventsJson) ?>" <?php if (!$isPast): ?>href="<?= e(app_base().'/bookings/calendar?'.http_build_query($params).'#availability-form') ?>"<?php else: ?>aria-disabled="true" tabindex="-1"<?php endif; ?> class="flex min-h-[72px] min-w-0 flex-col rounded-xl border p-1 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-up sm:min-h-[80px] sm:p-1.5 <?= $day['date']===$today ? 'ring-2 ring-up ring-offset-2 ' : '' ?><?= $selectedDay ? 'border-2 border-amber-500 ' : '' ?><?= e($dayColor) ?>" aria-current="<?= $day['date']===$today ? 'date' : 'false' ?>" aria-label="<?= e($day['date'].' '.$description.($selectedDay?' วันที่เลือก':'')) ?>">
                <strong class="text-xs leading-4 sm:text-sm <?= e($dayNumberClass) ?>"><?= e((string)(int)substr($day['date'],-2)) ?></strong>
                <span class="mt-1 flex h-4 items-center gap-1 overflow-hidden whitespace-nowrap text-xs font-semibold leading-4 text-slate-700" aria-hidden="true"><?php foreach($statusCounts as $info): ?><span class="inline-flex items-center gap-0.5"><span class="size-2 shrink-0 rounded-full <?= e($info['color']) ?>"></span><?= e((string)$info['count']) ?></span><?php endforeach; ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        </div>
        <?php endif; ?>
        <div data-calendar-time-popup hidden role="tooltip" aria-live="polite" class="fixed left-0 top-0 z-50 w-72 max-w-full rounded-xl border border-up-200 bg-white text-slate-900 shadow-xl">
            <p data-calendar-time-popup-date class="border-b border-up-100 bg-up-50 px-3 py-2 text-sm font-bold text-up"></p>
            <div data-calendar-time-popup-items class="max-h-56 overflow-y-auto p-2"></div>
        </div>
        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label class="text-sm font-semibold">วันเริ่ม<div class="mt-2"><input type="text" name="start_date_display" value="<?= e($toDisplayDate($dates['start_date'])) ?>" placeholder="วว/ดด/ปปปป" inputmode="numeric" autocomplete="off" required pattern="\d{2}/\d{2}/\d{4}" data-date-display class="min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-base focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200"><input type="hidden" name="start_date" value="<?= e($toIsoDate($dates['start_date'])) ?>" data-date-value><input type="hidden" min="<?= e($today) ?>" value="<?= e($toIsoDate($dates['start_date'])) ?>" data-date-picker></div></label>
        <label class="text-sm font-semibold">เวลาเริ่ม<div class="mt-2"><input type="text" name="start_time_display" value="<?= e($toTime($dates['start_time'])) ?>" placeholder="08:00" inputmode="numeric" autocomplete="off" required pattern="(?:[01]\d|2[0-3]):[0-5]\d" data-time-display class="min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-base focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200"><input type="hidden" name="start_time" value="<?= e($toTime($dates['start_time'])) ?>" data-time-value></div></label>
        <label class="text-sm font-semibold">วันสิ้นสุด<div class="mt-2"><input type="text" name="end_date_display" value="<?= e($toDisplayDate($dates['end_date'])) ?>" placeholder="วว/ดด/ปปปป" inputmode="numeric" autocomplete="off" required pattern="\d{2}/\d{2}/\d{4}" data-date-display class="min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-base focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200"><input type="hidden" name="end_date" value="<?= e($toIsoDate($dates['end_date'])) ?>" data-date-value><input type="hidden" min="<?= e(max($today,$toIsoDate($dates['start_date']))) ?>" value="<?= e($toIsoDate($dates['end_date'])) ?>" data-date-picker></div></label>
        <label class="text-sm font-semibold">เวลาสิ้นสุด<div class="mt-2"><input type="text" name="end_time_display" value="<?= e($toTime($dates['end_time'])) ?>" placeholder="17:00" inputmode="numeric" autocomplete="off" required pattern="(?:[01]\d|2[0-3]):[0-5]\d" data-time-display class="min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-base focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200"><input type="hidden" name="end_time" value="<?= e($toTime($dates['end_time'])) ?>" data-time-value></div></label>
        </div>
        <p data-booking-selection-error role="alert" hidden class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-900"></p>
        <p data-booking-advance-warning role="status" hidden class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">ตามเงื่อนไขการขอใช้รถ ควรยื่นคำขอล่วงหน้าอย่างน้อย 5 วันทำการ หากเป็นกรณีเร่งด่วนหรือฉุกเฉิน สามารถยื่นคำขอต่อได้ โดยขึ้นอยู่กับการพิจารณาของเจ้าหน้าที่ <span class="block text-xs">คำเตือนเบื้องต้นนับเฉพาะวันจันทร์–ศุกร์ วันหยุดราชการและข้อยกเว้นยังรอยืนยัน</span></p>
        <?php if ($calendarMapEnabled): ?>
        <div class="mt-6 grid gap-4 rounded-xl border border-up-100 bg-up-50 p-3 sm:grid-cols-2 sm:p-4" aria-label="เลือกต้นทางและปลายทาง">
            <div class="travel-location-card rounded-xl border border-slate-200 p-4">
                <label for="calendar-origin-search" class="block text-sm font-bold text-slate-700">ต้นทาง</label>
                <input id="calendar-origin-search" type="search" maxlength="160" autocomplete="off" aria-label="ค้นหาต้นทาง" aria-controls="calendar-origin-results" class="mt-2 min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm focus:border-up focus:ring-2 focus:ring-up-200" placeholder="ค้นหาต้นทาง" value="สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา">
                <div id="calendar-origin-results" class="travel-search-results" role="listbox" aria-label="ผลค้นหาต้นทาง" aria-live="polite" hidden></div>
                <p id="calendar-origin-location" class="mt-2 break-words text-xs text-slate-600" aria-live="polite">พิกัด 19.031572, 99.893832</p>
            </div>
            <div class="travel-location-card rounded-xl border border-slate-200 p-4">
                <label for="calendar-destination-search" class="block text-sm font-bold text-slate-700">ปลายทาง</label>
                <input id="calendar-destination-search" type="search" maxlength="500" autocomplete="off" aria-label="ค้นหาปลายทาง" aria-controls="calendar-destination-results" class="mt-2 min-h-12 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm focus:border-up focus:ring-2 focus:ring-up-200" placeholder="ค้นหาปลายทาง" value="<?= e((string)($calendarQuery['destination']??'')) ?>">
                <div id="calendar-destination-results" class="travel-search-results" role="listbox" aria-label="ผลค้นหาปลายทาง" aria-live="polite" hidden></div>
                <p id="calendar-destination-location" class="mt-2 break-words text-xs text-slate-600" aria-live="polite">ยังไม่ได้เลือกปลายทาง</p>
            </div>
        </div>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            <p class="min-w-0 text-sm text-slate-600" id="calendar-map-instructions">คอมพิวเตอร์: คลิกซ้ายเลือกต้นทาง · คลิกขวาเลือกปลายทาง<br>จอสัมผัส: แตะเลือกต้นทาง · กดค้างเลือกปลายทาง</p>
            <div class="ml-auto flex shrink-0 items-center gap-3 text-xs text-slate-600" aria-label="คำอธิบายสีหมุด"><span class="whitespace-nowrap"><i class="travel-marker-swatch travel-marker-swatch-origin" aria-hidden="true"></i>ต้นทาง</span><span class="whitespace-nowrap"><i class="travel-marker-swatch travel-marker-swatch-destination" aria-hidden="true"></i>ปลายทาง</span></div>
        </div>
        <div id="calendar-map" class="travel-map mt-5 w-full max-w-full overflow-hidden rounded-2xl border border-up-200 bg-up-50" role="region" aria-label="แผนที่ OpenStreetMap สำหรับเลือกต้นทางหรือปลายทาง" tabindex="0" aria-describedby="calendar-map-instructions"></div>
        <p id="calendar-map-status" role="status" aria-live="polite" class="sr-only">กำลังโหลดแผนที่ OpenStreetMap…</p>
        <input type="hidden" name="destination" value="<?= e((string)($calendarQuery['destination']??'')) ?>"><input type="hidden" name="destination_source" value="<?= e((string)($calendarQuery['destination_source']??'')) ?>"><input type="hidden" name="destination_lat" value="<?= e((string)($calendarQuery['destination_lat']??'')) ?>"><input type="hidden" name="destination_lng" value="<?= e((string)($calendarQuery['destination_lng']??'')) ?>">
        <input type="hidden" name="origin" value="<?= e((string)($calendarQuery['origin']??'สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา')) ?>"><input type="hidden" name="origin_source" value="<?= e((string)($calendarQuery['origin_source']??'preset')) ?>"><input type="hidden" name="origin_lat" value="<?= e((string)($calendarQuery['origin_lat']??'19.031572')) ?>"><input type="hidden" name="origin_lng" value="<?= e((string)($calendarQuery['origin_lng']??'99.893832')) ?>">
        <?php else: ?>
        <div class="mt-6 grid min-w-0 grid-cols-1 gap-4 rounded-xl border border-up-100 bg-up-50 p-3 sm:grid-cols-2 sm:p-4" aria-label="กรอกต้นทางและปลายทาง">
            <label for="calendar-origin-text" class="min-w-0 text-sm font-bold text-slate-700">ต้นทาง
                <input id="calendar-origin-text" name="origin" type="text" maxlength="160" required autocomplete="off" value="<?= e((string)($calendarQuery['origin']??'สถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา')) ?>" class="mt-2 min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-base text-slate-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
            </label>
            <label for="calendar-destination-text" class="min-w-0 text-sm font-bold text-slate-700">ปลายทาง
                <input id="calendar-destination-text" name="destination" type="text" maxlength="500" required autocomplete="off" placeholder="กรอกสถานที่เดินทาง" value="<?= e((string)($calendarFields['destination']??$calendarQuery['destination']??'')) ?>" class="mt-2 min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-base text-slate-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200">
            </label>
        </div>
        <?php endif; ?>
        <?php $calendarValue=static fn(string $key):string=>e((string)($calendarFields[$key]??'')); $inputClass='mt-2 min-h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-base text-slate-900 focus:border-up focus:outline-none focus:ring-2 focus:ring-up-200'; ?>
        <section id="calendar-details-card" class="mt-6 min-w-0 rounded-2xl border border-up-100 bg-white p-4 shadow-sm sm:p-6" aria-labelledby="calendar-details-heading">
            <h2 id="calendar-details-heading" class="text-lg font-bold text-[#43116E]">ข้อมูลคำร้อง</h2>
            <div class="mt-4 grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2">
                <label class="min-w-0 text-sm font-semibold">ชื่อผู้ขอใช้รถ<input type="text" value="<?= e((string)($workspaceDisplayName??'')) ?>" readonly class="<?= $inputClass ?> bg-slate-100"></label>
                <label class="min-w-0 text-sm font-semibold">ตำแหน่ง<input name="requester_position" maxlength="150" value="<?= $calendarValue('requester_position') ?>" class="<?= $inputClass ?>"></label>
                <label class="min-w-0 text-sm font-semibold">สังกัด<input name="requester_affiliation" maxlength="255" value="<?= $calendarValue('requester_affiliation') ?>" class="<?= $inputClass ?>"></label>
                <label class="min-w-0 text-sm font-semibold">เบอร์โทรศัพท์<input name="requester_phone" type="tel" inputmode="tel" maxlength="30" required value="<?= $calendarValue('requester_phone') ?>" class="<?= $inputClass ?>"></label>
                <?php if ($calendarMapEnabled): ?><input type="hidden" name="a4_destination" data-a4-destination value="<?= $calendarValue('destination') ?>"><?php endif; ?>
                <label class="min-w-0 text-sm font-semibold">จำนวนคนนั่ง<input name="passenger_count" type="number" min="1" max="<?= e((string)($selectedVehicle['passenger_capacity']??65535)) ?>" required value="<?= $calendarValue('passenger_count') ?>" class="<?= $inputClass ?>"></label>
                <label class="min-w-0 text-sm font-semibold md:col-span-2">วัตถุประสงค์การเดินทาง<textarea name="purpose" maxlength="5000" required rows="2" class="<?= $inputClass ?>"><?= $calendarValue('purpose') ?></textarea></label>
            </div>
            <fieldset class="mt-5"><legend class="font-bold text-[#43116E]">ประเภทการเดินทาง</legend><div class="calendar-choice-grid mt-2">
                <label class="calendar-choice"><input type="radio" name="travel_type" value="within_province" required <?= ($calendarFields['travel_type']??'')==='within_province'?'checked':'' ?>> <span>ไปปฏิบัติงานภายในจังหวัดพะเยา</span></label>
                <label class="calendar-choice"><input type="radio" name="travel_type" value="outside_province" <?= ($calendarFields['travel_type']??'')==='outside_province'?'checked':'' ?>> <span>ไปปฏิบัติงานต่างจังหวัด</span></label>
            </div></fieldset>
            <fieldset class="mt-5"><legend class="font-bold text-[#43116E]">ค่าใช้จ่าย ค่าเบี้ยเลี้ยง และค่าน้ำมันเชื้อเพลิง</legend><div class="calendar-choice-grid mt-2">
                <label class="calendar-choice"><input type="radio" name="expense_source" value="institute_budget" required <?= ($calendarFields['expense_source']??'')==='institute_budget'?'checked':'' ?>> <span>เบิกจากเงินงบประมาณสถาบันนวัตกรรมการเรียนรู้</span></label>
                <div class="calendar-expense-choice">
                    <label class="calendar-expense-option"><input type="radio" name="expense_source" value="project_budget" <?= ($calendarFields['expense_source']??'')==='project_budget'?'checked':'' ?>> <span>เบิกจากเงินงบประมาณโครงการ</span></label>
                    <label class="calendar-expense-details" data-expense-details="project_budget" hidden><span>ชื่อโครงการ</span><input name="project_expense_details" maxlength="5000" placeholder="กรอกชื่อโครงการ" value="<?= $calendarValue('project_expense_details') ?>" disabled class="<?= $inputClass ?> disabled:bg-slate-100 disabled:text-slate-400"></label>
                </div>
                <div class="calendar-expense-choice">
                    <label class="calendar-expense-option"><input type="radio" name="expense_source" value="other_expenses" <?= ($calendarFields['expense_source']??'')==='other_expenses'?'checked':'' ?>> <span>เบิกจากค่าใช้จ่ายอื่น ๆ</span></label>
                    <label class="calendar-expense-details" data-expense-details="other_expenses" hidden><span>รายละเอียดค่าใช้จ่าย</span><input name="expense_source_details" maxlength="5000" value="<?= $calendarValue('expense_source_details') ?>" disabled class="<?= $inputClass ?> disabled:bg-slate-100 disabled:text-slate-400"></label>
                </div>
                <div class="calendar-expense-choice">
                    <label class="calendar-expense-option"><input type="radio" name="expense_source" value="driver_extra_pay" <?= ($calendarFields['expense_source']??'')==='driver_extra_pay'?'checked':'' ?>> <span>เงินเพิ่มพิเศษพนักงานขับรถ</span></label>
                    <label class="calendar-expense-details" data-expense-details="driver_extra_pay" hidden><span>รายละเอียดค่าใช้จ่าย</span><input name="expense_source_details" maxlength="5000" value="<?= $calendarValue('expense_source_details') ?>" disabled class="<?= $inputClass ?> disabled:bg-slate-100 disabled:text-slate-400"></label>
                </div>
            </fieldset>
            <div data-additional-info-card class="additional-info-card mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 transition-colors">
            <label class="calendar-choice calendar-choice-toggle font-bold text-[#43116E]"><input type="checkbox" name="additional_info_enabled" value="1" data-additional-toggle <?= $calendarOptionalInfoEnabled ? 'checked' : '' ?>> <span>ต้องการระบุข้อมูลเพิ่มเติม</span></label>
            <fieldset data-additional-fields disabled class="mt-4 min-w-0 border-0 p-0 opacity-60 disabled:cursor-not-allowed"><div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2">
                <?php foreach(['pickup_person_name'=>'ชื่อผู้ที่จะไปรับ','pickup_person_phone'=>'เบอร์โทรศัพท์ผู้ที่จะไปรับ','pickup_location'=>'สถานที่รับ','dropoff_location'=>'สถานที่ส่ง','coordinator_name'=>'ชื่อผู้ประสาน','coordinator_phone'=>'เบอร์โทรศัพท์ผู้ประสาน'] as $key=>$label): ?>
                <label class="min-w-0 text-sm font-semibold"><?= e($label) ?><input name="<?= e($key) ?>" type="<?= str_contains($key,'phone')?'tel':'text' ?>" maxlength="<?= str_contains($key,'location')?'500':(str_contains($key,'phone')?'30':'150') ?>" value="<?= $calendarValue($key) ?>" class="<?= $inputClass ?>"></label>
                <?php endforeach; ?>
                <?php foreach(['pickup'=>'รับ','dropoff'=>'ส่ง'] as $key=>$label): ?>
                <label class="min-w-0 text-sm font-semibold">วันที่<?= e($label) ?><div class="mt-2"><input id="<?= e($key) ?>_date_display" type="text" value="<?= e($toDisplayDate((string)($calendarOptionalDates[$key.'_date']??''))) ?>" placeholder="วว/ดด/พ.ศ." inputmode="numeric" autocomplete="off" pattern="\d{2}/\d{2}/\d{4}" data-date-display class="<?= $inputClass ?>"><input type="hidden" name="<?= e($key) ?>_date" value="<?= e((string)($calendarOptionalDates[$key.'_date']??'')) ?>" data-date-value><input type="hidden" value="<?= e((string)($calendarOptionalDates[$key.'_date']??'')) ?>" data-date-picker></div></label>
                <label class="min-w-0 text-sm font-semibold">เวลา<?= e($label) ?><div class="mt-2"><input id="<?= e($key) ?>_time_display" type="text" value="<?= $calendarValue($key.'_time') ?>" placeholder="08:00" inputmode="numeric" autocomplete="off" pattern="(?:[01]\d|2[0-3]):[0-5]\d" data-time-display class="<?= $inputClass ?>"><input type="hidden" name="<?= e($key) ?>_time" value="<?= $calendarValue($key.'_time') ?>" data-time-value></div></label>
                <?php endforeach; ?>
                        </div></fieldset>
            </div>
        </section>
        <button type="button" data-calendar-reset class="mt-5 min-h-[48px] w-full rounded-full border border-up-200 bg-white px-6 py-3 font-semibold text-up hover:bg-up-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-up sm:w-auto">ล้างข้อมูลคำร้อง</button>
        <button type="submit" data-booking-submit disabled class="mt-5 inline-flex min-h-[52px] w-full items-center justify-center gap-2 rounded-full bg-up px-6 py-3 shadow-sm font-bold leading-tight text-sm text-white hover:bg-up-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-up sm:px-4 sm:text-base disabled:cursor-not-allowed disabled:bg-slate-400"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" style="display:block;width:20px;height:20px;min-width:20px;min-height:20px;max-width:20px;max-height:20px;flex:0 0 20px;color:currentColor;fill:none;stroke:currentColor" class="shrink-0" stroke-width="1.8"><path d="M3 6.5 8.5 4l7 2.5L21 4v13.5L15.5 20l-7-2.5L3 20V6.5Z"/><path d="M8.5 4v13.5M15.5 6.5V20M12 10l2.5 2.5L12 15"/></svg><span class="min-w-0 text-center">ถัดไป: แบบฟอร์มคำร้อง A4</span></button>
        <p data-booking-disabled-reason role="status" class="mt-2 text-sm text-slate-600"></p>
    </form>
    <p class="mt-3 text-xs leading-5 text-slate-600">กรุณาเลือกวันและเวลาที่ถูกต้อง ข้อมูลจะถูกนำไปแสดงในแบบฟอร์มโดยยังไม่ส่งคำขอ</p>

        </section>
    </div>
</section>

<?php if ($calendarMapEnabled): ?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" referrerpolicy="strict-origin-when-cross-origin">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
<script src="<?= e(app_base()) ?>/assets/calendar-map.js?v=calendar-form-reset-20261222" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
<?php endif; ?>
<link rel="stylesheet" href="<?= e(app_base()) ?>/assets/calendar-form-choices.css?v=calendar-additional-info-single-card-20261223">
