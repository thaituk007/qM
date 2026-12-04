<?php
/** QR (SVG) ของบัตรคิว ตามรูปแบบที่ตั้งไว้ (ข้อมูลคิว / ลิงก์ติดตามสด) — สำหรับเจ้าหน้าที่ · ?id=<ticket_id>[&json=1] */
$AUTH = 'user';
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/status.php';
$tk = ticket((int)(isset($_GET['id']) ? $_GET['id'] : 0));
if (!$tk) {
    json_out(['ok' => false, 'error' => 'ไม่พบคิว'], 404);
}
$cfg = ticket_settings();
$dept = department((int)$tk['dept_id']) ?: ['name' => ''];
$ahead = waiting_ahead($tk);
$mode = isset(qr_modes()[(string)$cfg['qr_mode']]) ? (string)$cfg['qr_mode'] : 'text';
if (isset($_GET['json'])) {
    json_out([
        'ok' => true,
        'label' => $tk['label'],
        'mode' => $mode,
        'url' => $mode === 'text' ? '' : status_url($tk),
        'text' => $mode === 'link' ? '' : ticket_qr_text($tk, $dept, $ahead, $cfg, $mode),
        'local' => $mode !== 'text' && public_url_is_local(),
        'svg' => ticket_qr_svg($tk, $dept, $ahead, $cfg, 2, 'qr'),
    ]);
}
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: private, no-store');
echo ticket_qr_svg($tk, $dept, $ahead, $cfg, 4, 'qr');
