<?php
/**
 * อ่านโครงสร้างฐานข้อมูลต้นทาง เพื่อให้ผู้ดูแลเลือก ฐาน / ตาราง / คอลัมน์ จากของจริง (อ่านอย่างเดียว)
 * POST {host, port, user, password(ว่าง=ใช้รหัสเดิม), charset, dbname, service_table, person_table}
 */
$AUTH = 'admin';
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only'], 405);
}
csrf_check();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$saved = source_config();
$cfg = [
    'host' => trim((string)(isset($in['host']) ? $in['host'] : $saved['host'])),
    'port' => (int)(isset($in['port']) ? $in['port'] : $saved['port']) ?: 3306,
    'user' => trim((string)(isset($in['user']) ? $in['user'] : $saved['user'])),
    'password' => isset($in['password']) && $in['password'] !== '' ? (string)$in['password'] : $saved['password'],
    'charset' => isset($in['charset']) && isset(charset_options()[$in['charset']]) ? $in['charset'] : 'utf8',
    'dbname' => ident((string)(isset($in['dbname']) ? $in['dbname'] : '')),
];

try {
    // เชื่อมต่อแบบยังไม่เลือกฐาน เพื่อดึงรายชื่อฐานทั้งหมด
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']), $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5,
    ]);
    $dbs = array_values(array_filter($pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN), function ($d) {
        return !in_array(strtolower($d), ['information_schema', 'mysql', 'performance_schema', 'sys'], true);
    }));
    $out = ['ok' => true, 'databases' => $dbs, 'tables' => [], 'service_columns' => [], 'person_columns' => [], 'detected' => null];

    if ($cfg['dbname'] !== '' && in_array($cfg['dbname'], $dbs, true)) {
        $pdo->exec('USE `' . $cfg['dbname'] . '`');
        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $out['tables'] = $tables;
        $lower = array_map('strtolower', $tables);
        if (in_array('m_service', $lower, true)) {
            $out['detected'] = 'mypcu';
        } elseif (in_array('ovst', $lower, true) && in_array('patient', $lower, true)) {
            $out['detected'] = 'hosxp';
        } elseif (in_array('visit', $lower, true) && in_array('person', $lower, true)) {
            $out['detected'] = 'jhcis';
        }
        foreach (['service' => 'service_table', 'person' => 'person_table'] as $k => $f) {
            $t = ident((string)(isset($in[$f]) ? $in[$f] : ''));
            $real = null;
            foreach ($tables as $x) {
                if (strcasecmp($x, $t) === 0) {
                    $real = $x;
                }
            }
            if ($real) {
                $out[$k . '_columns'] = $pdo->query('SHOW COLUMNS FROM `' . $real . '`')->fetchAll(PDO::FETCH_COLUMN);
            }
        }
    } elseif ($cfg['dbname'] !== '') {
        $out['warning'] = 'ไม่พบฐานข้อมูล ' . $cfg['dbname'] . ' หรือผู้ใช้นี้ไม่มีสิทธิ์';
    }
    json_out($out);
} catch (Exception $e) {
    json_out(['ok' => false, 'error' => 'เชื่อมต่อไม่ได้: ' . $e->getMessage()]);
}
