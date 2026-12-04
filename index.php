<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'ภาพรวม (Dashboard)';
$activeNav = 'home';

$pdo = store();
$d = today();

/* ---------- KPI วันนี้ ---------- */
$q = function ($sql, $params = []) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st;
};
// ผู้รับบริการ (ไม่นับคิวที่เกิดจากการส่งต่อ ซึ่งเป็นคนเดิม)
$visits = (int)$q("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND source <> 'transfer'", [$d])->fetchColumn();
$fromSrc = (int)$q("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND source = 'mypcu'", [$d])->fetchColumn();
$walkin = (int)$q("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND source = 'manual'", [$d])->fetchColumn();
$cnt = $q("SELECT SUM(status='wait') w, SUM(status='call') c, SUM(status='done') dn, SUM(status='skip') s FROM tickets WHERE qdate = ?", [$d])->fetch();
$wait = (int)$cnt['w'];
$call = (int)$cnt['c'];
$done = (int)$cnt['dn'];
$skip = (int)$cnt['s'];
// เวลารอเฉลี่ย: ตั้งแต่เข้าคิว ถึงถูกเรียกครั้งแรก (นาที)
$avgWait = $q("SELECT AVG((julianday(called_at) - julianday(created_at)) * 1440) FROM tickets
               WHERE qdate = ? AND called_at IS NOT NULL AND called_at >= created_at", [$d])->fetchColumn();
$avgWait = $avgWait !== null && $avgWait !== false ? max(0, (int)round((float)$avgWait)) : null;
// คิวที่รอนานที่สุดตอนนี้
$oldest = $q("SELECT t.label, t.created_at, dp.name dname FROM tickets t LEFT JOIN departments dp ON dp.id = t.dept_id
              WHERE t.qdate = ? AND t.status = 'wait' ORDER BY t.created_at LIMIT 1", [$d])->fetch();
$longest = $oldest ? max(0, (int)floor((time() - strtotime($oldest['created_at'])) / 60)) : null;
$dupSkipped = (int)setting_get('dup_skipped_' . $d, 0);

/* ---------- กราฟรายชั่วโมง ---------- */
$hourIn = [];
foreach ($q("SELECT CAST(substr(created_at, 12, 2) AS INTEGER) h, COUNT(*) n FROM tickets WHERE qdate = ? AND source <> 'transfer' GROUP BY h", [$d]) as $r) {
    $hourIn[(int)$r['h']] = (int)$r['n'];
}
$hourCall = [];
foreach ($q("SELECT CAST(substr(first_call, 12, 2) AS INTEGER) h, COUNT(*) n FROM (
               SELECT ticket_id, MIN(created_at) first_call FROM calls WHERE created_at >= ? GROUP BY ticket_id) GROUP BY h", [$d . ' 00:00:00']) as $r) {
    $hourCall[(int)$r['h']] = (int)$r['n'];
}
$nowH = (int)date('G');
$hFrom = min(array_merge([7], array_keys($hourIn), array_keys($hourCall)));
$hTo = max(array_merge([16, $nowH], array_keys($hourIn), array_keys($hourCall)));
$hFrom = max(0, min($hFrom, 7));
$hTo = min(23, $hTo);
$hours = range($hFrom, $hTo);
$maxV = max(1, max(array_merge([0], $hourIn, $hourCall)));
$step = $maxV <= 5 ? 1 : ($maxV <= 10 ? 2 : ($maxV <= 25 ? 5 : ($maxV <= 50 ? 10 : 20)));
$yMax = (int)(ceil($maxV / $step) * $step);

/* ---------- แผนก ---------- */
$deptStats = [];
foreach ($q("SELECT dept_id, SUM(status='wait') w, SUM(status='call') c, SUM(status='done') dn, SUM(status='skip') s,
             AVG(CASE WHEN called_at IS NOT NULL AND called_at >= created_at THEN (julianday(called_at) - julianday(created_at)) * 1440 END) aw
             FROM tickets WHERE qdate = ? GROUP BY dept_id", [$d]) as $r) {
    $deptStats[$r['dept_id']] = $r;
}
$depts = departments(true);
$deptMax = 1;
foreach ($depts as $dp) {
    $r = isset($deptStats[$dp['id']]) ? $deptStats[$dp['id']] : null;
    $deptMax = max($deptMax, $r ? (int)$r['w'] + (int)$r['c'] + (int)$r['dn'] : 0);
}

/* ---------- เรียกล่าสุด ---------- */
$recent = $q("SELECT c.label, c.counter, c.created_at, dp.name dname, dp.color FROM calls c LEFT JOIN departments dp ON dp.id = c.dept_id
              WHERE c.created_at >= ? ORDER BY c.id DESC LIMIT 7", [$d . ' 00:00:00'])->fetchAll();

$lastSync = (int)setting_get('last_sync_ts', 0);
$lastErr = (string)setting_get('last_sync_error', '');
$ic = [
    'people' => 'M16 19v-1a4 4 0 00-4-4H6a4 4 0 00-4 4v1M9 10a3 3 0 100-6 3 3 0 000 6zM22 19v-1a4 4 0 00-3-3.9M16 4.1a3 3 0 010 5.8',
    'wait' => 'M12 7v5l3 2M12 21a9 9 0 100-18 9 9 0 000 18z',
    'call' => 'M3 11v2a2 2 0 002 2h1l5 4V5L6 9H5a2 2 0 00-2 2zm13-3a5 5 0 010 8',
    'done' => 'M20 6 9 17l-5-5',
    'avg' => 'M3 3v18h18M7 15l4-4 3 3 5-6',
    'long' => 'M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z',
    'sync' => 'M4 4v6h6M20 20v-6h-6M5.5 15a7 7 0 0011.9 2.5L20 14M18.5 9A7 7 0 006.6 6.5L4 10',
    'tv' => 'M3 5h18v11H3zM8 20h8M12 16v4',
];
$svg = function ($k) use ($ic) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $ic[$k] . '"/></svg>'; };
$C_IN = '#6366f1';
$C_CALL = '#0d9488';

/* ---------- เพิ่มเติมสำหรับ V35 ---------- */
$yday = date('Y-m-d', strtotime('-1 day'));
$visitsY = (int)$q("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND source <> 'transfer'", [$yday])->fetchColumn();
// ต่อแผนก: เรียกล่าสุด + จำนวนเรียกรายชั่วโมง (sparkline)
$lastCall = [];
foreach ($q("SELECT c.dept_id, c.label, c.counter, c.created_at FROM calls c JOIN (SELECT dept_id, MAX(id) mid FROM calls WHERE created_at >= ? GROUP BY dept_id) m ON m.mid = c.id", [$d . ' 00:00:00']) as $r) {
    $lastCall[$r['dept_id']] = $r;
}
$deptHour = [];
foreach ($q("SELECT dept_id, CAST(substr(created_at, 12, 2) AS INTEGER) h, COUNT(*) n FROM calls WHERE created_at >= ? GROUP BY dept_id, h", [$d . ' 00:00:00']) as $r) {
    $deptHour[$r['dept_id']][(int)$r['h']] = (int)$r['n'];
}
// กำลังให้บริการตอนนี้ (ทุกช่อง)
$serving = $q("SELECT t.label, t.fullname, t.counter, t.called_at, dp.name dname, dp.color FROM tickets t JOIN departments dp ON dp.id = t.dept_id
               WHERE t.qdate = ? AND t.status = 'call' ORDER BY t.called_at DESC LIMIT 6", [$d])->fetchAll();
$firstName = function ($n) { $p = preg_split('/\s+/u', trim((string)$n)); return $p ? $p[0] : $n; };
$status = function ($w, $c, $aw) {
    if ($w === 0 && $c === 0) return ['idle', 'ว่าง', '#a3a6bf'];
    if (($aw !== null && $aw >= 30) || $w >= 10) return ['crit', 'หนาแน่นมาก', '#dc2626'];
    if (($aw !== null && $aw >= 15) || $w >= 5) return ['busy', 'หนาแน่น', '#d97706'];
    return ['ok', 'คล่องตัว', '#4f46e5'];
};
include __DIR__ . '/includes/header.php';
$__me = current_user();
$ic['bolt'] = 'M13 2 3 14h9l-1 8 10-12h-9z';
$ic['more'] = 'M9 18l6-6-6-6';
?>
<?php if (isset($_GET['installed'])): ?><div class="alert ok">ติดตั้งเรียบร้อย · ตรวจรายชื่อแผนกและจอแสดงผลเริ่มต้น แล้วลบไฟล์ <code>install.php</code> ออกจากเซิร์ฟเวอร์</div><?php endif; ?>
<?php if ($lastErr): ?><div class="alert err">ดึงข้อมูลครั้งล่าสุดไม่สำเร็จ: <?= h($lastErr) ?></div><?php endif; ?>

<div class="hero-h">
  <div>
    <span class="pill"><i<?= $lastErr ? ' style="background:#dc2626"' : '' ?>></i><?= $wait ? 'รอเรียก ' . thai_num($wait) . ' ราย' : 'ไม่มีคิวรอ' ?> · <?= $lastSync ? 'ดึง ' . h(source_label()) . ' ล่าสุด ' . h(thai_num(date('H:i', $lastSync))) . ' น.' : 'ยังไม่เคยดึงข้อมูล' ?></span>
    <h1>สวัสดี, <em><?= h($firstName($__me['display_name'] ?: $__me['username'])) ?></em></h1>
    <p>ภาพรวมคิววันนี้ของ <?= h(app_settings()['unit_name']) ?> · อัปเดตอัตโนมัติทุก 1 นาที</p>
  </div>
  <div class="hero-actions">
    <a class="btn ghost" href="console.php"><?= $svg('call') ?>เรียกคิว</a>
    <button class="btn" id="btnSync"><?= $svg('sync') ?>ดึงคิวจาก <?= h(source_label()) ?></button>
  </div>
</div>

<!-- ============ KPI ============ -->
<div class="kpis">
  <div class="kpi"><div class="top"><span class="ic ic-indigo"><?= $svg('people') ?></span>ผู้รับบริการวันนี้</div>
    <div class="v"><?= thai_num($visits) ?><small>ราย</small></div>
    <div class="sub"><?php if ($visitsY): $diff = $visits - $visitsY; ?><b style="<?= $diff < 0 ? 'color:#b91c1c' : '' ?>"><?= $diff >= 0 ? '↑' : '↓' ?> <?= thai_num(abs($diff)) ?></b> จากเมื่อวาน (<?= thai_num($visitsY) ?>) · <?php endif; ?>Walk-in <?= thai_num($walkin) ?><?= $dupSkipped ? ' · ข้ามซ้ำ ' . thai_num($dupSkipped) : '' ?></div></div>
  <div class="kpi"><div class="top"><span class="ic ic-amber"><?= $svg('wait') ?></span>รอเรียก</div>
    <div class="v"><?= thai_num($wait) ?><small>คิว</small></div>
    <div class="sub"><?= $oldest ? 'รอนานสุด ' . thai_num($longest) . ' นาที · ' . h($oldest['label']) : 'ไม่มีคิวค้าง' ?></div></div>
  <div class="kpi"><div class="top"><span class="ic ic-violet"><?= $svg('call') ?></span>กำลังให้บริการ</div>
    <div class="v"><?= thai_num($call) ?><small>คิว</small></div>
    <div class="sub">เสร็จแล้ว <?= thai_num($done) ?> · ข้าม/ไม่มา <?= thai_num($skip) ?></div></div>
  <div class="kpi"><div class="top"><span class="ic ic-green"><?= $svg('avg') ?></span>เวลารอเฉลี่ย</div>
    <div class="v"><?= $avgWait === null ? '–' : thai_num($avgWait) ?><small>นาที</small></div>
    <div class="sub">ตั้งแต่เข้าคิว จนถูกเรียก</div></div>
</div>

<div class="v35-grid">
  <!-- ============ กราฟรายชั่วโมง ============ -->
  <div class="card">
    <div class="card-h">
      <h2>คิวรายชั่วโมง</h2>
      <div class="legend"><span><i style="background:<?= $C_IN ?>"></i>เข้าคิว</span><span><i style="background:<?= $C_CALL ?>"></i>เรียกแล้ว</span></div>
    </div>
    <?php
    $W = 760; $H = 270; $padL = 34; $padB = 28; $padT = 12; $padR = 6;
    $plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
    $colW = $plotW / count($hours);
    $barW = max(4, min(16, ($colW - 12) / 2));
    ?>
    <div class="chart" id="hourChart">
      <svg viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="กราฟจำนวนคิวเข้าคิวและเรียกแล้วรายชั่วโมงวันนี้">
        <g class="grid axis">
          <?php for ($v = 0; $v <= $yMax; $v += $step): $y = $padT + $plotH - $plotH * $v / $yMax; ?>
          <line x1="<?= $padL ?>" x2="<?= $W - $padR ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
          <text x="<?= $padL - 8 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= $v ?></text>
          <?php endfor; ?>
        </g>
        <?php foreach ($hours as $i => $hh):
            $cx = $padL + $colW * $i + $colW / 2;
            $vi = isset($hourIn[$hh]) ? $hourIn[$hh] : 0;
            $vc = isset($hourCall[$hh]) ? $hourCall[$hh] : 0;
            $base = $padT + $plotH;
            $bar = function ($x, $v, $color) use ($base, $barW, $plotH, $yMax) {
                $h = $plotH * $v / $yMax;
                if ($h <= 0) return '';
                $r = min(4, $h, $barW / 2); $y = $base - $h;
                return '<path class="bar" fill="' . $color . '" d="M' . round($x, 1) . ',' . $base . ' V' . round($y + $r, 1) . ' Q' . round($x, 1) . ',' . round($y, 1) . ' ' . round($x + $r, 1) . ',' . round($y, 1)
                    . ' H' . round($x + $barW - $r, 1) . ' Q' . round($x + $barW, 1) . ',' . round($y, 1) . ' ' . round($x + $barW, 1) . ',' . round($y + $r, 1) . ' V' . $base . ' Z"/>';
            };
        ?>
        <g class="col" data-h="<?= sprintf('%02d:00–%02d:59', $hh, $hh) ?>" data-in="<?= $vi ?>" data-call="<?= $vc ?>">
          <rect class="hit" x="<?= round($padL + $colW * $i, 1) ?>" y="<?= $padT ?>" width="<?= round($colW, 1) ?>" height="<?= $plotH ?>"/>
          <?= $bar($cx - $barW - 1, $vi, $C_IN) ?><?= $bar($cx + 1, $vc, $C_CALL) ?>
        </g>
        <text class="axis-x" x="<?= round($cx, 1) ?>" y="<?= $H - 8 ?>" text-anchor="middle"><?= sprintf('%02d', $hh) ?></text>
        <?php endforeach; ?>
        <?php if (in_array($nowH, $hours, true)): $nx = $padL + $colW * array_search($nowH, $hours) + $colW / 2; ?>
        <g class="now"><line x1="<?= round($nx, 1) ?>" x2="<?= round($nx, 1) ?>" y1="<?= $padT ?>" y2="<?= $padT + $plotH ?>"/><text x="<?= round($nx + 4, 1) ?>" y="<?= $padT + 10 ?>">ตอนนี้</text></g>
        <?php endif; ?>
      </svg>
      <div class="tip" id="hourTip"></div>
    </div>
    <details style="margin-top:6px"><summary class="muted" style="cursor:pointer;font-size:13px">ดูเป็นตาราง</summary>
      <table class="table" style="margin-top:6px"><tr><th>ช่วงเวลา</th><th>เข้าคิว</th><th>เรียกแล้ว</th></tr>
        <?php foreach ($hours as $hh): if (empty($hourIn[$hh]) && empty($hourCall[$hh])) continue; ?>
        <tr><td><?= sprintf('%02d:00 – %02d:59', $hh, $hh) ?></td><td><?= isset($hourIn[$hh]) ? $hourIn[$hh] : 0 ?></td><td><?= isset($hourCall[$hh]) ? $hourCall[$hh] : 0 ?></td></tr>
        <?php endforeach; ?>
      </table>
    </details>
  </div>

  <!-- ============ คิวสด (การ์ดกรมท่า) ============ -->
  <div class="card live-card">
    <div class="card-h"><h2>กำลังให้บริการ</h2><span class="tag"><i></i>LIVE</span></div>
    <?php if ($serving): ?>
    <div class="live-now">
      <?php foreach ($serving as $r): ?>
      <div class="row-l"><span class="lb"><?= h($r['label']) ?></span>
        <span class="who"><b><?= h($r['counter']) ?></b><?= h($r['dname']) ?></span>
        <span style="display:grid;justify-items:end;gap:4px"><span class="dc" style="background:<?= h($r['color']) ?>"></span><span class="tm"><?= h(thai_num(substr($r['called_at'], 11, 5))) ?></span></span></div>
      <?php endforeach; ?>
    </div>
    <?php else: ?><div class="empty">ยังไม่มีคิวที่กำลังให้บริการ</div><?php endif; ?>
    <div class="live-foot">
      <a href="console.php">เปิดหน้าเรียกคิว</a>
      <?php $__first = screens(); if ($__first): ?><a href="display.php?s=<?= h(urlencode($__first[0]['slug'])) ?>" target="_blank">เปิดจอหลัก ↗</a><?php endif; ?>
    </div>
  </div>
</div>

<!-- ============ แผนกโดยรวม ============ -->
<div class="hero-h" style="margin:26px 0 0">
  <div><h1 style="font-size:1.7rem;margin:0">แผนก<em>โดยรวม</em></h1><p><?= count($depts) ?> แผนก · วงแหวน = สัดส่วนคิวที่เสร็จแล้วของแผนก</p></div>
</div>
<div class="dept-cards">
  <?php foreach ($depts as $dp):
      $r = isset($deptStats[$dp['id']]) ? $deptStats[$dp['id']] : ['w' => 0, 'c' => 0, 'dn' => 0, 's' => 0, 'aw' => null];
      $w = (int)$r['w']; $c = (int)$r['c']; $dn = (int)$r['dn']; $sk = (int)$r['s'];
      $tot = $w + $c + $dn + $sk;
      $aw = $r['aw'] !== null ? (int)round((float)$r['aw']) : null;
      $pct = $tot ? (int)round(100 * $dn / $tot) : 0;
      $st = $status($w, $c, $aw);
      $R = 46; $circ = 2 * M_PI * $R; $len = $circ * $pct / 100;
      // sparkline การเรียกรายชั่วโมง
      $pts = [];
      $sMax = max(1, max(array_merge([0], isset($deptHour[$dp['id']]) ? $deptHour[$dp['id']] : [])));
      foreach ($hours as $i => $hh) {
          $v = isset($deptHour[$dp['id']][$hh]) ? $deptHour[$dp['id']][$hh] : 0;
          $pts[] = round(2 + 116 * $i / max(1, count($hours) - 1), 1) . ',' . round(31 - 27 * $v / $sMax, 1);
      }
      $lc = isset($lastCall[$dp['id']]) ? $lastCall[$dp['id']] : null; ?>
  <div class="card dcard">
    <div class="dh">
      <span class="dic" style="background:<?= h($dp['color']) ?>"><?= h($dp['prefix']) ?></span>
      <span><b><?= h($dp['name']) ?></b><small><?= h(implode(' · ', dept_counters($dp))) ?></small></span>
      <a class="go" href="console.php?dept=<?= (int)$dp['id'] ?>" title="เรียกคิวแผนกนี้"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="<?= $ic['more'] ?>"/></svg></a>
    </div>
    <div class="dbody">
      <div class="ring" title="เสร็จแล้ว <?= $dn ?> จาก <?= $tot ?> คิว">
        <svg viewBox="0 0 112 112"><circle cx="56" cy="56" r="<?= $R ?>" fill="none" stroke="#eeeef6" stroke-width="10"/>
          <?php if ($pct > 0): ?><circle cx="56" cy="56" r="<?= $R ?>" fill="none" stroke="<?= $st[2] ?>" stroke-width="10" stroke-linecap="round" stroke-dasharray="<?= round($len, 1) ?> <?= round($circ, 1) ?>"/><?php endif; ?></svg>
        <div class="pct"><b><?= thai_num($pct) ?>%</b><small>เสร็จแล้ว</small></div>
      </div>
      <div class="dstats">
        <div>รอเรียก <b><?= thai_num($w) ?></b></div>
        <div>กำลังบริการ <b><?= thai_num($c) ?></b></div>
        <div>รอเฉลี่ย <b><?= $aw === null ? '–' : thai_num($aw) ?><small> นาที</small></b></div>
        <span class="chip <?= $st[0] ?>"><i></i><?= $st[1] ?></span>
      </div>
    </div>
    <div class="dfoot">
      <span class="last">เรียกล่าสุด<b><?= $lc ? h($lc['label']) . ' · ' . h($lc['counter']) : '–' ?></b></span>
      <svg class="spark" viewBox="0 0 120 34" aria-hidden="true"><path d="M<?= implode(' L', $pts) ?>" stroke="<?= h($dp['color']) ?>" opacity=".85"/></svg>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if (!$depts): ?><div class="card empty">ยังไม่มีแผนก <?php if (is_admin()): ?><a href="departments.php">เพิ่มแผนก</a><?php endif; ?></div><?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  document.getElementById('btnSync').onclick = function () {
    var b = this; b.disabled = true;
    Q.postJSON('api/sync.php', { force: 1 }).then(function (r) {
      b.disabled = false;
      if (r.ok) { Q.toast('นำเข้าคิวใหม่ ' + r.imported + ' ราย', 'ok'); setTimeout(function () { location.reload(); }, 800); }
      else Q.toast(r.error || 'ผิดพลาด', 'err');
    });
  };
  var chart = document.getElementById('hourChart'), tip = document.getElementById('hourTip');
  [].forEach.call(chart.querySelectorAll('g.col'), function (g) {
    g.addEventListener('mousemove', function (e) {
      var r = chart.getBoundingClientRect();
      tip.innerHTML = '<b>' + g.getAttribute('data-h') + ' น.</b><br><i style="background:<?= $C_IN ?>"></i>เข้าคิว ' + g.getAttribute('data-in') +
        ' ราย<br><i style="background:<?= $C_CALL ?>"></i>เรียกแล้ว ' + g.getAttribute('data-call') + ' ราย';
      var x = e.clientX - r.left + 14, y = e.clientY - r.top - 10;
      if (x + 170 > r.width) x = e.clientX - r.left - 180;
      tip.style.left = x + 'px'; tip.style.top = y + 'px'; tip.classList.add('show');
    });
    g.addEventListener('mouseleave', function () { tip.classList.remove('show'); });
  });
  setInterval(function () { if (!document.hidden) location.reload(); }, 60000);
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
