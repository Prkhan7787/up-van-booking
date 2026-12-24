<?php declare(strict_types=1); ?>
<section class="mx-auto max-w-4xl space-y-6 p-4 text-slate-900">
  <header>
    <h1 class="text-2xl font-bold text-slate-900">ตรวจความพร้อมฐานข้อมูล</h1>
    <p class="mt-2 text-sm text-slate-600">ตรวจสอบด้วยคำสั่งอ่านอย่างเดียวที่กำหนดไว้ ระบบไม่รับ SQL จากแบบฟอร์ม</p>
  </header>
  <form method="post" action="<?= e(app_url('/admin/migration-readiness')) ?>" class="rounded-xl border border-slate-200 bg-white p-5 text-slate-900 shadow-sm">
    <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
    <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-up px-5 py-3 font-semibold text-white shadow-sm focus:outline-none focus:ring-2 focus:ring-offset-2">ตรวจสอบความพร้อมฐานข้อมูล</button>
  </form>
  <?php if (is_array($result)): ?>
    <?php if (isset($result['runtime_identity'], $result['booking_identity'])): ?>
      <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
        <h2 class="font-semibold">ผลตรวจตัวตนฐานข้อมูล</h2>
        <p class="mt-1 text-sm text-slate-600">ช่องคำร้องตรวจผ่านการเชื่อมต่อสำหรับบันทึกคำร้องเมื่อเปิดใช้งาน ค่า Environment เทียบกับประเภทงาน ส่วน UUID เทียบกับค่าอ้างอิงในระบบหลังผ่านการตรวจสิทธิ์</p>
        <table class="mt-3 w-full text-left text-sm">
          <thead><tr><th scope="col">เงื่อนไข</th><th scope="col">Migration readiness</th><th scope="col">บันทึกคำร้อง</th></tr></thead>
          <tbody>
            <?php foreach ([
                'config_database' => 'Database Name ตรงกับโปรไฟล์',
                'config_username' => 'Database Username ตรงกับโปรไฟล์',
                'config_host' => 'Host ตรงตามกฎ',
                'config_port' => 'Port อยู่ในช่วงที่อนุญาต',
                'server_database' => 'Database Name ที่ MySQL ยืนยัน',
                'server_username' => 'Username ที่ MySQL ยืนยัน',
                'server_account_host' => 'Host ของบัญชีที่ MySQL ยืนยัน',
                'server_port' => 'Port ที่ MySQL รายงานตรงกับค่าที่ใช้',
                'server_uuid' => 'Server UUID ตรงกับค่าอ้างอิง',
                'environment' => 'Environment ตรงกับประเภทงาน',
                'production_target' => 'ค่าที่ตั้งไว้ชี้ไปฐาน Production',
                'submission_gate' => 'เงื่อนไขเปิดใช้การบันทึกคำร้อง',
            ] as $key => $label): ?>
              <tr class="border-t border-slate-200">
                <th scope="row" class="py-2 pr-3 font-medium"><?= e($label) ?></th>
                <?php foreach (['runtime_identity', 'booking_identity'] as $profile): ?>
                  <td class="py-2 pr-3"><?= e(match ($result[$profile][$key] ?? null) {
                      true => 'MATCH',
                      false => 'MISMATCH',
                      null => 'UNKNOWN',
                  }) ?></td>
                <?php endforeach ?>
              </tr>
            <?php endforeach ?>
          </tbody>
        </table>
      </section>
    <?php endif ?>
    <?php if (isset($result['error'])): ?>
      <?php if ($result['error']==='REQUEST_BLOCKED'): ?><p class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950" role="alert">สถานะ BLOCKED: คำขอไม่ผ่านการตรวจสอบความปลอดภัย</p><?php else: ?><p class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-amber-950" role="alert">สถานะ BLOCKED: ระบบไม่สามารถเปิดการเชื่อมต่อฐานข้อมูลภายใต้ขอบเขตความปลอดภัยปัจจุบันได้ จึงยังตรวจรายการฐานข้อมูลไม่ได้ (รหัส <?= e((string)($result['error_code'] ?? 'RUNTIME_POLICY')) ?>)</p><?php endif ?>
    <?php else: ?>
      <?php foreach (['ledger_error_code'=>'Migration ledger','outbox_error_code'=>'ตาราง notification_outbox','grants_error_code'=>'สิทธิ์ฐานข้อมูล'] as $codeKey=>$codeLabel): ?><?php if (!empty($result[$codeKey])): ?><p class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-950">BLOCKED · <?= e($codeLabel) ?> · <?= e((string)$result[$codeKey]) ?></p><?php endif ?><?php endforeach ?>
      <dl class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 text-slate-900 shadow-sm sm:grid-cols-2">
        <div><dt class="font-semibold">Migration ledger</dt><dd><?= $result['ledger_exists'] === null ? 'BLOCKED' : ($result['ledger_exists'] ? 'พบ' : 'ไม่พบ') ?><?= $result['ledger_error'] ? ' (BLOCKED)' : '' ?></dd></div>
        <div><dt class="font-semibold">version ล่าสุด</dt><dd><?= $result['ledger_error'] ? 'BLOCKED' : e((string)($result['latest']['version'] ?? 'ไม่มีข้อมูล')) ?><?= !$result['ledger_error'] && isset($result['latest']['status']) ? ' / '.e((string)$result['latest']['status']) : '' ?></dd></div>
        <div><dt class="font-semibold">notification_outbox</dt><dd><?= $result['outbox_exists'] === null ? 'BLOCKED' : ($result['outbox_exists'] ? 'พบตาราง' : 'ไม่พบตาราง') ?></dd></div>
        <div><dt class="font-semibold">Migration 012</dt><dd><?= $result['migration_012_status'] === 'BLOCKED' ? 'BLOCKED' : ($result['migration_012_candidate'] ? 'พร้อมเสนอเป็นลำดับถัดไป (ยังไม่อนุมัติ Apply)' : 'ยังไม่พร้อม') ?></dd></div>
      </dl>
      <section class="rounded-lg border border-slate-200 bg-white p-4 text-slate-900 shadow-sm">
        <h2 class="font-semibold">สิทธิ์ของบัญชี Runtime ปัจจุบัน</h2>
        <p class="text-xs text-slate-600">ผลนี้ไม่ตรวจบัญชี Worker หรือบัญชี Migration แยกต่างหาก</p>
        <ul class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
          <?php foreach ($result['runtime_privileges'] as $name=>$allowed): ?><li><?= e($name) ?>: <?= $allowed === null ? 'BLOCKED' : ($allowed ? 'มี' : 'ไม่มี') ?></li><?php endforeach ?>
        </ul>
      </section>
      <section class="overflow-x-auto rounded-lg border border-slate-200 bg-white p-4 text-slate-900 shadow-sm">
        <h2 class="font-semibold">Ledger</h2>
        <?php if ($result['ledger_error']): ?><p>อ่านรายการไม่ได้: BLOCKED</p>
        <?php elseif (!$result['ledger_exists']): ?><p>ไม่พบตาราง ledger</p>
        <?php else: ?>
          <table class="mt-2 w-full text-left text-sm"><thead><tr><th>Version</th><th>Checksum</th><th>Status</th><th>Statements</th></tr></thead><tbody>
            <?php foreach ($result['ledger_rows'] as $row): ?><tr><td><?= e((string)$row['version']) ?></td><td><?= e((string)$row['checksum']) ?></td><td><?= e((string)$row['status']) ?></td><td><?= e((string)$row['completed_statements']) ?>/<?= e((string)$row['total_statements']) ?></td></tr><?php endforeach ?>
          </tbody></table>
          <?php if ($result['ledger_truncated']): ?><p>รายการถูกจำกัดไว้ที่ 250 แถว จึงยังยืนยันลำดับไม่ได้</p><?php endif ?>
        <?php endif ?>
      </section>
    <?php endif ?>
  <?php endif ?>
</section>
