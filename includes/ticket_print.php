<?php
/**
 * ตั้งค่าบัตรคิว + ขนาดกระดาษ
 */

function paper_presets(): array
{
    // กว้าง x สูง (มม.) — สูง 0 = กระดาษม้วน (ความสูงพอดีเนื้อหาอัตโนมัติ)
    return [
        'roll58' => ['label' => 'กระดาษความร้อน 58 มม. (ม้วน)', 'w' => 58, 'h' => 0],
        'roll80' => ['label' => 'กระดาษความร้อน 80 มม. (ม้วน)', 'w' => 80, 'h' => 0],
        'a6'     => ['label' => 'A6 (105 × 148 มม.)', 'w' => 105, 'h' => 148],
        'a5'     => ['label' => 'A5 (148 × 210 มม.)', 'w' => 148, 'h' => 210],
        'a4'     => ['label' => 'A4 (210 × 297 มม.)', 'w' => 210, 'h' => 297],
        'custom' => ['label' => 'กำหนดเอง', 'w' => 0, 'h' => 0],
    ];
}

function ticket_settings(): array
{
    $d = [
        'paper' => 'roll80', 'width' => 80, 'height' => 0, 'margin' => 3, 'font_scale' => 100,
        'header' => '', 'footer' => 'กรุณารอเรียกตามหมายเลขคิว ขอบคุณที่ใช้บริการ',
        'show_name' => 'mask', 'show_hn' => true, 'show_waiting' => true,
        'auto_walkin' => false, 'auto_transfer' => false, 'copies' => 1, 'show_qr' => true, 'qr_mode' => 'text',
    ];
    $s = setting_get('ticket', []);
    return array_merge($d, is_array($s) ? $s : []);
}

/** ขนาดกระดาษจริง (มม.) ตามที่เลือก */
function ticket_paper_size(array $t): array
{
    $p = paper_presets();
    if ($t['paper'] !== 'custom' && isset($p[$t['paper']])) {
        return [$p[$t['paper']]['w'], $p[$t['paper']]['h']];
    }
    return [max(30, min(300, (int)$t['width'])), max(0, min(500, (int)$t['height']))];
}

/** จำนวนคิวที่รออยู่ก่อนหน้าคิวนี้ในแผนกเดียวกัน */
function waiting_ahead(array $tk): int
{
    if ($tk['status'] !== 'wait') {
        return 0;
    }
    $st = store()->prepare("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND dept_id = ? AND status = 'wait' AND id <> ?
        AND (priority > ? OR (priority = ? AND (created_at < ? OR (created_at = ? AND id < ?))))");
    $st->execute([$tk['qdate'], $tk['dept_id'], $tk['id'], $tk['priority'], $tk['priority'], $tk['created_at'], $tk['created_at'], $tk['id']]);
    return (int)$st->fetchColumn();
}
