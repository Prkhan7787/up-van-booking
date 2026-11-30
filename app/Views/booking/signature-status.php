<?php declare(strict_types=1); ?>
<section class="signature-record" aria-label="สถานะเอกสาร">
    <strong><?= e((string)$sharedRow['request_number']) ?> · ฉบับ <?= $currentCirculation ? $revision : (int)$sharedRow['version'] ?></strong>
    <p><?= $currentCirculation ? 'ส่งต่อภายในระบบแล้ว' : e(\App\Modules\Booking\OfficerBookingDisplay::status($sharedRow['workflow_status'])[0]) ?>
    <?php if ($currentCirculation): ?> · เจ้าหน้าที่ #<?= (int)$circulation['forwarded_by'] ?> · <?= e($circulation['forwarded_at']) ?><?php endif; ?></p>
    <?php if (isset($documentSnapshot['last_review'])): ?>
    <p>แก้ไขล่าสุดโดยเจ้าหน้าที่ #<?= (int)$documentSnapshot['last_review']['actor'] ?> · <?= e($documentSnapshot['last_review']['at']) ?></p>
    <?php endif; ?>
    <p>ผู้ขอใช้รถ · <?= $verifiedSignature ? e($verifiedSignature['name'].' · '.$verifiedSignature['signed_at']) : 'ยังไม่มีลายเซ็นสำหรับฉบับนี้' ?></p>
    <p>ผู้บริหาร · ยังไม่มีหลักฐานการลงนามจาก UP-DMS</p>
</section>
