<?php
/**
 * หน้าสถานะคิวสำหรับผู้รับบริการ (มือถือ) — เปิดจาก QR บนบัตรคิว หรือ QR บนจอแสดงผล
 *   status.php?d=YYYYMMDD&q=A012&k=<รหัสลับ>   ติดตามคิวของตัวเอง (อัปเดตอัตโนมัติ)
 *   status.php                                 กรอกเลขคิวเพื่อดูลำดับ (ไม่แสดงชื่อ)
 */
$AUTH = 'public';
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/status.php';
$d = (string)(isset($_GET['d']) ? $_GET['d'] : '');
$q = (string)(isset($_GET['q']) ? $_GET['q'] : '');
$k = (string)(isset($_GET['k']) ? $_GET['k'] : '');
$data = $q !== '' ? status_data($d, $q, $k) : null;
$unit = app_settings()['unit_name'];
// คิวที่กำลังเรียกตอนนี้ (หน้าแรก)
$now = store()->prepare("SELECT d.name, d.color, (SELECT label FROM tickets t WHERE t.dept_id = d.id AND t.qdate = ? AND t.status = 'call' ORDER BY t.called_at DESC LIMIT 1) cur,
    (SELECT COUNT(*) FROM tickets t WHERE t.dept_id = d.id AND t.qdate = ? AND t.status = 'wait') w FROM departments d WHERE d.active = 1 ORDER BY d.sort, d.id");
$now->execute([today(), today()]);
$depts = $now->fetchAll();
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#4f46e5">
<meta name="robots" content="noindex">
<title><?= $data && $data['ok'] ? 'คิว ' . h($data['label']) . ' · ' : '' ?>ติดตามคิว · <?= h($unit) ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box}
body{margin:0;font-family:'Prompt',system-ui,sans-serif;color:#1e1b4b;min-height:100vh;
  background:radial-gradient(900px 500px at 10% -10%,#c7d2fe 0,transparent 60%),radial-gradient(700px 500px at 110% 10%,#ddd6fe 0,transparent 55%),#f5f5fb}
.wrap{max-width:480px;margin:0 auto;padding:18px 16px 40px}
.top{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.lg{width:44px;height:44px;border-radius:14px;background:linear-gradient(135deg,#6366f1,#a855f7);color:#fff;display:grid;place-items:center;font-weight:700;box-shadow:0 8px 20px rgba(99,102,241,.35)}
.top b{display:block;font-size:15px}.top small{color:#6b6f8a;font-size:12.5px}
.card{background:rgba(255,255,255,.88);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border-radius:24px;padding:20px;box-shadow:0 16px 40px rgba(30,27,75,.1);border:1px solid rgba(255,255,255,.8);margin-bottom:14px}
.hero{text-align:center;position:relative;overflow:hidden}
.hero .dept{display:inline-flex;align-items:center;gap:8px;font-weight:600;padding:6px 14px;border-radius:999px;background:#f1f2f8;font-size:14px}
.hero .dept i{width:10px;height:10px;border-radius:50%;background:var(--c)}
.hero .cap{color:#6b6f8a;font-size:14px;margin-top:14px}
.hero .num{font-size:88px;font-weight:700;line-height:1;letter-spacing:1px;color:var(--c);margin:4px 0 6px}
.hero .nm{font-size:15px;color:#4b4f6a}
.state{margin-top:16px;border-radius:18px;padding:16px;font-size:15px}
.state b.big{display:block;font-size:30px;line-height:1.2}
.s-wait{background:linear-gradient(135deg,#eef0ff,#f5f3ff)}
.s-call{background:linear-gradient(135deg,#10b981,#0d9488);color:#fff;animation:glow 1.6s ease-in-out infinite}
.s-done{background:#ecfdf5;color:#065f46}
.s-skip{background:#fffbeb;color:#92400e}
@keyframes glow{50%{box-shadow:0 0 0 10px rgba(16,185,129,.18)}}
.meta{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
.meta div{background:#fff;border-radius:14px;padding:10px;font-size:12.5px;color:#6b6f8a}
.meta b{display:block;font-size:20px;color:#1e1b4b}
h3{margin:0 0 10px;font-size:15px}
.calls{display:flex;gap:8px;flex-wrap:wrap}
.calls span{background:#1e1b4b;color:#fff;border-radius:12px;padding:6px 12px;font-weight:600}
.calls small{font-weight:400;opacity:.75;margin-left:4px}
.steps{list-style:none;margin:0;padding:0}
.steps li{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px dashed #e6e7f3;font-size:14px}
.steps li:last-child{border:0}
.steps i{width:10px;height:10px;border-radius:50%;background:var(--c)}
.steps em{margin-left:auto;font-style:normal;color:#6b6f8a;font-size:12.5px}
.err{background:#fef2f2;color:#991b1b;border-radius:16px;padding:14px;margin-bottom:14px}
form.find{display:flex;gap:8px}
form.find input{flex:1;height:52px;border-radius:16px;border:1.5px solid #dcdcef;padding:0 16px;font:inherit;font-size:22px;font-weight:600;text-transform:uppercase;letter-spacing:1px}
form.find button,.btn{height:52px;border:0;border-radius:16px;padding:0 20px;font:inherit;font-weight:600;color:#fff;background:linear-gradient(135deg,#6366f1,#4f46e5);box-shadow:0 10px 22px rgba(79,70,229,.3)}
.btn.ghost{background:#fff;color:#4f46e5;box-shadow:none;border:1.5px solid #dcdcef;height:44px;font-size:14px;white-space:nowrap;flex:none}
.dl{display:grid;gap:8px}
.dl div{display:flex;align-items:center;gap:10px;background:#fff;border-radius:14px;padding:12px 14px;font-size:14px}
.dl i{width:10px;height:10px;border-radius:50%}
.dl b{margin-left:auto;font-size:18px}
.dl small{color:#6b6f8a;width:70px;text-align:right}
.foot{text-align:center;color:#8a8ea6;font-size:12px;margin-top:8px}
.live{display:inline-flex;align-items:center;gap:6px}
.live:before{content:'';width:8px;height:8px;border-radius:50%;background:#10b981;animation:blink 1.4s infinite}
@keyframes blink{50%{opacity:.25}}
.notify{display:flex;align-items:center;gap:10px;justify-content:space-between;font-size:13.5px}
</style>
</head>
<body>
<div class="wrap">
  <div class="top"><div class="lg">mQ</div><div><b><?= h($unit) ?></b><small>ติดตามสถานะคิว · <?= h(thai_date_full()) ?></small></div></div>

<?php if ($data && !$data['ok']): ?>
  <div class="err"><?= h($data['error']) ?></div>
<?php endif; ?>

<?php if ($data && $data['ok']): ?>
  <div class="card hero" id="hero" style="--c:<?= h($data['color']) ?>">
    <span class="dept"><i></i><span id="vDept"><?= h($data['dept']) ?></span></span>
    <div class="cap">หมายเลขคิวของคุณ</div>
    <div class="num"><?= h($data['label']) ?></div>
    <?php if ($data['name'] !== ''): ?><div class="nm"><?= h($data['name']) ?></div><?php endif; ?>
    <div class="state" id="vState"></div>
    <div class="meta" id="vMeta"></div>
  </div>
  <div class="card"><h3>กำลังเรียกที่ <span id="vDept2"><?= h($data['dept']) ?></span></h3><div class="calls" id="vCalls"></div></div>
  <?php if (count($data['steps']) > 1 || $data['verified']): ?>
  <div class="card"><h3>เส้นทางการรับบริการวันนี้</h3><ul class="steps" id="vSteps"></ul></div>
  <?php endif; ?>
  <div class="card notify"><span>🔔 แจ้งเตือนเมื่อถึงคิว (สั่น + เสียง)<br><small style="color:#6b6f8a">เปิดหน้านี้ค้างไว้</small></span><button class="btn ghost" id="btnNotify" type="button">เปิดแจ้งเตือน</button></div>
  <div class="foot"><span class="live">อัปเดตอัตโนมัติ</span> · ล่าสุด <span id="vTime"><?= h(thai_num($data['server_time'])) ?></span> น.</div>
<?php else: ?>
  <div class="card">
    <h3>ตรวจสอบคิวของคุณ</h3>
    <form class="find" method="get"><input name="q" placeholder="เช่น A012" maxlength="8" autocomplete="off" value="<?= h($q) ?>" required><button>ดูสถานะ</button></form>
    <p style="color:#6b6f8a;font-size:13px;margin:10px 0 0">หรือสแกน QR บนบัตรคิว เพื่อติดตามคิวแบบอัปเดตอัตโนมัติ</p>
  </div>
  <div class="card"><h3>กำลังเรียกตอนนี้</h3><div class="dl">
    <?php foreach ($depts as $r): ?><div><i style="background:<?= h($r['color']) ?>"></i><?= h($r['name']) ?><b><?= $r['cur'] ? h($r['cur']) : '–' ?></b><small>รอ <?= thai_num((int)$r['w']) ?> คิว</small></div><?php endforeach; ?>
  </div></div>
  <div class="foot">หน้านี้รีเฟรชเองทุก 30 วินาที</div>
  <script>setTimeout(function () { location.reload(); }, 30000);</script>
<?php endif; ?>
</div>

<?php if ($data && $data['ok']): ?>
<script>
(function () {
  var D = <?= json_encode($data, JSON_UNESCAPED_UNICODE) ?>;
  var api = 'api/status.php?' + <?= json_encode(http_build_query(['d' => $d, 'q' => $q, 'k' => $k])) ?>;
  var TH = <?= json_encode(thai_num('1') !== '1') ?>;
  function n(x) { x = String(x); return TH ? x.replace(/[0-9]/g, function (c) { return '๐๑๒๓๔๕๖๗๘๙'[c]; }) : x; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  var $ = function (id) { return document.getElementById(id); };
  var lastStatus = D.status, notifyOn = false, actx = null;
  function beep() {
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      [0, 0.28, 0.56].forEach(function (t, i) {
        var o = actx.createOscillator(), g = actx.createGain();
        o.frequency.value = [880, 1175, 1568][i]; o.connect(g); g.connect(actx.destination);
        g.gain.setValueAtTime(0.0001, actx.currentTime + t); g.gain.exponentialRampToValueAtTime(0.35, actx.currentTime + t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, actx.currentTime + t + 0.25);
        o.start(actx.currentTime + t); o.stop(actx.currentTime + t + 0.3);
      });
    } catch (e) {}
  }
  function paint(x) {
    $('hero').style.setProperty('--c', x.color);
    $('vDept').textContent = x.dept; $('vDept2').textContent = x.dept;
    var s = $('vState'), m = $('vMeta');
    s.className = 'state s-' + x.status;
    if (x.status === 'wait') {
      s.innerHTML = x.ahead > 0 ? 'รอก่อนหน้าคุณ<b class="big">' + n(x.ahead) + ' คิว</b>' : '<b class="big">คิวถัดไปคือคุณ 🎉</b>กรุณาเตรียมพร้อมใกล้ ๆ จุดบริการ';
      m.innerHTML = '<div>เวลารอโดยประมาณ<b>' + (x.est_min > 0 ? '~' + n(x.est_min) + ' นาที' : 'เร็ว ๆ นี้') + '</b></div><div>รอมาแล้ว<b>' + n(x.waited_min) + ' นาที</b></div>';
      m.style.display = '';
    } else if (x.status === 'call') {
      s.innerHTML = '🔔 ถึงคิวของคุณแล้ว<b class="big">เชิญที่ ' + esc(x.counter || x.dept) + '</b>เรียกเมื่อ ' + n(x.called_at) + ' น.';
      m.style.display = 'none';
    } else if (x.status === 'done') {
      s.innerHTML = '<b class="big">รับบริการเสร็จแล้ว ✓</b>ขอบคุณที่ใช้บริการ ขอให้สุขภาพแข็งแรง';
      m.style.display = 'none';
    } else {
      s.innerHTML = '<b class="big">เลยคิวแล้ว</b>กรุณาติดต่อเจ้าหน้าที่ที่ ' + esc(x.dept);
      m.style.display = 'none';
    }
    $('vCalls').innerHTML = x.calling.length ? x.calling.map(function (c) { return '<span>' + esc(c.label) + (c.counter ? '<small>' + esc(c.counter) + '</small>' : '') + '</span>'; }).join('') : '<span style="background:#f1f2f8;color:#6b6f8a">ยังไม่มีคิวที่กำลังเรียก</span>';
    var st = $('vSteps');
    if (st) st.innerHTML = x.steps.map(function (p) {
      var t = { wait: '⏳ รอเรียก', call: '🔔 กำลังเรียก', done: '✓ เสร็จ', skip: 'ข้าม' }[p.status] || p.status;
      return '<li style="--c:' + esc(p.color) + '"><i></i>' + esc(p.dept) + '<em>' + t + ' · ' + n(p.time) + '</em></li>';
    }).join('');
    $('vTime').textContent = n(x.server_time);
    if (x.status === 'call' && lastStatus !== 'call') {
      if (navigator.vibrate) navigator.vibrate([400, 150, 400, 150, 600]);
      if (notifyOn) beep();
      document.title = '🔔 ถึงคิว ' + x.label + ' แล้ว!';
    }
    lastStatus = x.status;
  }
  paint(D);
  $('btnNotify').onclick = function () {
    notifyOn = true; beep();
    if (navigator.vibrate) navigator.vibrate(120);
    this.textContent = 'เปิดแล้ว ✓'; this.disabled = true;
  };
  function poll() {
    fetch(api, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (x) { if (x && x.ok) paint(x); }).catch(function () {});
  }
  setInterval(poll, D.status === 'done' ? 60000 : 8000);
})();
</script>
<?php endif; ?>
</body>
</html>
