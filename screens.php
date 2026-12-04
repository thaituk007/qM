<?php
$AUTH = 'admin';
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'จอแสดงผล';
$activeNav = 'screens';
$pdo = store();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = isset($_POST['act']) ? $_POST['act'] : '';
    $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
    if ($act === 'save') {
        $name = trim(mb_substr((string)$_POST['name'], 0, 80));
        $slug = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$_POST['slug']));
        $theme = $_POST['theme'] === 'light' ? 'light' : 'dark';
        $show = in_array($_POST['show_name'], ['full', 'mask', 'none'], true) ? $_POST['show_name'] : 'mask';
        $tts = max(0, min(2, (int)$_POST['tts']));
        $mtype = isset($_POST['media_type']) && in_array($_POST['media_type'], ['none', 'youtube', 'obs_cam', 'obs_stream', 'canva'], true) ? $_POST['media_type'] : 'youtube';
        $yurl = trim(mb_substr((string)$_POST['youtube_url'], 0, 300));
        $murl = trim(mb_substr((string)(isset($_POST['media_url']) ? $_POST['media_url'] : ''), 0, 500));
        $clabel = trim(mb_substr((string)(isset($_POST['cam_label']) ? $_POST['cam_label'] : ''), 0, 100));
        $cvBad = [];
        $cvList = canva_parse_list(isset($_POST['canva_urls']) ? $_POST['canva_urls'] : '', $mtype === 'canva', $cvBad);
        $cvText = implode("\n", $cvList);  // เก็บเป็นลิงก์ฝังมาตรฐาน บรรทัดละลิงก์
        $mint = in_array((int)(isset($_POST['media_interval']) ? $_POST['media_interval'] : 20), [10, 15, 20, 30, 45, 60, 120, 300], true) ? (int)$_POST['media_interval'] : 20;
        $vsound = !empty($_POST['video_sound']) ? 1 : 0;
        $vsize = in_array((int)(isset($_POST['video_size']) ? $_POST['video_size'] : 45), [35, 45, 55, 65], true) ? (int)$_POST['video_size'] : 45;
        $cf = [];
        foreach ((isset($_POST['cf']) && is_array($_POST['cf']) ? $_POST['cf'] : []) as $v) {
            $parts = explode('|', (string)$v, 2);
            $dp = count($parts) === 2 ? department((int)$parts[0]) : null;
            if ($dp && in_array($parts[1], dept_counters($dp), true)) {
                $cf[(string)(int)$parts[0]][] = $parts[1];
            }
        }
        $cfJson = $cf ? json_encode($cf, JSON_UNESCAPED_UNICODE) : '';
        $vvol = max(0, min(100, (int)(isset($_POST['video_volume']) ? $_POST['video_volume'] : 60)));
        $vg = 'female'; // ใช้เสียงผู้หญิงเท่านั้น
        $rows = max(1, min(10, (int)$_POST['waiting_rows']));
        $sqr = !empty($_POST['show_qr']) ? 1 : 0;
        $marquee = trim(mb_substr((string)$_POST['marquee'], 0, 500));
        $active = !empty($_POST['active']) ? 1 : 0;
        $depts = isset($_POST['depts']) && is_array($_POST['depts']) ? array_map('intval', $_POST['depts']) : [];
        if ($mtype === 'youtube' && $yurl === '') {
            $mtype = 'none';
        }
        if ($mtype === 'canva' && !$cvList) {
            $err = 'ลิงก์ Canva ไม่ถูกต้อง — ใน Canva กด แชร์ → ดูทั้งหมด → ฝัง (Embed) แล้วคัดลอก "ลิงก์ฝังอัจฉริยะ" หรือโค้ด HTML มาวาง' . ($cvBad ? ' (อ่านไม่ได้: ' . implode(', ', array_slice($cvBad, 0, 2)) . ')' : '');
        } elseif ($mtype === 'obs_stream' && !stream_parse($murl)) {
            $err = 'ลิงก์สตรีม OBS ไม่ถูกต้อง — ใช้ http(s)://… เช่น http://192.168.1.10:8889/obs (WebRTC) หรือ http://192.168.1.10:8888/obs/index.m3u8 (HLS)';
        } elseif ($yurl !== '' && !youtube_parse($yurl)) {
            $err = 'ลิงก์ YouTube ไม่ถูกต้อง — ใช้ลิงก์วิดีโอ (youtube.com/watch?v=… หรือ youtu.be/…) หรือเพลย์ลิสต์ (…list=…)';
        } elseif ($name === '' || $slug === '') {
            $err = 'กรุณาระบุชื่อจอและรหัสลิงก์ (a-z, 0-9)';
        } else {
            $dup = $pdo->prepare('SELECT COUNT(*) FROM screens WHERE slug = ? AND id <> ?');
            $dup->execute([$slug, $id]);
            if ($dup->fetchColumn()) {
                $err = 'รหัสลิงก์นี้ถูกใช้แล้ว';
            } else {
                tx_begin();
                if ($id) {
                    $pdo->prepare('UPDATE screens SET name=?, slug=?, theme=?, show_name=?, tts=?, voice_gender=?, waiting_rows=?, marquee=?, youtube_url=?, video_sound=?, video_volume=?, video_size=?, counter_filter=?, active=?, media_type=?, media_url=?, cam_label=?, canva_urls=?, media_interval=?, show_qr=? WHERE id=?')
                        ->execute([$name, $slug, $theme, $show, $tts, $vg, $rows, $marquee, $yurl, $vsound, $vvol, $vsize, $cfJson, $active, $mtype, $murl, $clabel, $cvText, $mint, $sqr, $id]);
                } else {
                    $pdo->prepare('INSERT INTO screens (name, slug, theme, show_name, tts, voice_gender, waiting_rows, marquee, youtube_url, video_sound, video_volume, video_size, counter_filter, active, media_type, media_url, cam_label, canva_urls, media_interval, show_qr) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$name, $slug, $theme, $show, $tts, $vg, $rows, $marquee, $yurl, $vsound, $vvol, $vsize, $cfJson, $active, $mtype, $murl, $clabel, $cvText, $mint, $sqr]);
                    $id = (int)$pdo->lastInsertId();
                }
                $pdo->prepare('DELETE FROM screen_depts WHERE screen_id = ?')->execute([$id]);
                $ins = $pdo->prepare('INSERT INTO screen_depts (screen_id, dept_id, sort) VALUES (?,?,?)');
                foreach ($depts as $i => $d) {
                    if (department($d)) {
                        $ins->execute([$id, $d, $i]);
                    }
                }
                tx_commit();
                $msg = 'บันทึกจอแสดงผลแล้ว';
            }
        }
    } elseif ($act === 'delete' && $id) {
        $pdo->prepare('DELETE FROM screens WHERE id = ?')->execute([$id]);
        $msg = 'ลบจอแล้ว';
    }
}
$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM screens WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$f = $edit ?: ['id' => 0, 'name' => '', 'slug' => '', 'theme' => 'dark', 'show_name' => 'mask', 'tts' => 1, 'voice_gender' => '', 'youtube_url' => '', 'video_sound' => 0, 'video_volume' => 60, 'video_size' => 45, 'counter_filter' => '', 'waiting_rows' => 4, 'marquee' => '', 'active' => 1, 'media_type' => 'youtube', 'media_url' => '', 'cam_label' => '', 'canva_urls' => '', 'media_interval' => 20, 'show_qr' => 0];
$sel = $f['id'] ? screen_dept_ids((int)$f['id']) : [];
$cfSel = screen_counter_filter($f);
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>จอแสดงผล</h1><p>สร้างได้หลายจอ แต่ละจอเลือกแผนกที่จะแสดงเอง เช่น จอหน้าห้องตรวจ จอหน้าห้องยา</p></div></div>
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<div class="grid" style="grid-template-columns:minmax(0,1.4fr) minmax(0,1fr)">
  <div class="card">
    <table class="table">
      <tr><th>จอ</th><th>แผนกที่แสดง</th><th>เสียง</th><th></th></tr>
      <?php foreach (screens() as $sc):
          $names = array_map(function ($i) { $d = department($i); return $d ? $d['name'] : ''; }, screen_dept_ids((int)$sc['id'])); ?>
      <tr>
        <td><b><?= h($sc['name']) ?></b><br><small class="muted">display.php?s=<?= h($sc['slug']) ?></small> <?= $sc['active'] ? '' : '<span class="badge">ปิด</span>' ?></td>
        <td><small><?= h(implode(', ', $names)) ?: '-' ?></small><?php $__cf = screen_counter_filter($sc); if ($__cf): ?><br><small class="muted">เฉพาะ: <?= h(implode(', ', call_user_func_array('array_merge', array_values($__cf)))) ?></small><?php endif; ?><?php $__m = screen_media($sc); if ($__m): ?><br><span class="badge warn"><?= ['youtube' => '▶ YouTube', 'cam' => '🎥 OBS กล้องเสมือน', 'stream' => '📡 OBS สตรีม', 'canva' => '🎨 Canva'][$__m['type']] ?> <?= (int)$sc['video_size'] ?>% · <?= $__m['type'] === 'canva' ? count($__m['urls']) . ' งาน' . (count($__m['urls']) > 1 ? ' · สลับทุก ' . (int)$__m['sec'] . ' วิ' : '') : ($sc['video_sound'] && $__m['type'] !== 'cam' ? '🔊 ' . (int)$sc['video_volume'] . '%' : '🔇') ?></span><?php endif; ?></td>
        <td><?= ['ปิด', 'เปิด', 'เปิด+ชื่อ'][(int)$sc['tts']] ?><?= (int)$sc['tts'] ? ' · หญิง' : '' ?></td>
        <td style="text-align:right;white-space:nowrap">
          <a class="btn sm" target="_blank" href="display.php?s=<?= h(urlencode($sc['slug'])) ?>">เปิด ↗</a>
          <a class="btn sm ghost" href="?edit=<?= (int)$sc['id'] ?>">แก้ไข</a>
          <form method="post" style="display:inline" data-confirm="ลบจอแสดงผลนี้? ลิงก์จอเดิมจะเปิดไม่ได้" data-confirm-title="ลบจอแสดงผล" data-confirm-ok="ลบจอ"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$sc['id'] ?>"><button class="btn sm danger">ลบ</button></form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
    <h2><?= $f['id'] ? 'แก้ไขจอ' : 'เพิ่มจอใหม่' ?></h2>
    <div class="row">
      <div class="field" style="flex:2"><label>ชื่อจอ</label><input type="text" name="name" value="<?= h($f['name']) ?>" placeholder="เช่น จอหน้าห้องยา" required></div>
      <div class="field"><label>รหัสลิงก์</label><input type="text" name="slug" value="<?= h($f['slug']) ?>" placeholder="pharmacy" required></div>
    </div>
    <div class="field"><label>แผนกที่แสดงบนจอนี้</label>
      <?php foreach (departments() as $d): $did = (string)(int)$d['id']; ?>
      <label class="check"><input type="checkbox" name="depts[]" value="<?= (int)$d['id'] ?>" <?= in_array((int)$d['id'], $sel, true) ? 'checked' : '' ?>><span class="dot" style="background:<?= h($d['color']) ?>"></span><?= h($d['name']) ?></label>
      <?php if (count(dept_counters($d)) > 1): ?>
      <div class="cf-row">เฉพาะช่อง:
        <?php foreach (dept_counters($d) as $c): ?>
        <label class="check"><input type="checkbox" name="cf[]" value="<?= h($did . '|' . $c) ?>" <?= isset($cfSel[$did]) && in_array($c, $cfSel[$did], true) ? 'checked' : '' ?>><?= h($c) ?></label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php endforeach; ?>
      <small class="muted">ไม่ติ๊ก "เฉพาะช่อง" = แสดงทุกช่องของแผนกนั้น · ติ๊กไว้ = จอนี้แสดงและประกาศเฉพาะช่องที่เลือก (เช่น จอหน้าห้องตรวจ 1)</small>
    </div>
    <div class="row">
      <div class="field"><label>ธีม</label><select name="theme"><option value="dark" <?= $f['theme'] === 'dark' ? 'selected' : '' ?>>มืด (ถนอมสายตา)</option><option value="light" <?= $f['theme'] === 'light' ? 'selected' : '' ?>>สว่าง</option></select></div>
      <div class="field"><label>แสดงชื่อผู้รับบริการ</label><select name="show_name">
        <option value="mask" <?= $f['show_name'] === 'mask' ? 'selected' : '' ?>>ปิดนามสกุล (สมชาย ใ***)</option>
        <option value="full" <?= $f['show_name'] === 'full' ? 'selected' : '' ?>>แสดงเต็ม</option>
        <option value="none" <?= $f['show_name'] === 'none' ? 'selected' : '' ?>>ไม่แสดง (เลขคิวอย่างเดียว)</option></select></div>
    </div>
    <div class="row">
      <div class="field"><label>เสียงเรียกคิว</label><select name="tts">
        <option value="1" <?= (int)$f['tts'] === 1 ? 'selected' : '' ?>>เปิด — อ่านเลขคิว + ช่องบริการ</option>
        <option value="2" <?= (int)$f['tts'] === 2 ? 'selected' : '' ?>>เปิด — อ่านชื่อด้วย</option>
        <option value="0" <?= (int)$f['tts'] === 0 ? 'selected' : '' ?>>ปิดเสียง</option></select></div>
      <div class="field"><label>เสียงผู้ประกาศ</label><div style="padding-top:8px"><span class="badge ok">เสียงผู้หญิง</span> <span class="muted">…ค่ะ</span></div></div>
    </div>
    <div class="row">
      <div class="field"><label>จำนวนคิวถัดไปที่แสดง</label><input type="number" name="waiting_rows" min="1" max="10" value="<?= (int)$f['waiting_rows'] ?>">
        <label class="check" style="margin-top:8px"><input type="checkbox" name="show_qr" value="1" <?= !empty($f['show_qr']) ? 'checked' : '' ?>> แสดง QR "ตรวจสอบคิว" มุมจอ</label></div>
    </div>
<?php $__mt = $f['media_type'] === 'youtube' && trim($f['youtube_url']) === '' && $f['id'] ? 'none' : $f['media_type']; ?>
    <div class="field"><label>สื่อบนจอ (วิดีโอด้านซ้าย คิวด้านขวา)</label>
      <div class="src-pick media-pick">
        <label><input type="radio" name="media_type" value="none" <?= $__mt === 'none' ? 'checked' : '' ?>><span><b>ไม่มี</b><small>แสดงคิวเต็มจอ</small></span></label>
        <label><input type="radio" name="media_type" value="youtube" <?= $__mt === 'youtube' ? 'checked' : '' ?>><span><b>▶ YouTube</b><small>วิดีโอ / เพลย์ลิสต์ / ไลฟ์</small></span></label>
        <label><input type="radio" name="media_type" value="obs_cam" <?= $__mt === 'obs_cam' ? 'checked' : '' ?>><span><b>🎥 OBS Virtual Camera</b><small>OBS อยู่เครื่องเดียวกับจอ · การ์ดจับภาพ</small></span></label>
        <label><input type="radio" name="media_type" value="obs_stream" <?= $__mt === 'obs_stream' ? 'checked' : '' ?>><span><b>📡 สตรีมจาก OBS</b><small>ผ่านวงแลน · WebRTC (WHEP) / HLS</small></span></label>
        <label><input type="radio" name="media_type" value="canva" <?= $__mt === 'canva' ? 'checked' : '' ?>><span><b>🎨 Canva</b><small>โปสเตอร์ · สไลด์ · ประชาสัมพันธ์ (หลายงาน สลับอัตโนมัติ)</small></span></label>
      </div>
    </div>
    <div class="field" data-media="youtube"><label>ลิงก์ YouTube</label>
      <input type="text" name="youtube_url" value="<?= h($f['youtube_url']) ?>" placeholder="https://www.youtube.com/watch?v=… หรือ ลิงก์เพลย์ลิสต์">
      <small class="muted">เล่นวนอัตโนมัติ · ตอนประกาศเรียกคิว วิดีโอจะปิดเสียงชั่วคราว</small>
    </div>
    <div class="field" data-media="obs_cam"><label>ชื่ออุปกรณ์กล้อง</label>
      <input type="text" name="cam_label" value="<?= h($f['cam_label']) ?>" placeholder="OBS Virtual Camera">
      <small class="muted">ใน OBS กด <b>Start Virtual Camera</b> · จอจะหากล้องที่มีชื่อนี้ (เว้นว่าง = OBS Virtual Camera · ใส่ชื่อการ์ดจับภาพได้ เช่น USB Video) · เบราว์เซอร์อนุญาตกล้องเฉพาะ https / localhost — ถ้าเปิดจอด้วย http://IP ให้เปิด Chrome/Edge ด้วย <code>--unsafely-treat-insecure-origin-as-secure=http://IP-เซิร์ฟเวอร์</code> (ดู README) · ภาพจากกล้องเสมือนไม่มีเสียง</small>
    </div>
    <div class="field" data-media="obs_stream"><label>ลิงก์สตรีม</label>
      <input type="text" name="media_url" value="<?= h($f['media_url']) ?>" placeholder="http://192.168.1.10:8889/obs  หรือ  http://192.168.1.10:8888/obs/index.m3u8">
      <small class="muted">ใช้คู่กับเซิร์ฟเวอร์สตรีม MediaMTX (ฟรี) ในวงแลน · OBS ส่งสัญญาณแบบ WHIP หรือ RTMP · <b>WebRTC</b> (พอร์ต 8889) หน่วง &lt; 1 วินาที · <b>HLS</b> (.m3u8 พอร์ต 8888) หน่วง 3–8 วินาทีแต่ทนเน็ตกระตุก · สัญญาณหลุดจะต่อใหม่อัตโนมัติ</small>
    </div>
    <div class="field" data-media="canva"><label>ลิงก์ Canva (บรรทัดละ 1 งาน)</label>
      <textarea name="canva_urls" rows="4" placeholder="https://www.canva.com/design/DAG…/…/view?embed&#10;วางลิงก์ฝังหรือโค้ด HTML จาก Canva ได้หลายงาน"><?= h($f['canva_urls']) ?></textarea>
      <div class="row" style="margin-top:8px;align-items:center;gap:12px">
        <label style="margin:0;font-weight:400">สลับงานทุก</label>
        <select name="media_interval" style="width:auto"><?php foreach ([10, 15, 20, 30, 45, 60, 120, 300] as $sv): ?><option value="<?= $sv ?>" <?= (int)$f['media_interval'] === $sv ? 'selected' : '' ?>><?= $sv < 60 ? $sv . ' วินาที' : ($sv / 60) . ' นาที' ?></option><?php endforeach; ?></select>
        <small class="muted">(ใช้เมื่อใส่มากกว่า 1 งาน)</small>
      </div>
      <small class="muted">ใน Canva: <b>แชร์ → ดูทั้งหมด → ฝัง (Embed)</b> → ยืนยันให้เป็นสาธารณะ → คัดลอก "ลิงก์ฝังอัจฉริยะ" หรือ "โค้ด HTML" มาวาง (ลิงก์ <code>…/view</code> และ canva.link ก็ได้ ระบบแปลงให้) · แก้งานใน Canva แล้วจอเปลี่ยนตามเอง · ถ้าเป็นสไลด์หลายหน้า ให้กด "คัดลอกลิงก์ไปยังหน้านี้" ทีละหน้าแล้ววางคนละบรรทัด เพื่อให้จอสลับหน้าอัตโนมัติ · เครื่องที่ต่อจอต้องออกอินเทอร์เน็ตได้</small>
    </div>
    <div class="field" data-media="youtube obs_cam obs_stream canva"><label>ขนาดและเสียง</label>
      <div class="row" style="margin-top:8px;align-items:center;gap:14px">
        <label style="margin:0;font-weight:400">ขนาดวิดีโอ</label>
        <?php foreach ([35 => 'เล็ก', 45 => 'กลาง', 55 => 'ใหญ่', 65 => 'ใหญ่มาก'] as $vs => $vl): ?>
        <label class="check"><input type="radio" name="video_size" value="<?= $vs ?>" <?= (int)$f['video_size'] === $vs ? 'checked' : '' ?>> <?= $vl ?> <span class="muted">(<?= $vs ?>%)</span></label>
        <?php endforeach; ?>
      </div>
      <div class="row" style="margin-top:6px;align-items:center;gap:14px">
        <label class="check"><input type="checkbox" name="video_sound" value="1" <?= !empty($f['video_sound']) ? 'checked' : '' ?>> เปิดเสียงวิดีโอ</label>
        <label style="margin:0;font-weight:400;display:flex;align-items:center;gap:8px;flex:1">ระดับเสียง
          <input type="range" name="video_volume" min="0" max="100" step="5" value="<?= (int)$f['video_volume'] ?>" style="flex:1" oninput="this.nextElementSibling.textContent=this.value+'%'">
          <b style="min-width:44px"><?= (int)$f['video_volume'] ?>%</b></label>
      </div>
      <small class="muted">บันทึกแล้วจอปรับเสียงตามทันที · ปรับที่ตัวจอได้ด้วยปุ่ม − / + (ขยับเมาส์หรือแตะจอให้ปุ่มขึ้น) หรือคีย์บอร์ด ↑ ↓ และ M = ปิด/เปิดเสียง</small>
    </div>
    <script>
(function () {
  function sync() {
    var v = (document.querySelector('[name=media_type]:checked') || {}).value || 'none';
    [].forEach.call(document.querySelectorAll('[data-media]'), function (el) {
      el.style.display = el.getAttribute('data-media').split(' ').indexOf(v) >= 0 ? '' : 'none';
    });
  }
  [].forEach.call(document.querySelectorAll('[name=media_type]'), function (r) { r.addEventListener('change', sync); });
  sync();
})();
</script>
    <div class="field"><label>ข้อความวิ่ง</label><textarea name="marquee" rows="2"><?= h($f['marquee']) ?></textarea></div>
    <label class="check field"><input type="checkbox" name="active" value="1" <?= $f['active'] ? 'checked' : '' ?>> เปิดใช้งาน</label>
    <div class="row"><button class="btn">บันทึก</button><?php if ($f['id']): ?><a class="btn ghost" href="screens.php">ยกเลิก</a><?php endif; ?></div>
  </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
