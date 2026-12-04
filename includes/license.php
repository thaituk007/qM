<?php
/**
 * รหัสทดสอบโปรแกรม (รุ่นทดสอบ) — รหัส 12 หลัก รูปแบบ XXXX-XXXX-XXXX
 *
 * - แพ็กเกจรุ่นทดสอบมีไฟล์ includes/license_key.php บรรจุ "กุญแจตรวจรหัส" ที่เครื่องมือ mQ DevKey
 *   ของผู้พัฒนาคำนวณจากรหัสลับในใจผู้พัฒนา (PBKDF2-SHA256) — แพ็กเกจปกติไม่มีกุญแจ = รุ่นเต็ม ไม่ต้องใช้รหัส
 * - รหัส 12 หลัก (ตัวอักษร Crockford Base32 ไม่มี I L O U) = 60 บิต:
 *     2 บิต รุ่นรหัส (=1) · 1 บิต ผูก HOSPCODE · 14 บิต วันหมดอายุ (นับวันจาก 1 ม.ค. 2026, 0 = ไม่จำกัด)
 *     43 บิต ลายมือชื่อ HMAC-SHA256(กุญแจ, ข้อมูลข้างต้น + HOSPCODE ถ้าผูก)
 * - ใช้แค่ hash_hmac (มีใน PHP ทุกเครื่อง) ไม่ต้องใช้ openssl
 */

const LICENSE_GRACE_DAYS = 7;     // หมดอายุแล้วยังใช้ได้อีกกี่วัน (แสดงแถบเตือนสีแดง)
const LICENSE_WARN_DAYS = 7;      // เหลือน้อยกว่านี้ = เตือนล่วงหน้า
const LICENSE_EPOCH = '2026-01-01';
const LICENSE_ALPHA = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

/** กุญแจตรวจรหัส (hex) และลายนิ้วมือ จากแพ็กเกจรุ่นทดสอบ */
function license_keyinfo(): array
{
    static $k = null;
    if ($k === null) {
        $k = ['key' => '', 'fp' => '', 'legacy' => false];
        $f = __DIR__ . '/license_key.php';
        $v = is_file($f) ? include $f : null;
        if (is_array($v) && isset($v['key']) && preg_match('/^[0-9a-f]{64}$/', (string)$v['key'])) {
            $k['key'] = (string)$v['key'];
            $k['fp'] = isset($v['fp']) ? (string)$v['fp'] : '';
        }
        // แพ็กเกจรุ่นทดสอบรูปแบบเก่า (1.10.0) — ยังเป็นรุ่นทดสอบ แต่ต้องติดตั้งแพ็กเกจรุ่นทดสอบใหม่
        $old = __DIR__ . '/license_pub.php';
        if ($k['key'] === '' && is_file($old) && trim((string)(include $old)) !== '') {
            $k['legacy'] = true;
        }
    }
    return $k;
}

/** แพ็กเกจนี้เป็นรุ่นทดสอบ (ต้องใช้รหัส) หรือไม่ */
function license_is_test(): bool
{
    $k = license_keyinfo();
    return $k['key'] !== '' || $k['legacy'];
}

/** จัดรูปรหัส: ตัดช่องว่าง/ขีด ตัวพิมพ์ใหญ่ O→0 I,L→1 แล้วใส่ขีดทุก 4 ตัว */
function license_normalize(string $code): string
{
    $c = strtoupper(preg_replace('/[\s\-_.]+/', '', $code));
    $c = strtr($c, ['O' => '0', 'I' => '1', 'L' => '1']);
    return strlen($c) === 12 ? implode('-', str_split($c, 4)) : $c;
}

function license_days(string $ymd): int
{
    return (int)round((strtotime($ymd . ' 00:00:00 UTC') - strtotime(LICENSE_EPOCH . ' 00:00:00 UTC')) / 86400);
}

/**
 * ถอดและตรวจรหัส 12 หลัก — คืน payload (array) หรือ string ข้อความผิดพลาด
 * payload: h = HOSPCODE ที่ผูก ('' = ไม่ผูก), e = วันหมดอายุ Y-m-d ('' = ไม่จำกัด), i = รหัสแบบย่อ
 */
function license_decode(string $code, $hosp = null)
{
    $info = license_keyinfo();
    if ($info['key'] === '') {
        return $info['legacy'] ? 'แพ็กเกจรุ่นทดสอบนี้เป็นรูปแบบเก่า (1.10.0) — กรุณาติดตั้งแพ็กเกจรุ่นทดสอบใหม่จากผู้พัฒนา' : 'โปรแกรมชุดนี้ไม่ใช่รุ่นทดสอบ';
    }
    $c = str_replace('-', '', license_normalize($code));
    if ($c === '') {
        return 'ยังไม่ได้ใส่รหัสทดสอบ';
    }
    if (strlen($c) !== 12 || strspn($c, LICENSE_ALPHA) !== 12) {
        return 'รหัสต้องเป็นตัวอักษร/ตัวเลข 12 หลัก เช่น AB12-CD34-EF56';
    }
    $bits = '';
    for ($i = 0; $i < 12; $i++) {
        $bits .= str_pad(decbin(strpos(LICENSE_ALPHA, $c[$i])), 5, '0', STR_PAD_LEFT);
    }
    $head = substr($bits, 0, 17);
    if (substr($head, 0, 2) !== '01') {
        return 'รหัสไม่ถูกต้อง (ตรวจตัวอักษรอีกครั้ง)';
    }
    $bound = $head[2] === '1';
    $days = bindec(substr($head, 3, 14));
    if ($hosp === null) {
        $hosp = trim((string)app_settings()['hospcode']);
    }
    $hosp = preg_replace('/\D/', '', (string)$hosp);
    if (!hash_equals(license_mac($info['key'], $head, $bound ? $hosp : ''), substr($bits, 17))) {
        return $bound
            ? 'รหัสไม่ถูกต้อง หรือไม่ตรงกับ HOSPCODE ' . ($hosp !== '' ? $hosp : '(ยังไม่ได้ตั้ง)') . ' ของหน่วยบริการนี้'
            : 'รหัสไม่ถูกต้อง (ตรวจตัวอักษรอีกครั้ง หรือขอรหัสใหม่จากผู้พัฒนา)';
    }
    return [
        'h' => $bound ? $hosp : '',
        'e' => $days === 0 ? '' : date('Y-m-d', strtotime(LICENSE_EPOCH . ' +' . $days . ' days')),
        'i' => substr($c, 0, 4) . '-••••-' . substr($c, 8, 4),
        'n' => (string)app_settings()['unit_name'],
    ];
}

/** 43 บิตแรกของ HMAC-SHA256 เป็นสตริง 0/1 (ไม่ใช้ตัวเลขใหญ่ — ใช้ได้กับ PHP 32 บิต) */
function license_mac(string $keyHex, string $head, string $hosp): string
{
    $mac = hash_hmac('sha256', 'mQ|1|' . $head . '|' . $hosp, hex2bin($keyHex));
    $bits = '';
    foreach (str_split(substr($mac, 0, 11)) as $h) {
        $bits .= str_pad(decbin(hexdec($h)), 4, '0', STR_PAD_LEFT);
    }
    return substr($bits, 0, 43);
}

/** วันที่ปัจจุบันที่ใช้ตรวจอายุ — กันย้อนนาฬิกาเครื่อง (ใช้วันที่มากที่สุดที่เคยเห็น) */
function license_today(): string
{
    $now = date('Y-m-d');
    $seen = (string)setting_get('license_seen', '');
    if ($seen > $now) {
        return $seen;
    }
    if ($seen !== $now) {
        setting_set('license_seen', $now);
    }
    return $now;
}

/**
 * สถานะรุ่นทดสอบ
 * status: full (รุ่นเต็ม) | valid | expiring | grace | expired | missing | invalid
 * locked: true = ปิดการเรียกคิว/ดึงคิว (ข้อมูลยังอยู่ครบ)
 */
function license_state(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) {
        return $cache;
    }
    if (!license_is_test()) {
        return $cache = ['test' => false, 'status' => 'full', 'locked' => false, 'msg' => '', 'payload' => null, 'days_left' => null];
    }
    $code = (string)setting_get('license_code', '');
    $p = license_decode($code);
    $base = ['test' => true, 'locked' => true, 'code' => $code, 'payload' => is_array($p) ? $p : null, 'days_left' => null];
    if (!is_array($p)) {
        return $cache = $base + ['status' => $code === '' ? 'missing' : 'invalid', 'msg' => $p];
    }
    if ($p['e'] === '') {
        $base['locked'] = false;
        return $cache = $base + ['status' => 'valid', 'msg' => 'ใช้งานได้ไม่จำกัดเวลา'];
    }
    $today = license_today();
    $left = (int)round((strtotime($p['e'] . ' 00:00:00 UTC') - strtotime($today . ' 00:00:00 UTC')) / 86400);
    $base['days_left'] = $left;
    if ($left >= 0) {
        $base['locked'] = false;
        $st = $left < LICENSE_WARN_DAYS ? 'expiring' : 'valid';
        return $cache = $base + ['status' => $st, 'msg' => 'ทดสอบได้ถึง ' . thai_date_short($p['e']) . ($left === 0 ? ' (วันสุดท้าย)' : ' (อีก ' . $left . ' วัน)')];
    }
    if (-$left <= LICENSE_GRACE_DAYS) {
        $base['locked'] = false;
        $g = LICENSE_GRACE_DAYS + $left;
        return $cache = $base + ['status' => 'grace', 'msg' => 'หมดอายุเมื่อ ' . thai_date_short($p['e']) . ' — ใช้งานต่อได้อีก ' . $g . ' วัน กรุณาขอรหัสใหม่จากผู้พัฒนา'];
    }
    return $cache = $base + ['status' => 'expired', 'msg' => 'รุ่นทดสอบหมดอายุเมื่อ ' . thai_date_short($p['e']) . ' — กรุณาขอรหัสใหม่จากผู้พัฒนา'];
}

function license_locked(): bool
{
    $s = license_state();
    return !empty($s['locked']);
}

/** ข้อความสั้นสำหรับลายน้ำบนจอ/ท้ายหน้า */
function license_badge(): string
{
    $s = license_state();
    if (!$s['test']) {
        return '';
    }
    if ($s['payload'] && $s['payload']['e'] === '' && !$s['locked']) {
        return 'ลงทะเบียนแล้ว · ' . $s['payload']['n'];
    }
    if ($s['payload'] && !$s['locked']) {
        return 'รุ่นทดสอบ · ' . $s['payload']['n'] . ' · ถึง ' . thai_date_short($s['payload']['e']);
    }
    return $s['status'] === 'expired' ? 'รุ่นทดสอบ · หมดอายุแล้ว' : 'รุ่นทดสอบ · ยังไม่ได้ใส่รหัสที่ใช้ได้';
}

/** หยุด API ที่เปลี่ยนแปลงคิวเมื่อรุ่นทดสอบถูกล็อก */
function license_guard_api()
{
    if (license_locked()) {
        $s = license_state();
        json_out(['ok' => false, 'error' => 'ระบบรุ่นทดสอบถูกล็อก: ' . $s['msg'] . ' (ผู้ดูแลระบบใส่รหัสใหม่ที่เมนู รหัสทดสอบ)', 'license_locked' => true], 403);
    }
}

function thai_date_short(string $ymd): string
{
    $t = strtotime($ymd);
    if (!$t) {
        return $ymd;
    }
    $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    return (int)date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . ((int)date('Y', $t) + 543);
}
