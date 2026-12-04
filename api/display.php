<?php
/**
 * API จอแสดงผล (สาธารณะ อ่านอย่างเดียว)
 * GET ?s=slug&since=<call_id>   since=-1 = โหลดครั้งแรก (ไม่ประกาศเสียงย้อนหลัง)
 */
$AUTH = 'public';
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$slug = isset($_GET['s']) ? (string)$_GET['s'] : '';
$screen = screen_by_slug($slug);
if (!$screen) {
    json_out(['ok' => false, 'error' => 'ไม่พบจอแสดงผลนี้'], 404);
}
$since = (int)(isset($_GET['since']) ? $_GET['since'] : -1);
// จอแสดงผลช่วยดึงคิวใหม่จากฐานต้นทางด้วย (คิวเข้าแม้ไม่มีใครเปิดหน้าเรียกคิว) — ทำตามรอบที่ตั้งไว้ มีล็อกกันซ้ำ
try {
    sync_from_mypcu(false);
} catch (Exception $e) {
    error_log('display sync: ' . $e->getMessage());
}
$deptIds = screen_dept_ids((int)$screen['id']);
$mode = $screen['show_name'];
$rows = max(1, min(10, (int)$screen['waiting_rows']));
$pdo = store();
$d = today();
$cf = screen_counter_filter($screen);
/** ช่องนี้อยู่ในจอนี้หรือไม่ (ไม่ได้กรอง = ทุกช่อง) */
$allowed = function ($deptId, $counter) use ($cf) {
    $k = (string)(int)$deptId;
    return !isset($cf[$k]) || in_array((string)$counter, $cf[$k], true);
};

$depts = [];
$deptName = [];
$cur = $pdo->prepare("SELECT label, fullname, counter, called_at FROM tickets WHERE qdate=? AND dept_id=? AND status='call' ORDER BY called_at DESC LIMIT 6");
$wait = $pdo->prepare("SELECT label FROM tickets WHERE qdate=? AND dept_id=? AND status='wait' ORDER BY priority DESC, created_at, id LIMIT $rows");
$cnt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE qdate=? AND dept_id=? AND status='wait'");
foreach ($deptIds as $id) {
    $dp = department($id);
    if (!$dp || !$dp['active']) {
        continue;
    }
    $deptName[$id] = $dp['name'];
    $cur->execute([$d, $id]);
    $current = [];
    foreach ($cur->fetchAll() as $r) {
        if (!$allowed($id, $r['counter'])) {
            continue;
        }
        $current[] = ['label' => $r['label'], 'name' => mask_name($r['fullname'], $mode), 'counter' => $r['counter']];
    }
    $wait->execute([$d, $id]);
    $cnt->execute([$d, $id]);
    $depts[] = [
        'id' => $id, 'name' => $dp['name'] . (isset($cf[(string)$id]) ? ' · ' . implode(', ', $cf[(string)$id]) : ''), 'color' => $dp['color'],
        'current' => $current,
        'waiting' => $wait->fetchAll(PDO::FETCH_COLUMN),
        'waiting_count' => (int)$cnt->fetchColumn(),
    ];
}

$calls = [];
$lastId = 0;
if ($deptIds) {
    $in = implode(',', array_map('intval', $deptIds));
    $lastId = (int)$pdo->query("SELECT COALESCE(MAX(id),0) FROM calls WHERE dept_id IN ($in)")->fetchColumn();
    if ($since >= 0) {
        $st = $pdo->prepare("SELECT id, dept_id, label, fullname, counter, created_at FROM calls
                             WHERE dept_id IN ($in) AND id > ? AND created_at >= ? ORDER BY id LIMIT 20");
        $st->execute([$since, $d . ' 00:00:00']);
        foreach ($st->fetchAll() as $r) {
            if (!$allowed($r['dept_id'], $r['counter'])) {
                continue;
            }
            $calls[] = [
                'id' => (int)$r['id'], 'label' => $r['label'], 'name' => mask_name($r['fullname'], $mode),
                'counter' => $r['counter'], 'dept' => isset($deptName[$r['dept_id']]) ? $deptName[$r['dept_id']] : '',
                'dept_id' => (int)$r['dept_id'],
            ];
        }
    }
    // ประวัติเรียกล่าสุด 6 รายการ
    $st = $pdo->prepare("SELECT id, dept_id, label, counter, created_at FROM calls WHERE dept_id IN ($in) AND created_at >= ? ORDER BY id DESC LIMIT 60");
    $st->execute([$d . ' 00:00:00']);
    $recent = [];
    foreach ($st->fetchAll() as $r) {
        if (!$allowed($r['dept_id'], $r['counter']) || count($recent) >= 6) {
            continue;
        }
        $recent[] = ['label' => $r['label'], 'counter' => $r['counter'], 'time' => substr($r['created_at'], 11, 5), 'dept_id' => (int)$r['dept_id']];
    }
}
$s = app_settings();
json_out([
    'ok' => true,
    'server_ms' => (int)round(microtime(true) * 1000),
    'screen' => ['name' => $screen['name'], 'theme' => $screen['theme'], 'tts' => (int)$screen['tts'], 'voice_gender' => 'female',
        'video_key' => screen_media_key($screen), 'video_sound' => (int)$screen['video_sound'], 'video_volume' => (int)$screen['video_volume'], 'layout_key' => md5($screen['counter_filter'] . '|' . $screen['video_size'] . '|' . $screen['theme']), 'marquee' => (string)$screen['marquee']],
    'unit_name' => $s['unit_name'],
    'voice' => ['rate' => (float)$s['voice_rate'], 'repeat' => (int)$s['voice_repeat'], 'name' => (string)$s['voice_name'], 'gender' => 'female', 'engine' => $s['voice_engine'] === 'browser' ? 'browser' : 'google'],
    'depts' => $depts,
    'calls' => $calls,
    'recent' => isset($recent) ? $recent : [],
    'last_call_id' => $lastId,
    'license' => license_is_test() ? ['locked' => license_locked(), 'badge' => license_badge(), 'msg' => license_state()['msg']] : null,
]);
