<?php
/**
 * สถานะคิวสำหรับผู้รับบริการ (สแกน QR บนบัตรคิว) — status.php / api/status.php
 * ลิงก์มีรหัสลับ (k) ผูกกับ วันที่+เลขคิว → เดาลิงก์ของคนอื่นไม่ได้ · ไม่แสดงชื่อเต็ม/HN
 */
require_once __DIR__ . '/qrcode.php';
require_once __DIR__ . '/ticket_print.php';

function qr_secret(): string
{
    $s = (string)setting_get('qr_secret', '');
    if (strlen($s) < 32) {
        $s = bin2hex(random_bytes(24));
        setting_set('qr_secret', $s);
    }
    return $s;
}

function status_key(string $qdate, string $label): string
{
    return substr(hash_hmac('sha256', $qdate . '|' . strtoupper($label), qr_secret()), 0, 12);
}

/** ฐานลิงก์ที่มือถือเปิดได้: ตั้งเองในหน้าตั้งค่า หรือเดาจากที่อยู่ที่เปิดหน้านี้อยู่ */
function public_base_url(): string
{
    $u = rtrim(trim((string)app_settings()['public_url']), '/');
    if ($u !== '') {
        return $u;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
    return ($https ? 'https' : 'http') . '://' . $host . rtrim(app_url(''), '/');
}

/** ฐานลิงก์เป็น localhost (มือถือเปิดไม่ได้) หรือไม่ */
function public_url_is_local(): bool
{
    $h = (string)parse_url(public_base_url(), PHP_URL_HOST);
    return $h === '' || $h === 'localhost' || strpos($h, '127.') === 0 || $h === '::1' || $h === '[::1]';
}

function status_url(array $tk): string
{
    $d = str_replace('-', '', (string)$tk['qdate']);
    return public_base_url() . '/status.php?' . http_build_query(['d' => $d, 'q' => $tk['label'], 'k' => status_key((string)$tk['qdate'], (string)$tk['label'])]);
}

/** รูปแบบข้อมูลใน QR ของบัตรคิว */
function qr_modes(): array
{
    return [
        'text' => 'ข้อมูลคิว — สแกนแล้วเห็นรายละเอียดบนมือถือทันที ไม่ต้องเปิดเว็บ/ไม่ใช้เน็ต',
        'link' => 'ลิงก์ติดตามสด — เปิดหน้าเว็บ อัปเดตลำดับคิวเรื่อย ๆ (มือถือต้องต่อ Wi-Fi วงเดียวกัน)',
        'both' => 'ทั้งสองอย่าง — รายละเอียดคิว + ลิงก์ติดตามสดท้ายข้อความ',
    ];
}

/** ข้อความรายละเอียดคิว (เก็บใน QR โดยตรง) — ข้อมูล ณ เวลาที่พิมพ์ */
function ticket_qr_text(array $tk, array $dept, int $ahead, array $cfg, string $mode = 'text'): string
{
    $TH_M = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $ts = strtotime((string)$tk['created_at']) ?: time();
    $unit = trim((string)$cfg['header']) !== '' ? (string)$cfg['header'] : (string)app_settings()['unit_name'];
    $L = [];
    $L[] = '🏥 ' . $unit;
    $L[] = '🎫 บัตรคิว ' . $tk['label'] . (!empty($tk['priority']) ? ' (คิวด่วน)' : '');
    if (!empty($dept['name'])) {
        $L[] = '📍 ' . $dept['name'];
    }
    $name = mask_name((string)$tk['fullname'], (string)$cfg['show_name']);
    if ($name !== '') {
        $L[] = '👤 ' . $name;
    }
    if (!empty($cfg['show_hn']) && !empty($tk['hn'])) {
        $L[] = '🆔 HN ' . $tk['hn'];
    }
    $L[] = '📅 ' . date('j', $ts) . ' ' . $TH_M[(int)date('n', $ts)] . ' ' . ((int)date('Y', $ts) + 543) . ' เวลา ' . date('H:i', $ts) . ' น.';
    if ($tk['status'] === 'wait') {
        $L[] = $ahead > 0 ? '⏳ รอก่อนหน้า ' . $ahead . ' คิว (ณ เวลาออกบัตร)' : '⏳ เป็นคิวถัดไป';
    }
    if (!empty($tk['note'])) {
        $L[] = '📝 ' . mb_substr((string)$tk['note'], 0, 60);
    }
    if ($mode === 'both' && !empty($tk['qdate'])) {
        $L[] = '🔗 ติดตามสด: ' . status_url($tk);
    }
    return implode("\n", $L);
}

/** SVG ของ QR บนบัตรคิว ตามรูปแบบที่ตั้งไว้ */
function ticket_qr_svg(array $tk, array $dept, int $ahead, array $cfg, int $quiet = 2, string $class = 'qrc'): string
{
    $mode = isset(qr_modes()[(string)$cfg['qr_mode']]) ? (string)$cfg['qr_mode'] : 'text';
    if ($mode === 'link') {
        return qr_svg(status_url($tk), $quiet, $class, 'M');
    }
    $text = ticket_qr_text($tk, $dept, $ahead, $cfg, $mode);
    try {
        return qr_svg($text, $quiet, $class, 'L', true);
    } catch (Exception $e) {
        return qr_svg(status_url($tk), $quiet, $class, 'M');   // ยาวเกิน (ไม่น่าเกิด) ใช้ลิงก์แทน
    }
}

function status_lookup_url(): string
{
    return public_base_url() . '/status.php';
}

/**
 * ข้อมูลสถานะคิว
 * @return array ['ok'=>bool, 'error'=>..., ...]
 */
function status_data(string $d, string $label, string $key): array
{
    $label = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $label));
    if ($label === '' || strlen($label) > 12) {
        return ['ok' => false, 'error' => 'กรุณากรอกเลขคิว เช่น A012'];
    }
    $qdate = preg_match('/^\d{8}$/', $d) ? substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2) : today();
    $verified = $key !== '' && hash_equals(status_key($qdate, $label), $key);
    if ($key !== '' && !$verified) {
        return ['ok' => false, 'error' => 'ลิงก์ไม่ถูกต้อง หรือหมดอายุ — สแกน QR บนบัตรคิวอีกครั้ง'];
    }
    $pdo = store();
    $st = $pdo->prepare('SELECT t.*, d.name dname, d.color dcolor FROM tickets t LEFT JOIN departments d ON d.id = t.dept_id WHERE t.qdate = ? AND t.label = ? ORDER BY t.id');
    $st->execute([$qdate, $label]);
    $all = $st->fetchAll();
    if (!$all) {
        return ['ok' => false, 'error' => 'ไม่พบคิว ' . $label . ($qdate === today() ? ' ของวันนี้' : ' ของวันที่ ' . thai_date_full(strtotime($qdate)))];
    }
    $tk = $all[count($all) - 1];   // ส่งต่อแผนกแล้ว: ติดตามรายการล่าสุด
    $ahead = waiting_ahead($tk);
    // เวลาบริการเฉลี่ยของแผนกวันนี้ (ใช้ประมาณเวลารอ)
    $av = $pdo->prepare("SELECT AVG((julianday(finished_at) - julianday(called_at)) * 1440) FROM tickets
        WHERE qdate = ? AND dept_id = ? AND status = 'done' AND called_at IS NOT NULL AND finished_at IS NOT NULL");
    $av->execute([$qdate, $tk['dept_id']]);
    $avg = (float)$av->fetchColumn();
    $avg = $avg > 0 ? max(2, min(30, $avg)) : 5;
    // ช่องบริการที่เปิดอยู่ (ประมาณจากที่เรียกวันนี้) — แบ่งเวลารอ
    $cn = $pdo->prepare("SELECT COUNT(DISTINCT counter) FROM tickets WHERE qdate = ? AND dept_id = ? AND counter IS NOT NULL AND counter <> '' AND called_at >= ?");
    $cn->execute([$qdate, $tk['dept_id'], date('Y-m-d H:i:s', time() - 3600)]);
    $counters = max(1, (int)$cn->fetchColumn());
    $calling = $pdo->prepare("SELECT label, counter FROM tickets WHERE qdate = ? AND dept_id = ? AND status = 'call' ORDER BY called_at DESC LIMIT 4");
    $calling->execute([$qdate, $tk['dept_id']]);
    $steps = [];
    foreach ($all as $r) {
        $steps[] = ['dept' => (string)$r['dname'], 'color' => (string)$r['dcolor'], 'status' => $r['status'],
            'time' => substr((string)($r['finished_at'] ?: ($r['called_at'] ?: $r['created_at'])), 11, 5)];
    }
    $waitMin = $tk['status'] === 'wait' ? max(0, (int)floor((time() - strtotime($tk['created_at'])) / 60)) : null;
    return [
        'ok' => true,
        'verified' => $verified,
        'today' => $qdate === today(),
        'date_text' => thai_date_full(strtotime($qdate)),
        'label' => $tk['label'],
        'name' => $verified ? mask_name($tk['fullname'], 'mask') : '',
        'dept' => (string)$tk['dname'],
        'color' => (string)$tk['dcolor'] ?: '#4f46e5',
        'status' => $tk['status'],
        'counter' => (string)$tk['counter'],
        'priority' => (int)$tk['priority'],
        'ahead' => $ahead,
        'est_min' => $tk['status'] === 'wait' ? (int)ceil($ahead * $avg / $counters) : null,
        'waited_min' => $waitMin,
        'called_at' => $tk['called_at'] ? substr($tk['called_at'], 11, 5) : '',
        'calling' => $calling->fetchAll(),
        'steps' => $steps,
        'unit' => (string)app_settings()['unit_name'],
        'server_time' => date('H:i:s'),
    ];
}
