<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ticket_print.php';
$activeNav = 'console';
$deptId = (int)(isset($_GET['dept']) ? $_GET['dept'] : 0);
$dept = $deptId ? department($deptId) : null;
$pageTitle = $dept ? 'เรียกคิว · ' . $dept['name'] : 'เลือกแผนก';
$all = departments(true);

/* จำนวนคิวต่อแผนกวันนี้ (หน้าเลือกแผนก) */
function pick_stats(): array
{
    $out = [];
    $st = store()->prepare("SELECT dept_id, SUM(status='wait') w, SUM(status='call') c, SUM(status='done') dn,
        MIN(CASE WHEN status='wait' THEN created_at END) oldest FROM tickets WHERE qdate = ? GROUP BY dept_id");
    $st->execute([today()]);
    foreach ($st as $r) {
        $old = $r['oldest'] ? max(0, (int)floor((time() - strtotime($r['oldest'])) / 60)) : null;
        $out[(int)$r['dept_id']] = ['w' => (int)$r['w'], 'c' => (int)$r['c'], 'dn' => (int)$r['dn'], 'old' => $old, 'now' => ''];
    }
    $st = store()->prepare("SELECT dept_id, label FROM tickets WHERE qdate = ? AND status = 'call' ORDER BY called_at DESC");
    $st->execute([today()]);
    foreach ($st as $r) {
        $id = (int)$r['dept_id'];
        if (isset($out[$id]) && $out[$id]['now'] === '') $out[$id]['now'] = $r['label'];
    }
    return $out;
}
if (!$dept && isset($_GET['counts'])) {
    try {
        sync_from_mypcu(false);
    } catch (Exception $e) {
        error_log('pick sync: ' . $e->getMessage());
    }
    json_out(['ok' => true, 'stats' => pick_stats()]);
}
$pickStats = $dept ? [] : pick_stats();

include __DIR__ . '/includes/header.php';

if (!$dept): ?>
<div class="page-head"><div><h1>เลือกแผนกที่จะเรียกคิว</h1><p>แต่ละเครื่องเลือกแผนกและช่องบริการของตัวเองได้</p></div></div>
<div class="dept-pick">
  <?php foreach ($all as $d): $ps = isset($pickStats[(int)$d['id']]) ? $pickStats[(int)$d['id']] : ['w' => 0, 'c' => 0, 'dn' => 0, 'old' => null, 'now' => '']; ?>
  <a href="console.php?dept=<?= (int)$d['id'] ?>" style="--c:<?= h($d['color']) ?>" data-dept="<?= (int)$d['id'] ?>" class="<?= $ps['w'] ? 'has-wait' : '' ?>">
    <span class="dp-head">
      <span><b><?= h($d['name']) ?></b>
        <small>คิว <?= h($d['prefix']) ?> · <?= h(implode(', ', dept_counters($d))) ?></small></span>
      <span class="dp-wait"><em data-k="w"><?= thai_num($ps['w']) ?></em><small>คิวรอ</small></span>
    </span>
    <span class="dp-meta">
      <span>กำลังเรียก <b data-k="now"><?= $ps['now'] !== '' ? h($ps['now']) : '–' ?></b></span>
      <span>เสร็จ <b data-k="dn"><?= thai_num($ps['dn']) ?></b></span>
      <span data-k="old"><?= $ps['old'] !== null ? 'รอนานสุด ' . thai_num($ps['old']) . ' นาที' : 'ไม่มีคิวรอ' ?></span>
    </span>
  </a>
  <?php endforeach; ?>
</div>
<p class="muted" style="font-size:13px;margin-top:10px">ตัวเลขอัปเดตอัตโนมัติทุก 5 วินาที</p>
<script>
(function () {
  var th = function (n) { return String(n).replace(/[0-9]/g, function (d) { return '๐๑๒๓๔๕๖๗๘๙'[d]; }); };
  var useTh = <?= json_encode(thai_num('1') !== '1') ?>;
  var num = function (n) { return useTh ? th(n) : String(n); };
  function tick() {
    fetch('console.php?counts=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.stats) return;
      document.querySelectorAll('.dept-pick a[data-dept]').forEach(function (a) {
        var s = j.stats[a.dataset.dept] || { w: 0, dn: 0, old: null, now: '' };
        a.querySelector('[data-k=w]').textContent = num(s.w);
        a.querySelector('[data-k=dn]').textContent = num(s.dn);
        a.querySelector('[data-k=now]').textContent = s.now || '–';
        a.querySelector('[data-k=old]').textContent = s.old === null ? 'ไม่มีคิวรอ' : 'รอนานสุด ' + num(s.old) + ' นาที';
        a.classList.toggle('has-wait', +s.w > 0);
      });
    }).catch(function () {});
  }
  setInterval(tick, 5000);
})();
</script>
<?php if (!$all): ?><div class="card empty">ยังไม่มีแผนก <?php if (is_admin()): ?><a href="departments.php">เพิ่มแผนก</a><?php endif; ?></div><?php endif; ?>
<?php else:
    $others = array_values(array_filter($all, function ($d) use ($deptId) { return (int)$d['id'] !== $deptId; }));
?>
<div class="page-head">
  <div>
    <h1><span class="dot" style="background:<?= h($dept['color']) ?>;width:14px;height:14px"></span><?= h($dept['name']) ?></h1>
    <p><span data-today><?= h(thai_date_full()) ?></span> · <span id="syncInfo">กำลังโหลด…</span></p>
  </div>
  <div class="row">
    <div class="field" style="margin:0;min-width:200px">
      <label for="counter">ช่องบริการของเครื่องนี้</label>
      <select id="counter"><?php foreach (dept_counters($dept) as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select>
    </div>
    <a class="btn ghost" href="console.php">เปลี่ยนแผนก</a>
  </div>
</div>

<div class="console" style="--dept:<?= h($dept['color']) ?>">
  <div>
    <div class="card now-card">
      <div class="cap">กำลังให้บริการที่ <b id="nowCounter"></b></div>
      <div class="num" id="nowLabel">—</div>
      <div class="nm" id="nowName"></div>
      <div class="meta" id="nowMeta"></div>
      <div class="actions">
        <button class="btn xl wide" id="btnNext"><svg viewBox="0 0 24 24"><path d="M3 11v2a2 2 0 002 2h1l5 4V5L6 9H5a2 2 0 00-2 2zm13-3a5 5 0 010 8"/></svg>เรียกคิวถัดไป <span class="kbd">Space</span></button>
        <button class="btn amber" id="btnRecall">เรียกซ้ำ <span class="kbd">R</span></button>
        <button class="btn ghost" id="btnDone">เสร็จสิ้น</button>
        <button class="btn ghost" id="btnTransfer">ส่งต่อแผนก…</button>
        <button class="btn danger" id="btnSkip">ไม่มา / ข้าม</button>
        <button class="btn ghost" id="btnPrint">🖨 พิมพ์บัตรคิว</button>
      </div>
    </div>
    <div class="card" style="margin-top:16px">
      <h2>เพิ่มคิวเอง (Walk-in)</h2>
      <div class="row" style="gap:8px">
        <div class="field" style="flex:2;margin-bottom:10px"><input type="text" id="addName" placeholder="ชื่อ-นามสกุล (ไม่บังคับ)"></div>
        <div class="field" style="min-width:90px;margin-bottom:10px"><input type="text" id="addHn" placeholder="HN"></div>
      </div>
      <div class="row" style="align-items:center">
        <label class="check" style="flex:1"><input type="checkbox" id="addPrio"> คิวด่วน / ผู้สูงอายุ / ผู้พิการ</label>
        <label class="check" title="พิมพ์บัตรคิวทันทีหลังออกเลข"><input type="checkbox" id="addPrint" <?= !empty(ticket_settings()['auto_walkin']) ? 'checked' : '' ?>> 🖨</label>
        <button class="btn ghost" id="btnAdd">ออกเลขคิว</button>
      </div>
    </div>
  </div>
  <div class="card">
    <div class="qalert" id="qalert" hidden></div>
    <div class="tabs" id="tabs">
      <button data-tab="wait" class="on">รอเรียก<span class="cnt" data-cnt="wait">0</span></button>
      <button data-tab="call">กำลังบริการ<span class="cnt" data-cnt="call">0</span></button>
      <button data-tab="done">เสร็จ<span class="cnt" data-cnt="done">0</span></button>
      <button data-tab="skip">ข้าม<span class="cnt" data-cnt="skip">0</span></button>
    </div>
    <ul class="qlist" id="qlist"></ul>
  </div>
</div>

<dialog id="dlgTransfer" class="mdl mdl-wide">
  <button type="button" class="mdl-x" data-close aria-label="ปิด">×</button>
  <div class="mdl-head"><span class="mdl-ic sm">➜</span><div><h2>ส่งต่อคิว <span id="trLabel" class="mdl-lb"></span></h2><p class="muted" id="trName"></p></div></div>
  <label>เลือกแผนกปลายทาง</label>
  <div class="tr-targets">
    <?php foreach ($others as $o): ?>
    <button class="tr-card" data-target="<?= (int)$o['id'] ?>" style="--c:<?= h($o['color']) ?>"><i></i><span><?= h($o['name']) ?></span><small data-wait="<?= (int)$o['id'] ?>"></small></button>
    <?php endforeach; ?>
    <?php if (!$others): ?><div class="muted">ยังไม่มีแผนกอื่น — เพิ่มได้ที่หน้า "แผนก"</div><?php endif; ?>
  </div>
  <div class="field" style="margin:14px 0 8px"><input type="text" id="trNote" placeholder="หมายเหตุถึงแผนกปลายทาง (ไม่บังคับ) เช่น ตรวจน้ำตาล, รับยาต่อเนื่อง"></div>
  <label class="check"><input type="checkbox" id="trPrio"> ส่งเป็นคิวด่วน (ลัดคิวที่แผนกปลายทาง)</label>
  <p class="mdl-note">ใช้เลขคิวเดิม · ต่อท้ายคิวรอของแผนกปลายทาง · คิวที่แผนกนี้จะปิดเป็น "เสร็จ" · ไม่พิมพ์บัตรใหม่</p>
  <div class="mdl-act"><button class="btn ghost" id="trCancel">ยกเลิก</button></div>
</dialog>

<dialog id="dlgQr" class="mdl">
  <button type="button" class="mdl-x" data-close aria-label="ปิด">×</button>
  <h2 class="mdl-t">QR บัตรคิว <span id="qrLabel" class="mdl-lb"></span></h2>
  <p class="mdl-p" id="qrHint"></p>
  <div class="qr-big" id="qrBox"></div>
  <pre class="qr-text" id="qrText" hidden></pre>
  <a id="qrUrl" class="qr-url" target="_blank" rel="noopener"></a>
  <div class="qr-warn" id="qrWarn" hidden>⚠ ลิงก์เป็น localhost มือถือเปิดไม่ได้ — ตั้ง "ลิงก์ที่มือถือเปิดได้" ที่ ตั้งค่า → บัตรคิว</div>
</dialog>

<dialog id="dlgDup" class="mdl warn">
  <button type="button" class="mdl-x" data-close aria-label="ปิด">×</button>
  <div class="mdl-ic">⚠️</div>
  <h2 class="mdl-t">ผู้รับบริการนี้มีคิววันนี้แล้ว</h2>
  <div class="mdl-ticket">
    <div style="font-size:2.6rem;font-weight:700;line-height:1.1" id="dupLabel"></div>
    <div id="dupName" style="font-weight:500"></div>
    <div class="muted" id="dupInfo" style="font-size:14px"></div>
  </div>
  <p class="muted" style="margin:0 0 14px;font-size:14px">ตรงกันที่ <b id="dupMatch"></b> — แนะนำให้ใช้คิวเดิม หรือกด "ส่งต่อแผนก" จากแผนกเดิม</p>
  <div class="mdl-act">
    <button class="btn ghost" id="dupForce">ออกคิวใหม่อยู่ดี</button>
    <button class="btn" id="dupOk">ใช้คิวเดิม</button>
  </div>
</dialog>

<?php $__tk = ticket_settings(); ?>
<script>window.CONSOLE = <?= json_encode(['dept' => $deptId, 'prefix' => $dept['prefix'], 'autoPrint' => ['walkin' => !empty($__tk['auto_walkin']), 'transfer' => false],
    'timing' => ['warn' => (int)app_settings()['wait_warn_min'], 'alert' => (int)app_settings()['wait_alert_min'], 'serve' => (int)app_settings()['serve_alert_min']]], JSON_UNESCAPED_UNICODE) ?>;</script>
<?php $pageScripts = ['assets/js/console.js?v=' . APP_VERSION]; endif;
include __DIR__ . '/includes/footer.php';
