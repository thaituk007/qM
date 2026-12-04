<?php
/** ใส่/ตรวจรหัสทดสอบโปรแกรม (เฉพาะรุ่นทดสอบ · ผู้ดูแลระบบ) */
$AUTH = 'admin';
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'รหัสทดสอบ';
$activeNav = 'license';

if (!license_is_test()) {
    header('Location: index.php');
    exit;
}
$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $code = license_normalize((string)(isset($_POST['code']) ? $_POST['code'] : ''));
    $p = license_decode($code);
    if (!is_array($p)) {
        $err = $p;
    } else {
        $old = (string)setting_get('license_code', '');
        setting_set('license_code', $code);
        $st = license_state(true);
        if ($st['status'] === 'expired') {
            setting_set('license_code', $old);   // ไม่ทับรหัสเดิมด้วยรหัสที่ใช้ไม่ได้
            license_state(true);
            $err = 'รหัสถูกต้องแต่ใช้กับเครื่องนี้ตอนนี้ไม่ได้: ' . $st['msg'];
        } else {
            $msg = 'บันทึกรหัสแล้ว — ' . $st['msg'];
            $log = (array)json_decode((string)setting_get('license_log', '[]'), true);
            array_unshift($log, ['at' => now_str(), 'id' => $p['i'], 'n' => $p['h'] !== '' ? 'HOSPCODE ' . $p['h'] : 'ไม่ผูกหน่วย', 'e' => $p['e'], 'by' => current_user()['username']]);
            setting_set('license_log', json_encode(array_slice($log, 0, 20), JSON_UNESCAPED_UNICODE));
        }
    }
}
$st = license_state();
$p = $st['payload'];
$cls = $st['locked'] ? 'bad' : ($st['status'] === 'valid' ? 'ok' : 'warn');
$label = [
    'valid' => 'ใช้งานได้', 'expiring' => 'ใกล้หมดอายุ', 'grace' => 'หมดอายุ (ช่วงผ่อนผัน)', 'expired' => 'หมดอายุ',
    'missing' => 'ยังไม่ได้ใส่รหัส', 'invalid' => 'รหัสไม่ถูกต้อง',
][$st['status']];
$log = (array)json_decode((string)setting_get('license_log', '[]'), true);
$fp = license_keyinfo()['fp'];
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>รหัสทดสอบโปรแกรม</h1><p>โปรแกรมชุดนี้เป็น<b>รุ่นทดสอบ</b> ใช้งานได้ตามช่วงเวลาที่ผู้พัฒนากำหนดในรหัส</p></div></div>
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>

<div class="grid2" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px;align-items:start">
  <div class="card">
    <h2>สถานะ <span class="lic-state <?= $cls ?>"><?= h($label) ?></span></h2>
    <p><?= h($st['msg']) ?></p>
    <?php if ($p): ?>
    <dl class="lic-info">
      <dt>หน่วยบริการ</dt><dd><?= h($p['n']) ?></dd>
      <dt>ผูกกับ HOSPCODE</dt><dd><?= $p['h'] !== '' ? h($p['h']) : 'ไม่ผูก (ใช้ได้ทุกหน่วย)' ?></dd>
      <dt>ใช้ได้ถึง</dt><dd><?= $p['e'] !== '' ? h(thai_date_short($p['e'])) : 'ไม่จำกัด' ?></dd>
      <?php if ($st['days_left'] !== null && $st['days_left'] >= 0): ?><dt>เหลือ</dt><dd><?= (int)$st['days_left'] ?> วัน</dd><?php endif; ?>
      <dt>รหัส</dt><dd style="font-family:Consolas,monospace"><?= h($p['i']) ?></dd>
    </dl>
    <?php endif; ?>
    <p class="muted" style="margin-top:14px">เมื่อหมดอายุ ใช้งานต่อได้อีก <?= LICENSE_GRACE_DAYS ?> วัน (มีแถบเตือน) จากนั้นระบบหยุดดึงคิวและเรียกคิวชั่วคราว ข้อมูลคิว รายงาน และการตั้งค่ายังอยู่ครบ ใส่รหัสใหม่แล้วใช้งานต่อได้ทันที</p>
  </div>

  <form class="card" method="post" autocomplete="off" style="margin:0">
    <?= csrf_field() ?>
    <h2>ใส่รหัสทดสอบ</h2>
    <div class="field"><label>รหัสจากผู้พัฒนา 12 หลัก</label>
      <input class="lic-code" name="code" required maxlength="20" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" autofocus>
      <small class="muted">พิมพ์ตัวเล็กหรือใหญ่ก็ได้ ขีดไม่จำเป็น (O = ศูนย์, I/L = หนึ่ง) · HOSPCODE ที่ตั้งไว้ตอนนี้: <b><?= h(app_settings()['hospcode'] !== '' ? app_settings()['hospcode'] : '(ว่าง)') ?></b></small></div>
    <button class="btn" type="submit">ตรวจและบันทึกรหัส</button>
    <p class="muted" style="margin-top:14px">ขอรหัสจาก: <?= APP_DEVELOPER ?> <?= APP_DEV_POSITION ?> <?= APP_DEV_ORG ?> · แจ้งชื่อหน่วยบริการและ HOSPCODE<br>
      <?php if ($fp !== ''): ?>ลายนิ้วมือกุญแจผู้พัฒนาของชุดนี้: <code><?= h($fp) ?></code><?php endif; ?></p>
  </form>
</div>

<?php if ($log): ?>
<div class="card" style="margin-top:16px">
  <h2>ประวัติการใส่รหัส</h2>
  <table class="table"><thead><tr><th>เวลา</th><th>รหัส</th><th>ผูก</th><th>หมดอายุ</th><th>ผู้ใส่</th></tr></thead><tbody>
  <?php foreach ($log as $l): ?>
    <tr><td><?= h(thai_date_short(substr($l['at'], 0, 10)) . ' ' . substr($l['at'], 11, 5)) ?></td><td><?= h($l['id']) ?></td><td><?= h($l['n']) ?></td><td><?= $l['e'] !== '' ? h(thai_date_short($l['e'])) : 'ไม่จำกัด' ?></td><td><?= h($l['by']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
