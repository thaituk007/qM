<?php
/**
 * require เป็นบรรทัดแรกของทุกหน้า
 * ก่อน require ให้กำหนด $AUTH = 'public' | 'user' | 'admin' (ค่าเริ่มต้น 'user')
 */
ini_set('display_errors', '0');

/* ---------- ข้อมูลโปรแกรม ---------- */
define('APP_NAME', 'mQ');
define('APP_TITLE', 'mQ ระบบเรียกคิว');
// เลขเวอร์ชันแก้ที่ไฟล์ VERSION ที่เดียว (และบันทึกการเปลี่ยนแปลงใน CHANGELOG.md)
define('APP_VERSION', is_file(dirname(__DIR__) . '/VERSION') ? trim((string)file_get_contents(dirname(__DIR__) . '/VERSION')) : '0.0.0');
define('APP_DEVELOPER', 'อดิศักดิ์ บุญพลอย');
define('APP_DEV_POSITION', 'เจ้าพนักงานสาธารณสุขอาวุโส');
define('APP_DEV_ORG', 'รพ.สต.อ่างศิลา');

ini_set('log_errors', '1');
$__logDir = dirname(__DIR__) . '/logs';
if (!is_dir($__logDir)) {
    @mkdir($__logDir, 0775, true);
}
ini_set('error_log', $__logDir . '/php-error.log');
date_default_timezone_set('Asia/Bangkok');
mb_internal_encoding('UTF-8');

/* ข้อผิดพลาดร้ายแรง (เช่น เขียนโฟลเดอร์ data/ ไม่ได้ตอนติดตั้ง) — แสดงวิธีแก้เป็นภาษาไทยแทนหน้า 500 ว่าง ๆ */
set_exception_handler(function ($e) {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $root = dirname(__DIR__);
    $checks = [
        'PHP 7.3 ขึ้นไป (ตอนนี้ ' . PHP_VERSION . ')' => PHP_VERSION_ID >= 70300,
        'PHP extension pdo_sqlite' => extension_loaded('pdo_sqlite'),
        'PHP extension pdo_mysql' => extension_loaded('pdo_mysql'),
        'PHP extension mbstring' => extension_loaded('mbstring'),
        'เขียนโฟลเดอร์ data/ ได้' => is_dir($root . '/data') && is_writable($root . '/data'),
        'เขียนไฟล์ data/queue.sqlite ได้' => !is_file($root . '/data/queue.sqlite') || is_writable($root . '/data/queue.sqlite'),
        'เขียนโฟลเดอร์ logs/ ได้' => is_dir($root . '/logs') && is_writable($root . '/logs'),
    ];
    if (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/api/') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'ระบบผิดพลาด: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $user = function_exists('posix_geteuid') && function_exists('posix_getpwuid') ? posix_getpwuid(posix_geteuid()) : null;
    $who = $user ? $user['name'] : 'ผู้ใช้ของเว็บเซิร์ฟเวอร์ (เช่น www-data / apache)';
    $h = function ($x) { return htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); };
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>mQ · ต้องแก้ไขก่อนใช้งาน</title>'
        . '<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;600&display=swap" rel="stylesheet">'
        . '<style>body{font-family:Prompt,sans-serif;background:#f4f3ff;color:#1e1b4b;margin:0;padding:32px}.c{max-width:760px;margin:auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 10px 30px #4f46e51a}'
        . 'h1{font-size:22px;margin:0 0 6px}li{margin:6px 0}.ok{color:#047857}.no{color:#b91c1c;font-weight:600}pre{background:#0f172a;color:#e2e8f0;padding:12px 14px;border-radius:10px;overflow:auto;font-size:13px}.m{color:#64748b;font-size:14px}</style></head><body><div class="c">'
        . '<h1>mQ ยังทำงานไม่ได้ — ต้องแก้ไขก่อน</h1><p class="m">' . $h($e->getMessage()) . '</p><ul>';
    foreach ($checks as $k => $ok) {
        echo '<li class="' . ($ok ? 'ok' : 'no') . '">' . ($ok ? '✓ ' : '✗ ') . $h($k) . '</li>';
    }
    echo '</ul><p><b>วิธีแก้สิทธิ์เขียนโฟลเดอร์</b> (ให้ ' . $h($who) . ' เขียนได้)</p>'
        . '<p class="m">Linux:</p><pre>cd ' . $h($root) . "\nsudo chown -R " . $h($user ? $user['name'] : 'www-data') . ' data logs' . "\nsudo chmod -R u+rwX data logs</pre>"
        . '<p class="m">Windows (AppServ / XAMPP): คลิกขวาโฟลเดอร์ <b>data</b> และ <b>logs</b> → Properties → Security → ให้สิทธิ์ Modify แก่ Users แล้วเอาเครื่องหมาย Read-only ออก</p>'
        . '<p class="m">ขาด extension: เปิดใน php.ini (เช่น <code>extension=pdo_sqlite</code>) แล้วรีสตาร์ตเว็บเซิร์ฟเวอร์ · รายละเอียดเพิ่มเติมดูที่ logs/php-error.log</p>'
        . '<p><a href="">ลองใหม่</a></p></div></body></html>';
    exit;
});

require_once __DIR__ . '/store.php';
require_once __DIR__ . '/source.php';
require_once __DIR__ . '/license.php';
require_once __DIR__ . '/gitupdate.php';

define('APP_BASE', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'));
define('IS_API', strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/api/') !== false);

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

// เก็บ session ไว้ในโฟลเดอร์ของแอปเอง (data/sessions) — กันปัญหา session.save_path
// ของ PHP ใช้ไม่ได้/เขียนไม่ได้ (พบบ่อยบน AppServ/XAMPP Windows) ซึ่งทำให้ CSRF token ไม่ตรง
define('SESSION_DIR', dirname(__DIR__) . '/data/sessions');
if (session_status() !== PHP_SESSION_ACTIVE) {
    if (!is_dir(SESSION_DIR)) {
        @mkdir(SESSION_DIR, 0770, true);
    }
    if (is_dir(SESSION_DIR) && is_writable(SESSION_DIR)) {
        session_save_path(SESSION_DIR);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.gc_maxlifetime', '43200'); // 12 ชม. — เปิดหน้าเรียกคิวค้างไว้ทั้งวันได้
    ini_set('session.use_strict_mode', '1');
    session_name('QMYPCU');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $https, true);
    }
    if (!@session_start()) {
        error_log('session_start() ล้มเหลว — ตรวจสิทธิ์เขียนโฟลเดอร์ ' . SESSION_DIR);
    }
}
// ใช้วินิจฉัยสาเหตุเมื่อ CSRF ไม่ผ่าน
define('SESSION_HAD_TOKEN', !empty($_SESSION['csrf']));
define('SESSION_COOKIE_SENT', isset($_COOKIE[session_name()]));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** แปลงเลขอารบิกเป็นเลขไทย เมื่อเปิดใช้ในหน้าตั้งค่า */
function thai_num($s): string
{
    $s = (string)$s;
    return !empty(app_settings()['thai_digits']) ? strtr($s, ['0' => '๐', '1' => '๑', '2' => '๒', '3' => '๓', '4' => '๔', '5' => '๕', '6' => '๖', '7' => '๗', '8' => '๘', '9' => '๙']) : $s;
}

/** วันที่แบบไทยเต็ม: "วันพุธที่ 2 ธันวาคม พ.ศ. 2569" */
function thai_date_full(int $ts = null): string
{
    $ts = $ts === null ? time() : $ts;
    $days = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
    $months = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    return 'วัน' . $days[(int)date('w', $ts)] . 'ที่ ' . thai_num(date('j', $ts)) . ' ' . $months[(int)date('n', $ts)] . ' พ.ศ. ' . thai_num((int)date('Y', $ts) + 543);
}

function json_out($data, int $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check()
{
    $sent = isset($_POST['csrf']) ? $_POST['csrf'] : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '');
    if (is_string($sent) && $sent !== '' && SESSION_HAD_TOKEN && hash_equals(csrf_token(), $sent)) {
        return;
    }
    // วินิจฉัยสาเหตุให้ผู้ใช้เข้าใจ
    if (!SESSION_COOKIE_SENT) {
        $why = 'เบราว์เซอร์ไม่ได้ส่งคุกกี้ session กลับมา — ตรวจว่าเปิดใช้คุกกี้ และเข้าเว็บด้วยที่อยู่เดิมทุกครั้ง (เช่น ใช้ localhost หรือ IP อย่างใดอย่างหนึ่ง ไม่สลับกัน)';
    } elseif (!SESSION_HAD_TOKEN) {
        $why = 'เซิร์ฟเวอร์บันทึก session ไม่ได้ หรือ session หมดอายุ — ตรวจว่าเว็บเซิร์ฟเวอร์เขียนโฟลเดอร์ data/sessions ได้'
            . (is_writable(SESSION_DIR) ? '' : ' (ตอนนี้เขียนไม่ได้)');
    } else {
        $why = 'หน้านี้เปิดค้างไว้ก่อนออกจากระบบ/เข้าสู่ระบบใหม่ ข้อมูลในฟอร์มจึงหมดอายุ';
    }
    error_log('CSRF fail: ' . $why . ' uri=' . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : ''));
    if (IS_API) {
        json_out(['ok' => false, 'error' => 'หมดเวลาการใช้งาน กรุณารีเฟรชหน้า (F5) — ' . $why, 'csrf' => true], 403);
    }
    http_response_code(403);
    $back = h(strtok(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'index.php', '#'));
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>กรุณาลองใหม่</title><link rel="icon" href="' . h(app_url('favicon.ico')) . '"><link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600&display=swap" rel="stylesheet">'
        . '<link rel="stylesheet" href="' . h(app_url('assets/css/app.css')) . '"></head><body class="app auth"><div class="card">'
        . '<h1>กรุณาลองใหม่อีกครั้ง</h1><div class="alert warn">' . h($why) . '</div>'
        . '<p class="muted">ระบบป้องกันการส่งฟอร์มซ้ำ/ปลอม (CSRF) จึงยังไม่บันทึกข้อมูลนี้ กดปุ่มด้านล่างเพื่อโหลดหน้าใหม่แล้วกรอกอีกครั้ง</p>'
        . '<a class="btn" href="' . $back . '">โหลดหน้าใหม่</a></div></body></html>';
    exit;
}

function current_user()
{
    return isset($_SESSION['user']) ? $_SESSION['user'] : null;
}

function is_admin(): bool
{
    $u = current_user();
    return $u && !empty($u['is_admin']);
}

function app_url(string $path): string
{
    // คำนวณ path จาก root ของแอป ไม่ว่าจะเรียกจาก /api/ หรือ root
    $base = APP_BASE;
    if (IS_API) {
        $base = rtrim(dirname($base), '/');
    }
    return $base . '/' . ltrim($path, '/');
}

// งานประจำวัน: ลบข้อมูลคิวที่เก่ากว่าระยะเก็บรายงาน (ทำครั้งเดียวต่อวัน)
try {
    if (is_file(dirname(__DIR__) . '/data/queue.sqlite')) {
        daily_maintenance();
    }
} catch (Exception $e) {
    error_log('maintenance: ' . $e->getMessage());
}

/* ---------- auth gate ---------- */
if (!isset($AUTH)) {
    $AUTH = 'user';
}
if ($AUTH !== 'public') {
    if (!has_admin()) {
        if (IS_API) {
            json_out(['ok' => false, 'error' => 'ยังไม่ได้ติดตั้งระบบ'], 503);
        }
        header('Location: ' . app_url('install.php'));
        exit;
    }
    if (!current_user()) {
        if (IS_API) {
            json_out(['ok' => false, 'error' => 'กรุณาเข้าสู่ระบบ'], 401);
        }
        header('Location: ' . app_url('login.php'));
        exit;
    }
    if ($AUTH === 'admin' && !is_admin()) {
        if (IS_API) {
            json_out(['ok' => false, 'error' => 'เฉพาะผู้ดูแลระบบ'], 403);
        }
        http_response_code(403);
        exit('เฉพาะผู้ดูแลระบบ');
    }
}

/** คู่มือล่าสุดในโฟลเดอร์ docs/ (ชื่อไฟล์ mQ-manual-v<เวอร์ชัน>.pdf/.docx) */
function manual_files(): array
{
    $best = null;
    foreach (glob(dirname(__DIR__) . '/docs/mQ-manual-v*.pdf') ?: [] as $f) {
        if (preg_match('/mQ-manual-v([0-9.]+)\.pdf$/', $f, $m) && ($best === null || version_compare($m[1], $best, '>'))) {
            $best = $m[1];
        }
    }
    if ($best === null) {
        return ['version' => null, 'pdf' => null, 'docx' => null];
    }
    $docx = 'docs/mQ-manual-v' . $best . '.docx';
    return ['version' => $best, 'pdf' => 'docs/mQ-manual-v' . $best . '.pdf',
        'docx' => is_file(dirname(__DIR__) . '/' . $docx) ? $docx : null];
}

/** อ่าน CHANGELOG.md -> [['version'=>..,'date'=>..,'items'=>[..]], ...] */
function changelog(): array
{
    $f = dirname(__DIR__) . '/CHANGELOG.md';
    $out = [];
    if (!is_file($f)) {
        return $out;
    }
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $line) {
        if (preg_match('/^##\s*\[([^\]]+)\]\s*-?\s*(.*)$/u', $line, $m)) {
            $out[] = ['version' => $m[1], 'date' => trim($m[2]), 'items' => []];
        } elseif ($out && preg_match('/^\s*-\s+(.+)$/u', $line, $m)) {
            $out[count($out) - 1]['items'][] = $m[1];
        }
    }
    return $out;
}
