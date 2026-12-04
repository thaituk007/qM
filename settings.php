<?php
$AUTH = 'admin';
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ticket_print.php';
$pageTitle = 'ตั้งค่า';
$activeNav = 'settings';
$pdo = store();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = isset($_POST['act']) ? $_POST['act'] : '';
    if ($act === 'app') {
        $a = app_settings();
        $a['unit_name'] = trim(mb_substr((string)$_POST['unit_name'], 0, 120));
        $a['hospcode'] = preg_replace('/\D/', '', (string)$_POST['hospcode']);
        $a['auto_sync_sec'] = max(3, min(3600, (int)$_POST['auto_sync_sec']));
        $a['intake_label_digits'] = max(2, min(4, (int)$_POST['intake_label_digits']));
        $a['voice_rate'] = max(0.5, min(1.5, (float)$_POST['voice_rate']));
        $a['voice_repeat'] = max(1, min(3, (int)$_POST['voice_repeat']));
        $a['voice_name'] = trim(mb_substr((string)$_POST['voice_name'], 0, 120));
        $a['voice_gender'] = 'female'; // ใช้เสียงผู้หญิงเท่านั้น (v1.3.1)
        $a['thai_digits'] = !empty($_POST['thai_digits']);
        $a['dedupe_hn'] = !empty($_POST['dedupe_hn']);
        $a['dedupe_name'] = !empty($_POST['dedupe_name']);
        $a['voice_engine'] = $_POST['voice_engine'] === 'browser' ? 'browser' : 'google';
        $a['tts_proxy'] = preg_replace('/[^A-Za-z0-9.:\/_@-]/', '', (string)$_POST['tts_proxy']);
        setting_set('app', $a);
        $msg = 'บันทึกการตั้งค่าแล้ว';
    } elseif ($act === 'timing') {
        $a = app_settings();
        $a['wait_warn_min'] = max(1, min(600, (int)$_POST['wait_warn_min']));
        $a['wait_alert_min'] = max($a['wait_warn_min'] + 1, min(720, (int)$_POST['wait_alert_min']));
        $a['serve_alert_min'] = max(1, min(600, (int)$_POST['serve_alert_min']));
        $kd = (int)$_POST['report_keep_days'];
        $a['report_keep_days'] = array_key_exists($kd, report_keep_options()) ? $kd : 90;
        setting_set('app', $a);
        setting_set('last_purge', '');  // ใช้ระยะเก็บใหม่ตั้งแต่ครั้งถัดไป
        $msg = 'บันทึกการแจ้งเตือนเวลาในคิว และระยะเก็บรายงานแล้ว';
    } elseif ($act === 'db') {
        $old = source_config();
        $db = [
            'host' => trim($_POST['host']), 'port' => (int)$_POST['port'] ?: 3306, 'dbname' => trim($_POST['dbname']),
            'user' => trim($_POST['user']), 'password' => $_POST['password'] !== '' ? (string)$_POST['password'] : $old['password'],
            'charset' => isset(charset_options()[$_POST['charset']]) ? $_POST['charset'] : 'utf8',
        ];
        $db['dbname'] = ident($db['dbname']);
        setting_set('source_db', $db);
        $type = in_array($_POST['source_type'], ['mypcu', 'jhcis', 'hosxp', 'custom'], true) ? $_POST['source_type'] : 'mypcu';
        setting_set('source_type', $type);
        setting_set('map_name2_done', true);
        $map = [];
        foreach (default_table_map() as $t => $cols) {
            foreach ($cols as $k => $_) {
                // เก็บทุกช่อง (ช่องว่าง = ไม่ใช้คอลัมน์นั้น) — ตาราง/คอลัมน์หลักต้องมีค่า
                $map[$t][$k] = ident((string)(isset($_POST['map'][$t][$k]) ? $_POST['map'][$t][$k] : ''));
            }
        }
        foreach ([['service', 'table'], ['service', 'seq'], ['service', 'pid'], ['service', 'date'], ['person', 'table'], ['person', 'pid']] as $req) {
            if ($map[$req[0]][$req[1]] === '') {
                unset($map[$req[0]][$req[1]]); // ว่าง -> ใช้ค่าเริ่มต้นของระบบที่เลือก
            }
        }
        setting_set('table_map', $map);
        $msg = 'บันทึกการเชื่อมต่อ ' . source_label() . ' แล้ว';
    } elseif ($act === 'ticket') {
        $p = isset(paper_presets()[$_POST['paper']]) ? $_POST['paper'] : 'roll80';
        setting_set('ticket', [
            'paper' => $p,
            'width' => max(30, min(300, (int)$_POST['width'])),
            'height' => max(0, min(500, (int)$_POST['height'])),
            'margin' => max(0, min(20, (int)$_POST['margin'])),
            'font_scale' => max(50, min(200, (int)$_POST['font_scale'])),
            'header' => trim(mb_substr((string)$_POST['header'], 0, 120)),
            'footer' => trim(mb_substr((string)$_POST['footer'], 0, 300)),
            'show_name' => in_array($_POST['show_name'], ['full', 'mask', 'none'], true) ? $_POST['show_name'] : 'mask',
            'show_hn' => !empty($_POST['show_hn']),
            'show_waiting' => !empty($_POST['show_waiting']),
            'auto_walkin' => !empty($_POST['auto_walkin']),
            'auto_transfer' => false, // ส่งต่อแผนก ไม่พิมพ์บัตรคิว (v1.3.1)
            'copies' => max(1, min(3, (int)$_POST['copies'])),
            'show_qr' => !empty($_POST['show_qr']),
            'qr_mode' => isset($_POST['qr_mode']) && in_array($_POST['qr_mode'], ['text', 'link', 'both'], true) ? $_POST['qr_mode'] : 'text',
        ]);
        $a = app_settings();
        $pu = trim((string)(isset($_POST['public_url']) ? $_POST['public_url'] : ''));
        if ($pu !== '' && !preg_match('#^https?://[A-Za-z0-9.:\[\]-]+(/[A-Za-z0-9._~/-]*)?$#', $pu)) {
            $err = 'ลิงก์สำหรับ QR ไม่ถูกต้อง — ตัวอย่าง http://192.168.1.10/mq';
        } else {
            $a['public_url'] = rtrim($pu, '/');
            setting_set('app', $a);
        }
        $msg = 'บันทึกการตั้งค่าบัตรคิวแล้ว';
    } elseif ($act === 'user_add') {
        $u = trim((string)$_POST['username']);
        if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $u) || strlen((string)$_POST['password']) < 8) {
            $err = 'ชื่อผู้ใช้ a-z 0-9 _ . - (3-32 ตัว) และรหัสผ่านอย่างน้อย 8 ตัว';
        } else {
            try {
                user_create($u, (string)$_POST['password'], trim((string)$_POST['display_name']) ?: $u, !empty($_POST['is_admin']));
                $msg = 'เพิ่มผู้ใช้แล้ว';
            } catch (PDOException $e) {
                $err = 'ชื่อผู้ใช้นี้มีอยู่แล้ว';
            }
        }
    } elseif ($act === 'user_del') {
        $id = (int)$_POST['id'];
        if ($id === (int)current_user()['id']) {
            $err = 'ลบบัญชีตัวเองไม่ได้';
        } else {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            $msg = 'ลบผู้ใช้แล้ว';
        }
    } elseif ($act === 'user_pass') {
        if (strlen((string)$_POST['password']) < 8) {
            $err = 'รหัสผ่านอย่างน้อย 8 ตัว';
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash((string)$_POST['password'], PASSWORD_DEFAULT), (int)$_POST['id']]);
            $msg = 'เปลี่ยนรหัสผ่านแล้ว';
        }
    } elseif ($act === 'reset_today') {
        tx_begin();
        foreach (['tickets', 'imported', 'label_seq'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE qdate = ?")->execute([today()]);
        }
        $pdo->prepare('DELETE FROM calls WHERE created_at >= ?')->execute([today() . ' 00:00:00']);
        tx_commit();
        setting_set('last_sync_ts', 0);
        $msg = 'ล้างคิววันนี้แล้ว (จะดึงจากฐานต้นทางใหม่ในรอบถัดไป)';
    }
}
$a = app_settings();
$db = source_config();
$map = table_map();
$stype = source_type();
$tkc = ticket_settings();
list($tkW, $tkH) = ticket_paper_size($tkc);
$users = $pdo->query('SELECT id, username, display_name, is_admin, created_at FROM users ORDER BY id')->fetchAll();
$mapLabels = [
    'service' => ['table' => 'ตาราง', 'seq' => 'เลขครั้งบริการ (SEQ/visitno)', 'pid' => 'PID', 'hn' => 'HN', 'date' => 'วันที่รับบริการ', 'time' => 'เวลารับบริการ', 'hospcode' => 'HOSPCODE', 'clinic' => 'รหัสคลินิก/แผนก'],
    'person' => ['table' => 'ตาราง', 'pid' => 'PID', 'prename' => 'คำนำหน้า', 'name' => 'ชื่อ', 'lname' => 'นามสกุล', 'hospcode' => 'HOSPCODE'],
];
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>ตั้งค่า</h1><p>หน่วยบริการ เสียงเรียกคิว การเชื่อมต่อฐานข้อมูล (MyPCU / JHCIS / HOSxP PCU) และผู้ใช้งาน</p></div></div>
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>

<div class="grid g2">
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="act" value="app">
    <h2>หน่วยบริการ &amp; เสียงเรียกคิว</h2>
    <div class="row">
      <div class="field" style="flex:2"><label>ชื่อหน่วยบริการ</label><input type="text" name="unit_name" value="<?= h($a['unit_name']) ?>"></div>
      <div class="field"><label>HOSPCODE</label><input type="text" name="hospcode" value="<?= h($a['hospcode']) ?>" placeholder="ไม่บังคับ"></div>
    </div>
    <div class="row">
      <div class="field"><label>ดึงคิวจากฐานต้นทางทุก (วินาที)</label><input type="number" name="auto_sync_sec" min="3" value="<?= (int)$a['auto_sync_sec'] ?>"><small class="muted">แนะนำ 3–5 วินาที · ดึงเฉพาะรายใหม่ ไม่หนักฐานต้นทาง<?php $ms = setting_get('last_sync_ms', null); if ($ms !== null): ?> · รอบล่าสุดใช้เวลา <?= thai_num((int)$ms) ?> มิลลิวินาที<?php endif; ?></small></div>
      <div class="field"><label>จำนวนหลักเลขคิว</label><select name="intake_label_digits"><?php foreach ([2, 3, 4] as $n): ?><option <?= (int)$a['intake_label_digits'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label>ป้องกันการออกคิวซ้ำในวันเดียวกัน</label>
      <div class="row" style="gap:18px">
        <label class="check"><input type="checkbox" name="dedupe_hn" value="1" <?= !empty($a['dedupe_hn']) ? 'checked' : '' ?>> HN เดียวกัน</label>
        <label class="check"><input type="checkbox" name="dedupe_name" value="1" <?= !empty($a['dedupe_name']) ? 'checked' : '' ?>> ชื่อ-นามสกุลเดียวกัน</label>
      </div>
      <small class="muted">ดึงจากฐานต้นทาง: ข้ามรายการซ้ำอัตโนมัติ (ใช้คิวเดิม) · เพิ่มคิวเอง: แจ้งเตือนพร้อมเลขคิวเดิม และเลือก "ออกคิวใหม่อยู่ดี" ได้ · ชื่อเทียบโดยไม่สนคำนำหน้า/ช่องว่าง</small>
    </div>
    <div class="field"><label>รูปแบบวันที่และเวลา</label>
      <label class="check"><input type="checkbox" name="thai_digits" value="1" <?= !empty($a['thai_digits']) ? 'checked' : '' ?>> ใช้เลขไทย <span class="muted">(วันพุธที่ ๒ ธันวาคม พ.ศ. ๒๕๖๙ เวลา ๐๘:๕๑ น.)</span></label>
    </div>
    <div class="row">
      <div class="field"><label>ความเร็วเสียง</label><input type="number" step="0.05" min="0.5" max="1.5" name="voice_rate" id="vRate" value="<?= h($a['voice_rate']) ?>"></div>
      <div class="field"><label>พูดซ้ำ (รอบ)</label><select name="voice_repeat"><?php foreach ([1, 2, 3] as $n): ?><option <?= (int)$a['voice_repeat'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label>เสียงผู้ประกาศ</label>
      <div><span class="badge ok">เสียงผู้หญิง</span> <span class="muted">ลงท้าย "…ค่ะ" ทุกจอ</span></div>
    </div>
    <div class="field"><label>แหล่งเสียงผู้หญิง</label>
      <label class="check"><input type="radio" name="voice_engine" value="google" <?= $a['voice_engine'] !== 'browser' ? 'checked' : '' ?>> เสียง Google ภาษาไทย ผ่านเซิร์ฟเวอร์ <span class="badge ok">แนะนำ</span></label>
      <small class="muted" style="margin:-2px 0 6px 26px">เสียงผู้หญิงไทยชัดเจน เหมือนกันทุกจอไม่ว่าใช้เบราว์เซอร์อะไร · เซิร์ฟเวอร์ต้องออกอินเทอร์เน็ตได้ (ดึงครั้งแรกแล้วเก็บแคชไว้) · ถ้าดึงไม่ได้จะใช้เสียงในเบราว์เซอร์แทน</small>
      <label class="check"><input type="radio" name="voice_engine" value="browser" <?= $a['voice_engine'] === 'browser' ? 'checked' : '' ?>> เสียงในเบราว์เซอร์ของเครื่องจอ</label>
      <div class="row" style="margin-top:8px;align-items:center">
        <button type="button" class="btn ghost sm" id="btnGoogle">🔊 ทดสอบเสียง Google</button>
        <span id="googleInfo" class="muted" style="font-size:13px"></span>
      </div>
    </div>
    <div class="field"><label>Proxy ออกอินเทอร์เน็ตของเซิร์ฟเวอร์ (ถ้ามี)</label><input type="text" name="tts_proxy" value="<?= h($a['tts_proxy']) ?>" placeholder="เช่น 10.0.0.1:3128 — เว้นว่างถ้าออกเน็ตได้ตรง"></div>
    <div class="field"><label>เลือกเสียงเฉพาะ (ไม่บังคับ)</label>
      <select name="voice_name" id="vName"><option value="">อัตโนมัติ (เสียงผู้หญิงที่ดีที่สุด)</option>
        <?php if ($a['voice_name']): ?><option value="<?= h($a['voice_name']) ?>" selected><?= h($a['voice_name']) ?></option><?php endif; ?></select>
      <small class="muted" id="vInfo">รายการเสียงมาจากเบราว์เซอร์ของเครื่องนี้ — ควรตั้งค่าจากเครื่องที่ต่อจอจริง</small>
    </div>
    <div class="row"><button class="btn">บันทึก</button><button type="button" class="btn ghost" data-test="female">🔊 ทดสอบเสียงในเบราว์เซอร์</button></div>
  </form>

  <form class="card" method="post" autocomplete="off" id="dbForm">
    <?= csrf_field() ?><input type="hidden" name="act" value="db">
    <h2>ฐานข้อมูลต้นทาง</h2>
    <div class="field"><label>ระบบที่ใช้</label>
      <div class="src-pick">
        <?php foreach (['mypcu' => ['MyPCU', 'm_service + m_person'], 'jhcis' => ['JHCIS', 'visit + person · พอร์ต 3333'], 'hosxp' => ['HOSxP PCU', 'ovst + patient'], 'custom' => ['กำหนดเอง', 'เลือกฐาน/ตาราง/คอลัมน์เอง']] as $k => $v): ?>
        <label><input type="radio" name="source_type" value="<?= $k ?>" <?= $stype === $k ? 'checked' : '' ?>><span><b><?= $v[0] ?></b><small><?= $v[1] ?></small></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="row">
      <div class="field" style="flex:2"><label>Host / IP</label><input type="text" name="host" value="<?= h($db['host']) ?>" placeholder="เช่น 192.168.1.25"></div>
      <div class="field"><label>Port</label><input type="number" name="port" value="<?= (int)$db['port'] ?>"></div>
      <div class="field"><label>Charset</label><select name="charset"><?php foreach (charset_options() as $cs => $csl): ?><option value="<?= $cs ?>" <?= $db['charset'] === $cs ? 'selected' : '' ?>><?= h($csl) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="row">
      <div class="field"><label>ผู้ใช้</label><input type="text" name="user" value="<?= h($db['user']) ?>"></div>
      <div class="field"><label>รหัสผ่าน</label><input type="password" name="password" placeholder="<?= $db['password'] !== '' ? 'เว้นว่าง = ใช้รหัสเดิม' : '' ?>"></div>
    </div>
    <div class="row">
      <div class="field" style="flex:2"><label>ฐานข้อมูล</label><input type="text" name="dbname" list="dlDb" value="<?= h($db['dbname']) ?>" placeholder="เช่น mypcu / jhcisdb / hos"></div>
      <div class="field" style="flex:none;min-width:0"><button type="button" class="btn ghost" id="btnSchema" style="height:44px">🔍 โหลดรายชื่อ</button></div>
    </div>
    <div id="schemaInfo" class="muted" style="font-size:13px;margin:-6px 0 10px"></div>
    <datalist id="dlDb"></datalist><datalist id="dlTables"></datalist><datalist id="dlCol_service"></datalist><datalist id="dlCol_person"></datalist>
    <details id="mapBox" <?= $stype === 'custom' ? 'open' : '' ?>>
      <summary style="cursor:pointer;font-weight:500;margin-bottom:10px">ตาราง / คอลัมน์ที่ใช้ <span class="muted" style="font-weight:400">(คลิกช่องเพื่อเลือกจากฐานจริง)</span></summary>
      <?php foreach ($mapLabels as $t => $cols): ?>
      <p style="margin:6px 0"><b><?= $t === 'service' ? 'ตารางการมารับบริการ (คิววันนี้)' : 'ตารางข้อมูลบุคคล (ชื่อ-สกุล)' ?></b></p>
      <div class="row">
        <?php foreach ($cols as $k => $lbl): ?>
        <div class="field" style="min-width:110px"><label style="font-size:12.5px"><?= h($lbl) ?></label><input type="text" name="map[<?= $t ?>][<?= $k ?>]" data-map="<?= $t ?>.<?= $k ?>" list="<?= $k === 'table' ? 'dlTables' : 'dlCol_' . $t ?>" value="<?= h($map[$t][$k]) ?>"<?= in_array($k, ['hn', 'time', 'hospcode', 'clinic', 'prename'], true) ? ' placeholder="ว่าง = ไม่ใช้"' : '' ?>></div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </details>
    <div class="row" style="margin-top:8px"><button class="btn">บันทึก</button><button type="button" class="btn ghost" id="btnTestDb">ทดสอบ &amp; ดูตัวอย่างวันนี้</button></div>
    <div id="dbResult" style="margin-top:12px"></div>
  </form>
</div>

<form class="card" method="post" id="tkForm" style="margin-top:16px">
  <?= csrf_field() ?><input type="hidden" name="act" value="ticket">
  <h2>บัตรคิว (พิมพ์)</h2>
  <div class="grid" style="grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);align-items:start">
    <div>
      <div class="row">
        <div class="field" style="flex:2"><label>ขนาดกระดาษ</label>
          <select name="paper" id="tkPaper"><?php foreach (paper_presets() as $k => $pp): ?><option value="<?= $k ?>" data-w="<?= $pp['w'] ?>" data-h="<?= $pp['h'] ?>" <?= $tkc['paper'] === $k ? 'selected' : '' ?>><?= h($pp['label']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>กว้าง (มม.)</label><input type="number" name="width" min="30" max="300" value="<?= (int)$tkW ?>"></div>
        <div class="field"><label>สูง (มม.)</label><input type="number" name="height" min="0" max="500" value="<?= (int)$tkH ?>" title="0 = กระดาษม้วน สูงพอดีเนื้อหา"></div>
      </div>
      <div class="row">
        <div class="field"><label>ขอบกระดาษ (มม.)</label><input type="number" name="margin" min="0" max="20" value="<?= (int)$tkc['margin'] ?>"></div>
        <div class="field"><label>ขนาดตัวอักษร (%)</label><input type="number" name="font_scale" min="50" max="200" step="5" value="<?= (int)$tkc['font_scale'] ?>"></div>
        <div class="field"><label>จำนวนสำเนา</label><select name="copies"><?php foreach ([1, 2, 3] as $n): ?><option <?= (int)$tkc['copies'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
      </div>
      <small class="muted" style="display:block;margin:-6px 0 12px">สูง 0 = กระดาษม้วน (ตัดพอดีเนื้อหา) · ขนาดที่เลือกต้องตรงกับขนาดกระดาษในไดรเวอร์เครื่องพิมพ์</small>
      <div class="field"><label>หัวบัตร</label><input type="text" name="header" value="<?= h($tkc['header']) ?>" placeholder="เว้นว่าง = ใช้ชื่อหน่วยบริการ"></div>
      <div class="field"><label>ข้อความท้ายบัตร</label><textarea name="footer" rows="2"><?= h($tkc['footer']) ?></textarea></div>
      <div class="row">
        <div class="field"><label>ชื่อบนบัตร</label><select name="show_name">
          <option value="mask" <?= $tkc['show_name'] === 'mask' ? 'selected' : '' ?>>ปิดนามสกุล</option>
          <option value="full" <?= $tkc['show_name'] === 'full' ? 'selected' : '' ?>>แสดงเต็ม</option>
          <option value="none" <?= $tkc['show_name'] === 'none' ? 'selected' : '' ?>>ไม่แสดง</option></select></div>
        <div class="field" style="padding-top:26px"><label class="check"><input type="checkbox" name="show_hn" value="1" <?= !empty($tkc['show_hn']) ? 'checked' : '' ?>> แสดง HN</label>
          <label class="check"><input type="checkbox" name="show_waiting" value="1" <?= !empty($tkc['show_waiting']) ? 'checked' : '' ?>> แสดงจำนวนคิวรอก่อนหน้า</label>
          <label class="check"><input type="checkbox" name="show_qr" value="1" <?= !empty($tkc['show_qr']) ? 'checked' : '' ?>> พิมพ์ QR ติดตามสถานะคิว</label></div>
      </div>
      <?php require_once __DIR__ . '/includes/status.php'; ?>
      <div class="field"><label>ข้อมูลใน QR บนบัตรคิว</label>
        <select name="qr_mode"><?php foreach (qr_modes() as $qk => $ql): ?><option value="<?= h($qk) ?>" <?= (string)$tkc['qr_mode'] === $qk ? 'selected' : '' ?>><?= h($ql) ?></option><?php endforeach; ?></select>
        <small class="muted">แบบ "ข้อมูลคิว" เป็นข้อมูล ณ เวลาออกบัตร (เลขคิว แผนก ชื่อ วันเวลา คิวรอก่อนหน้า) — ถ้าต้องการเห็นลำดับคิวเปลี่ยนแบบสด ให้เลือกแบบลิงก์</small>
      </div>
      <div class="field"><label>ลิงก์ที่มือถือเปิดได้ (สำหรับ QR)</label>
        <input type="text" name="public_url" value="<?= h(app_settings()['public_url']) ?>" placeholder="<?= h(public_base_url()) ?>">
        <small class="muted">ใส่ IP/ชื่อเครื่องเซิร์ฟเวอร์ mQ ที่มือถือในวง Wi-Fi เดียวกันเปิดได้ เช่น <code>http://192.168.1.10/mq</code> · เว้นว่าง = ใช้ <code><?= h(public_base_url()) ?></code>
        <?php if (public_url_is_local()): ?><br><b style="color:#b91c1c">⚠ ตอนนี้เปิดด้วย localhost — มือถือจะเปิดลิงก์ใน QR ไม่ได้ ให้ใส่ IP ของเครื่องนี้</b><?php endif; ?></small>
      </div>
      <div class="field"><label>พิมพ์อัตโนมัติ</label>
        <label class="check"><input type="checkbox" name="auto_walkin" value="1" <?= !empty($tkc['auto_walkin']) ? 'checked' : '' ?>> เมื่อออกคิวเอง (Walk-in)</label>
        <small class="muted">การส่งต่อแผนกไม่พิมพ์บัตรคิว (ใช้บัตรใบเดิม) · พิมพ์ซ้ำได้ด้วยปุ่ม 🖨 ที่รายการคิว</small>
      </div>
      <div class="row"><button class="btn">บันทึก</button><button type="button" class="btn ghost" id="tkTest">🖨 พิมพ์ทดสอบ</button></div>
    </div>
    <div>
      <label>ตัวอย่างบัตรคิว</label>
      <iframe id="tkPreview" style="width:100%;height:520px;border:1px solid var(--line);border-radius:12px;background:#e9eeec"></iframe>
    </div>
  </div>
</form>

<div class="grid g2" style="margin-top:16px">
  <div class="card">
    <h2>ผู้ใช้งาน</h2>
    <table class="table">
      <?php foreach ($users as $u): ?>
      <tr>
        <td><b><?= h($u['display_name']) ?></b><br><small class="muted"><?= h($u['username']) ?></small></td>
        <td><?= $u['is_admin'] ? '<span class="badge ok">ผู้ดูแล</span>' : '<span class="badge">เจ้าหน้าที่</span>' ?></td>
        <td style="text-align:right;white-space:nowrap">
          <form method="post" style="display:inline-flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="act" value="user_pass"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="password" name="password" placeholder="รหัสใหม่" style="width:120px;padding:5px 8px"><button class="btn sm ghost">เปลี่ยน</button></form>
          <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
          <form method="post" style="display:inline" data-confirm="ลบบัญชีผู้ใช้นี้ออกจากระบบ? ผู้ใช้จะเข้าสู่ระบบไม่ได้อีก" data-confirm-title="ลบผู้ใช้" data-confirm-ok="ลบผู้ใช้"><?= csrf_field() ?><input type="hidden" name="act" value="user_del"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn sm danger">ลบ</button></form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
    <form method="post" style="margin-top:14px" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="act" value="user_add">
      <div class="row">
        <div class="field"><label>ชื่อที่แสดง</label><input type="text" name="display_name"></div>
        <div class="field"><label>ชื่อผู้ใช้</label><input type="text" name="username" required></div>
        <div class="field"><label>รหัสผ่าน</label><input type="password" name="password" required></div>
      </div>
      <div class="row" style="align-items:center"><label class="check" style="flex:1"><input type="checkbox" name="is_admin" value="1"> ผู้ดูแลระบบ</label><button class="btn ghost">เพิ่มผู้ใช้</button></div>
    </form>
  </div>
  <form class="card" method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="act" value="timing">
    <h2>เวลาในคิว & รายงาน</h2>
    <p class="muted" style="margin-top:-4px">หน้าเรียกคิวแสดงเวลาที่แต่ละคิวรออยู่ เปลี่ยนสีเมื่อรอนาน และเตือนคิวที่อาจถูกลืม</p>
    <div class="row">
      <div class="field"><label>🟠 รอนานกว่า (นาที)</label><input type="number" name="wait_warn_min" min="1" max="600" value="<?= (int)$a['wait_warn_min'] ?>"></div>
      <div class="field"><label>🔴 รอนานกว่า (นาที) = เตือน</label><input type="number" name="wait_alert_min" min="2" max="720" value="<?= (int)$a['wait_alert_min'] ?>"></div>
      <div class="field"><label>⏰ เรียกแล้วยังไม่เสร็จ (นาที)</label><input type="number" name="serve_alert_min" min="1" max="600" value="<?= (int)$a['serve_alert_min'] ?>"></div>
    </div>
    <div class="field"><label>เก็บข้อมูลรายงานระบบคิวย้อนหลัง</label>
      <select name="report_keep_days"><?php foreach (report_keep_options() as $kd => $kl): ?><option value="<?= $kd ?>" <?= report_keep_days() === $kd ? 'selected' : '' ?>><?= h($kl) ?></option><?php endforeach; ?></select>
      <small class="muted">ข้อมูลเก่ากว่านี้ถูกลบอัตโนมัติวันละครั้ง (ไม่กระทบฐานต้นทาง) · ดูรายงานได้ที่เมนู <a href="reports.php">รายงาน</a> · มีข้อมูลตั้งแต่ <?= h(thai_date_full(strtotime(report_min_date()))) ?></small>
    </div>
    <button class="btn">บันทึก</button>
  </form>
  <div class="card">
    <h2>อัปเดตโปรแกรม</h2>
    <p class="muted">ใช้อยู่ v<?= h(APP_VERSION) ?> · ติดตั้งเวอร์ชันใหม่จากไฟล์ zip พร้อมสำรองข้อมูลอัตโนมัติ</p>
    <a class="btn ghost" href="update.php">ไปหน้าอัปเดตโปรแกรม</a>
    <hr style="border:0;border-top:1px solid var(--line);margin:18px 0">
    <h2>ล้างคิววันนี้</h2>
    <p class="muted">ใช้ตอนทดสอบระบบ หรือเมื่อต้องการเริ่มนับคิวใหม่ — ลบคิวและประวัติการเรียกของวันนี้ทั้งหมด (ไม่กระทบฐานต้นทาง)</p>
    <form method="post" data-confirm="คิวทั้งหมดของวันนี้จะถูกลบ และเริ่มนับเลขคิวใหม่ — ย้อนกลับไม่ได้" data-confirm-title="ล้างคิววันนี้?" data-confirm-ok="ล้างคิวทั้งหมด"><?= csrf_field() ?><input type="hidden" name="act" value="reset_today"><button class="btn danger">ล้างคิววันนี้</button></form>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var sel = document.getElementById('vName'), cur = sel.value, info = document.getElementById('vInfo');
  function loadVoices() {
    if (!window.speechSynthesis) { info.textContent = 'เบราว์เซอร์นี้ไม่รองรับเสียงพูด'; return; }
    var th = ThaiVoice.voices().filter(function (v) { return ThaiVoice.genderOf(v) === 'female'; });
    if (!th.length) { info.textContent = 'ไม่พบเสียงผู้หญิงภาษาไทยในเครื่องนี้ — แนะนำใช้เสียง Google ผ่านเซิร์ฟเวอร์ หรือ Microsoft Edge / Google Chrome'; return; }
    sel.innerHTML = '<option value="">อัตโนมัติ (เสียงผู้หญิงที่ดีที่สุด)</option>' + th.map(function (v) {
      return '<option' + (v.name === cur ? ' selected' : '') + ' value="' + Q.esc(v.name) + '">' + Q.esc(v.name) + '</option>';
    }).join('');
    info.textContent = 'พบเสียงผู้หญิงภาษาไทย ' + th.length + ' เสียงในเครื่องนี้';
  }
  if (window.speechSynthesis) { loadVoices(); speechSynthesis.onvoiceschanged = loadVoices; }
  [].forEach.call(document.querySelectorAll('[data-test]'), function (b) {
    b.onclick = function () {
      if (!window.speechSynthesis) return;
      var g = 'female';
      var chosen = ThaiVoice.voices().filter(function (v) { return v.name === sel.value; })[0];
      speechSynthesis.cancel();
      ThaiVoice.say(ThaiVoice.sentence('A012', 'ห้องตรวจ 1', '', g), {
        gender: g, voiceName: chosen && ThaiVoice.genderOf(chosen) === g ? chosen.name : '',
        rate: parseFloat(document.getElementById('vRate').value) || 0.9
      });
    };
  });
  document.getElementById('btnGoogle').onclick = function () {
    var b = this, info = document.getElementById('googleInfo');
    b.disabled = true; info.textContent = 'กำลังดึงเสียงจาก Google…';
    Q.getJSON('api/tts.php?p=test&check=1').then(function (r) {
      b.disabled = false;
      if (!r.ok) { info.innerHTML = '<span style="color:var(--red)">ดึงไม่สำเร็จ: ' + Q.esc(r.error) + '</span> — จอจะใช้เสียงในเบราว์เซอร์แทน'; return; }
      info.textContent = 'ดึงเสียงสำเร็จ กำลังเล่น…';
      ThaiVoice.playFiles(['api/tts.php?p=test'], parseFloat(document.getElementById('vRate').value) || 0.9)
        .then(function () { info.textContent = '✓ เสียง Google ใช้งานได้'; })
        .catch(function () { info.textContent = 'ดึงได้แต่เบราว์เซอร์นี้เล่นเสียงไม่ได้'; });
    }).catch(function () { b.disabled = false; info.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้'; });
  };
  /* ---- เลือกระบบต้นทาง / โหลดโครงสร้างฐาน ---- */
  var PRESETS = <?= json_encode(source_presets(), JSON_UNESCAPED_UNICODE) ?>;
  var form = document.getElementById('dbForm');
  var schemaInfo = document.getElementById('schemaInfo');
  [].forEach.call(form.querySelectorAll('[name=source_type]'), function (r) {
    r.onchange = function () {
      var p = PRESETS[r.value];
      document.getElementById('mapBox').open = r.value === 'custom';
      if (!p) return;
      [].forEach.call(form.querySelectorAll('[data-map]'), function (inp) {
        var k = inp.getAttribute('data-map').split('.');
        inp.value = p.map[k[0]][k[1]] || '';
      });
      var port = form.port;
      var known = Object.keys(PRESETS).map(function (x) { return String(PRESETS[x].port); });
      if (!port.value || known.indexOf(port.value) !== -1) port.value = p.port;
      if (!form.dbname.value || /^(mypcu|jhcisdb|hos)$/i.test(form.dbname.value)) form.dbname.value = { jhcis: 'jhcisdb', hosxp: 'hos' }[r.value] || 'mypcu';
      schemaInfo.textContent = 'ตั้งค่าตามมาตรฐาน ' + p.label + ' แล้ว — กด "บันทึก" แล้ว "ทดสอบ" เพื่อตรวจกับฐานจริง';
    };
  });
  function fill(id, arr) {
    document.getElementById(id).innerHTML = (arr || []).map(function (x) { return '<option value="' + Q.esc(x) + '">'; }).join('');
  }
  function loadSchema() {
    var b = document.getElementById('btnSchema');
    b.disabled = true; schemaInfo.textContent = 'กำลังอ่านโครงสร้างฐานข้อมูล…';
    return Q.postJSON('api/schema.php', {
      host: form.host.value, port: form.port.value, user: form.user.value, password: form.password.value,
      charset: form.charset.value, dbname: form.dbname.value,
      service_table: form.querySelector('[data-map="service.table"]').value,
      person_table: form.querySelector('[data-map="person.table"]').value
    }).then(function (r) {
      b.disabled = false;
      if (!r.ok) { schemaInfo.innerHTML = '<span style="color:var(--red)">' + Q.esc(r.error) + '</span>'; return; }
      fill('dlDb', r.databases); fill('dlTables', r.tables);
      fill('dlCol_service', r.service_columns); fill('dlCol_person', r.person_columns);
      var t = 'พบ ' + r.databases.length + ' ฐานข้อมูล';
      if (r.tables.length) t += ' · ฐานนี้มี ' + r.tables.length + ' ตาราง';
      if (r.detected) t += ' · ตรวจพบโครงสร้างแบบ ' + PRESETS[r.detected].label;
      if (r.warning) t += ' · ' + r.warning;
      t += ' — คลิกที่ช่องเพื่อเลือกจากรายการ';
      schemaInfo.textContent = t;
      var cur = form.querySelector('[name=source_type]:checked');
      if (r.detected && cur && cur.value !== r.detected && cur.value !== 'custom') {
        schemaInfo.textContent += ' (ระบบที่เลือกอยู่ไม่ตรงกับฐาน — กดเลือก ' + PRESETS[r.detected].label + ' ด้านบนได้)';
      }
    }).catch(function () { b.disabled = false; schemaInfo.textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้'; });
  }
  document.getElementById('btnSchema').onclick = loadSchema;
  // เปลี่ยนชื่อตารางแล้ว โหลดรายชื่อคอลัมน์ของตารางนั้นใหม่
  ['service', 'person'].forEach(function (t) {
    form.querySelector('[data-map="' + t + '.table"]').addEventListener('change', function () {
      if (document.getElementById('dlDb').options.length) loadSchema();
    });
  });
  form.dbname.addEventListener('change', function () { if (document.getElementById('dlDb').options.length) loadSchema(); });

  /* ---- บัตรคิว: ตัวอย่างสด ---- */
  var tk = document.getElementById('tkForm'), pv = document.getElementById('tkPreview'), pvTimer;
  function tkQuery() {
    var q = ['preview=1'];
    ['paper', 'width', 'height', 'margin', 'font_scale', 'header', 'footer', 'show_name', 'qr_mode'].forEach(function (k) {
      q.push(k + '=' + encodeURIComponent(tk[k].value));
    });
    ['show_hn', 'show_waiting', 'show_qr'].forEach(function (k) { q.push(k + '=' + (tk[k].checked ? 1 : 0)); });
    return 'print.php?' + q.join('&');
  }
  function refreshPreview() { clearTimeout(pvTimer); pvTimer = setTimeout(function () { pv.src = tkQuery(); }, 300); }
  tk.paper.addEventListener('change', function () {
    var o = tk.paper.options[tk.paper.selectedIndex];
    if (tk.paper.value !== 'custom') { tk.width.value = o.getAttribute('data-w'); tk.height.value = o.getAttribute('data-h'); }
  });
  ['width', 'height'].forEach(function (k) { tk[k].addEventListener('input', function () { tk.paper.value = 'custom'; }); });
  tk.addEventListener('input', refreshPreview); tk.addEventListener('change', refreshPreview);
  refreshPreview();
  document.getElementById('tkTest').onclick = function () {
    var f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
    f.src = tkQuery() + '&auto=1';
    document.body.appendChild(f);
    setTimeout(function () { f.remove(); }, 60000);
  };

  document.getElementById('btnTestDb').onclick = function () {
    var b = this, out = document.getElementById('dbResult');
    b.disabled = true; out.innerHTML = '<span class="muted">กำลังทดสอบ…</span>';
    Q.postJSON('api/test_db.php', {}).then(function (r) {
      b.disabled = false;
      if (!r.ok) { out.innerHTML = '<div class="alert err">' + Q.esc(r.error) + '</div>'; return; }
      var html = '<div class="alert ok">เชื่อมต่อสำเร็จ · ตาราง ' + Q.esc(r.service_table) + (r.person_table ? ' + ' + Q.esc(r.person_table) : '') + ' · ผู้รับบริการวันนี้ ' + r.count + ' ราย</div>';
      var cl = Object.keys(r.clinics || {});
      if (cl.length) html += '<p class="muted" style="font-size:13.5px">รหัสคลินิกที่พบวันนี้: ' + cl.map(function (k) { return '<code>' + Q.esc(k) + '</code> ' + r.clinics[k] + ' ราย'; }).join(' · ') + ' — นำไปผูกกับแผนกได้ที่หน้า "แผนก"</p>';
      (r.warnings || []).forEach(function (w) { html += '<div class="alert warn">' + Q.esc(w) + '</div>'; });
      if (r.sample.length) html += '<table class="table"><tr><th>SEQ</th><th>เวลา</th><th>HN</th><th>ชื่อ</th><th>คลินิก</th></tr>' + r.sample.map(function (s) {
        return '<tr><td>' + Q.esc(s.seq) + '</td><td>' + Q.esc(s.time || '') + '</td><td>' + Q.esc(s.hn || '') + '</td><td>' + Q.esc(s.fullname || '') + '</td><td>' + Q.esc(s.clinic || '') + '</td></tr>';
      }).join('') + '</table>';
      out.innerHTML = html;
    });
  };
});
</script>
<?php $pageScripts = ['assets/js/thai-voice.js?v=4']; include __DIR__ . '/includes/footer.php'; ?>
