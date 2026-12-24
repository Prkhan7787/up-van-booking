<?php
declare(strict_types=1);
$documentMode=$documentMode ?? false;
$officerDetailMode=!empty($officerDetailMode);
$driverAccounts ??= []; $selectedDriverId ??= null;
$officerEditMode=!empty($officerEditMode) && !$documentMode;
$adminDraftMode=!empty($adminDraftMode) && !$documentMode;
$directorDecisionMode=!empty($directorDecisionMode) && !$documentMode;
$directorDraftMode=!empty($directorDraftMode) && !$documentMode;
$workflowMode=$documentMode || $officerEditMode || $adminDraftMode || $directorDecisionMode || $directorDraftMode;
$approvalForm=$adminDraftMode ? 'booking-forward' : (($directorDecisionMode) ? 'booking-director-decision' : ($directorDraftMode ? 'booking-section3-draft' : null));
$approvalFormAttribute=$approvalForm === null ? '' : 'form="'.e($approvalForm).'"';
$exampleReadOnly=!empty($exampleReadOnly) && !$documentMode;
$formPermissions=$formPermissions ?? [];
$transferContext=$transferContext ?? null;
$canEditRequestFields=!empty($formPermissions['requestFields']) && !$documentMode;
$canEditVehicle=!empty($formPermissions['vehicleFields']) && !$documentMode;
$canEditSection3=!empty($formPermissions['section3']) && !$documentMode;
$canSubmit=!empty($formPermissions['canSubmit']) && !$documentMode && !$exampleReadOnly;
$canOfficerEdit=$officerEditMode;
$example=$example ?? '';
// Local rendering functions; no business logic or database access in the view.
$field = static function (string $name, string $label, string $width = '', string $inputmode = 'text', ?bool $editable = null, bool $required = false, string $extraAttribute = '', bool $multiline = false) use ($formData,$documentMode,$exampleReadOnly,$canEditRequestFields,$officerEditMode,$transferContext): void {
    $value = (string) ($formData[$name] ?? '');
    $editable = $editable ?? $canEditRequestFields;
    if($name==='vehicle_registration'&&$transferContext!==null && !$officerEditMode)$editable=false;
    ?>
    <span class="field <?= e($width) ?><?= $multiline ? ' destination-field' : '' ?>"><?php if ($multiline): ?><textarea name="<?= e($name) ?>" id="<?= e($name) ?>" aria-label="<?= e($label) ?>" rows="1" wrap="off" autocomplete="off" spellcheck="false" <?= (!$editable || $documentMode || $exampleReadOnly) ? 'readonly' : '' ?> <?= $extraAttribute ?>><?= e($value) ?></textarea><?php else: ?><input type="<?= in_array($name, ['requester_affiliation_continued', 'rejection_reason_continued'], true) ? 'hidden' : 'text' ?>" name="<?= e($name) ?>" id="<?= e($name) ?>" aria-label="<?= e($label) ?>" inputmode="<?= e($inputmode) ?>" value="<?= e($value) ?>" autocomplete="off" spellcheck="false" <?= (!$editable || $documentMode || $exampleReadOnly) ? 'readonly' : '' ?> <?= $required && $editable && !$documentMode && !$exampleReadOnly ? 'required aria-required="true"' : '' ?> <?= $extraAttribute ?>><?php endif; ?><span class="print-value" aria-hidden="true"><?= e($value) ?></span></span>
    <?php
};
$output = static function (string $name, string $label, string $width = '') use ($formData): void {
    ?><span class="document-output <?= e($width) ?>" data-output="<?= e($name) ?>" aria-label="<?= e($label) ?>"><?= e((string) ($formData[$name] ?? '')) ?></span><?php
};
$previewField = static function (string $name, string $label, string $width = '', string $inputmode = 'text', ?bool $editable = null) use ($field,$output,$documentMode,$officerEditMode): void {
    if (!$documentMode) $field($name,$label,$width,$inputmode,$editable ?? $officerEditMode); else $output($name,$label,$width);
};
$vehicleField = static function (string $name, string $label, string $width = '', string $inputmode = 'text') use ($field,$output,$canEditVehicle,$documentMode,$workflowMode,$officerEditMode,$officerDetailMode,$driverAccounts,$selectedDriverId,$formData): void {
    if ($officerDetailMode && in_array($name, ['officer_printed_name','officer_day','officer_month','officer_year'], true)) {
        if ($documentMode) $output($name, $label, $width); else $field($name, $label, $width, $inputmode, false);
        return;
    }
    if ($name === 'driver_name' && $officerEditMode) {
        $currentDriverName = (string)($formData['driver_name'] ?? '');
        foreach (($driverAccounts ?? []) as $driverAccount) {
            if ((int)($driverAccount['user_id'] ?? 0) === (int)($selectedDriverId ?? 0)) {
                $currentDriverName = (string)$driverAccount['display_name'];
                break;
            }
        }
        if ($currentDriverName === '' && empty($driverAccounts)) $currentDriverName = 'ไม่มีบัญชีพนักงานขับรถที่เปิดใช้งาน';
        ?>
        <span class="field officer-driver-field" data-officer-driver-field>
            <button type="button" class="officer-driver-trigger" data-officer-driver-trigger aria-haspopup="listbox" aria-expanded="false" aria-label="เลือกพนักงานขับรถ">
                <span data-officer-driver-name><?= e($currentDriverName !== '' ? $currentDriverName : 'เลือกพนักงานขับรถ') ?></span>
            </button>
            <input type="hidden" name="driver_name" value="<?= e($currentDriverName) ?>" data-officer-driver-name-input>
            <span class="print-value" data-officer-driver-print aria-hidden="true"><?= e($currentDriverName) ?></span>
            <div class="officer-driver-popover" data-officer-driver-popover role="listbox" aria-label="บัญชีพนักงานขับรถ" hidden>
                <?php foreach (($driverAccounts ?? []) as $driverAccount): $driverId=(int)$driverAccount['user_id']; $driverName=(string)$driverAccount['display_name']; ?>
                    <button type="button" role="option" class="officer-driver-option" data-officer-driver-option data-driver-user-id="<?= e((string)$driverId) ?>" data-driver-name="<?= e($driverName) ?>" aria-selected="<?= $driverId===(int)($selectedDriverId ?? 0) ? 'true' : 'false' ?>"><?= e($driverName) ?></button>
                <?php endforeach; ?>
                <?php if (empty($driverAccounts)): ?><span class="officer-driver-empty" role="status">ไม่มีบัญชีพนักงานขับรถที่เปิดใช้งาน</span><?php endif; ?>
            </div>
        </span>
        <?php
        return;
    }
    if (!$documentMode && ($canEditVehicle)) $field($name,$label,$width,$inputmode,true); else $output($name,$label,$width);
};
$approvalField = static function (string $name, string $label, string $width = '', bool $required = false, string $extraAttribute = '') use ($field,$output,$canEditSection3,$documentMode,$approvalFormAttribute,$officerEditMode,$directorDraftMode): void {
    $editable = $canEditSection3 && !(($officerEditMode || $directorDraftMode) && $name === 'approver_printed_name');
    if (!$documentMode) $field($name,$label,$width,'text',$editable,$required,trim($extraAttribute.' '.$approvalFormAttribute)); else $output($name,$label,$width);
};
$dateFields = static function (string $prefix, string $label) use ($field): void {
    ?>วันที่<?php $field($prefix . '_day', $label . ' วันที่', 'day', 'numeric'); ?>เดือน<?php $field($prefix . '_month', $label . ' เดือน', 'month'); ?>พ.ศ.<?php $field($prefix . '_year', $label . ' พ.ศ.', 'year', 'numeric'); ?><?php
};
?>
<?php
$documentSnapshot = isset($sharedRow['a4_request_data']) ? json_decode($sharedRow['a4_request_data'], true, 32, JSON_THROW_ON_ERROR) : [];
$revision = isset($sharedRow['version']) ? (int)$sharedRow['version'] : null;
$signatures = $documentSnapshot['signatures'] ?? [];
$signature = is_int($revision) ? ($signatures[$revision] ?? null) : null;
$currentDocumentDigest = isset($sharedRow) ? \App\Modules\Booking\A4RequestSnapshot::documentDigest($sharedRow) : '';
$verifiedSignature = null;
$hasPreviousRequesterSignature = false;
if (isset($sharedRow)) {
    foreach ($signatures as $candidate) {
        if (($candidate['actor'] ?? null) !== (int)$sharedRow['requester_id']) continue;
        $candidateDigest = $candidate['digest'] ?? null;
        if (is_string($candidateDigest) && hash_equals($currentDocumentDigest, $candidateDigest)) $verifiedSignature = $candidate;
        else $hasPreviousRequesterSignature = true;
    }
}
$signature = $verifiedSignature;
$requesterCanSignCurrentDocument = isset($sharedRow)
    && !empty($ownerDocument)
    && in_array($sharedRow['workflow_status'], ['submitted','under_review'], true)
    && $verifiedSignature === null;
$hasOfficerResult = isset($sharedRow['a4_request_data'])
    && \App\Modules\Booking\A4RequestSnapshot::section3($sharedRow['a4_request_data'], 'section3_officer_result') !== [];
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="app-base" content="<?= e(app_base()) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $workflowMode ? 'ใบขออนุญาตใช้รถตู้' : 'ต้นแบบใบขออนุญาตใช้รถตู้' ?> | UP Car Booking</title>
    <link rel="icon" href="<?= e(app_base()) ?>/assets/form-preview-icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/form-preview.css?v=officer-rejection-alert-placement-20261223">
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/sweetalert2.min.css">
    <script src="<?= e(app_base()) ?>/assets/html2pdf.bundle.min.js" defer></script>
    <script src="<?= e(app_base()) ?>/assets/document-workflow.js?v=officer-rejection-reason-20261223" defer></script>
    <script src="<?= e(app_base()) ?>/assets/form-preview.js?v=officer-rejection-reason-availability-20261223" defer></script>
    <script src="<?= e(app_base()) ?>/assets/sweetalert2.min.js" defer></script>
    <?php if ($canOfficerEdit || !empty($dmsPanel['handoff'])): ?><script src="<?= e(app_base()) ?>/assets/dms-handoff.js?v=8" defer></script><?php endif; ?>
    <link rel="stylesheet" href="<?= e(app_base()) ?>/assets/typography.css?v=1">
</head>
<body data-form-state="<?= $exampleReadOnly ? 'sample-readonly' : 'editable' ?>" data-officer-driver-edit="<?= $officerEditMode ? 'true' : 'false' ?>">
<?php if ($workflowMode): ?>
<nav class="preview-tools" aria-label="เครื่องมือเอกสาร"><a href="<?= e(app_url($documentBack ?? '/')) ?>">กลับหน้าระบบ</a><button type="button" id="download-document">ดาวน์โหลด PDF</button><button type="button" id="print-document">พิมพ์ A4</button></nav>
<?php if ($officerEditMode): ?><p class="prototype-notice" role="status" data-officer-driver-save-status>เจ้าหน้าที่ตรวจรายละเอียดและบันทึกผลคำร้อง</p><?php else: ?>
<p class="prototype-notice">เอกสารจากข้อมูลคำขอ</p>
<?php endif; ?>
<?php if ($adminDraftMode): ?><p class="prototype-notice">ส่วนที่ 3 สำหรับผู้ดูแลระบบเป็นฉบับร่าง ผลจริงบันทึกโดยผู้บริหารหรือผู้รับมอบอำนาจ</p><?php endif; ?>
<?php else: ?>
<nav class="preview-tools" aria-label="เครื่องมือต้นแบบ">
    <a href="<?= e(app_base()) ?>/">หน้าเริ่มต้น</a>
    <?php if (!empty($calendarTransferActive)): ?><a href="<?= e(app_url('/bookings/calendar?restore_form=1')) ?>" data-calendar-back>กลับไปแก้ข้อมูล</a><?php endif; ?>
    <details><summary>ตัวอย่างสำหรับตรวจแบบฟอร์ม</summary>
    <?php if (!empty($draftVersion)): ?><a href="<?= e(app_base()) ?>/form-preview?resume=1<?= !empty($draftVehicle) ? '&amp;vehicle_id='.(int)$draftVehicle : '' ?>">เปิดแบบร่างที่บันทึกไว้</a><?php endif; ?>
    <?php if (!empty($canClearSessionDraft)): ?><form action="<?= e(app_base()) ?>/bookings/draft/clear" method="post" data-session-draft-clear><input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>"><button type="submit" class="preview-tool-button">ล้างแบบร่างชั่วคราว</button></form><?php endif; ?>
    <a href="<?= e(app_base()) ?>/form-preview" <?= $example === 'blank' ? 'aria-current="page"' : '' ?>>เอกสารว่าง</a>
    <a href="<?= e(app_base()) ?>/form-preview?example=completed" <?= $example === 'completed' ? 'aria-current="page"' : '' ?>>ตัวอย่างคำขอ</a>
    </details>
    <button type="button" id="download-document">ดาวน์โหลด PDF</button><button type="button" id="print-document">พิมพ์ A4</button>
    <?php if (!empty($formPermissions['previewNotice'])): ?><span class="preview-mode-note" role="status"><?= e((string)$formPermissions['previewNotice']) ?></span><?php endif; ?>
</nav>
<?php if (($transferError ?? null)!==null): ?>
<p class="prototype-notice border border-red-300 bg-red-50 text-red-900" role="alert"><?= e($transferError) ?> · ไม่มีการบันทึกหรือส่งคำขอ</p>
<?php endif; ?>
<?php endif; ?>
<p id="print-warning" class="print-warning" role="alert" hidden>ข้อความบางช่องยาวเกินพื้นที่ ระบบย่อขนาดตัวอักษรได้ต่ำสุด 10 pt หากยังไม่พอดี โปรดปรับข้อความให้กระชับก่อนพิมพ์ ระบบจะไม่ตัดข้อมูลที่กรอกทิ้ง</p>
<?php if ($canOfficerEdit): ?>
<form id="booking-forward" data-required-fields="<?= e(implode(' ', \App\Modules\Booking\BookingSubmissionInput::FORWARD_REQUIRED_FIELDS)) ?>" novalidate action="<?= e(app_base()) ?>/officer/booking-requests/result" method="post" data-workflow-action data-officer-result data-success="บันทึกผลและแจ้งผู้ร้องแล้ว" data-next="<?= e(app_url('/officer/booking-requests')) ?>">
<input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
<input type="hidden" name="booking_id" value="<?= e((string)($bookingId ?? '')) ?>">
<input type="hidden" name="booking_version" value="<?= e((string)($bookingVersion ?? '')) ?>">
<?php if($officerEditMode): ?>
<input type="hidden" name="driver_user_id" value="<?= e((string)($selectedDriverId ?? '')) ?>">
<?php endif; ?>
<?php elseif ($canSubmit): ?>
<form id="booking-submit-form" action="<?= e(app_base()) ?>/bookings/submit" method="post" data-submission-enabled="<?= !empty($submissionGateOpen) ? 'true' : 'false' ?>" data-submission-email-enabled="<?= \App\Core\BookingRuntimeFeature::submissionEmailEnabled() ? 'true' : 'false' ?>">
<input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
<input type="hidden" name="submission_key" value="<?= e($submissionKey ?? '') ?>">
<input type="hidden" name="vehicle_id" value="<?= e((string)($transferContext['vehicle_id'] ?? '')) ?>">
<input type="hidden" name="driver_user_id" value="<?= e((string)($transferContext['driver_user_id'] ?? $selectedDriverId ?? '')) ?>">
<?php if(is_array($travelContext ?? null)): foreach(['origin','origin_lat','origin_lng','destination','destination_source','destination_lat','destination_lng'] as $travelField): ?><input type="hidden" name="travel_context[<?= e($travelField) ?>]" value="<?= e((string)($travelContext[$travelField] ?? '')) ?>"><?php endforeach; endif; ?>
<?php endif; ?>
<main class="paper-viewport" tabindex="0" aria-label="แบบฟอร์ม A4 เลื่อนแนวนอนเพื่อดูเอกสาร">
<article class="paper" id="document" aria-labelledby="document-title">
    <header class="document-header">
        <h1 id="document-title">ใบขออนุญาตใช้รถตู้ของสถาบันนวัตกรรมการเรียนรู้ มหาวิทยาลัยพะเยา</h1>
        <div class="document-number"><span class="document-number-label">เลขที่</span><?php if($officerDetailMode): ?><span class="field document-number-input" aria-hidden="true"></span><span class="document-number-divider" aria-hidden="true">/</span><span class="field document-number-input" aria-hidden="true"></span><input type="hidden" name="document_number_prefix" value="<?= e((string)($formData['document_number_prefix'] ?? '')) ?>"><input type="hidden" name="request_number_suffix" value="<?= e((string)($formData['request_number_suffix'] ?? '')) ?>"><?php elseif(!empty($formData['request_number_full'])): ?><span class="document-number-value"><?= e((string)$formData['request_number_full']) ?></span><?php elseif(($formData['document_number_prefix']??'')==='รอออกเลข'): ?><span class="field document-number-input" aria-hidden="true"></span><span class="document-number-divider" aria-hidden="true">/</span><span class="field document-number-input" aria-hidden="true"></span><?php else: ?><?php $previewField('document_number_prefix', 'เลขที่เอกสารก่อนเครื่องหมายทับ', 'document-number-input'); ?><span class="document-number-divider" aria-hidden="true">/</span><?php $previewField('request_number_suffix', 'เลขที่เอกสารหลังเครื่องหมายทับ', 'document-number-input'); ?><?php endif; ?></div>
        <div class="travel-options" role="radiogroup" aria-label="ประเภทการเดินทาง">
            <label><input class="square" type="radio" name="travel_type" value="within_province" <?= ($formData['travel_type'] ?? '') === 'within_province' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>ไปปฏิบัติงานภายในจังหวัดพะเยา</label>
            <label><input class="square" type="radio" name="travel_type" value="outside_province" <?= ($formData['travel_type'] ?? '') === 'outside_province' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>ไปปฏิบัติงานต่างจังหวัด</label>
        </div>
    </header>
    <div class="main-table">
        <section class="requester-section" aria-labelledby="section-one">
            <h2 id="section-one">ส่วนที่ 1</h2>
            <div class="line application-date"><?php $dateFields('application', 'วันที่ยื่นคำขอ'); ?></div>
            <p class="recipient">เรียน&nbsp; ผู้บริหารสถาบันนวัตกรรมการเรียนรู้</p>
            <div class="line indent">ด้วย<?php $field('requester_name', 'ชื่อผู้ขอใช้รถ'); ?></div>
            <div class="line">ตำแหน่ง<?php $field('requester_position', 'ตำแหน่ง'); ?>สังกัด<?php $field('requester_affiliation', 'สังกัด'); ?></div>
            <div class="line"><?php $field('requester_affiliation_continued', 'สังกัด ต่อบรรทัด'); ?>มีความประสงค์ขออนุญาต</div>
            <div class="line destination-line">ใช้รถตู้ ไป<?php $field('destination', 'สถานที่เดินทาง', '', 'text', null, false, 'data-document-destination', true); ?></div>
            <div class="line">เพื่อ<?php $field('purpose', 'วัตถุประสงค์'); ?></div>
            <div class="line">มีคนนั่ง<?php $field('passenger_count', 'จำนวนผู้เดินทาง', 'count', 'numeric'); ?>คน</div>
            <div class="line">ในวันที่<?php $field('departure_date', 'วันที่ออกเดินทาง'); ?>เวลา<?php $field('departure_time', 'เวลาออกเดินทาง', 'time'); ?>น.</div>
            <div class="line">ถึงวันที่<?php $field('return_date', 'วันที่กลับ'); ?>เวลา<?php $field('return_time', 'เวลากลับ', 'time'); ?>น.</div>
            <fieldset class="expenses">
                <legend>ค่าใช้จ่าย ค่าเบี้ยเลี้ยงและค่าน้ำมันเชื้อเพลิง</legend>
                <label class="expense-line"><input class="circle" type="radio" name="expense_source" value="institute_budget" <?= ($formData['expense_source'] ?? '') === 'institute_budget' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>เบิกจากเงินงบประมาณของสถาบันนวัตกรรมการเรียนรู้</label>
                <div class="expense-line"><label><input class="circle" type="radio" name="expense_source" value="project_budget" <?= ($formData['expense_source'] ?? '') === 'project_budget' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>เบิกจากเงินงบประมาณโครงการ:</label><?php $field('project_expense_details', 'รายละเอียดงบประมาณโครงการ'); ?></div>
                <label class="expense-line"><input class="circle" type="radio" name="expense_source" value="other_expenses" <?= ($formData['expense_source'] ?? '') === 'other_expenses' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>เบิกจากค่าใช้จ่ายอื่นๆ</label>
                <label class="expense-line"><input class="circle" type="radio" name="expense_source" value="driver_extra_pay" <?= ($formData['expense_source'] ?? '') === 'driver_extra_pay' ? 'checked' : '' ?> <?= (!$canEditRequestFields || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>เงินเพิ่มพิเศษพนักงานขับรถ</label>
            </fieldset>
            <div class="line"><?php $field('expense_source_details', 'รายละเอียดค่าใช้จ่ายเพิ่มเติม'); ?></div>
            <div class="requester-signature">
                <div class="line indent">ลงชื่อ<span class="field"><?= e($verifiedSignature['name'] ?? '') ?></span>ผู้ขออนุญาตใช้รถ</div>
                <div class="line name-line">(<?php $field('requester_printed_name', 'ชื่อผู้ขอในวงเล็บ'); ?>)</div>
            </div>
            <div class="line requester-phone">เบอร์โทร<?php $field('requester_phone', 'เบอร์โทรศัพท์ผู้ขอ', '', 'tel'); ?></div>
        </section>
        <div class="officer-approval-column">
            <section class="officer-section" aria-labelledby="section-two">
                <h2 id="section-two">ส่วนที่ 2</h2>
                <p class="line">เรียน ผู้บริหารสถาบันนวัตกรรมการเรียนรู้</p>
                <p class="officer-copy">งานยานพาหนะได้ตรวจสอบและดำเนินการจัดรถตู้</p>
                <div class="line indent">หมายเลขทะเบียน<?php $vehicleField('vehicle_registration', 'ทะเบียนรถที่จัดสรร'); ?></div>
                <div class="line indent">พนักงานขับรถ<?php $vehicleField('driver_name', 'พนักงานขับรถที่จัดสรร'); ?></div>
                <div class="officer-signature">
                    <div class="line">ลงชื่อ<?php $vehicleField('officer_signature', 'ลายมือชื่อเจ้าหน้าที่'); ?></div>
                    <div class="line">(<?php $vehicleField('officer_printed_name', 'ชื่อเจ้าหน้าที่'); ?>)</div>
                    <p>เจ้าหน้าที่ผู้ได้รับมอบหมายงานยานพาหนะ</p>
                    <div class="line signature-date"><?php $vehicleField('officer_day', 'วันที่เจ้าหน้าที่', 'day', 'numeric'); ?>/<?php $vehicleField('officer_month', 'เดือนเจ้าหน้าที่', 'day'); ?>/<?php $vehicleField('officer_year', 'ปีเจ้าหน้าที่', 'year', 'numeric'); ?></div>
                </div>
            </section>
            <section class="approval-section<?= $approvalForm !== null ? ' section3-uncommitted' : '' ?>" aria-labelledby="section-three">
                <h2 id="section-three">ส่วนที่ 3</h2>
                <?php if (!empty($ownerAwaitingResult)): ?><p class="owner-pending-result">อยู่ระหว่างดำเนินการ</p><?php endif; ?>
                <div role="radiogroup" aria-labelledby="section-three">
                <div class="decision-line">
                    <label for="approval-outcome-approved">
                        <input class="circle" id="approval-outcome-approved" type="radio" name="approval_outcome" <?= $approvalFormAttribute ?> value="approved" aria-label="อนุญาต" <?= ($formData['approval_outcome'] ?? '') === 'approved' ? 'checked' : '' ?> <?= (!$canEditSection3 || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>
                        <span>อนุญาต</span>
                    </label>
                </div>
                <div class="decision-line">
                    <label for="approval-outcome-rejected">
                        <input class="circle" id="approval-outcome-rejected" type="radio" name="approval_outcome" <?= $approvalFormAttribute ?> value="rejected" aria-label="ไม่อนุญาต" data-approval-decision="rejected" <?= ($formData['approval_outcome'] ?? '') === 'rejected' ? 'checked' : '' ?> <?= (!$canEditSection3 || $documentMode || $exampleReadOnly) ? 'disabled' : '' ?>>
                        <span>ไม่สามารถจัดรถให้ได้ เนื่องจาก</span>
                    </label><?php $approvalField('rejection_reason', 'เหตุผลไม่สามารถจัดรถให้ได้', '', !$directorDecisionMode && ($formData['approval_outcome'] ?? '') === 'rejected', 'data-approval-reason'); ?>
                </div>
                </div>
                <div class="line reason-continuation"><?php $approvalField('rejection_reason_continued', 'เหตุผลต่อบรรทัด'); ?></div>
                <div class="approval-signature">
                    <div class="line">(<?php $approvalField('approver_printed_name', 'ชื่อผู้พิจารณา'); ?>)</div>
                    <div class="line"><?php $approvalField('approver_position', 'ตำแหน่งผู้พิจารณา'); ?></div>
                    <div class="line signature-date"><?php $approvalField('decision_day', 'วันที่พิจารณา', 'day'); ?>/<?php $approvalField('decision_month', 'เดือนพิจารณา', 'day'); ?>/<?php $approvalField('decision_year', 'ปีพิจารณา', 'year'); ?></div>
                </div>
            </section>
        </div>
    </div>
    <section class="driver-section" aria-labelledby="driver-heading">
        <h2 id="driver-heading">สำหรับพนักงานขับรถ</h2>
        <div class="driver-table">
            <div class="driver-acknowledgement">
                <p>รับทราบและปฏิบัติ</p>
                <div class="line driver-signature">ลงชื่อ<?php $previewField('driver_signature', 'ลายมือชื่อรับทราบงาน'); ?>พนักงานขับรถ</div>
                <div class="line name-line">(<span class="field"><?= e((string)($formData['driver_name'] ?? '')) ?></span>)</div>
            </div>
            <div class="driver-return">
                <p>รถยนต์กลับถึงมหาวิทยาลัยพะเยา</p>
                <div class="line return-date">วันที่<?php $previewField('actual_return_day', 'วันที่กลับจริง', 'day', 'numeric', $officerEditMode || $canEditRequestFields); ?>เดือน<?php $previewField('actual_return_month', 'เดือนกลับจริง', 'month', 'text', $officerEditMode || $canEditRequestFields); ?>พ.ศ.<?php $previewField('actual_return_year', 'พ.ศ.กลับจริง', 'year', 'numeric', $officerEditMode || $canEditRequestFields); ?></div>
                <div class="line">เวลา<?php $previewField('actual_return_time', 'เวลากลับจริง', 'return-time', 'text', $officerEditMode || $canEditRequestFields); ?>น.</div>
            </div>
        </div>
    </section>
    <section class="notes-section" aria-labelledby="notes-heading">
        <h2 id="notes-heading">หมายเหตุ</h2>
        <div class="line">ชื่อผู้ที่จะไปรับ<?php $field('pickup_person_name', 'ชื่อผู้ที่จะไปรับ'); ?>เบอร์โทรศัพท์<?php $field('pickup_person_phone', 'เบอร์โทรศัพท์ผู้ที่จะไปรับ', 'phone', 'tel'); ?></div>
        <div class="line">สถานที่รับ<?php $field('pickup_location', 'สถานที่รับ'); ?><?php $dateFields('pickup', 'วันรับ'); ?>เวลา<?php $field('pickup_time', 'เวลารับ', 'time'); ?>น.</div>
        <div class="line">สถานที่ส่ง<?php $field('dropoff_location', 'สถานที่ส่ง'); ?><?php $dateFields('dropoff', 'วันส่ง'); ?>เวลา<?php $field('dropoff_time', 'เวลาส่ง', 'time'); ?>น.</div>
        <div class="line">ชื่อผู้ประสาน<?php $field('coordinator_name', 'ชื่อผู้ประสานงาน'); ?>เบอร์โทรศัพท์<?php $field('coordinator_phone', 'เบอร์โทรศัพท์ผู้ประสานงาน', 'phone', 'tel'); ?></div>
        <p class="attachment-note">ให้แนบสำเนาบันทึกการขออนุมัติไปปฏิบัติงาน หรือสำเนาหนังสือเชิญ/อบรม/สัมมนา หรือสำเนาขออนุมัติโครงการ หรือเอกสารอื่นๆ ที่เกี่ยวข้อง</p>
    </section>
    <footer class="document-reminders">
        <h2>ข้อควรจำ</h2>
        <ol>
            <li>เมื่อเกิดความเสียหายขึ้น เป็นหน้าที่ของผู้ขออนุญาตใช้รถยนต์ ที่จะต้องติดตามดำเนินเรื่อง และเสนอให้มหาวิทยาลัยทราบโดยด่วน</li>
            <li>การเดินทางนอกเส้นทางที่ไปราชการโดยไม่มีเหตุอันควร ถ้าเกิดความเสียหายขึ้น ผู้ขออนุญาตใช้รถยนต์ต้องรับผิดชอบ</li>
            <li>เมื่อปฏิบัติราชการเสร็จแล้วต้องรีบนำรถยนต์กลับโดยด่วน</li>
        </ol>
    </footer>
</article>
</main>
<?php if ($canOfficerEdit): ?>
<section class="booking-submit-tools" aria-label="ส่งต่อคำร้อง">
    <button type="button" class="booking-submit-button" data-workflow-button data-forward-enabled="<?= empty($forwardEnabled) ? 'false' : 'true' ?>" data-dms-enabled="<?= !empty($dmsPanel['canSend']) ? 'true' : 'false' ?>" data-approved-label="บันทึกและเสนอเข้า DMS" data-rejected-label="บันทึกและแจ้งผลไม่อนุญาต" <?= empty($forwardEnabled) || !in_array(($formData['approval_outcome'] ?? ''), ['approved','rejected'], true) || (($formData['approval_outcome'] ?? '') === 'approved' && empty($dmsPanel['canSend'])) ? 'disabled' : '' ?>><?= ($formData['approval_outcome'] ?? '') === 'approved' ? 'บันทึกและเสนอเข้า DMS' : (($formData['approval_outcome'] ?? '') === 'rejected' ? 'บันทึกและแจ้งผลไม่อนุญาต' : 'เลือกผลการพิจารณา') ?></button>

    <p role="status" data-forward-error><?= !empty($forwardEnabled) && ($formData['approval_outcome'] ?? '') === 'approved' && empty($dmsPanel['canSend']) ? e((string)($dmsPanel['reason'] ?? 'การส่งต่อ UP DMS ยังไม่พร้อม')) : '' ?></p>
</section>
<?php elseif (!$workflowMode): ?>
<section class="booking-submit-tools" aria-label="ส่งคำร้อง">
    <?php if ($canSubmit): ?>
    <input type="hidden" name="draft_version" value="<?= (int)($draftVersion ?? 0) ?>">
    <button type="button" data-save-draft>บันทึกแบบร่างในเซสชันนี้</button>
    <span role="status" data-draft-feedback></span>
    <?php endif; ?>
    <div class="booking-validation-summary" data-booking-validation-summary role="alert" aria-live="polite" tabindex="-1" hidden></div>
    <p class="booking-submit-note" data-booking-ready role="status" hidden>ข้อมูลครบแล้ว กดปุ่มส่งคำร้องได้</p>
    <button type="<?= $canSubmit ? 'submit' : 'button' ?>" id="submit-booking-request" class="booking-submit-button" <?= !$canSubmit || empty($submissionGateOpen) || $exampleReadOnly ? 'disabled' : '' ?>>ส่งคำร้องให้เจ้าหน้าที่ตรวจ</button>
    <?php if ($exampleReadOnly): ?><p class="booking-submit-note" role="status">แบบฟอร์มตัวอย่างไม่สามารถส่งคำร้องได้</p>
    <?php elseif (!$canSubmit): ?><p class="booking-submit-note" role="status">บัญชีนี้ไม่มีสิทธิ์ส่งคำร้อง</p>
    <?php elseif (empty($submissionGateOpen)): ?><p class="booking-submit-note" role="status">ระบบยังไม่เปิดรับคำร้อง</p>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($canOfficerEdit || $canSubmit): ?>
</form>
<?php endif; ?>
<?php if (isset($sharedRow)): ?>
<section class="booking-submit-tools" data-document-version="<?= (int)$sharedRow['version'] ?>">
<?php if (is_array($dmsPanel ?? null) && !empty($dmsPanel['handoff'])): $dmsState = $dmsPanel['state'] ?? null; ?>
    <div class="dms-panel" data-dms-panel>
        <?php if (!empty($dmsPanel['handoff'])): ?>
        <p class="booking-submit-note" role="status" aria-live="polite" data-dms-handoff-status><?= !empty($dmsPanel['checkOnly']) ? 'กำลังสร้างตัวอย่างไฟล์ PDF (ยังไม่ส่งเข้า DMS)…' : 'กำลังเตรียมไฟล์ PDF เพื่อส่งต่อไปยัง UP DMS…' ?></p>
        <a class="booking-submit-button dms-send-button" data-dms-preview-link target="_blank" rel="noopener" hidden>เปิดดูไฟล์ PDF</a>
        <form hidden data-dms-handoff-form data-check-only="<?= !empty($dmsPanel['checkOnly']) ? 'true' : 'false' ?>" action="<?= e(app_url('/officer/booking-requests/dms')) ?>" method="post">
            <input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="booking_id" value="<?= (int)$sharedRow['id'] ?>">
            <input type="hidden" name="booking_version" value="<?= (int)$sharedRow['version'] ?>">
        </form>
        <button type="button" class="booking-submit-button" data-dms-handoff-retry hidden>ลองเตรียมไฟล์อีกครั้ง</button>
        <?php elseif (!empty($dmsPanel['canSend'])): ?>
        <a class="booking-submit-button dms-send-button" href="<?= e(app_url('/officer/booking-requests/dms?id='.(int)$sharedRow['id'])) ?>"><?= ($dmsState['status'] ?? '') === 'opened' ? 'เสนอเข้า DMS อีกครั้ง (ฉบับล่าสุด)' : 'เสนอเข้า DMS' ?></a>
        <a class="dms-check-link" href="<?= e(app_url('/officer/booking-requests/dms?check=1&id='.(int)$sharedRow['id'])) ?>">ดูตัวอย่าง PDF ที่จะส่ง (ยังไม่ส่ง)</a>
        <?php elseif (!empty($dmsPanel['reason']) && $dmsState === null): ?>
        <button type="button" class="booking-submit-button" disabled>เสนอเข้า DMS</button>
        <p class="booking-submit-note" role="status"><?= e((string)$dmsPanel['reason']) ?></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <p role="status" data-document-update></p>
    <?php if ($requesterCanSignCurrentDocument): ?>
    <form action="<?= e(app_base()) ?>/my/booking-requests/sign" method="post" data-sign-document>
        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="booking_id" value="<?= (int)$sharedRow['id'] ?>">
        <input type="hidden" name="booking_version" value="<?= (int)$sharedRow['version'] ?>">
        <label>พิมพ์ชื่อและนามสกุลตามเอกสารเพื่อลงนาม <input name="signer_name" required maxlength="150"></label>
        <button type="submit" <?= empty($ownerCanSign) ? 'disabled' : '' ?>>ยืนยันลงนามในเอกสารฉบับนี้</button>
    </form>
    <?php endif; ?>
    <?php if ($hasPreviousRequesterSignature && $verifiedSignature === null): ?>
    <p role="status">ข้อมูลคำร้องเปลี่ยนหลังลงนาม ต้องลงนามใหม่สำหรับฉบับปัจจุบัน</p>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php
$actions = [];
if ($directorDraftMode) {
    $actions[] = ['id'=>'booking-section3-draft', 'url'=>'/executive/documents/section3-draft', 'enabled'=>true,
        'label'=>'บันทึกร่างส่วนที่ 3', 'success'=>'บันทึกร่างส่วนที่ 3 แล้ว', 'next'=>'/executive/documents'];
}
if (!empty($showForward) && !$canOfficerEdit && !$directorDecisionMode && empty($showNotify)) {
    $actions[] = ['id'=>'booking-forward', 'url'=>'/officer/booking-requests/result', 'enabled'=>!empty($forwardEnabled),
        'label'=>'บันทึกและส่งผล', 'success'=>'บันทึกและเตรียมเอกสารแล้ว', 'next'=>'/officer/booking-requests'];
}
?>
<?php foreach ($actions as $action): ?>
<form id="<?= e($action['id']) ?>" <?= $action['id'] === 'booking-forward' ? 'novalidate' : '' ?> class="booking-submit-tools" method="post" action="<?= e(app_url($action['url'])) ?>"
      data-workflow-action data-success="<?= e($action['success']) ?>" data-next="<?= e(app_url($action['next'])) ?>">
    <input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
    <input type="hidden" name="booking_id" value="<?= (int)($bookingId ?? 0) ?>">
    <input type="hidden" name="booking_version" value="<?= (int)($bookingVersion ?? 0) ?>">
    <button type="button" class="booking-submit-button" data-workflow-button <?= $action['enabled'] ? '' : 'disabled' ?>><?= e($action['label']) ?></button>
    <?php if (!$action['enabled']): ?><p class="booking-submit-note" role="status">ระบบยังไม่เปิดให้ทำรายการนี้</p><?php endif; ?>
</form>
<?php endforeach; ?>
</body>
</html>
