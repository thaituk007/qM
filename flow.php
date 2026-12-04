<?php
/**
 * ขั้นตอนการทำงาน (Web Flow) + ลิงก์คู่มือ
 */
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'ขั้นตอน & คู่มือ';
$activeNav = 'flow';

// ตัวเลขวันนี้ แสดงบนแผนภาพ
$st = store()->prepare("SELECT SUM(status='wait') w, SUM(status='call') c, SUM(status='done') d, COUNT(*) t FROM tickets WHERE qdate = ?");
$st->execute([today()]);
$n = $st->fetch() ?: [];
$num = function ($k) use ($n) { return (int)(isset($n[$k]) ? $n[$k] : 0); };
$intake = intake_department();
$dup = (int)setting_get('dup_skipped_' . today(), 0);
$src = source_label();
$sync = (int)app_settings()['auto_sync_sec'];

// คู่มือ
$mf = manual_files();
$pdf = (string)$mf['pdf'];
$docx = (string)$mf['docx'];
$hasPdf = $pdf !== '';
$hasDocx = $docx !== '';
$toc = is_file(__DIR__ . '/docs/toc.json') ? json_decode(file_get_contents(__DIR__ . '/docs/toc.json'), true) : [];
$chapters = [];
foreach ((array)$toc as $title => $page) {
    if (preg_match('/^\d+\.\s/u', $title)) {
        $chapters[] = [$title, (int)$page];
    }
}
$pdfPage = function ($needle) use ($toc, $pdf) {
    foreach ((array)$toc as $t => $p) {
        if (mb_strpos($t, $needle) !== false) {
            return $pdf . '#page=' . (int)$p;
        }
    }
    return $pdf;
};
$fsize = function ($f) { return is_file($f) ? number_format(filesize($f) / 1048576, 1) . ' MB' : ''; };

include __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div><h1>ขั้นตอนการทำงาน & คู่มือ</h1><p>แผนภาพการทำงานของ <?= APP_NAME ?> — คลิกแต่ละขั้นเพื่อไปยังหน้าที่เกี่ยวข้อง</p></div>
  <?php if ($hasPdf): ?><a class="btn" href="<?= h($pdf) ?>" target="_blank">📘 เปิดคู่มือ (PDF)</a><?php endif; ?>
</div>

<!-- ============ 1. ขั้นตอนบริการประจำวัน ============ -->
<div class="card flow-card">
  <div class="flow-head">
    <h2>ขั้นตอนบริการประจำวัน</h2>
    <div class="flow-legend">
      <span><i class="lg-src"></i>ระบบต้นทาง</span><span><i class="lg-auto"></i>อัตโนมัติ</span>
      <span><i class="lg-staff"></i>เจ้าหน้าที่</span><span><i class="lg-end"></i>สิ้นสุด</span>
    </div>
  </div>
  <div class="flow-wrap">
  <svg class="flow" viewBox="0 0 1200 520" role="img" aria-label="แผนภาพขั้นตอนบริการประจำวันของ mQ">
    <defs>
      <marker id="ar" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#5d6f76"/></marker>
      <marker id="arg" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#0f766e"/></marker>
      <marker id="ara" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="#b45309"/></marker>
    </defs>

    <!-- เส้นเชื่อม -->
    <g class="edges">
      <path d="M200,90 H244" marker-end="url(#ar)"/>
      <path d="M450,90 H494" marker-end="url(#ar)"/>
      <path d="M700,90 H744" marker-end="url(#ar)"/>
      <path d="M950,90 H994" marker-end="url(#ar)"/>
      <path d="M1090,130 V224" marker-end="url(#ar)"/>
      <!-- ส่งต่อ: ใช่ -> กล่องส่งต่อ -> กลับไปเรียกคิวที่แผนกถัดไป -->
      <path class="g" d="M1034,280 H986" marker-end="url(#arg)"/>
      <path class="g" d="M890,242 V136" marker-end="url(#arg)"/>
      <!-- ไม่ส่งต่อ -> เสร็จสิ้น -->
      <path d="M1090,336 V414" marker-end="url(#ar)"/>
      <!-- ไม่มา -> ข้าม -> คืนคิว -->
      <path class="a" d="M780,130 V410" marker-end="url(#ara)"/>
      <path class="a dash" d="M690,454 C625,454 600,330 600,136" marker-end="url(#ara)"/>
      <!-- Walk-in -> แผนกแรกรับ, Walk-in -> พิมพ์บัตร -->
      <path d="M450,290 C505,290 540,230 556,136" marker-end="url(#ar)"/>
      <path class="dash" d="M350,330 V414" marker-end="url(#ar)"/>
    </g>
    <g class="edge-labels">
      <text x="996" y="270">ใช่</text>
      <text x="1104" y="380">ไม่</text>
      <text x="900" y="194">รอที่แผนกถัดไป</text>
      <text x="790" y="196" class="a">ไม่มา</text>
      <text x="612" y="300" class="a">คืนคิว</text>
    </g>

    <!-- โหนด -->
    <a href="settings.php#dbForm"><g class="node src">
      <rect x="20" y="50" width="180" height="80" rx="14"/>
      <text x="110" y="84" class="t">ลงทะเบียน</text>
      <text x="110" y="108" class="s"><?= h($src) ?></text>
    </g></a>
    <a href="index.php"><g class="node auto">
      <rect x="250" y="50" width="200" height="80" rx="14"/>
      <text x="350" y="84" class="t">mQ ดึงคิวอัตโนมัติ</text>
      <text x="350" y="108" class="s">ทุก <?= $sync ?> วินาที · กันคิวซ้ำ<?= $dup ? ' (' . $dup . ')' : '' ?></text>
    </g></a>
    <a href="<?= $intake ? 'console.php?dept=' . (int)$intake['id'] : 'departments.php' ?>"><g class="node auto">
      <rect x="500" y="50" width="200" height="80" rx="14"/>
      <text x="600" y="84" class="t">ออกเลขคิว · รอเรียก</text>
      <text x="600" y="108" class="s"><?= h($intake ? $intake['name'] : 'ยังไม่ได้ตั้งแผนกแรกรับ') ?></text>
      <g class="badge"><rect x="660" y="38" width="52" height="24" rx="12"/><text x="686" y="55"><?= $num('w') ?></text></g>
    </g></a>
    <a href="console.php"><g class="node staff">
      <rect x="750" y="50" width="200" height="80" rx="14"/>
      <text x="850" y="84" class="t">เรียกคิว</text>
      <text x="850" y="108" class="s">จอแสดงผล + เสียงประกาศ</text>
    </g></a>
    <a href="console.php"><g class="node staff">
      <rect x="1000" y="50" width="180" height="80" rx="14"/>
      <text x="1090" y="84" class="t">ให้บริการ</text>
      <text x="1090" y="108" class="s">ซักประวัติ · ตรวจ · จ่ายยา</text>
      <g class="badge"><rect x="1140" y="38" width="52" height="24" rx="12"/><text x="1166" y="55"><?= $num('c') ?></text></g>
    </g></a>
    <g class="node decision">
      <polygon points="1090,226 1146,280 1090,334 1034,280"/>
      <text x="1090" y="277" class="t sm">ต้อง</text>
      <text x="1090" y="296" class="t sm">ส่งต่อ?</text>
    </g>
    <a href="console.php"><g class="node staff">
      <rect x="800" y="242" width="180" height="76" rx="14"/>
      <text x="890" y="274" class="t">ส่งต่อแผนก</text>
      <text x="890" y="298" class="s">เลขคิวเดิม · หมายเหตุ · ด่วน</text>
    </g></a>
    <g class="node end">
      <rect x="1000" y="416" width="180" height="76" rx="38"/>
      <text x="1090" y="448" class="t">เสร็จสิ้น</text>
      <text x="1090" y="472" class="s">วันนี้ <?= $num('d') ?> ราย</text>
    </g>
    <a href="console.php"><g class="node warn">
      <rect x="690" y="416" width="180" height="76" rx="14"/>
      <text x="780" y="448" class="t">ไม่มา / ข้าม</text>
      <text x="780" y="472" class="s">คืนคิว หรือเรียกภายหลัง</text>
    </g></a>
    <a href="console.php"><g class="node staff">
      <rect x="250" y="250" width="200" height="80" rx="14"/>
      <text x="350" y="284" class="t">Walk-in / ออกคิวเอง</text>
      <text x="350" y="308" class="s">ตรวจ HN / ชื่อซ้ำให้</text>
    </g></a>
    <a href="settings.php#tkForm"><g class="node staff">
      <rect x="250" y="416" width="200" height="76" rx="14"/>
      <text x="350" y="448" class="t">🖨 พิมพ์บัตรคิว</text>
      <text x="350" y="472" class="s">58/80 มม. · A6 · กำหนดเอง</text>
    </g></a>
  </svg>
  </div>
  <p class="muted flow-note">ผู้รับบริการใช้<b>เลขคิวเดิม</b>ตลอดทุกแผนก · ตัวเลขในวงกลม = คิววันนี้ (รอเรียก / กำลังให้บริการ) · ขึ้นวันใหม่ระบบเริ่มนับคิวใหม่เอง</p>
</div>

<div class="grid g2" style="margin-top:16px">
  <!-- ============ 2. ขั้นตอนเริ่มต้นใช้งาน (ผู้ดูแล) ============ -->
  <div class="card">
    <h2>เริ่มต้นใช้งาน (ผู้ดูแลระบบ)</h2>
    <ol class="setup-steps">
      <li><a href="<?= h($pdfPage('3.3')) ?>" target="_blank"><b>ติดตั้งระบบ</b><small>install.php · เชื่อมฐาน <?= h($src) ?> · สร้างผู้ดูแล</small></a></li>
      <li><a href="settings.php#dbForm"><b>ตั้งค่าฐานข้อมูลต้นทาง</b><small>เลือก MyPCU / JHCIS / HOSxP PCU · ทดสอบดูตัวอย่างวันนี้</small></a></li>
      <li><a href="departments.php"><b>ตั้งแผนกและช่องบริการ</b><small>อักษรคิว · สี · ห้อง · แผนกแรกรับ · รหัสคลินิก</small></a></li>
      <li><a href="screens.php"><b>สร้างจอแสดงผล</b><small>เลือกแผนก/ห้อง · YouTube / OBS / Canva · เสียง</small></a></li>
      <li><a href="settings.php"><b>เสียงเรียกคิว & บัตรคิว</b><small>เสียงผู้หญิง · ขนาดกระดาษ · QR ติดตามคิว</small></a></li>
      <li><a href="settings.php"><b>เพิ่มผู้ใช้เจ้าหน้าที่</b><small>บัญชีของแต่ละจุดบริการ</small></a></li>
      <li><a href="reports.php"><b>เวลาในคิว & รายงาน</b><small>เตือนคิวที่รอนาน · รายงานย้อนหลัง 90 วัน · CSV</small></a></li>
    </ol>
  </div>

  <!-- ============ 3. การเชื่อมต่อของระบบ ============ -->
  <div class="card">
    <h2>การเชื่อมต่อของระบบ</h2>
    <div class="arch">
      <div class="arch-node src"><b>ฐานข้อมูลต้นทาง</b><small><?= h($src) ?> · อ่านอย่างเดียว</small></div>
      <div class="arch-arrow">↓ ดึงรายชื่อวันนี้ทุก <?= $sync ?> วินาที</div>
      <div class="arch-node core"><b>เซิร์ฟเวอร์ <?= APP_NAME ?> v<?= APP_VERSION ?></b><small>PHP + SQLite (data/queue.sqlite) · เก็บคิว แผนก จอ ผู้ใช้</small></div>
      <div class="arch-arrow">↓ เครือข่ายภายใน (เบราว์เซอร์)</div>
      <div class="arch-row">
        <a class="arch-node" href="console.php"><b>เครื่องเรียกคิว</b><small>รีเฟรชทุก 3 วิ</small></a>
        <a class="arch-node" href="screens.php"><b>จอแสดงผล</b><small>ทุก 2 วิ · เสียง</small></a>
        <a class="arch-node" href="settings.php#tkForm"><b>เครื่องพิมพ์</b><small>บัตรคิว</small></a>
      </div>
    </div>
  </div>
</div>

<!-- ============ 4. คู่มือ ============ -->
<div class="card" style="margin-top:16px" id="manual">
  <h2>คู่มือการติดตั้งและการใช้งาน</h2>
  <div class="grid" style="grid-template-columns:minmax(0,1fr) minmax(0,1.4fr);align-items:start">
    <div class="manual-files">
      <?php if ($hasPdf): ?>
      <a class="mfile" href="<?= h($pdf) ?>" target="_blank"><span class="mi pdf">PDF</span><span><b>คู่มือ <?= APP_NAME ?> ฉบับ v<?= h($mf['version']) ?> (PDF)</b><small>เปิดอ่านในเบราว์เซอร์ · <?= $fsize(__DIR__ . '/' . $pdf) ?></small></span></a>
      <?php endif; ?>
      <?php if ($hasDocx): ?>
      <a class="mfile" href="<?= h($docx) ?>" download><span class="mi doc">DOC</span><span><b>คู่มือ <?= APP_NAME ?> ฉบับ v<?= h($mf['version']) ?> (Word)</b><small>ดาวน์โหลดไปแก้ไข · <?= $fsize(__DIR__ . '/' . $docx) ?></small></span></a>
      <?php endif; ?>
      <?php if (!$hasPdf && !$hasDocx): ?><div class="alert warn">ไม่พบไฟล์คู่มือในโฟลเดอร์ <code>docs/</code></div><?php endif; ?>
      <p class="muted" style="font-size:13px;margin:10px 0 0">ผู้พัฒนา: <?= APP_DEVELOPER ?> <?= APP_DEV_POSITION ?> <?= APP_DEV_ORG ?></p>
    </div>
    <?php if ($hasPdf && $chapters): ?>
    <div>
      <label>เปิดคู่มือตรงบท</label>
      <ul class="chapters">
        <?php foreach ($chapters as $c): ?>
        <li><a href="<?= h($pdf . '#page=' . $c[1]) ?>" target="_blank"><span><?= h($c[0]) ?></span><small>หน้า <?= (int)$c[1] ?></small></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</div>
<!-- ============ 5. ประวัติเวอร์ชัน ============ -->
<div class="card" style="margin-top:16px" id="changelog">
  <div class="card-h"><h2>ประวัติเวอร์ชัน</h2><span class="badge ok">ใช้งานอยู่ v<?= h(APP_VERSION) ?></span></div>
  <div class="changelog">
    <?php foreach (changelog() as $i => $c): ?>
    <div class="cl-item<?= $c['version'] === APP_VERSION ? ' cur' : '' ?>">
      <div class="cl-v"><b>v<?= h($c['version']) ?></b><small><?= h($c['date'] !== '' ? thai_date_full(strtotime($c['date'])) : '') ?></small></div>
      <ul><?php foreach ($c['items'] as $it): ?><li><?= h($it) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
