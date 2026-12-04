<?php
/**
 * เชื่อมต่อฐานข้อมูล MyPCU (MySQL/MariaDB, โครงสร้างมาตรฐาน 43 แฟ้ม) — อ่านอย่างเดียว
 * ดึงผู้มารับบริการวันนี้จากแฟ้ม SERVICE + ชื่อจากแฟ้ม PERSON
 */

function source_config(): array
{
    $cfg = setting_get('source_db', null);
    if (!is_array($cfg) || empty($cfg['dbname'])) {
        $file = dirname(__DIR__) . '/config.php';
        $cfg = is_file($file) ? (include $file) : [];
        if (is_array($cfg) && !empty($cfg['dbname'])) {
            setting_set('source_db', $cfg);
        }
    }
    return array_merge(
        ['host' => '127.0.0.1', 'port' => 3306, 'dbname' => '', 'user' => '', 'password' => '', 'charset' => 'utf8'],
        is_array($cfg) ? $cfg : []
    );
}

function source_connect(array $cfg = null, bool $persistent = false): PDO
{
    if ($cfg === null) {
        $cfg = source_config();
    }
    if (empty($cfg['dbname'])) {
        throw new RuntimeException('ยังไม่ได้ตั้งค่าฐานข้อมูลต้นทาง (MyPCU/JHCIS/HOSxP PCU)');
    }
    $charset = isset(charset_options()[$cfg['charset']]) ? $cfg['charset'] : 'utf8';
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $cfg['host'], (int)$cfg['port'], $cfg['dbname'], $charset);
    return new PDO($dsn, $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => $persistent ? 3 : 5,
        // ดึงคิวอัตโนมัติ: ใช้การเชื่อมต่อค้างไว้ซ้ำ ไม่ต้องเปิดใหม่ทุกรอบ (เร็วขึ้นมากเมื่อฐานอยู่คนละเครื่อง)
        PDO::ATTR_PERSISTENT => $persistent,
    ]);
}

/** ตัวเลือกการเข้ารหัสภาษาไทยของฐานต้นทาง */
function charset_options(): array
{
    return [
        'utf8' => 'utf8 (แนะนำ — ใช้ได้กับตาราง utf8 และ tis620 ที่ตั้งค่าถูกต้อง)',
        'utf8mb4' => 'utf8mb4',
        'tis620' => 'tis620',
        'latin1' => 'latin1 → ไทย TIS-620 (ชื่อเป็นภาษาต่างดาว / HOSxP รุ่นเก่า)',
    ];
}

/** แปลงข้อความ TIS-620 เป็น UTF-8 (ไม่ต้องพึ่ง iconv): ไบต์ 0xA1-0xFB = U+0E01-U+0E5B */
function tis620_to_utf8($s): string
{
    $s = (string)$s;
    if ($s === '' || preg_match('//u', $s)) {
        return $s; // เป็น UTF-8 ถูกต้องอยู่แล้ว (ข้อความ TIS-620 ภาษาไทยจะไม่ผ่านการตรวจนี้)
    }
    $out = '';
    $len = strlen($s);
    for ($i = 0; $i < $len; $i++) {
        $b = ord($s[$i]);
        if ($b < 0x80) {
            $out .= $s[$i];
        } elseif ($b >= 0xA1 && $b <= 0xFB) {
            $cp = $b + 0x0D60;
            $out .= chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
    }
    return $out;
}

/** ข้อความจากฐานต้นทาง -> UTF-8 ตาม charset ที่เลือก */
function source_text($s): string
{
    $cs = source_config()['charset'];
    return ($cs === 'tis620' || $cs === 'latin1') ? tis620_to_utf8($s) : (string)$s;
}

function ident(string $s): string
{
    return preg_replace('/[^A-Za-z0-9_]/', '', $s);
}

/**
 * ระบบต้นทางที่รองรับ — แต่ละแบบกำหนดตาราง/คอลัมน์เริ่มต้นไว้ แก้เองได้ที่หน้าตั้งค่า
 *  - MyPCU : m_service (การมารับบริการ) + m_person (ชื่อ NAME2/LNAME2)
 *  - JHCIS : visit + person (ฐาน jhcisdb, MySQL พอร์ตเริ่มต้น 3333)
 *  - HOSxP PCU : ovst + patient (เชื่อมด้วย hn, แผนกตรวจ main_dep ใช้ส่งคิวเข้าแผนกได้)
 */
function source_presets(): array
{
    return [
        'mypcu' => [
            'label' => 'MyPCU', 'port' => 3306,
            'map' => [
                'service' => ['table' => 'm_service', 'seq' => 'SEQ', 'pid' => 'PID', 'hn' => 'HN', 'date' => 'DATE_SERV', 'time' => 'TIME_SERV', 'hospcode' => 'HOSPCODE', 'clinic' => 'CLINIC'],
                'person'  => ['table' => 'm_person', 'pid' => 'PID', 'prename' => 'PRENAME', 'name' => 'NAME2', 'lname' => 'LNAME2', 'hospcode' => 'HOSPCODE'],
            ],
        ],
        'jhcis' => [
            'label' => 'JHCIS', 'port' => 3333,
            'map' => [
                'service' => ['table' => 'visit', 'seq' => 'visitno', 'pid' => 'pid', 'hn' => 'pid', 'date' => 'visitdate', 'time' => 'timestart', 'hospcode' => 'pcucodeperson', 'clinic' => ''],
                'person'  => ['table' => 'person', 'pid' => 'pid', 'prename' => 'prename', 'name' => 'fname', 'lname' => 'lname', 'hospcode' => 'pcucodeperson'],
            ],
        ],
        'hosxp' => [
            'label' => 'HOSxP PCU', 'port' => 3306,
            'map' => [
                'service' => ['table' => 'ovst', 'seq' => 'vn', 'pid' => 'hn', 'hn' => 'hn', 'date' => 'vstdate', 'time' => 'vsttime', 'hospcode' => '', 'clinic' => 'main_dep'],
                'person'  => ['table' => 'patient', 'pid' => 'hn', 'prename' => 'pname', 'name' => 'fname', 'lname' => 'lname', 'hospcode' => ''],
            ],
        ],
    ];
}

/** mypcu | jhcis | custom */
function source_type(): string
{
    $t = (string)setting_get('source_type', 'mypcu');
    return in_array($t, ['mypcu', 'jhcis', 'hosxp', 'custom'], true) ? $t : 'mypcu';
}

function source_label(): string
{
    $t = source_type();
    $p = source_presets();
    return isset($p[$t]) ? $p[$t]['label'] : 'ฐานข้อมูลต้นทาง';
}

function default_table_map(): array
{
    $t = source_type();
    $p = source_presets();
    return isset($p[$t]) ? $p[$t]['map'] : $p['mypcu']['map'];
}

function table_map(): array
{
    $map = default_table_map();
    $ov = setting_get('table_map', []);
    // ปรับค่าที่เคยบันทึกไว้แบบเดิม (NAME/LNAME) ให้เป็น NAME2/LNAME2 ของ MyPCU — ทำครั้งเดียว
    if (is_array($ov) && source_type() === 'mypcu' && !setting_get('map_name2_done', false)) {
        if (isset($ov['person']['name']) && strcasecmp($ov['person']['name'], 'NAME') === 0) {
            $ov['person']['name'] = 'NAME2';
        }
        if (isset($ov['person']['lname']) && strcasecmp($ov['person']['lname'], 'LNAME') === 0) {
            $ov['person']['lname'] = 'LNAME2';
        }
        setting_set('table_map', $ov);
        setting_set('map_name2_done', true);
    }
    if (is_array($ov)) {
        foreach ($map as $t => $cols) {
            foreach ($cols as $k => $v) {
                if (isset($ov[$t][$k])) {
                    $map[$t][$k] = ident((string)$ov[$t][$k]); // '' = ไม่ใช้คอลัมน์นี้
                }
            }
        }
    }
    return $map;
}

/** หาชื่อตารางจริงแบบไม่สนตัวพิมพ์ (service / SERVICE) */
/**
 * แคชโครงสร้างฐานต้นทาง (รายชื่อตาราง/คอลัมน์) — เปิดใช้ตอนดึงคิวอัตโนมัติ
 * ไม่ต้องถาม SHOW TABLES / SHOW COLUMNS ทุกรอบ · หมดอายุ 10 นาที หรือเมื่อเปลี่ยนการตั้งค่าฐาน/ตาราง
 */
function source_schema_cache(bool $enable = null)
{
    if ($enable !== null) {
        $GLOBALS['__src_schema_on'] = $enable;
        $GLOBALS['__src_schema'] = null;
    }
    if (empty($GLOBALS['__src_schema_on'])) {
        return null;
    }
    if (empty($GLOBALS['__src_schema'])) {
        $sig = md5(json_encode([source_config(), setting_get('table_map', []), source_type()]));
        $c = setting_get('src_schema', []);
        $GLOBALS['__src_schema'] = (is_array($c) && isset($c['sig']) && $c['sig'] === $sig && time() - (int)$c['ts'] < 600)
            ? $c : ['sig' => $sig, 'ts' => time(), 'tables' => null, 'cols' => []];
    }
    return $GLOBALS['__src_schema'];
}

function source_schema_store(string $k, $v, string $sub = null)
{
    if (source_schema_cache() === null) {
        return;
    }
    if ($sub === null) {
        $GLOBALS['__src_schema'][$k] = $v;
    } else {
        $GLOBALS['__src_schema'][$k][$sub] = $v;
    }
    setting_set('src_schema', $GLOBALS['__src_schema']);
}

function source_resolve_table(PDO $pdo, string $name)
{
    static $tables = null;
    if ($tables === null) {
        $c = source_schema_cache();
        if ($c !== null && is_array($c['tables'])) {
            $tables = $c['tables'];
        } else {
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            if ($c !== null) {
                source_schema_store('tables', $tables);
            }
        }
    }
    // ลองชื่อที่ตั้งไว้ก่อน แล้วค่อยลองชื่อสำรอง (m_service <-> service, m_person <-> person)
    $base = preg_replace('/^m_/i', '', $name);
    foreach ([$name, 'm_' . $base, $base] as $want) {
        foreach ($tables as $t) {
            if (strcasecmp($t, $want) === 0) {
                return $t;
            }
        }
    }
    return null;
}

/** คืนรายชื่อคอลัมน์จริง (key = ตัวพิมพ์เล็ก) */
function source_columns(PDO $pdo, string $table): array
{
    $info = source_column_info($pdo, $table);
    $out = [];
    foreach ($info as $k => $v) {
        $out[$k] = $v[0];
    }
    return $out;
}

/** [ตัวพิมพ์เล็ก => [ชื่อจริง, ชนิดข้อมูล]] */
function source_column_info(PDO $pdo, string $table): array
{
    static $mem = [];
    if (isset($mem[$table])) {
        return $mem[$table];
    }
    $c = source_schema_cache();
    if ($c !== null && isset($c['cols'][$table])) {
        return $mem[$table] = $c['cols'][$table];
    }
    $out = [];
    foreach ($pdo->query('SHOW COLUMNS FROM `' . ident($table) . '`')->fetchAll() as $col) {
        $out[strtolower($col['Field'])] = [$col['Field'], strtolower((string)$col['Type'])];
    }
    if ($c !== null) {
        source_schema_store('cols', $out, $table);
    }
    return $mem[$table] = $out;
}

function prename_text($code): string
{
    $code = trim((string)$code);
    $map = ['001' => 'ด.ช.', '002' => 'ด.ญ.', '003' => 'นาย', '004' => 'น.ส.', '005' => 'นาง'];
    if (isset($map[$code])) {
        return $map[$code];
    }
    return ctype_digit($code) ? '' : $code;
}

/**
 * เงื่อนไขวันที่ให้ฐานต้นทางใช้ index ได้ (ไม่ครอบคอลัมน์ด้วยฟังก์ชัน)
 * DATE → = วันที่ · DATETIME/TIMESTAMP → ช่วง 00:00 ถึงก่อนวันถัดไป · VARCHAR → 'YYYY-MM-DD' หรือ 'YYYYMMDD'
 */
function source_date_where(PDO $pdo, string $sv, callable $c, string $date = null): array
{
    $date = $date ?: date('Y-m-d');
    $m = table_map();
    $info = source_column_info($pdo, $sv);
    $want = strtolower($m['service']['date']);
    $type = isset($info[$want]) ? $info[$want][1] : '';
    $col = $c('date');
    if (strpos($type, 'datetime') === 0 || strpos($type, 'timestamp') === 0) {
        $where = $col . ' >= ? AND ' . $col . ' < ?';
        $params = [$date . ' 00:00:00', date('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00'];
    } elseif ($type === 'date') {
        $where = $col . ' = ?';
        $params = [$date];
    } else {
        $where = $col . ' IN (?, ?)';
        $params = [$date, str_replace('-', '', $date)];
    }
    $hosp = trim((string)app_settings()['hospcode']);
    $hcol = strtolower($m['service']['hospcode']);
    if ($hosp !== '' && isset($info[$hcol])) {
        $where .= ' AND s.`' . $info[$hcol][0] . '` = ?';
        $params[] = $hosp;
    }
    return [$where, $params];
}

/** ขั้นแรกของการดึงคิว: อ่านเฉพาะเลข SEQ ของวันนี้ (เบามาก ไม่ JOIN แฟ้มบุคคล) */
function source_today_seqs(PDO $pdo): array
{
    $m = table_map();
    $sv = source_resolve_table($pdo, $m['service']['table']);
    if (!$sv) {
        throw new RuntimeException('ไม่พบตาราง ' . $m['service']['table'] . ' ในฐาน ' . source_label() . ' (เลือกตารางได้ที่หน้า ตั้งค่า)');
    }
    $scol = source_columns($pdo, $sv);
    foreach (['seq', 'pid', 'date'] as $req) {
        if (!isset($scol[strtolower($m['service'][$req])])) {
            throw new RuntimeException('ตาราง ' . $sv . ' ไม่มีคอลัมน์ ' . $m['service'][$req]);
        }
    }
    $c = function ($key) use ($m, $scol) {
        $want = strtolower($m['service'][$key]);
        return isset($scol[$want]) ? 's.`' . $scol[$want] . '`' : null;
    };
    list($where, $params) = source_date_where($pdo, $sv, $c);
    $st = $pdo->prepare('SELECT DISTINCT ' . $c('seq') . ' FROM `' . $sv . '` s WHERE ' . $where . ' LIMIT 5000');
    $st->execute($params);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $seq) {
        $seq = trim((string)$seq);
        if ($seq !== '') {
            $out[] = $seq;
        }
    }
    return $out;
}

/**
 * ดึงผู้รับบริการวันนี้จาก MyPCU
 * คืน ['rows' => [...], 'warnings' => [...]]
 */
function source_today_visits(PDO $pdo, string $date = null, array $onlySeqs = null): array
{
    $date = $date ?: date('Y-m-d');
    $m = table_map();
    $warn = [];
    $sv = source_resolve_table($pdo, $m['service']['table']);
    if (!$sv) {
        throw new RuntimeException('ไม่พบตาราง ' . $m['service']['table'] . ' ในฐาน ' . source_label() . ' (เลือกตารางได้ที่หน้า ตั้งค่า)');
    }
    $scol = source_columns($pdo, $sv);
    foreach (['seq', 'pid', 'date'] as $req) {
        if (!isset($scol[strtolower($m['service'][$req])])) {
            throw new RuntimeException('ตาราง ' . $sv . ' ไม่มีคอลัมน์ ' . $m['service'][$req]);
        }
    }
    $c = function ($key) use ($m, $scol) {
        $want = strtolower($m['service'][$key]);
        return isset($scol[$want]) ? 's.`' . $scol[$want] . '`' : null;
    };

    $select = [$c('seq') . ' AS seq', $c('pid') . ' AS pid'];
    $select[] = ($c('hn') ?: 'NULL') . ' AS hn';
    $select[] = ($c('time') ?: 'NULL') . ' AS time_serv';
    $select[] = ($c('clinic') ?: 'NULL') . ' AS clinic';

    $join = '';
    $pv = source_resolve_table($pdo, $m['person']['table']);
    if ($pv) {
        $pcol = source_columns($pdo, $pv);
        $pc = function ($key) use ($m, $pcol) {
            $want = strtolower($m['person'][$key]);
            return isset($pcol[$want]) ? 'p.`' . $pcol[$want] . '`' : null;
        };
        if ($pc('pid')) {
            $on = $pc('pid') . ' = ' . $c('pid');
            if ($pc('hospcode') && $c('hospcode')) {
                $on .= ' AND ' . $pc('hospcode') . ' = ' . $c('hospcode');
            }
            $join = 'LEFT JOIN `' . $pv . '` p ON ' . $on;
            $select[] = ($pc('prename') ?: 'NULL') . ' AS prename';
            // ใช้ NAME2/LNAME2 เป็นหลัก ถ้าว่างจะใช้ NAME/LNAME แทน (กันชื่อหาย)
            $nameExpr = function ($key, $fallback) use ($pc, $pcol) {
                $main = $pc($key);
                $fb = isset($pcol[strtolower($fallback)]) ? 'p.`' . $pcol[strtolower($fallback)] . '`' : null;
                if ($main && $fb && $main !== $fb) {
                    return "COALESCE(NULLIF(TRIM($main), ''), $fb)";
                }
                return $main ?: ($fb ?: 'NULL');
            };
            $select[] = $nameExpr('name', 'NAME') . ' AS fname';
            $select[] = $nameExpr('lname', 'LNAME') . ' AS lname';
        }
    } else {
        $warn[] = 'ไม่พบตาราง ' . $m['person']['table'] . ' — จะแสดงเฉพาะเลขคิว ไม่มีชื่อ';
    }
    if (!$join) {
        $select[] = 'NULL AS prename, NULL AS fname, NULL AS lname';
    }

    list($where, $params) = source_date_where($pdo, $sv, $c);
    if ($onlySeqs !== null) {
        // ดึงรายละเอียดเฉพาะ SEQ ใหม่ (ไม่ต้องอ่านทั้งวันซ้ำทุกรอบ)
        if (!$onlySeqs) {
            return ['rows' => [], 'warnings' => $warn, 'service_table' => $sv, 'person_table' => $pv];
        }
        $where .= ' AND ' . $c('seq') . ' IN (' . implode(',', array_fill(0, count($onlySeqs), '?')) . ')';
        $params = array_merge($params, array_values($onlySeqs));
    }
    $order = $c('time') ? $c('time') . ', ' . $c('seq') : $c('seq');
    $sql = 'SELECT ' . implode(', ', $select) . ' FROM `' . $sv . '` s ' . $join . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT 2000';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    $rows = [];
    $seen = [];
    foreach ($st->fetchAll() as $r) {
        $seq = trim((string)$r['seq']);
        if ($seq === '' || isset($seen[$seq])) {
            continue; // SEQ ซ้ำ (เช่น JOIN PERSON ได้หลายแถว)
        }
        $seen[$seq] = true;
        $name = trim(prename_text(source_text($r['prename'])) . trim(source_text($r['fname'])) . ' ' . trim(source_text($r['lname'])));
        $t = preg_replace('/\D/', '', (string)$r['time_serv']);
        $time = strlen($t) >= 4 ? substr($t, 0, 2) . ':' . substr($t, 2, 2) . ':' . (strlen($t) >= 6 ? substr($t, 4, 2) : '00') : null;
        $rows[] = [
            'seq' => $seq,
            'pid' => (string)$r['pid'],
            'hn' => $r['hn'] !== null ? (string)$r['hn'] : null,
            'fullname' => $name !== '' ? $name : null,
            'time' => $time,
            'clinic' => $r['clinic'] !== null ? trim((string)$r['clinic']) : '',
        ];
    }
    return ['rows' => $rows, 'warnings' => $warn, 'service_table' => $sv, 'person_table' => $pv];
}

/**
 * นำผู้รับบริการใหม่จาก MyPCU เข้าคิวแผนกแรกรับ (is_intake)
 * $force = false จะทำงานตามรอบ auto_sync_sec เท่านั้น
 */
function sync_from_mypcu(bool $force = false): array
{
    $s = app_settings();
    $last = (int)setting_get('last_sync_ts', 0);
    if (function_exists('license_locked') && license_locked()) {
        return ['ok' => false, 'skipped' => true, 'imported' => 0, 'last_sync' => $last, 'license_locked' => true, 'error' => 'รุ่นทดสอบถูกล็อก: ' . license_state()['msg']];
    }
    $interval = max(3, (int)$s['auto_sync_sec']);
    // ฐานต้นทางมีปัญหา: เว้นช่วงอย่างน้อย 30 วินาที ไม่ให้หน้าจอค้างรอการเชื่อมต่อทุกรอบ
    if (!$force && (string)setting_get('last_sync_error', '') !== '') {
        $interval = max($interval, 30);
    }
    if (!$force && time() - $last < $interval) {
        return ['ok' => true, 'skipped' => true, 'imported' => 0, 'last_sync' => $last];
    }
    // ล็อกกันหลายเครื่องดึงพร้อมกัน (เครื่องอื่นข้ามไปเลย ไม่ต้องรอ)
    $lock = @fopen(dirname(__DIR__) . '/data/sync.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['ok' => true, 'skipped' => true, 'imported' => 0, 'last_sync' => $last];
    }
    try {
        return sync_run();
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function sync_run(): array
{
    setting_set('last_sync_ts', time());

    $intake = intake_department();
    if (!$intake) {
        return ['ok' => false, 'error' => 'ยังไม่ได้กำหนด "แผนกแรกรับ" (ติ๊กที่หน้า จัดการแผนก)'];
    }
    $pdo = store();
    $d = today();
    $t0 = microtime(true);
    try {
        source_schema_cache(true);
        // ขั้นที่ 1: อ่านเฉพาะเลข SEQ วันนี้ แล้วเทียบกับที่นำเข้าแล้ว
        try {
            $src = source_connect(null, true);
            $seqs = source_today_seqs($src);
        } catch (PDOException $e) {
            // การเชื่อมต่อที่ค้างไว้หลุด (เช่น ฐานต้นทางรีสตาร์ต) — เปิดใหม่อีกครั้ง
            $src = source_connect(null, false);
            $seqs = source_today_seqs($src);
        }
        $st = $pdo->prepare('SELECT seq FROM imported WHERE qdate = ?');
        $st->execute([$d]);
        $done = array_flip(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)));
        $new = [];
        foreach ($seqs as $q) {
            if (!isset($done[$q])) {
                $new[] = $q;
            }
        }
        // ขั้นที่ 2: ดึงชื่อ/เวลา/คลินิก เฉพาะรายใหม่ (ทีละ 500)
        $res = ['rows' => [], 'warnings' => []];
        foreach (array_chunk($new, 500) as $chunk) {
            $part = source_today_visits($src, null, $chunk);
            $res['rows'] = array_merge($res['rows'], $part['rows']);
            $res['warnings'] = $part['warnings'];
        }
        source_schema_cache(false);
    } catch (Exception $e) {
        source_schema_cache(false);
        setting_set('src_schema', []); // โครงสร้างอาจเปลี่ยน — อ่านใหม่รอบหน้า
        error_log('sync_from_mypcu: ' . $e->getMessage());
        setting_set('last_sync_error', $e->getMessage());
        return ['ok' => false, 'error' => 'ดึงข้อมูล ' . source_label() . ' ไม่สำเร็จ: ' . $e->getMessage()];
    }
    setting_set('last_sync_error', '');
    setting_set('last_sync_ms', (int)round((microtime(true) - $t0) * 1000));
    if (!$res['rows']) {
        return ['ok' => true, 'imported' => 0, 'duplicates' => [], 'total_today' => count($seqs), 'warnings' => $res['warnings'], 'last_sync' => time()];
    }

    // แผนกที่ผูกรหัสคลินิก (m_service.CLINIC) ไว้ — คิวเข้าแผนกนั้นโดยตรง ไม่ผ่านแผนกแรกรับ
    $byClinic = [];
    foreach (departments(true) as $dp) {
        foreach (array_filter(array_map('trim', explode(',', (string)$dp['clinic_codes'])), 'strlen') as $code) {
            $byClinic[$code] = (int)$dp['id'];
        }
    }

    $n = 0;
    $dups = [];
    tx_begin();
    try {
        $chk = $pdo->prepare('SELECT 1 FROM imported WHERE qdate = ? AND seq = ?');
        $ins = $pdo->prepare('INSERT INTO imported (qdate, seq) VALUES (?, ?)');
        foreach ($res['rows'] as $r) {
            $chk->execute([$d, $r['seq']]);
            if ($chk->fetchColumn()) {
                continue;
            }
            $ins->execute([$d, $r['seq']]);
            // คนเดิมมาซ้ำในวันเดียวกัน (HN/ชื่อ-นามสกุลตรง) -> ไม่ออกคิวใหม่ ใช้คิวเดิม
            $dup = find_duplicate_ticket($r['hn'], $r['pid'], $r['fullname']);
            if ($dup) {
                $dups[] = ['label' => $dup['label'], 'fullname' => $r['fullname'], 'match' => $dup['match']];
                continue;
            }
            $target = ($r['clinic'] !== '' && isset($byClinic[$r['clinic']])) ? $byClinic[$r['clinic']] : (int)$intake['id'];
            ticket_create($target, [
                'pid' => $r['pid'], 'hn' => $r['hn'], 'seq' => $r['seq'],
                'fullname' => $r['fullname'], 'source' => 'mypcu',
                'created_at' => $r['time'] ? $d . ' ' . $r['time'] : now_str(),
            ]);
            $n++;
        }
        tx_commit();
    } catch (Exception $e) {
        tx_rollback();
        throw $e;
    }
    if ($dups) {
        $prev = (int)setting_get('dup_skipped_' . $d, 0);
        setting_set('dup_skipped_' . $d, $prev + count($dups));
    }
    return ['ok' => true, 'imported' => $n, 'duplicates' => $dups, 'total_today' => count($seqs), 'warnings' => $res['warnings'], 'last_sync' => time()];
}
