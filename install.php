<?php
$AUTH = 'public';
require_once __DIR__ . '/includes/bootstrap.php';

$locked = has_admin();
$msg = '';
$err = '';
$env = [
    'PHP 7.3 ขึ้นไป' => PHP_VERSION_ID >= 70300,
    'pdo_mysql' => extension_loaded('pdo_mysql'),
    'pdo_sqlite' => extension_loaded('pdo_sqlite'),
    'mbstring' => extension_loaded('mbstring'),
    'เขียนโฟลเดอร์ data/ ได้' => is_writable(__DIR__ . '/data'),
    'บันทึก session ได้ (data/sessions)' => is_dir(SESSION_DIR) && is_writable(SESSION_DIR),
    'เขียนโฟลเดอร์ logs/ ได้' => is_writable(__DIR__ . '/logs'),
];
$envOk = !in_array(false, $env, true);

function php_sq($s)
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string)$s) . "'";
}

if (!$locked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $db = [
        'host' => trim($_POST['host']), 'port' => (int)$_POST['port'] ?: 3306,
        'dbname' => trim($_POST['dbname']), 'user' => trim($_POST['user']),
        'password' => (string)$_POST['password'], 'charset' => isset(charset_options()[$_POST['charset']]) ? $_POST['charset'] : 'utf8',
    ];
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    // ระบบต้นทาง: ใช้ตาราง/คอลัมน์มาตรฐานของระบบนั้น (ปรับละเอียดได้ภายหลังที่หน้า ตั้งค่า)
    $stype = isset($_POST['source_type']) && in_array($_POST['source_type'], ['jhcis', 'hosxp'], true) ? $_POST['source_type'] : 'mypcu';
    setting_set('source_type', $stype);
    setting_set('table_map', []);
    setting_set('map_name2_done', true);
    if ($action === 'test') {
        try {
            $pdo = source_connect($db);
            $res = source_today_visits($pdo);
            $msg = 'เชื่อมต่อสำเร็จ · พบผู้รับบริการวันนี้ ' . count($res['rows']) . ' ราย';
        } catch (Exception $e) {
            $err = 'เชื่อมต่อไม่สำเร็จ: ' . $e->getMessage();
        }
    } elseif ($action === 'install') {
        $u = trim($_POST['admin_user']);
        $p = (string)$_POST['admin_pass'];
        if (!$envOk) {
            $err = 'ยังติดตั้งไม่ได้ — แก้รายการที่มีเครื่องหมาย ✗ ด้านบนก่อน (ดูวิธีแก้ใต้รายการ)';
        } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $u)) {
            $err = 'ชื่อผู้ใช้ต้องเป็น a-z 0-9 _ . - ยาว 3-32 ตัว';
        } elseif (strlen($p) < 8) {
            $err = 'รหัสผ่านอย่างน้อย 8 ตัวอักษร';
        } elseif (license_is_test() && !is_array($__lp = license_decode((string)(isset($_POST['license_code']) ? $_POST['license_code'] : ''), (string)$_POST['hospcode']))) {
            $err = 'รหัสทดสอบ: ' . $__lp;
        } else {
            if (license_is_test()) {
                setting_set('license_code', license_normalize((string)$_POST['license_code']));
            }
            if ($db['dbname'] !== '') {
                setting_set('source_db', $db);
                $cfg = "<?php\n/** ค่าเชื่อมต่อฐานต้นทาง MyPCU/JHCIS (seed ครั้งแรก — หลังติดตั้งแก้ที่หน้า ตั้งค่า) */\nreturn [\n"
                    . "    'host'     => " . php_sq($db['host']) . ",\n"
                    . "    'port'     => " . (int)$db['port'] . ",\n"
                    . "    'dbname'   => " . php_sq($db['dbname']) . ",\n"
                    . "    'user'     => " . php_sq($db['user']) . ",\n"
                    . "    'password' => " . php_sq($db['password']) . ",\n"
                    . "    'charset'  => " . php_sq($db['charset']) . ",\n];\n";
                // config.php เป็นค่าตั้งต้นสำรอง — ค่าที่ใช้จริงเก็บในฐาน SQLite แล้ว เขียนไม่ได้ก็ติดตั้งต่อได้
                if (@file_put_contents(__DIR__ . '/config.php', $cfg) === false) {
                    error_log('install: เขียน config.php ไม่ได้ (ไม่กระทบการใช้งาน)');
                }
            }
            $app = app_settings();
            $app['unit_name'] = trim($_POST['unit_name']) ?: $app['unit_name'];
            $app['hospcode'] = preg_replace('/\D/', '', $_POST['hospcode']);
            setting_set('app', $app);
            $uid = user_create($u, $p, trim($_POST['admin_name']) ?: $u, true);

            // แผนก/จอเริ่มต้น (แก้ไขได้ภายหลัง)
            $pdo = store();
            if ((int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn() === 0) {
                $ins = $pdo->prepare('INSERT INTO departments (name, prefix, color, counters, is_intake, sort) VALUES (?,?,?,?,?,?)');
                $ins->execute(['ซักประวัติ / คัดกรอง', 'A', '#4f46e5', 'โต๊ะคัดกรอง 1,โต๊ะคัดกรอง 2', 1, 1]);
                $ins->execute(['ห้องตรวจโรค', 'B', '#2563eb', 'ห้องตรวจ 1,ห้องตรวจ 2', 0, 2]);
                $ins->execute(['ทันตกรรม', 'D', '#9333ea', 'ห้องทันตกรรม', 0, 3]);
                $ins->execute(['รับยา / ชำระเงิน', 'P', '#d97706', 'ช่องรับยา', 0, 4]);
                $pdo->prepare('INSERT INTO screens (slug, name, theme, show_name, marquee) VALUES (?,?,?,?,?)')
                    ->execute(['main', 'จอหลัก หน้าอาคาร', 'dark', 'mask', 'ยินดีต้อนรับ กรุณานั่งรอเรียกตามหมายเลขคิว']);
                $sid = (int)$pdo->lastInsertId();
                $sd = $pdo->prepare('INSERT INTO screen_depts (screen_id, dept_id, sort) VALUES (?,?,?)');
                foreach ($pdo->query('SELECT id, sort FROM departments')->fetchAll() as $d) {
                    $sd->execute([$sid, $d['id'], $d['sort']]);
                }
            }
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => $uid, 'username' => $u, 'display_name' => trim($_POST['admin_name']) ?: $u, 'is_admin' => 1];
            header('Location: index.php?installed=1');
            exit;
        }
    }
}
$v = function ($k, $d = '') { return isset($_POST[$k]) ? $_POST[$k] : $d; };
?><!DOCTYPE html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>ติดตั้ง · <?= APP_NAME ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css?v=<?= h(APP_VERSION) ?>"></head>
<body class="app auth wide">
<div class="card">
  <div class="brand" style="margin-bottom:18px"><span class="brand-mark">mQ</span><span><b>ติดตั้ง <?= APP_TITLE ?></b><small>เชื่อมต่อฐาน MyPCU / JHCIS / HOSxP PCU</small></span></div>
<?php if ($locked): ?>
  <div class="alert ok">ติดตั้งเรียบร้อยแล้ว หน้านี้ถูกล็อก — แนะนำให้ลบไฟล์ <code>install.php</code> ออกจากเซิร์ฟเวอร์</div>
  <a class="btn" href="login.php">ไปหน้าเข้าสู่ระบบ</a>
<?php else: ?>
  <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    <?php foreach ($env as $k => $ok): ?><span class="badge <?= $ok ? 'ok' : 'err' ?>"><?= $ok ? '✓' : '✗' ?> <?= h($k) ?></span><?php endforeach; ?>
  </div>
  <?php if (!$envOk): ?>
  <div class="alert err">ต้องแก้รายการ ✗ ก่อนติดตั้ง:
    <ul style="margin:6px 0 0 18px">
      <li>เขียนโฟลเดอร์ไม่ได้ — Linux: <code>sudo chown -R www-data <?= h(__DIR__) ?>/data <?= h(__DIR__) ?>/logs</code> (เปลี่ยน www-data เป็น apache/nginx ตามเครื่อง) · Windows: คลิกขวาโฟลเดอร์ data และ logs → Properties → Security → ให้สิทธิ์ Modify</li>
      <li>ขาด extension — เปิดใน php.ini เช่น <code>extension=pdo_mysql</code>, <code>extension=pdo_sqlite</code>, <code>extension=mbstring</code> แล้วรีสตาร์ตเว็บเซิร์ฟเวอร์</li>
    </ul>
  </div>
  <?php endif; ?>
  <?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <h2>1. หน่วยบริการ</h2>
    <div class="row">
      <div class="field" style="flex:2"><label>ชื่อหน่วยบริการ (แสดงบนจอ)</label><input type="text" name="unit_name" value="<?= h($v('unit_name', 'รพ.สต. ')) ?>"></div>
      <div class="field"><label>รหัสหน่วยบริการ (HOSPCODE)</label><input type="text" name="hospcode" value="<?= h($v('hospcode')) ?>" placeholder="ไม่บังคับ"></div>
    </div>
    <h2>2. ฐานข้อมูลต้นทาง (MySQL/MariaDB)</h2>
    <div class="field"><label>ระบบที่ใช้</label>
      <div class="src-pick">
        <label><input type="radio" name="source_type" value="mypcu" <?= !in_array($v('source_type', 'mypcu'), ['jhcis', 'hosxp'], true) ? 'checked' : '' ?>><span><b>MyPCU</b><small>m_service + m_person</small></span></label>
        <label><input type="radio" name="source_type" value="jhcis" <?= $v('source_type') === 'jhcis' ? 'checked' : '' ?>><span><b>JHCIS</b><small>visit + person · พอร์ตมักเป็น 3333</small></span></label>
        <label><input type="radio" name="source_type" value="hosxp" <?= $v('source_type') === 'hosxp' ? 'checked' : '' ?>><span><b>HOSxP PCU</b><small>ovst + patient · charset มักเป็น tis620</small></span></label>
      </div>
      <small class="muted">เลือกฐาน/ตาราง/คอลัมน์เองได้ภายหลังที่หน้า ตั้งค่า</small>
    </div>
    <div class="row">
      <div class="field" style="flex:2"><label>Host</label><input type="text" name="host" value="<?= h($v('host', '127.0.0.1')) ?>"></div>
      <div class="field"><label>Port</label><input type="number" name="port" value="<?= h($v('port', '3306')) ?>"></div>
      <div class="field"><label>Charset</label><select name="charset"><?php foreach (charset_options() as $cs => $csl): ?><option value="<?= $cs ?>" <?= $v('charset', 'utf8') === $cs ? 'selected' : '' ?>><?= h($csl) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="row">
      <div class="field"><label>ชื่อฐานข้อมูล</label><input type="text" name="dbname" value="<?= h($v('dbname')) ?>" placeholder="เช่น mypcu / jhcisdb / hos"></div>
      <div class="field"><label>ผู้ใช้</label><input type="text" name="user" value="<?= h($v('user')) ?>"></div>
      <div class="field"><label>รหัสผ่าน</label><input type="password" name="password" value="<?= h($v('password')) ?>"></div>
    </div>
    <p class="muted" style="margin-top:-6px;font-size:13px">แนะนำสร้างผู้ใช้ MySQL แบบ SELECT อย่างเดียว · เว้นว่างได้แล้วตั้งค่าภายหลัง</p>
    <button class="btn ghost" name="action" value="test">ทดสอบการเชื่อมต่อ</button>
    <h2 style="margin-top:22px">3. บัญชีผู้ดูแลระบบ</h2>
    <div class="row">
      <div class="field"><label>ชื่อที่แสดง</label><input type="text" name="admin_name" value="<?= h($v('admin_name')) ?>"></div>
      <div class="field"><label>ชื่อผู้ใช้</label><input type="text" name="admin_user" value="<?= h($v('admin_user', 'admin')) ?>"></div>
      <div class="field"><label>รหัสผ่าน (≥ 8 ตัว)</label><input type="password" name="admin_pass"></div>
    </div>
    <?php if (license_is_test()): ?>
    <h2 style="margin-top:22px">4. รหัสทดสอบโปรแกรม</h2>
    <div class="field"><label>รหัสจากผู้พัฒนา 12 หลัก — ชุดนี้เป็นรุ่นทดสอบ</label>
      <input name="license_code" maxlength="20" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" style="font-family:Consolas,monospace;font-size:20px;letter-spacing:2px;text-transform:uppercase" value="<?= h($v('license_code')) ?>">
      <small class="muted">ขอรหัสจาก <?= APP_DEVELOPER ?> โดยแจ้งชื่อหน่วยบริการและ HOSPCODE</small></div>
    <?php endif; ?>
    <button class="btn" name="action" value="install" id="btnInstall" <?= $envOk ? '' : 'disabled' ?>>ติดตั้งระบบ</button>
  </form>
  <p class="about">เวอร์ชัน <?= APP_VERSION ?> · พัฒนาโดย <?= APP_DEVELOPER ?> <?= APP_DEV_POSITION ?> <?= APP_DEV_ORG ?></p>
  <script>
  // กด Enter ในช่องบัญชีผู้ดูแล = ติดตั้ง (ไม่ใช่ทดสอบการเชื่อมต่อซึ่งเป็นปุ่มแรกของฟอร์ม)
  ['admin_name', 'admin_user', 'admin_pass'].forEach(function (n) {
    var el = document.querySelector('[name=' + n + ']');
    if (el) el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); var b = document.getElementById('btnInstall'); if (!b.disabled) b.click(); }
    });
  });
  // สลับระบบ -> เปลี่ยนพอร์ตเริ่มต้นให้ (MyPCU 3306 / JHCIS 3333) ถ้ายังไม่ได้แก้เอง
  [].forEach.call(document.querySelectorAll('[name=source_type]'), function (r) {
    r.onchange = function () {
      var port = document.querySelector('[name=port]');
      if (port.value === '3306' || port.value === '3333' || port.value === '') port.value = r.value === 'jhcis' ? '3333' : '3306';
      var db = document.querySelector('[name=dbname]');
      if (!db.value || /^(mypcu|jhcisdb|hos)$/i.test(db.value)) db.value = { jhcis: 'jhcisdb', hosxp: 'hos' }[r.value] || 'mypcu';
    };
  });
  </script>
<?php endif; ?>
</div>
</body></html>
