<?php
/** รายงานระบบคิวย้อนหลัง (ตามระยะเก็บข้อมูล ค่าเริ่มต้น 90 วัน) */
$AUTH = 'user';
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'รายงานระบบคิว';
$activeNav = 'reports';
$pdo = store();
$S = app_settings();

/* ---------- ช่วงวันที่ ---------- */
$minDate = report_min_date();
$maxDate = today();
$okDate = function ($d) { return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false; };
$preset = isset($_GET['p']) ? (string)$_GET['p'] : '';
$to = isset($_GET['to']) && $okDate($_GET['to']) ? $_GET['to'] : $maxDate;
$from = isset($_GET['from']) && $okDate($_GET['from']) ? $_GET['from'] : date('Y-m-d', strtotime($maxDate . ' -6 days'));
$presets = ['today' => ['วันนี้', 0], '7' => ['7 วัน', 6], '30' => ['30 วัน', 29], '90' => ['90 วัน', 89]];
if (isset($presets[$preset])) {
    $to = $maxDate;
    $from = date('Y-m-d', strtotime($maxDate . ' -' . $presets[$preset][1] . ' days'));
}
if ($to > $maxDate) $to = $maxDate;
if ($from < $minDate) $from = $minDate;
if ($from > $to) { $t = $from; $from = $to; $to = $t; }
$dept = isset($_GET['dept']) ? (int)$_GET['dept'] : 0;
$depts = departments(false);
$deptMap = [];
foreach ($depts as $dp) $deptMap[(int)$dp['id']] = $dp;
if ($dept && !isset($deptMap[$dept])) $dept = 0;

$where = 't.qdate BETWEEN ? AND ?' . ($dept ? ' AND t.dept_id = ?' : '');
$args = $dept ? [$from, $to, $dept] : [$from, $to];
$alertMin = (int)$S['wait_alert_min'];
$WAIT = "(julianday(t.called_at) - julianday(t.created_at)) * 1440";
$SERV = "(julianday(t.finished_at) - julianday(t.called_at)) * 1440";
// ผู้รับบริการ = คิวที่ไม่ได้มาจากการส่งต่อ (ทั้งหน่วย) · ถ้าเลือกแผนก = ทุกคิวของแผนกนั้น
$VISIT = $dept ? '1' : "t.source <> 'transfer'";
$agg = "COUNT(*) n, SUM(CASE WHEN $VISIT THEN 1 ELSE 0 END) visits,
        SUM(t.status = 'done') done, SUM(t.status = 'skip') skip,
        SUM(t.status IN ('wait','call') AND t.qdate < '" . today() . "') open_,
        SUM(t.source = 'transfer') transfers,
        AVG(CASE WHEN t.called_at IS NOT NULL THEN $WAIT END) avg_wait,
        MAX(CASE WHEN t.called_at IS NOT NULL THEN $WAIT END) max_wait,
        AVG(CASE WHEN t.status = 'done' AND t.called_at IS NOT NULL AND t.finished_at IS NOT NULL THEN $SERV END) avg_serv,
        SUM(CASE WHEN t.called_at IS NOT NULL AND $WAIT >= $alertMin THEN 1 ELSE 0 END) late";
$q = function ($sql) use ($pdo, $args) { $st = $pdo->prepare($sql); $st->execute($args); return $st; };
$tot = $q("SELECT $agg FROM tickets t WHERE $where")->fetch();
$daily = $q("SELECT t.qdate d, $agg FROM tickets t WHERE $where GROUP BY t.qdate ORDER BY t.qdate DESC")->fetchAll();
$byDept = $q("SELECT t.dept_id, $agg FROM tickets t WHERE $where GROUP BY t.dept_id ORDER BY n DESC")->fetchAll();
$hourRows = $q("SELECT CAST(strftime('%H', t.created_at) AS INTEGER) h, COUNT(*) n FROM tickets t WHERE $where AND $VISIT GROUP BY h")->fetchAll();
$hours = [];
foreach ($hourRows as $r) $hours[(int)$r['h']] = (int)$r['n'];
$days = max(1, (int)round((strtotime($to) - strtotime($from)) / 86400) + 1);
$daysWithData = count($daily);

/* ---------- รูปแบบตัวเลข/วันที่ ---------- */
$m = function ($v) { return $v === null ? '–' : thai_num((string)(int)round((float)$v)); };
$n = function ($v) { return thai_num(number_format((int)$v)); };
$TH_M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
$TH_D = ['อา.', 'จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.'];
$dShort = function ($d, $withDay = true) use ($TH_M, $TH_D) {
    $ts = strtotime($d);
    return ($withDay ? $TH_D[(int)date('w', $ts)] . ' ' : '') . thai_num(date('j', $ts)) . ' ' . $TH_M[(int)date('n', $ts)] . ' ' . thai_num((string)((int)date('Y', $ts) + 543));
};
// วันที่ในไฟล์ CSV: วว/ดด/ปปปป (พ.ศ.) — Excel ไทยอ่านเป็นข้อความวันที่ได้ตรง
$dCsv = function ($d) { $ts = strtotime($d); return $ts ? date('d/m/', $ts) . ((int)date('Y', $ts) + 543) : ''; };
$rangeText = $from === $to ? $dShort($from) : $dShort($from) . ' – ' . $dShort($to);

/* ---------- ส่งออก CSV (เปิดใน Excel ได้ภาษาไทย) ---------- */
if (isset($_GET['export'])) {
    $kind = $_GET['export'] === 'detail' && is_admin() ? 'detail' : 'summary';
    $fn = 'mq-report-' . $kind . '-' . $from . '_' . $to . ($dept ? '-dept' . $dept : '') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $num = function ($v) { return $v === null ? '' : round((float)$v, 1); };
    if ($kind === 'summary') {
        fputcsv($out, ['วันที่', 'ผู้รับบริการ', 'คิวทั้งหมด', 'เสร็จสิ้น', 'ข้าม/ไม่มา', 'ค้างไม่ปิด', 'ส่งต่อเข้า', 'รอเฉลี่ย (นาที)', 'รอนานสุด (นาที)', 'บริการเฉลี่ย (นาที)', 'รอเกิน ' . $alertMin . ' นาที']);
        foreach (array_reverse($daily) as $r) {
            fputcsv($out, [$dCsv($r['d']), (int)$r['visits'], (int)$r['n'], (int)$r['done'], (int)$r['skip'], (int)$r['open_'], (int)$r['transfers'], $num($r['avg_wait']), $num($r['max_wait']), $num($r['avg_serv']), (int)$r['late']]);
        }
        fputcsv($out, ['รวม', (int)$tot['visits'], (int)$tot['n'], (int)$tot['done'], (int)$tot['skip'], (int)$tot['open_'], (int)$tot['transfers'], $num($tot['avg_wait']), $num($tot['max_wait']), $num($tot['avg_serv']), (int)$tot['late']]);
    } else {
        fputcsv($out, ['วันที่', 'เลขคิว', 'แผนก', 'HN', 'ชื่อ-นามสกุล', 'ที่มา', 'สถานะ', 'ช่องบริการ', 'เข้าคิว', 'เรียก', 'เสร็จ', 'รอ (นาที)', 'บริการ (นาที)', 'หมายเหตุ']);
        $st = $pdo->prepare("SELECT t.*, $WAIT w, $SERV s FROM tickets t WHERE $where ORDER BY t.qdate, t.created_at, t.id");
        $st->execute($args);
        $stName = ['wait' => 'รอเรียก', 'call' => 'กำลังบริการ', 'done' => 'เสร็จสิ้น', 'skip' => 'ข้าม/ไม่มา'];
        $srcName = ['mypcu' => source_label(), 'transfer' => 'ส่งต่อ', 'manual' => 'Walk-in'];
        while ($r = $st->fetch()) {
            fputcsv($out, [$dCsv($r['qdate']), $r['label'], isset($deptMap[(int)$r['dept_id']]) ? $deptMap[(int)$r['dept_id']]['name'] : '', $r['hn'], $r['fullname'],
                isset($srcName[$r['source']]) ? $srcName[$r['source']] : $r['source'], isset($stName[$r['status']]) ? $stName[$r['status']] : $r['status'],
                $r['counter'], substr((string)$r['created_at'], 11, 5), substr((string)$r['called_at'], 11, 5), substr((string)$r['finished_at'], 11, 5),
                $r['called_at'] ? $num($r['w']) : '', $r['status'] === 'done' && $r['called_at'] && $r['finished_at'] ? $num($r['s']) : '', $r['note']]);
        }
    }
    fclose($out);
    exit;
}

$qs = function ($extra) use ($from, $to, $dept) { return 'reports.php?' . http_build_query(array_merge(['from' => $from, 'to' => $to, 'dept' => $dept ?: null], $extra)); };
$C1 = '#6366f1';
include __DIR__ . '/includes/header.php';
?>
<div class="page-head rp-head">
  <div>
    <h1>รายงานระบบคิว</h1>
    <p><?= h($rangeText) ?><?= $dept ? ' · ' . h($deptMap[$dept]['name']) : ' · ทุกแผนก' ?> · เก็บข้อมูลย้อนหลัง <?= report_keep_days() ? thai_num(report_keep_days()) . ' วัน' : 'ทั้งหมด' ?> (ตั้งแต่ <?= h($dShort($minDate, false)) ?>)</p>
  </div>
  <div class="row no-print" style="gap:8px">
    <a class="btn ghost sm" href="<?= h($qs(['export' => 'summary'])) ?>">⬇ CSV สรุปรายวัน</a>
    <?php if (is_admin()): ?><a class="btn ghost sm" href="<?= h($qs(['export' => 'detail'])) ?>" title="รายคิว มีชื่อและ HN — ผู้ดูแลระบบเท่านั้น">⬇ CSV รายคิว</a><?php endif; ?>
    <button class="btn sm" type="button" onclick="window.print()">🖨 พิมพ์</button>
  </div>
</div>

<form class="card rp-filter no-print" method="get">
  <div class="rp-presets">
    <?php foreach ($presets as $k => $pp): $on = ($to === $maxDate && $from === date('Y-m-d', strtotime($maxDate . ' -' . $pp[1] . ' days'))); ?>
    <a class="chip<?= $on ? ' on' : '' ?>" href="reports.php?<?= h(http_build_query(['p' => $k, 'dept' => $dept ?: null])) ?>"><?= h($pp[0]) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="row" style="align-items:flex-end;gap:12px">
    <div class="field"><label>ตั้งแต่วันที่</label><div class="thdp" data-min="<?= h($minDate) ?>" data-max="<?= h($maxDate) ?>"><input type="hidden" name="from" value="<?= h($from) ?>"></div></div>
    <div class="field"><label>ถึงวันที่</label><div class="thdp" data-min="<?= h($minDate) ?>" data-max="<?= h($maxDate) ?>"><input type="hidden" name="to" value="<?= h($to) ?>"></div></div>
    <div class="field"><label>แผนก</label><select name="dept"><option value="0">ทุกแผนก</option><?php foreach ($depts as $dp): ?><option value="<?= (int)$dp['id'] ?>" <?= $dept === (int)$dp['id'] ? 'selected' : '' ?>><?= h($dp['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field" style="flex:0"><button class="btn">ดูรายงาน</button></div>
  </div>
</form>

<?php if (!(int)$tot['n']): ?>
<div class="card"><div class="empty" style="padding:40px;text-align:center">ไม่มีข้อมูลคิวในช่วง <?= h($rangeText) ?></div></div>
<?php else: ?>
<div class="kpis">
  <div class="kpi"><div class="top"><span class="ic ic-indigo">👥</span>ผู้รับบริการ</div>
    <div class="v"><?= $n($tot['visits']) ?><small>ราย</small></div>
    <div class="sub">เฉลี่ย <?= $m($tot['visits'] / max(1, $daysWithData)) ?> ราย/วัน · <?= $n($daysWithData) ?> วันที่มีบริการ</div></div>
  <div class="kpi"><div class="top"><span class="ic ic-green">✅</span>เสร็จสิ้น</div>
    <div class="v"><?= $n($tot['done']) ?><small>คิว</small></div>
    <div class="sub">จากทั้งหมด <?= $n($tot['n']) ?> คิว · ส่งต่อ <?= $n($tot['transfers']) ?> · ข้าม <?= $n($tot['skip']) ?></div></div>
  <div class="kpi"><div class="top"><span class="ic ic-amber">⏱</span>เวลารอเฉลี่ย</div>
    <div class="v"><?= $m($tot['avg_wait']) ?><small>นาที</small></div>
    <div class="sub">รอนานสุด <?= $m($tot['max_wait']) ?> นาที · บริการเฉลี่ย <?= $m($tot['avg_serv']) ?> นาที</div></div>
  <div class="kpi"><div class="top"><span class="ic ic-violet">⚠️</span>รอเกิน <?= thai_num($alertMin) ?> นาที</div>
    <div class="v"><?= $n($tot['late']) ?><small>คิว</small></div>
    <div class="sub"><?= (int)$tot['n'] ? thai_num(number_format(100 * $tot['late'] / max(1, $tot['n']), 1)) : '0' ?>% ของคิว · ค้างไม่ปิดในวันนั้น <?= $n($tot['open_']) ?> คิว</div></div>
</div>

<div class="rp-charts">
  <?php
  // แท่งกราฟ: ผู้รับบริการรายวัน
  $series = [];
  for ($i = 0, $ts = strtotime($from); $i < $days; $i++, $ts = strtotime('+1 day', $ts)) $series[date('Y-m-d', $ts)] = 0;
  foreach ($daily as $r) $series[$r['d']] = (int)$r['visits'];
  $chart = function ($id, $title, $data, $labelFn, $tipFn, $every) use ($C1) {
      $W = 760; $H = 250; $padL = 36; $padB = 30; $padT = 12; $padR = 6;
      $pw = $W - $padL - $padR; $ph = $H - $padT - $padB;
      $max = max(1, max($data));
      $raw = $max / 4; $mag = pow(10, floor(log10(max(1, $raw))));
      $step = 1;
      foreach ([1, 2, 2.5, 5, 10] as $f) { if ($f * $mag >= $raw) { $step = max(1, (int)round($f * $mag)); break; } }
      $yMax = $step * (int)ceil($max / $step);
      $cw = $pw / max(1, count($data)); $bw = max(2, min(22, $cw * 0.62));
      $o = '<div class="card"><div class="card-h"><h2>' . h($title) . '</h2></div><div class="chart rp-chart" id="' . $id . '"><svg viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . h($title) . '"><g class="grid axis">';
      for ($v = 0; $v <= $yMax; $v += $step) { $y = $padT + $ph - $ph * $v / $yMax; $o .= '<line x1="' . $padL . '" x2="' . ($W - $padR) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/><text x="' . ($padL - 8) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . $v . '</text>'; }
      $o .= '</g>';
      $i = 0; $base = $padT + $ph;
      foreach ($data as $k => $v) {
          $x = $padL + $cw * $i + ($cw - $bw) / 2; $h = $ph * $v / $yMax; $r = min(4, $h, $bw / 2); $y = $base - $h;
          $o .= '<g class="col" data-tip="' . h($tipFn($k, $v)) . '"><rect class="hit" x="' . round($padL + $cw * $i, 1) . '" y="' . $padT . '" width="' . round($cw, 1) . '" height="' . $ph . '"/>';
          if ($h > 0) $o .= '<path class="bar" fill="' . $C1 . '" d="M' . round($x, 1) . ',' . $base . ' V' . round($y + $r, 1) . ' Q' . round($x, 1) . ',' . round($y, 1) . ' ' . round($x + $r, 1) . ',' . round($y, 1) . ' H' . round($x + $bw - $r, 1) . ' Q' . round($x + $bw, 1) . ',' . round($y, 1) . ' ' . round($x + $bw, 1) . ',' . round($y + $r, 1) . ' V' . $base . ' Z"/>';
          $o .= '</g>';
          if ($i % $every === 0) $o .= '<text class="axis-x" x="' . round($padL + $cw * $i + $cw / 2, 1) . '" y="' . ($H - 9) . '" text-anchor="middle">' . h($labelFn($k)) . '</text>';
          $i++;
      }
      return $o . '</svg><div class="tip"></div></div></div>';
  };
  $every = $days <= 14 ? 1 : ($days <= 31 ? 3 : ($days <= 62 ? 7 : 10));
  echo $chart('cDaily', 'ผู้รับบริการรายวัน', $series, function ($d) use ($TH_M) { $t = strtotime($d); return date('j', $t) . ' ' . $TH_M[(int)date('n', $t)]; },
      function ($d, $v) use ($dShort) { return $dShort($d) . ' · ' . $v . ' ราย'; }, $every);
  $hs = [];
  $hMin = $hours ? min(7, min(array_keys($hours))) : 7; $hMax = $hours ? max(17, max(array_keys($hours))) : 17;
  for ($hh = $hMin; $hh <= $hMax; $hh++) $hs[$hh] = isset($hours[$hh]) ? $hours[$hh] : 0;
  echo $chart('cHour', 'ช่วงเวลาที่มาก (เข้าคิวรายชั่วโมง รวมทุกวัน)', $hs, function ($h) { return sprintf('%02d', $h); },
      function ($h, $v) use ($daysWithData) { return sprintf('%02d:00–%02d:59', $h, $h) . ' · ' . $v . ' ราย (เฉลี่ย ' . round($v / max(1, $daysWithData), 1) . '/วัน)'; }, 1);
  ?>
</div>

<div class="card">
  <div class="card-h"><h2>แยกตามแผนก</h2><span class="muted">เวลาเป็นนาที · เฉลี่ยจากคิวที่ถูกเรียกแล้ว</span></div>
  <div class="tbl-wrap"><table class="table rp-table">
    <tr><th>แผนก</th><th class="r">คิว</th><th class="r">เสร็จสิ้น</th><th class="r">ข้าม</th><th class="r">ส่งต่อเข้า</th><th class="r">รอเฉลี่ย</th><th class="r">รอนานสุด</th><th class="r">บริการเฉลี่ย</th><th class="r">รอเกิน <?= thai_num($alertMin) ?></th></tr>
    <?php foreach ($byDept as $r): $dp = isset($deptMap[(int)$r['dept_id']]) ? $deptMap[(int)$r['dept_id']] : ['name' => 'แผนก #' . (int)$r['dept_id'], 'color' => '#94a3b8']; ?>
    <tr><td><span class="dot" style="background:<?= h($dp['color']) ?>"></span><?= h($dp['name']) ?></td><td class="r"><?= $n($r['n']) ?></td><td class="r"><?= $n($r['done']) ?></td><td class="r"><?= $n($r['skip']) ?></td><td class="r"><?= $n($r['transfers']) ?></td>
      <td class="r"><?= $m($r['avg_wait']) ?></td><td class="r"><?= $m($r['max_wait']) ?></td><td class="r"><?= $m($r['avg_serv']) ?></td><td class="r<?= (int)$r['late'] ? ' bad' : '' ?>"><?= $n($r['late']) ?></td></tr>
    <?php endforeach; ?>
  </table></div>
</div>

<div class="card">
  <div class="card-h"><h2>รายวัน</h2><span class="muted"><?= $n($daysWithData) ?> วันที่มีข้อมูล</span></div>
  <div class="tbl-wrap<?= $daysWithData > 14 ? ' tall' : '' ?>"><table class="table rp-table">
    <tr><th>วันที่</th><th class="r">ผู้รับบริการ</th><th class="r">คิว</th><th class="r">เสร็จสิ้น</th><th class="r">ข้าม</th><th class="r">ค้างไม่ปิด</th><th class="r">รอเฉลี่ย</th><th class="r">รอนานสุด</th><th class="r">บริการเฉลี่ย</th><th class="r">รอเกิน <?= thai_num($alertMin) ?></th></tr>
    <?php foreach ($daily as $r): ?>
    <tr><td><?= h($dShort($r['d'])) ?></td><td class="r"><b><?= $n($r['visits']) ?></b></td><td class="r"><?= $n($r['n']) ?></td><td class="r"><?= $n($r['done']) ?></td><td class="r"><?= $n($r['skip']) ?></td>
      <td class="r<?= (int)$r['open_'] ? ' bad' : '' ?>"><?= $n($r['open_']) ?></td><td class="r"><?= $m($r['avg_wait']) ?></td><td class="r"><?= $m($r['max_wait']) ?></td><td class="r"><?= $m($r['avg_serv']) ?></td><td class="r<?= (int)$r['late'] ? ' bad' : '' ?>"><?= $n($r['late']) ?></td></tr>
    <?php endforeach; ?>
    <tr class="sum"><td>รวม / เฉลี่ย</td><td class="r"><?= $n($tot['visits']) ?></td><td class="r"><?= $n($tot['n']) ?></td><td class="r"><?= $n($tot['done']) ?></td><td class="r"><?= $n($tot['skip']) ?></td><td class="r"><?= $n($tot['open_']) ?></td><td class="r"><?= $m($tot['avg_wait']) ?></td><td class="r"><?= $m($tot['max_wait']) ?></td><td class="r"><?= $m($tot['avg_serv']) ?></td><td class="r"><?= $n($tot['late']) ?></td></tr>
  </table></div>
  <p class="muted" style="font-size:12.5px;margin:10px 0 0">"ค้างไม่ปิด" = คิวที่สิ้นวันแล้วยังอยู่ในสถานะรอเรียก/กำลังบริการ (อาจถูกลืมเรียก หรือลืมกดเสร็จสิ้น) · "รอเกิน" ตั้งค่าได้ที่ ตั้งค่า → เวลาในคิว & รายงาน</p>
</div>
<?php endif; ?>
<p class="muted rp-print-foot">พิมพ์จาก <?= APP_TITLE ?> v<?= h(APP_VERSION) ?> · <?= h(app_settings()['unit_name']) ?> · <?= h(thai_date_full()) ?> <?= h(thai_num(date('H:i'))) ?> น.</p>

<script src="assets/js/thai-datepicker.js?v=<?= h(APP_VERSION) ?>"></script>
<script>
// ทูลทิปของกราฟ
[].forEach.call(document.querySelectorAll('.rp-chart'), function (box) {
  var tip = box.querySelector('.tip');
  box.addEventListener('mousemove', function (e) {
    var g = e.target.closest && e.target.closest('g.col');
    if (!g) { tip.classList.remove('show'); return; }
    var r = box.getBoundingClientRect();
    tip.textContent = g.getAttribute('data-tip');
    var x = e.clientX - r.left + 14, y = e.clientY - r.top - 40;
    if (x + tip.offsetWidth > r.width) x = e.clientX - r.left - tip.offsetWidth - 14;
    tip.style.left = x + 'px'; tip.style.top = Math.max(0, y) + 'px';
    tip.classList.add('show');
  });
  box.addEventListener('mouseleave', function () { tip.classList.remove('show'); });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
