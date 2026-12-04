<?php
/**
 * ฐานข้อมูลของระบบคิวเอง (SQLite ไฟล์เดียว: data/queue.sqlite)
 * เก็บ: ตั้งค่า, ผู้ใช้, แผนก, จอแสดงผล, คิว, ประวัติการเรียก
 * ไม่เขียนอะไรกลับไปที่ฐาน MyPCU (อ่านอย่างเดียว)
 */

function store(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dir = dirname(__DIR__) . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $pdo = new PDO('sqlite:' . $dir . '/queue.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    store_migrate($pdo);
    return $pdo;
}

function store_migrate(PDO $pdo)
{
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS settings (
        k TEXT PRIMARY KEY,
        v TEXT
    );
    CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT UNIQUE NOT NULL,
        password_hash TEXT NOT NULL,
        display_name TEXT,
        is_admin INTEGER NOT NULL DEFAULT 0,
        created_at TEXT DEFAULT (datetime('now','localtime'))
    );
    CREATE TABLE IF NOT EXISTS login_attempts (
        ip TEXT, at INTEGER
    );
    CREATE TABLE IF NOT EXISTS departments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        prefix TEXT NOT NULL DEFAULT 'A',
        color TEXT NOT NULL DEFAULT '#0f766e',
        counters TEXT NOT NULL DEFAULT 'ช่องบริการ 1',
        is_intake INTEGER NOT NULL DEFAULT 0,
        sort INTEGER NOT NULL DEFAULT 0,
        active INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE IF NOT EXISTS screens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slug TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        theme TEXT NOT NULL DEFAULT 'dark',
        show_name TEXT NOT NULL DEFAULT 'mask',
        tts INTEGER NOT NULL DEFAULT 1,
        waiting_rows INTEGER NOT NULL DEFAULT 4,
        marquee TEXT,
        active INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE IF NOT EXISTS screen_depts (
        screen_id INTEGER NOT NULL REFERENCES screens(id) ON DELETE CASCADE,
        dept_id INTEGER NOT NULL REFERENCES departments(id) ON DELETE CASCADE,
        sort INTEGER NOT NULL DEFAULT 0,
        PRIMARY KEY (screen_id, dept_id)
    );
    CREATE TABLE IF NOT EXISTS tickets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qdate TEXT NOT NULL,
        dept_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        pid TEXT, hn TEXT, seq TEXT,
        fullname TEXT,
        source TEXT NOT NULL DEFAULT 'manual',
        status TEXT NOT NULL DEFAULT 'wait',
        priority INTEGER NOT NULL DEFAULT 0,
        counter TEXT,
        note TEXT,
        created_at TEXT NOT NULL,
        called_at TEXT,
        finished_at TEXT
    );
    CREATE INDEX IF NOT EXISTS ix_tickets_day ON tickets(qdate, dept_id, status);
    CREATE TABLE IF NOT EXISTS imported (
        qdate TEXT NOT NULL,
        seq TEXT NOT NULL,
        PRIMARY KEY (qdate, seq)
    );
    CREATE TABLE IF NOT EXISTS label_seq (
        qdate TEXT NOT NULL,
        prefix TEXT NOT NULL,
        last_no INTEGER NOT NULL,
        PRIMARY KEY (qdate, prefix)
    );
    CREATE TABLE IF NOT EXISTS calls (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ticket_id INTEGER NOT NULL,
        dept_id INTEGER NOT NULL,
        label TEXT NOT NULL,
        fullname TEXT,
        counter TEXT,
        created_at TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS ix_calls_dept ON calls(dept_id, id);
    ");
    // migration: รหัสคลินิก MyPCU ที่ผูกกับแผนก
    $cols = array_column($pdo->query('PRAGMA table_info(departments)')->fetchAll(), 'name');
    if (!in_array('clinic_codes', $cols, true)) {
        $pdo->exec("ALTER TABLE departments ADD COLUMN clinic_codes TEXT NOT NULL DEFAULT ''");
    }
    // migration: วิดีโอ YouTube ต่อจอ
    $cols = array_column($pdo->query('PRAGMA table_info(screens)')->fetchAll(), 'name');
    if (!in_array('youtube_url', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN youtube_url TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE screens ADD COLUMN video_sound INTEGER NOT NULL DEFAULT 0");
    }
    // migration: คีย์ตรวจคิวซ้ำ (HN / ชื่อ-นามสกุล ที่ปรับรูปแบบแล้ว)
    $tcols = array_column($pdo->query('PRAGMA table_info(tickets)')->fetchAll(), 'name');
    if (!in_array('hn_key', $tcols, true)) {
        $pdo->exec("ALTER TABLE tickets ADD COLUMN hn_key TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE tickets ADD COLUMN name_key TEXT NOT NULL DEFAULT ''");
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_tickets_hn ON tickets(qdate, hn_key)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS ix_tickets_name ON tickets(qdate, name_key)');
        $rows = $pdo->query('SELECT id, hn, pid, fullname FROM tickets')->fetchAll();
        $up = $pdo->prepare('UPDATE tickets SET hn_key = ?, name_key = ? WHERE id = ?');
        foreach ($rows as $r) {
            $up->execute([hn_key($r['hn'], $r['pid']), name_key($r['fullname']), $r['id']]);
        }
    }
    if (!in_array('video_size', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN video_size INTEGER NOT NULL DEFAULT 45");
        $pdo->exec("ALTER TABLE screens ADD COLUMN counter_filter TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('video_volume', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN video_volume INTEGER NOT NULL DEFAULT 60");
    }
    // migration v1.3.0: ดึงคิวเร็วขึ้น — ค่าเดิม 60 วินาที (ค่าเริ่มต้นรุ่นก่อน) เปลี่ยนเป็น 5 วินาที ครั้งเดียว
    $flag = $pdo->query("SELECT v FROM settings WHERE k = 'mig_fast_sync'")->fetchColumn();
    if ($flag === false) {
        $app = $pdo->query("SELECT v FROM settings WHERE k = 'app'")->fetchColumn();
        $a = $app !== false ? json_decode($app, true) : null;
        if (is_array($a) && isset($a['auto_sync_sec']) && (int)$a['auto_sync_sec'] >= 60) {
            $a['auto_sync_sec'] = 5;
            $pdo->prepare("INSERT OR REPLACE INTO settings (k, v) VALUES ('app', ?)")->execute([json_encode($a, JSON_UNESCAPED_UNICODE)]);
        }
        $pdo->exec("INSERT OR REPLACE INTO settings (k, v) VALUES ('mig_fast_sync', 'true')");
    }
    // migration: เพศเสียงต่อจอ ('' = ใช้ค่าของระบบ)
    $cols = array_column($pdo->query('PRAGMA table_info(screens)')->fetchAll(), 'name');
    if (!in_array('voice_gender', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN voice_gender TEXT NOT NULL DEFAULT 'female'");
    }
    // migration v1.4.0: สื่อบนจอจาก OBS (Virtual Camera / สตรีม WHEP, HLS)
    $cols = array_column($pdo->query('PRAGMA table_info(screens)')->fetchAll(), 'name');
    if (!in_array('media_type', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN media_type TEXT NOT NULL DEFAULT 'youtube'");
        $pdo->exec("ALTER TABLE screens ADD COLUMN media_url TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE screens ADD COLUMN cam_label TEXT NOT NULL DEFAULT ''");
    }
    // migration v1.8.0: QR ติดตามคิวบนจอแสดงผล
    $cols = array_column($pdo->query('PRAGMA table_info(screens)')->fetchAll(), 'name');
    if (!in_array('show_qr', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN show_qr INTEGER NOT NULL DEFAULT 0");
    }
    // migration v1.5.0: แสดงงานออกแบบจาก Canva (หลายลิงก์ หมุนเวียนตามเวลา)
    $cols = array_column($pdo->query('PRAGMA table_info(screens)')->fetchAll(), 'name');
    if (!in_array('canva_urls', $cols, true)) {
        $pdo->exec("ALTER TABLE screens ADD COLUMN canva_urls TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE screens ADD COLUMN media_interval INTEGER NOT NULL DEFAULT 20");
    }
    // migration v1.3.1: เสียงผู้หญิงเท่านั้น (ต้องอยู่หลังการเพิ่มคอลัมน์ voice_gender — ฐานที่ติดตั้งใหม่ยังไม่มีคอลัมน์นี้)
    $pdo->exec("UPDATE screens SET voice_gender = 'female' WHERE voice_gender <> 'female'");
}

/* ---------- settings (key/value JSON) ---------- */

function setting_get(string $key, $default = null)
{
    $st = store()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    if ($v === false) {
        return $default;
    }
    $d = json_decode($v, true);
    return $d === null ? $default : $d;
}

function setting_set(string $key, $value)
{
    $st = store()->prepare('INSERT OR REPLACE INTO settings (k, v) VALUES (?, ?)');
    $st->execute([$key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
}

function app_settings(): array
{
    $defaults = [
        'unit_name'      => 'รพ.สต. ของเรา',
        'hospcode'       => '',
        'auto_sync_sec'  => 5,
        'intake_label_digits' => 3,
        'voice_rate'     => 0.9,
        'voice_repeat'   => 2,
        'voice_name'     => '',
        'voice_gender'   => 'female',
        'thai_digits'    => false,
        'voice_engine'   => 'google',
        'dedupe_hn'      => true,
        'dedupe_name'    => true,
        'tts_proxy'      => '',
        'wait_warn_min'  => 20,   // รอนานกว่านี้ = สีส้ม
        'wait_alert_min' => 40,   // รอนานกว่านี้ = สีแดง + แจ้งเตือน "อาจถูกลืมเรียก"
        'serve_alert_min' => 30,  // เรียกแล้วยังไม่กดเสร็จสิ้นนานกว่านี้ = แจ้งเตือน
        'report_keep_days' => 90, // เก็บข้อมูลคิวสำหรับรายงานย้อนหลัง (วัน) · 0 = ไม่ลบ
        'public_url' => '',       // ลิงก์ที่มือถือเปิดได้ สำหรับ QR (เช่น http://192.168.1.10/mq) · ว่าง = เดาจากที่อยู่ปัจจุบัน
    ];
    $s = setting_get('app', []);
    return array_merge($defaults, is_array($s) ? $s : []);
}

/** ค่าที่ใช้ได้ของการเก็บข้อมูลรายงาน (วัน) — ต่ำสุด 90 วัน */
function report_keep_options(): array
{
    return [90 => '90 วัน (3 เดือน)', 180 => '180 วัน (6 เดือน)', 365 => '1 ปี', 730 => '2 ปี', 0 => 'ไม่ลบ (เก็บทั้งหมด)'];
}

function report_keep_days(): int
{
    $d = (int)app_settings()['report_keep_days'];
    return array_key_exists($d, report_keep_options()) ? $d : 90;
}

/** วันแรกที่ยังมีข้อมูลให้ดูรายงาน (Y-m-d) */
function report_min_date(): string
{
    $keep = report_keep_days();
    $first = (string)store()->query('SELECT MIN(qdate) FROM tickets')->fetchColumn();
    $limit = $keep ? date('Y-m-d', strtotime(today() . ' -' . ($keep - 1) . ' days')) : '2000-01-01';
    return $first !== '' && $first > $limit ? $first : $limit;
}

/** งานประจำวัน (ครั้งแรกของวัน): ลบข้อมูลคิวที่เก่ากว่าระยะเก็บรายงาน */
function daily_maintenance()
{
    if ((string)setting_get('last_purge', '') === today()) {
        return;
    }
    setting_set('last_purge', today());
    $keep = report_keep_days();
    if ($keep <= 0) {
        return;
    }
    $cut = date('Y-m-d', strtotime(today() . ' -' . ($keep - 1) . ' days'));
    $pdo = store();
    tx_begin();
    try {
        $n = $pdo->prepare('DELETE FROM tickets WHERE qdate < ?');
        $n->execute([$cut]);
        $pdo->prepare('DELETE FROM calls WHERE created_at < ?')->execute([$cut . ' 00:00:00']);
        $pdo->prepare('DELETE FROM imported WHERE qdate < ?')->execute([$cut]);
        $pdo->prepare('DELETE FROM label_seq WHERE qdate < ?')->execute([$cut]);
        $pdo->prepare("DELETE FROM settings WHERE k LIKE 'dup_skipped_%' AND k < ?")->execute(['dup_skipped_' . $cut]);
        tx_commit();
        if ($n->rowCount() > 0) {
            error_log('daily_maintenance: ลบคิวเก่ากว่า ' . $cut . ' จำนวน ' . $n->rowCount() . ' รายการ');
        }
    } catch (Exception $e) {
        tx_rollback();
        error_log('daily_maintenance: ' . $e->getMessage());
    }
}

/* ---------- users ---------- */

function has_admin(): bool
{
    return (int)store()->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn() > 0;
}

function user_create(string $username, string $password, string $display, bool $admin)
{
    $st = store()->prepare('INSERT INTO users (username, password_hash, display_name, is_admin) VALUES (?,?,?,?)');
    $st->execute([$username, password_hash($password, PASSWORD_DEFAULT), $display, $admin ? 1 : 0]);
    return (int)store()->lastInsertId();
}

function user_verify(string $username, string $password)
{
    $st = store()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        return $u;
    }
    return null;
}

/* ---------- departments / screens ---------- */

function departments(bool $activeOnly = false): array
{
    $sql = 'SELECT * FROM departments' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id';
    return store()->query($sql)->fetchAll();
}

function department(int $id)
{
    $st = store()->prepare('SELECT * FROM departments WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function intake_department()
{
    $r = store()->query('SELECT * FROM departments WHERE is_intake = 1 AND active = 1 ORDER BY sort, id LIMIT 1')->fetch();
    return $r ?: null;
}

function dept_counters(array $dept): array
{
    $list = array_filter(array_map('trim', explode(',', (string)$dept['counters'])), 'strlen');
    return $list ? array_values($list) : ['ช่องบริการ 1'];
}

function screens(): array
{
    return store()->query('SELECT * FROM screens ORDER BY id')->fetchAll();
}

function screen_by_slug(string $slug)
{
    $st = store()->prepare('SELECT * FROM screens WHERE slug = ? AND active = 1');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function screen_dept_ids(int $screenId): array
{
    $st = store()->prepare('SELECT dept_id FROM screen_depts WHERE screen_id = ? ORDER BY sort, dept_id');
    $st->execute([$screenId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/* ---------- tickets ---------- */

function today(): string
{
    return date('Y-m-d');
}

function now_str(): string
{
    return date('Y-m-d H:i:s');
}

/** ออกเลขคิวถัดไปของ prefix ในวันนี้ (เรียกภายใน transaction) */
function next_label(string $prefix): string
{
    $pdo = store();
    $d = today();
    $st = $pdo->prepare('SELECT last_no FROM label_seq WHERE qdate = ? AND prefix = ?');
    $st->execute([$d, $prefix]);
    $n = (int)$st->fetchColumn() + 1;
    $pdo->prepare('INSERT OR REPLACE INTO label_seq (qdate, prefix, last_no) VALUES (?,?,?)')
        ->execute([$d, $prefix, $n]);
    $digits = max(2, min(4, (int)app_settings()['intake_label_digits']));
    return $prefix . str_pad((string)$n, $digits, '0', STR_PAD_LEFT);
}

function ticket(int $id)
{
    $st = store()->prepare('SELECT * FROM tickets WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/* ---------- ป้องกันคิวซ้ำในวันเดียวกัน ---------- */

/** HN สำหรับเทียบ: ตัดช่องว่าง/ศูนย์นำหน้า (000101 = 101) — ไม่มี HN ใช้ PID แทน */
function hn_key($hn, $pid = null): string
{
    $v = trim((string)$hn);
    if ($v === '') {
        $v = trim((string)$pid);
    }
    $v = preg_replace('/\s+/', '', $v);
    $v = ltrim($v, '0');
    return $v === '' ? '' : 'H' . mb_strtolower($v, 'UTF-8');
}

/** ชื่อ-นามสกุลสำหรับเทียบ: ตัดคำนำหน้าและช่องว่างทั้งหมด ("นาย สมชาย  ใจดี" = "สมชาย ใจดี") */
function name_key($fullname): string
{
    $n = trim((string)$fullname);
    if ($n === '') {
        return '';
    }
    $n = preg_replace('/^(เด็กชาย|เด็กหญิง|นางสาว|ด\.ช\.|ด\.ญ\.|น\.ส\.|นาย|นาง|Mr\.?|Mrs\.?|Ms\.?|Miss)\s*/iu', '', $n);
    $n = preg_replace('/[\s.\-]+/u', '', $n);
    // ต้องมีทั้งชื่อและนามสกุล (ยาวพอ) จึงใช้เทียบ กันชื่อสั้น/ไม่ครบชนกันผิด ๆ
    return mb_strlen($n, 'UTF-8') >= 4 && preg_match('/\s/u', trim((string)$fullname)) ? 'N' . mb_strtolower($n, 'UTF-8') : '';
}

function dedupe_settings(): array
{
    $s = app_settings();
    return ['hn' => !empty($s['dedupe_hn']), 'name' => !empty($s['dedupe_name'])];
}

/**
 * หาคิววันนี้ของคนเดียวกัน (HN ตรง หรือ ชื่อ-นามสกุลตรง ตามที่เปิดใช้ในหน้าตั้งค่า)
 * คืนคิวล่าสุดของคนนั้น พร้อมชื่อแผนก หรือ null
 */
function find_duplicate_ticket($hn, $pid, $fullname)
{
    $cfg = dedupe_settings();
    $hk = $cfg['hn'] ? hn_key($hn, $pid) : '';
    $nk = $cfg['name'] ? name_key($fullname) : '';
    if ($hk === '' && $nk === '') {
        return null;
    }
    $where = [];
    $params = [today()];
    if ($hk !== '') {
        $where[] = 'hn_key = ?';
        $params[] = $hk;
    }
    if ($nk !== '') {
        $where[] = 'name_key = ?';
        $params[] = $nk;
    }
    $st = store()->prepare('SELECT t.*, d.name AS dept_name FROM tickets t LEFT JOIN departments d ON d.id = t.dept_id
                            WHERE t.qdate = ? AND (' . implode(' OR ', $where) . ') ORDER BY t.id DESC LIMIT 1');
    $st->execute($params);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $r['match'] = ($hk !== '' && $r['hn_key'] === $hk) ? 'HN' : 'ชื่อ-นามสกุล';
    return $r;
}

function status_text(string $s): string
{
    $m = ['wait' => 'รอเรียก', 'call' => 'กำลังให้บริการ', 'done' => 'เสร็จแล้ว', 'skip' => 'ข้าม/ไม่มา'];
    return isset($m[$s]) ? $m[$s] : $s;
}

function ticket_create(int $deptId, array $data): int
{
    $dept = department($deptId);
    if (!$dept) {
        throw new RuntimeException('ไม่พบแผนก');
    }
    $label = isset($data['label']) && $data['label'] !== '' ? $data['label'] : next_label($dept['prefix']);
    $st = store()->prepare('INSERT INTO tickets (qdate, dept_id, label, pid, hn, seq, fullname, source, status, priority, note, created_at, hn_key, name_key)
                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $st->execute([
        today(), $deptId, $label,
        isset($data['pid']) ? $data['pid'] : null,
        isset($data['hn']) ? $data['hn'] : null,
        isset($data['seq']) ? $data['seq'] : null,
        isset($data['fullname']) ? $data['fullname'] : null,
        isset($data['source']) ? $data['source'] : 'manual',
        'wait',
        !empty($data['priority']) ? 1 : 0,
        isset($data['note']) ? $data['note'] : null,
        isset($data['created_at']) ? $data['created_at'] : now_str(),
        hn_key(isset($data['hn']) ? $data['hn'] : null, isset($data['pid']) ? $data['pid'] : null),
        name_key(isset($data['fullname']) ? $data['fullname'] : null),
    ]);
    return (int)store()->lastInsertId();
}

function record_call(array $t, string $counter)
{
    store()->prepare('INSERT INTO calls (ticket_id, dept_id, label, fullname, counter, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$t['id'], $t['dept_id'], $t['label'], $t['fullname'], $counter, now_str()]);
}

/** ปิดบังชื่อ: "นายสมชาย ใจดี" -> "นายสมชาย ใ***" */
function mask_name($name, string $mode): string
{
    $name = trim((string)$name);
    if ($mode === 'none' || $name === '') {
        return '';
    }
    if ($mode === 'full') {
        return $name;
    }
    $parts = preg_split('/\s+/u', $name);
    if (count($parts) < 2) {
        return $name;
    }
    $last = array_pop($parts);
    return implode(' ', $parts) . ' ' . mb_substr($last, 0, 1, 'UTF-8') . '***';
}

/* ---------- transaction แบบ IMMEDIATE (กันสองช่องเรียกคิวเดียวกันพร้อมกัน) ---------- */

function tx_begin()
{
    store()->exec('BEGIN IMMEDIATE');
}

function tx_commit()
{
    store()->exec('COMMIT');
}

function tx_rollback()
{
    try {
        store()->exec('ROLLBACK');
    } catch (Exception $e) {
        // ไม่มี transaction ค้าง
    }
}

/* ---------- YouTube ---------- */

/**
 * แปลงลิงก์ YouTube เป็น ['type' => 'video'|'list', 'id' => ...] หรือ null
 * รองรับ: watch?v=, youtu.be/, /shorts/, /live/, /embed/, playlist?list=, หรือใส่แค่รหัสวิดีโอ 11 ตัว
 */
/** ลิงก์สตรีมจาก OBS: http(s) เท่านั้น · .m3u8 = HLS · อื่น ๆ = WebRTC WHEP (เช่น MediaMTX http://IP:8889/obs/whep) */
function stream_parse($url)
{
    $url = trim((string)$url);
    if ($url === '' || !preg_match('~^https?://[^\s"\'<>]+$~i', $url)) {
        return null;
    }
    $path = (string)parse_url($url, PHP_URL_PATH);
    if (preg_match('~\.m3u8$~i', $path)) {
        return ['kind' => 'hls', 'url' => $url];
    }
    // MediaMTX: ใส่แค่ http://IP:8889/obs ก็ได้ — เติม /whep ให้
    if (!preg_match('~/whep/?$~i', $path)) {
        $url = preg_replace('~/?(\?|$)~', '/whep$1', $url, 1);
    }
    return ['kind' => 'whep', 'url' => $url];
}

/**
 * ลิงก์ Canva -> ลิงก์ฝัง (embed) มาตรฐาน https://www.canva.com/design/{ID}/{TOKEN}/view?embed
 * รับได้ทั้งลิงก์ Share/Embed, ลิงก์ view/watch, โค้ด HTML ฝัง (<iframe src=…>) และลิงก์สั้น canva.link (ถ้าเซิร์ฟเวอร์ออกเน็ตได้)
 */
function canva_embed_url($text, bool $resolve = false)
{
    $text = html_entity_decode(trim((string)$text), ENT_QUOTES, 'UTF-8');
    if ($text === '') {
        return null;
    }
    if (preg_match('~https?://(?:www\.)?canva\.com/design/([A-Za-z0-9_-]{6,40})(?:/([A-Za-z0-9_-]{6,60}))?(?:/(?:view|watch|edit))?~i', $text, $m)) {
        return 'https://www.canva.com/design/' . $m[1] . (isset($m[2]) && $m[2] !== '' && !in_array(strtolower($m[2]), ['view', 'watch', 'edit'], true) ? '/' . $m[2] : '') . '/view?embed';
    }
    if (preg_match('~data-design-id=["\']([A-Za-z0-9_-]{6,40})["\']~', $text, $m)) {
        return 'https://www.canva.com/design/' . $m[1] . '/view?embed';
    }
    if ($resolve && preg_match('~^https://(?:www\.)?canva\.link/[A-Za-z0-9_-]{3,60}$~i', $text) && function_exists('curl_init')) {
        $ch = curl_init($text);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => 'Mozilla/5.0 mQ']);
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        $proxy = trim((string)app_settings()['tts_proxy']);
        if ($proxy !== '') {
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
        }
        curl_exec($ch);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        return $final !== $text ? canva_embed_url($final, false) : null;
    }
    return null;
}

/** แยกหลายลิงก์ (บรรทัดละลิงก์ หรือโค้ดฝังหลายชุด) -> [embed urls], สูงสุด 20 */
function canva_parse_list($text, bool $resolve = false, &$bad = null)
{
    $bad = [];
    $out = [];
    $text = (string)$text;
    // โค้ด HTML ฝังหลายบรรทัด: ดึงทุก src/ลิงก์ canva ออกมา
    if (stripos($text, '<iframe') !== false || stripos($text, 'data-design-id') !== false) {
        preg_match_all('~https?://(?:www\.)?canva\.com/design/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)?/(?:view|watch)[^"\'\s<]*|data-design-id=["\'][A-Za-z0-9_-]+["\']~i', $text, $mm);
        $lines = $mm[0];
    } else {
        $lines = preg_split('~[\r\n]+~', $text);
    }
    foreach ($lines as $ln) {
        $ln = trim($ln);
        if ($ln === '') {
            continue;
        }
        $u = canva_embed_url($ln, $resolve);
        if ($u) {
            if (!in_array($u, $out, true)) {
                $out[] = $u;
            }
        } else {
            $bad[] = mb_substr($ln, 0, 80);
        }
        if (count($out) >= 20) {
            break;
        }
    }
    return $out;
}

/** สื่อที่แสดงบนจอ: null = ไม่มี (คิวเต็มจอ) */
function screen_media(array $screen)
{
    $type = isset($screen['media_type']) ? (string)$screen['media_type'] : 'youtube';
    if ($type === 'obs_cam') {
        $label = trim((string)$screen['cam_label']);
        return ['type' => 'cam', 'label' => $label !== '' ? $label : 'OBS Virtual Camera'];
    }
    if ($type === 'obs_stream') {
        $st = stream_parse($screen['media_url']);
        return $st ? ['type' => 'stream', 'kind' => $st['kind'], 'url' => $st['url']] : null;
    }
    if ($type === 'canva') {
        $urls = canva_parse_list(isset($screen['canva_urls']) ? $screen['canva_urls'] : '');
        $sec = isset($screen['media_interval']) ? max(5, min(600, (int)$screen['media_interval'])) : 20;
        return $urls ? ['type' => 'canva', 'urls' => $urls, 'sec' => $sec] : null;
    }
    if ($type === 'none') {
        return null;
    }
    $yt = youtube_parse($screen['youtube_url']);
    return $yt ? ['type' => 'youtube', 'yt' => $yt] : null;
}

function screen_media_key(array $screen): string
{
    return md5(implode('|', [isset($screen['media_type']) ? $screen['media_type'] : '', $screen['youtube_url'],
        isset($screen['media_url']) ? $screen['media_url'] : '', isset($screen['cam_label']) ? $screen['cam_label'] : '',
        isset($screen['canva_urls']) ? $screen['canva_urls'] : '', isset($screen['media_interval']) ? $screen['media_interval'] : '']));
}

function youtube_parse($url)
{
    $url = trim((string)$url);
    if ($url === '') {
        return null;
    }
    if (preg_match('/[?&]list=([A-Za-z0-9_-]{10,64})/', $url, $m) && strpos($url, 'v=') === false) {
        return ['type' => 'list', 'id' => $m[1]];
    }
    if (preg_match('~(?:v=|youtu\.be/|/shorts/|/live/|/embed/)([A-Za-z0-9_-]{11})~', $url, $m)
        || preg_match('/^([A-Za-z0-9_-]{11})$/', $url, $m)) {
        $r = ['type' => 'video', 'id' => $m[1]];
        if (preg_match('/[?&]list=([A-Za-z0-9_-]{10,64})/', $url, $l)) {
            $r['list'] = $l[1]; // วิดีโอในเพลย์ลิสต์: เล่นต่อทั้งลิสต์
        }
        return $r;
    }
    return null;
}

/** URL สำหรับฝัง (ไม่มี origin — ให้ JS เติมตามโดเมนจริง) เล่นอัตโนมัติ วนซ้ำ ปิดเสียงไว้ก่อน */
function youtube_embed_src(array $yt): string
{
    $q = ['autoplay' => 1, 'mute' => 1, 'loop' => 1, 'controls' => 0, 'rel' => 0, 'playsinline' => 1, 'enablejsapi' => 1, 'iv_load_policy' => 3];
    if ($yt['type'] === 'list') {
        $q['list'] = $yt['id'];
        return 'https://www.youtube-nocookie.com/embed/videoseries?' . http_build_query($q);
    }
    if (!empty($yt['list'])) {
        $q['list'] = $yt['list'];
    } else {
        $q['playlist'] = $yt['id']; // จำเป็นสำหรับ loop วิดีโอเดียว
    }
    return 'https://www.youtube-nocookie.com/embed/' . $yt['id'] . '?' . http_build_query($q);
}

/** ช่องบริการที่จอนี้แสดง: ['<dept_id>' => ['ห้องตรวจ 1', ...]] — ว่าง = ทุกช่อง */
function screen_counter_filter(array $screen): array
{
    $f = json_decode((string)$screen['counter_filter'], true);
    return is_array($f) ? $f : [];
}
