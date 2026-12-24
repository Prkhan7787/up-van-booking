
<?php
$selectedRequestId=(int)($selectedRequest['id']??0);
$fuelReference=\App\Modules\Booking\FuelEconomyReferenceCatalog::forFuelType((string)($selectedVehicle['fuel_type']??''));
$originLabel=(string)($selectedRequest['travel_origin_label']??$selectedRequest['pickup_location']??'');
$destinationLabel=(string)($selectedRequest['travel_destination_label']??$selectedRequest['destination']??'');
$pointCoordinates=static function($point):string {
    if(!is_array($point)||!isset($point['lat'],$point['lng'])||!is_numeric($point['lat'])||!is_numeric($point['lng']))return 'ยังไม่มีพิกัดที่บันทึกไว้';
    return 'พิกัด '.number_format((float)$point['lat'],6,'.','').', '.number_format((float)$point['lng'],6,'.','');
};
$originCoordinates=$pointCoordinates($routeData['origin']??null);
$destinationCoordinates=$pointCoordinates($routeData['destination']??null);
$displayName=static fn(array $row):string=>trim((string)($row['requester_name']??'')) ?: 'ไม่ระบุชื่อผู้ขอ';
$travelWindow=static function(array $row):string {
    $start=trim((string)($row['start_local']??''));$end=trim((string)($row['end_local']??''));
    if($start===''&&$end==='')return 'ไม่ระบุวันเดินทาง';
    if($start===''||$end==='')return ($start!==''?$start:$end).' (ข้อมูลวัน/เวลาไม่ครบ)';
    return $start.' – '.$end;
};
?>
<section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5 lg:p-6" id="travel-estimate" data-fuel-reference="<?= e(json_encode($fuelReference,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)) ?>" data-origin-lat="19.031572" data-origin-lng="99.893832" data-origin-label="" data-request-id="<?= e((string)$selectedRequestId) ?>" data-route="<?= e(json_encode($routeData,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)) ?>" data-fuel-type="<?= e((string)($selectedVehicle['fuel_type']??'')) ?>">
    <header class="mb-4 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
        <h1 class="workspace-page-title">แผนที่และคำนวณค่าเดินทาง</h1>
        <p class="text-xs text-slate-500">ข้อมูลจากคำร้องที่เลือก · ไม่แก้ไขคำร้องต้นฉบับ</p>
    </header>
    <div class="travel-estimate-controls mt-3">
        <form method="get" action="<?= e(app_base()) ?>/bookings/travel-estimate" class="min-w-0">
            <label for="travel-request-select" class="block text-sm font-bold text-slate-700">เลือกคำร้อง</label>
            <select id="travel-request-select" name="request_id" aria-label="เลือกคำร้องที่ต้องการคำนวณค่าเดินทาง" class="mt-1.5 h-12 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-sm focus:border-up focus:ring-2 focus:ring-up-200">
                <option value="">เลือกคำร้อง</option>
                <?php foreach($requests as $row): ?>
                    <option value="<?= e((string)$row['id']) ?>"<?= (int)$row['id']===$selectedRequestId?' selected':'' ?>><?= e((string)($row['request_number']??('คำร้อง #'.$row['id']))) ?> · <?= e($displayName($row)) ?> · <?= e(trim((string)($row['destination']??'')) ?: 'ไม่ระบุปลายทาง') ?> · <?= e($travelWindow($row)) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
        <form method="get" action="<?= e(app_base()) ?>/bookings/document" class="w-full sm:w-auto sm:shrink-0">
            <input type="hidden" name="id" value="<?= e($selectedRequestId>0?(string)$selectedRequestId:'') ?>">
            <button id="travel-open-request" type="submit" class="travel-estimate-open h-12 w-full whitespace-nowrap rounded-xl bg-up px-5 font-bold text-white hover:bg-up-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"<?= $selectedRequestId>0?'':' disabled' ?>>เปิดคำร้อง</button>
        </form>
    </div>
    <?php if ($travelError!==null): ?><p role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900"><?= e($travelError) ?></p><?php endif; ?>
    <?php if ($selectedRequest!==null): ?>
        <section class="mt-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-5" aria-label="ข้อมูลคำร้องที่เลือก">
            <div class="flex items-center gap-2 border-b border-slate-200 pb-3">
                <svg class="size-5 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3.75h7.5L19 8.25v12A1.75 1.75 0 0 1 17.25 22h-10.5A1.75 1.75 0 0 1 5 20.25V5.5A1.75 1.75 0 0 1 6.75 3.75Z"/><path stroke-linecap="round" d="M14 4v5h5M8.5 13h7M8.5 16.5h7"/></svg>
                <h2 class="text-sm font-bold text-slate-900">ข้อมูลคำร้อง</h2>
            </div>
            <dl class="travel-estimate-details-grid mt-3">
                <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">ผู้ขอ</dt><dd class="mt-1 break-words text-sm font-semibold text-slate-800"><?= e($displayName($selectedRequest)) ?></dd></div>
                <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">รถที่เลือก</dt><dd class="mt-1 break-words text-sm font-semibold text-slate-800"><?= e((string)($selectedVehicle['label']??$selectedRequest['vehicle_label']??'ไม่ระบุ')) ?><?= !empty($selectedRequest['registration_number'])?' · '.e((string)$selectedRequest['registration_number']):'' ?></dd></div>
                <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">วันและเวลาเริ่มต้น</dt><dd class="mt-1 break-words text-sm font-semibold text-slate-800"><?= e((string)($selectedRequest['start_local']??'')) ?: 'ไม่ระบุ' ?></dd></div>
                <div class="min-w-0"><dt class="text-xs font-medium text-slate-500">วันและเวลาสิ้นสุด</dt><dd class="mt-1 break-words text-sm font-semibold text-slate-800"><?= e((string)($selectedRequest['end_local']??'')) ?: 'ไม่ระบุ' ?></dd></div>
            </dl>
        </section>
        <?php if (!empty($routeMissing)): ?><p role="status" class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950">คำร้องนี้ไม่มีพิกัดต้นทาง/ปลายทางหรือเส้นทางที่บันทึกไว้ จึงยังแสดงเส้นทางและคำนวณระยะทางกับค่าเชื้อเพลิงไม่ได้ ระบบจะไม่เดาพิกัดจากชื่อสถานที่</p><?php endif; ?>
    <?php else: ?><p class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700">เลือกคำร้องเพื่อดูข้อมูลการเดินทางที่บันทึกไว้</p><?php endif; ?>
    <div class="travel-estimate-location-grid mt-4 grid items-stretch gap-3 sm:grid-cols-2" aria-label="ตำแหน่งจากคำร้องที่เลือก">
        <div class="travel-location-card travel-estimate-location-card rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <input id="travel-origin-search" type="text" readonly maxlength="500" class="sr-only" aria-hidden="true" tabindex="-1" value="<?= e((string)($selectedRequest['pickup_location']??'')) ?>" placeholder="ไม่มีข้อมูลต้นทางที่บันทึกไว้">
            <div class="flex h-full min-w-0 items-start gap-3">
                <svg class="mt-0.5 size-5 shrink-0 text-up" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10.2c0 5.2-7 10.2-7 10.2S5 15.4 5 10.2a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.2"/></svg>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900">ต้นทาง</h3>
                    <p class="travel-location-name mt-2 break-words text-sm leading-5 text-slate-700"><?= e($originLabel) ?: 'ไม่มีข้อมูลต้นทางที่บันทึกไว้' ?></p>
                    <p id="travel-origin-location" class="mt-1 break-words text-xs text-slate-500" aria-live="polite"><?= e($originCoordinates) ?></p>
                </div>
            </div>
        </div>
        <div class="travel-location-card travel-estimate-location-card rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <input id="travel-destination-search" type="text" readonly maxlength="500" class="sr-only" aria-hidden="true" tabindex="-1" value="<?= e($destinationLabel) ?>" placeholder="ไม่มีข้อมูลปลายทางที่บันทึกไว้">
            <div class="flex h-full min-w-0 items-start gap-3">
                <svg class="mt-0.5 size-5 shrink-0 text-red-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 10.2c0 5.2-7 10.2-7 10.2S5 15.4 5 10.2a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.2"/></svg>
                <div class="min-w-0 flex-1">
                    <h3 class="text-sm font-bold text-slate-900">ปลายทาง</h3>
                    <p class="travel-location-name mt-2 break-words text-sm leading-5 text-slate-700"><?= e($destinationLabel) ?: (isset($routeData['destination']) ? 'จุดที่เลือกบนแผนที่' : 'ไม่มีข้อมูลปลายทางที่บันทึกไว้') ?></p>
                    <p id="travel-destination-location" class="mt-1 break-words text-xs text-slate-500" aria-live="polite"><?= e($destinationCoordinates) ?></p>
                </div>
            </div>
        </div>
    </div>
    <div class="mt-4 flex flex-wrap items-end gap-3">
        <p class="min-w-0 text-sm text-slate-600" id="travel-map-instructions">แผนที่จะแสดงเส้นทางเมื่อคำร้องมีพิกัดต้นทางและปลายทางที่บันทึกไว้</p>
        <div class="ml-auto flex shrink-0 items-center gap-3 text-xs text-slate-600" aria-label="คำอธิบายสีหมุด">
            <span class="whitespace-nowrap"><i class="travel-marker-swatch travel-marker-swatch-origin" aria-hidden="true"></i>ต้นทาง</span>
            <span class="whitespace-nowrap"><i class="travel-marker-swatch travel-marker-swatch-destination" aria-hidden="true"></i>ปลายทาง</span>
        </div>
    </div>    <div id="travel-map" class="travel-map mt-5 w-full max-w-full overflow-hidden rounded-2xl border border-up-200 bg-up-50" role="region" aria-label="แผนที่เส้นทางจากคำร้องที่เลือก" tabindex="0" aria-describedby="travel-map-instructions"></div>
    <p id="travel-map-status" role="status" aria-live="polite" class="sr-only">กำลังโหลดแผนที่ OpenStreetMap…</p>
    <section class="travel-summary mt-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6" aria-labelledby="travel-summary-title">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><p class="text-xs font-bold uppercase tracking-wide text-up">สรุปเส้นทางและเชื้อเพลิง</p><h2 id="travel-summary-title" class="mt-1 text-xl font-black text-up">คำนวณค่าเดินทาง</h2></div>
            <span class="rounded-full bg-up-50 px-3 py-1 text-xs font-semibold text-up">อิงเส้นทางถนน OSRM</span>
        </div>
        <p id="travel-route-status" role="status" aria-live="polite" hidden class="mt-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm leading-relaxed text-amber-950"></p>
        <section class="travel-cost-hero mt-4 rounded-2xl bg-up p-5 text-white sm:p-6" aria-label="ค่าใช้จ่ายน้ำมันโดยประมาณ">
            <p class="text-sm font-semibold text-white/85">ค่าน้ำมันโดยประมาณ</p>
            <p data-travel-value="fuelCost" class="mt-1 break-words text-3xl font-black leading-tight sm:text-4xl">ยังไม่มีข้อมูลที่ตรวจสอบได้</p>
            <p class="mt-2 text-sm text-white/90">ช่วงประมาณการ <span data-travel-value="costRange" class="font-bold">ยังไม่มีข้อมูลที่ตรวจสอบได้</span></p>
            <p id="travel-fuel-estimate-status" role="status" aria-live="polite" class="mt-3 rounded-xl bg-white/10 px-3 py-2 text-sm text-white">รอเส้นทาง ราคาน้ำมัน และอัตราอ้างอิงที่ตรวจสอบได้ก่อนคำนวณ</p>
        </section>
        <section class="mt-5" aria-labelledby="travel-distance-title">
            <h3 id="travel-distance-title" class="mb-2 text-sm font-bold text-slate-800">ระยะทาง</h3>
            <dl class="travel-distance-grid grid gap-3 sm:grid-cols-3">
                <?php foreach (['outbound'=>'ขาไป','returning'=>'ขากลับ','roundtrip'=>'รวมไป–กลับ'] as $key=>$label): ?><div class="travel-metric-card rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-4"><dt class="text-sm font-semibold text-slate-600"><?= e($label) ?></dt><dd data-travel-value="<?= e($key) ?>" class="mt-1 break-words text-xl font-bold text-up">ยังไม่มีข้อมูลที่ตรวจสอบได้</dd></div><?php endforeach; ?>
            </dl>
        </section>
        <section class="mt-5" aria-labelledby="travel-duration-title">
            <h3 id="travel-duration-title" class="mb-2 text-sm font-bold text-slate-800">เวลาเดินทางโดยประมาณ</h3>
            <dl class="travel-duration-grid grid gap-3 sm:grid-cols-3">
                <div class="travel-total-duration rounded-xl border border-up-200 bg-up-50 p-3 sm:p-4"><dt class="text-sm font-semibold text-up">รวมไป–กลับ</dt><dd data-travel-value="totalDuration" class="mt-1 break-words text-2xl font-black text-up">ยังไม่มีข้อมูลที่ตรวจสอบได้</dd></div>
                <?php foreach (['duration'=>'ขาไป','returnDuration'=>'ขากลับ'] as $key=>$label): ?><div class="rounded-xl border border-slate-200 bg-white p-3 sm:p-4"><dt class="text-sm font-semibold text-slate-600"><?= e($label) ?></dt><dd data-travel-value="<?= e($key) ?>" class="mt-1 break-words text-lg font-semibold text-slate-700">ยังไม่มีข้อมูลที่ตรวจสอบได้</dd></div><?php endforeach; ?>
            </dl>
            <p class="mt-2 text-xs text-slate-500">เวลาไม่รวมข้อมูลจราจรสดและจุดแวะ</p>
        </section>
        <section class="mt-5" aria-labelledby="travel-inputs-title">
            <h3 id="travel-inputs-title" class="mb-2 text-sm font-bold text-slate-800">ข้อมูลประกอบการคำนวณ</h3>
            <dl class="travel-input-grid grid items-start gap-3 sm:grid-cols-2">
                <?php foreach (['fuelType'=>'ชนิดน้ำมัน','efficiency'=>'อัตราสิ้นเปลืองอ้างอิง','litres'=>'ปริมาณน้ำมันโดยประมาณ','fuelPrice'=>'ราคาน้ำมันต่อลิตร'] as $key=>$label): ?><div class="travel-input-card rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs font-semibold text-slate-500"><?= e($label) ?></dt><dd data-travel-value="<?= e($key) ?>" class="mt-1 break-words text-sm font-semibold text-slate-800">ยังไม่มีข้อมูลที่ตรวจสอบได้</dd></div><?php endforeach; ?>
            </dl>
        </section>
        <details class="travel-source-panel mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
            <summary class="travel-source-summary flex min-h-11 w-full cursor-pointer list-none items-center justify-between gap-3 rounded-lg text-left font-bold text-up focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-up [&::-webkit-details-marker]:hidden" aria-expanded="false">
                <span>แหล่งอ้างอิงและข้อควรทราบ</span>
                <svg class="travel-source-chevron h-5 w-5 shrink-0 text-up" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </summary>
            <div class="travel-source-content pt-3">
                <?php if ($fuelReference!==null): ?>
                    <p class="text-sm text-slate-700"><a class="font-semibold text-up underline underline-offset-2" href="<?= e($fuelReference['source_url']) ?>#page=232" target="_blank" rel="noopener noreferrer">สนข. รายงานตุลาคม 2566 ตาราง 4.2.4-3 หน้า 4-49–4-50</a> · หน่วย กม./ลิตร</p>
                    <p class="mt-2 text-sm leading-relaxed text-slate-700"><?= e($fuelReference['method']) ?></p><p class="mt-2 text-sm leading-relaxed text-slate-600"><?= e($fuelReference['limitations']) ?></p><p class="mt-2 text-sm leading-relaxed text-slate-600"><?= e($fuelReference['note']) ?></p>
                <?php else: ?><p class="text-sm text-slate-700">ไม่มีอัตราสิ้นเปลืองอ้างอิงที่ยืนยันว่าเหมาะกับชนิดน้ำมันนี้ จึงไม่คำนวณปริมาณน้ำมันหรือค่าใช้จ่าย</p><?php endif; ?>
                <p data-travel-price-note class="mt-3 text-sm text-slate-700">ราคาน้ำมันอ้างอิงกรุงเทพฯ อาจต่างจากพื้นที่อื่น</p>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">ค่าใช้จ่ายน้ำมันเป็นเพียงการประมาณการจากระยะทางบนแผนที่และอัตราสิ้นเปลืองอ้างอิงของรถตู้บางกลุ่ม ค่าใช้จ่ายจริงอาจแตกต่างจากที่แสดง เนื่องจากการเปลี่ยนเส้นทาง การแวะจุดอื่น ความเร็วในการขับขี่ สภาพการจราจร น้ำหนักบรรทุก สภาพเครื่องยนต์ และการใช้เครื่องปรับอากาศ</p>
            </div>
        </details>
        <dl class="sr-only">
            <?php foreach (['vehicle'=>'รถตู้ที่เลือก','origin'=>'ต้นทาง','destination'=>'ปลายทาง'] as $key=>$label): ?><div><dt><?= e($label) ?></dt><dd data-travel-value="<?= e($key) ?>"><?= $key==='vehicle' && $selectedVehicle!==null ? e((string)$selectedVehicle['label']) : ($key==='origin' ? e($originLabel) : 'ยังไม่มีข้อมูลที่ตรวจสอบได้') ?></dd></div><?php endforeach; ?>
        </dl>
    </section>
    <div id="travel-next-form" data-can-open-form="false" hidden>
        <input type="hidden" id="travel-origin" value=""><input type="hidden" id="travel-destination" value=""><input type="hidden" id="travel-destination-source" value="">
        <?php foreach (['origin_lat','origin_lng','destination_lat','destination_lng','route_outbound_m','route_return_m','route_duration_ms','route_return_duration_ms','route_source','fuel_type','fuel_efficiency_reference_km_per_l','fuel_price_baht_per_l','fuel_price_date','fuel_litres','fuel_cost_baht'] as $field): ?><input type="hidden" id="travel-<?= e(str_replace('_','-',$field)) ?>"><?php endforeach; ?>
        <input type="hidden" id="travel-fuel-price-source" value="bangchak_oil_price_api">
    </div>
</section>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" referrerpolicy="strict-origin-when-cross-origin">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
<script src="<?= e(app_base()) ?>/assets/travel-estimate.js?v=travel-route-20261218-1" defer<?= isset($_SERVER['TRAVEL_MAP_NONCE']) ? ' nonce="'.e($_SERVER['TRAVEL_MAP_NONCE']).'"' : '' ?>></script>
