<?php
/**
 * พิมพ์บัตรคิว
 *   print.php?id=<ticket_id>      บัตรคิวจริง
 *   print.php?preview=1           ตัวอย่าง (ใช้ในหน้าตั้งค่า, ส่งค่าทดลองผ่าน GET ได้)
 *   &auto=1                       สั่งพิมพ์ทันทีเมื่อโหลดเสร็จ (ใช้กับ iframe ซ่อนในหน้าเรียกคิว)
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ticket_print.php';
require_once __DIR__ . '/includes/status.php';

$cfg = ticket_settings();
if (!empty($_GET['preview'])) {
    // ค่าทดลองจากฟอร์มตั้งค่า (ยังไม่บันทึก)
    foreach (['paper', 'width', 'height', 'margin', 'font_scale', 'header', 'footer', 'show_name', 'qr_mode'] as $k) {
        if (isset($_GET[$k])) {
            $cfg[$k] = is_numeric($cfg[$k]) ? (int)$_GET[$k] : mb_substr((string)$_GET[$k], 0, 200);
        }
    }
    foreach (['show_hn', 'show_waiting', 'show_qr'] as $k) {
        if (isset($_GET[$k])) {
            $cfg[$k] = $_GET[$k] === '1';
        }
    }
    $tk = ['id' => 0, 'label' => 'A012', 'fullname' => 'นายสมชาย ใจดี', 'hn' => '000101', 'status' => 'wait',
        'priority' => 0, 'created_at' => now_str(), 'note' => '', 'dept_id' => 0, 'qdate' => today()];
    $dept = ['name' => 'ซักประวัติ / คัดกรอง', 'color' => '#0f766e'];
    $ahead = 3;
} else {
    $tk = ticket((int)(isset($_GET['id']) ? $_GET['id'] : 0));
    if (!$tk) {
        http_response_code(404);
        exit('ไม่พบคิว');
    }
    $dept = department((int)$tk['dept_id']) ?: ['name' => '', 'color' => '#000'];
    $ahead = waiting_ahead($tk);
}

list($pw, $ph) = ticket_paper_size($cfg);
$margin = max(0, min(20, (int)$cfg['margin']));
$scale = max(50, min(200, (int)$cfg['font_scale'])) / 100;
$contentW = $pw - 2 * $margin;
// ขนาดตัวอักษรอิงความกว้างกระดาษ (มม.) — เลขคิวใหญ่สุด แต่ไม่เกินพอดีกระดาษ
$base = min(4.2, max(2.6, $contentW * 0.05)) * $scale;
$num = min($contentW * 0.30, 38) * $scale;
$s = app_settings();
$name = mask_name($tk['fullname'], (string)$cfg['show_name']);
$ts = strtotime($tk['created_at']) ?: time();
$header = trim((string)$cfg['header']) !== '' ? $cfg['header'] : $s['unit_name'];
$copies = max(1, min(3, (int)$cfg['copies']));
// QR ติดตามสถานะคิว (ขนาดตามความกว้างกระดาษ)
$qrMode = isset(qr_modes()[(string)$cfg['qr_mode']]) ? (string)$cfg['qr_mode'] : 'text';
$qrSvg = !empty($cfg['show_qr']) ? ticket_qr_svg($tk, $dept, $ahead, $cfg) : '';
// ข้อมูลคิวในตัว QR ละเอียดกว่าลิงก์ → พิมพ์ใหญ่ขึ้นให้สแกนง่ายบนกระดาษความร้อน
$qrMm = $qrMode === 'link' ? round(min(34, max(18, $contentW * 0.5)) * min(1.3, $scale), 1) : round(min(46, max(30, $contentW * 0.68)), 1);
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<title>บัตรคิว <?= h($tk['label']) ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
<style id="pageSize">
  @page { size: <?= $pw ?>mm <?= $ph > 0 ? $ph . 'mm' : '200mm' ?>; margin: 0; }
</style>
<style>
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; background: #fff; color: #000; }
  body { font-family: 'Prompt', Tahoma, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .ticket {
    width: <?= $pw ?>mm; <?= $ph > 0 ? 'height: ' . $ph . 'mm;' : '' ?>
    padding: <?= $margin ?>mm; overflow: hidden; text-align: center;
    display: flex; flex-direction: column; <?= $ph > 0 ? 'justify-content: center;' : '' ?>
    font-size: <?= round($base, 2) ?>mm; line-height: 1.35;
    page-break-after: always; break-after: page;
  }
  .ticket:last-child { page-break-after: auto; break-after: auto; }
  .unit { font-weight: 700; font-size: 1.15em; }
  .date { font-size: .82em; margin-top: .3em; }
  hr { border: 0; border-top: .3mm dashed #000; margin: .7em 0; }
  .dept { font-weight: 600; font-size: 1.05em; }
  .cap { font-size: .85em; margin-top: .4em; }
  .num { font-size: <?= round($num, 2) ?>mm; font-weight: 700; line-height: 1.05; letter-spacing: .02em; margin: .05em 0 .1em; }
  .prio { display: inline-block; border: .4mm solid #000; padding: 0 .6em; border-radius: 1mm; font-weight: 700; font-size: .9em; margin-bottom: .3em; }
  .name { font-size: 1.05em; font-weight: 500; }
  .hn { font-size: .85em; }
  .wait { margin-top: .5em; font-size: .95em; }
  .wait b { font-size: 1.25em; }
  .note { font-size: .8em; margin-top: .3em; }
  .foot { font-size: .8em; }
  .qrbox { margin: .7em auto 0; display: flex; flex-direction: column; align-items: center; gap: .2em; }
  .qrbox svg { width: <?= $qrMm ?>mm; height: <?= $qrMm ?>mm; display: block; }
  .qrbox small { font-size: .78em; line-height: 1.3; }
  @media screen {
    html { background: #e9eeec; min-height: 100%; }
    body { background: #e9eeec; padding: 16px; }
    .ticket { background: #fff; margin: 0 auto 12px; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
  }
</style>
</head>
<body>
<?php for ($i = 0; $i < $copies; $i++): ?>
<div class="ticket">
  <div class="unit"><?= h($header) ?></div>
  <div class="date"><?= h(thai_date_full($ts)) ?><br>เวลา <?= h(thai_num(date('H:i', $ts))) ?> น.</div>
  <hr>
  <div class="dept"><?= h($dept['name']) ?></div>
  <div class="cap">หมายเลขคิว</div>
  <div class="num"><?= h($tk['label']) ?></div>
  <?php if (!empty($tk['priority'])): ?><div><span class="prio">คิวด่วน</span></div><?php endif; ?>
  <?php if ($name !== ''): ?><div class="name"><?= h($name) ?></div><?php endif; ?>
  <?php if (!empty($cfg['show_hn']) && !empty($tk['hn'])): ?><div class="hn">HN <?= h($tk['hn']) ?></div><?php endif; ?>
  <?php if (!empty($cfg['show_waiting']) && $tk['status'] === 'wait'): ?>
  <div class="wait"><?= $ahead > 0 ? 'รอก่อนหน้า <b>' . h(thai_num($ahead)) . '</b> คิว' : '<b>คิวถัดไป</b>' ?></div>
  <?php endif; ?>
  <?php if (!empty($tk['note'])): ?><div class="note"><?= h($tk['note']) ?></div><?php endif; ?>
  <?php if ($qrSvg !== ''): ?><div class="qrbox"><?= $qrSvg ?><small><?= $qrMode === 'link' ? '📱 สแกนเพื่อดูสถานะคิว<br>แจ้งเตือนเมื่อถึงคิว' : '📱 สแกนด้วยกล้องมือถือ<br>ดูรายละเอียดคิวได้ทันที' ?></small></div><?php endif; ?>
  <?php if (trim((string)$cfg['footer']) !== ''): ?><hr><div class="foot"><?= nl2br(h($cfg['footer'])) ?></div><?php endif; ?>
</div>
<?php endfor; ?>
<script>
(function () {
  var rollPaper = <?= $ph > 0 ? 'false' : 'true' ?>;
  function fitRoll() {
    // กระดาษขนาดตายตัว: ถ้าเนื้อหาล้น ย่อตัวอักษรลงทีละน้อยจนพอดีหน้า
    if (!rollPaper) {
      [].forEach.call(document.querySelectorAll('.ticket'), function (t) {
        var num = t.querySelector('.num'), scale = 1, base = parseFloat(getComputedStyle(t).fontSize), nb = parseFloat(getComputedStyle(num).fontSize);
        t.style.justifyContent = 'flex-start';
        while (t.scrollHeight > t.clientHeight + 1 && scale > 0.35) {
          scale -= 0.05;
          t.style.fontSize = (base * scale) + 'px';
          num.style.fontSize = (nb * scale) + 'px';
        }
        t.style.justifyContent = '';
      });
      return;
    }
    // กระดาษม้วน: ตั้งความสูงหน้าให้พอดีเนื้อหา (กันกระดาษเปล่ายาว)
    var t = document.querySelector('.ticket');
    var mm = Math.ceil(t.getBoundingClientRect().height / 3.7795) + 2;
    document.getElementById('pageSize').textContent = '@page { size: <?= $pw ?>mm ' + mm + 'mm; margin: 0; }';
  }
  function go() {
    fitRoll();
    <?php if (!empty($_GET['auto'])): ?>
    setTimeout(function () { window.focus(); window.print(); }, 150);
    <?php endif; ?>
  }
  // รอฟอนต์โหลดก่อน (ไม่งั้นขนาดเพี้ยน) แต่ไม่เกิน 1.5 วินาที
  var done = false, once = function () { if (!done) { done = true; go(); } };
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(once);
  setTimeout(once, 1500);
})();
</script>
</body>
</html>
