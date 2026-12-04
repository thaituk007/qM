<?php
/**
 * API หน้าเรียกคิว (ต้องเข้าสู่ระบบ)
 * GET  ?dept=ID                 -> สถานะคิวของแผนก
 * POST {action, dept, ...}      -> next | call | recall | done | skip | requeue | transfer | add | priority
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pdo = store();

function dept_state(int $deptId): array
{
    $pdo = store();
    $q = function ($status, $order, $limit) use ($pdo, $deptId) {
        $st = $pdo->prepare("SELECT id, label, pid, hn, seq, fullname, source, status, priority, counter, note, created_at, called_at, finished_at
                             FROM tickets WHERE qdate = ? AND dept_id = ? AND status = ? ORDER BY $order LIMIT $limit");
        $st->execute([today(), $deptId, $status]);
        // PHP < 8.1 คืนตัวเลขจาก SQLite เป็นข้อความ -> แปลงให้เป็นตัวเลขเสมอ
        return array_map(function ($r) {
            $r['id'] = (int)$r['id'];
            $r['priority'] = (int)$r['priority'];
            return $r;
        }, $st->fetchAll());
    };
    return [
        'wait' => $q('wait', 'priority DESC, created_at, id', 500),
        'call' => $q('call', 'called_at DESC', 50),
        'done' => $q('done', 'finished_at DESC', 100),
        'skip' => $q('skip', 'finished_at DESC', 100),
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $deptId = (int)(isset($_GET['dept']) ? $_GET['dept'] : 0);
    if (!department($deptId)) {
        json_out(['ok' => false, 'error' => 'ไม่พบแผนก'], 404);
    }
    $sync = null;
    try {
        $sync = sync_from_mypcu(false); // ดึงคิวใหม่อัตโนมัติตามรอบที่ตั้งไว้
    } catch (Exception $e) {
        error_log($e->getMessage());
    }
    json_out([
        'ok' => true,
        'server_ms' => (int)round(microtime(true) * 1000),
        'state' => dept_state($deptId),
        'sync' => $sync && empty($sync['skipped']) ? $sync : null,
        'dup_skipped' => (int)setting_get('dup_skipped_' . today(), 0),
        'wait_counts' => (function () {
            $st = store()->prepare("SELECT dept_id, COUNT(*) n FROM tickets WHERE qdate = ? AND status = 'wait' GROUP BY dept_id");
            $st->execute([today()]);
            $o = [];
            foreach ($st->fetchAll() as $r) {
                $o[$r['dept_id']] = (int)$r['n'];
            }
            return $o;
        })(),
        'last_sync' => (int)setting_get('last_sync_ts', 0),
        'source_label' => source_label(),
        'license' => ['locked' => license_locked(), 'msg' => license_state()['msg'], 'status' => license_state()['status']],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'method not allowed'], 405);
}
csrf_check();
license_guard_api();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$action = isset($in['action']) ? (string)$in['action'] : '';
$deptId = (int)(isset($in['dept']) ? $in['dept'] : 0);
$dept = department($deptId);
if (!$dept) {
    json_out(['ok' => false, 'error' => 'ไม่พบแผนก'], 404);
}
$counter = isset($in['counter']) ? trim((string)$in['counter']) : '';
if (!in_array($counter, dept_counters($dept), true)) {
    $counter = dept_counters($dept)[0];
}
$id = (int)(isset($in['id']) ? $in['id'] : 0);

/** ดึงคิวที่เป็นของแผนกนี้ในวันนี้เท่านั้น */
function own_ticket(int $id, int $deptId)
{
    $t = ticket($id);
    if (!$t || (int)$t['dept_id'] !== $deptId || $t['qdate'] !== today()) {
        json_out(['ok' => false, 'error' => 'ไม่พบคิวนี้ในแผนก'], 404);
    }
    return $t;
}

function call_ticket(array $t, string $counter)
{
    $pdo = store();
    // คิวที่ค้างอยู่ช่องเดียวกัน ถือว่าเสร็จ
    $pdo->prepare("UPDATE tickets SET status='done', finished_at=? WHERE dept_id=? AND qdate=? AND status='call' AND counter=? AND id<>?")
        ->execute([now_str(), $t['dept_id'], today(), $counter, $t['id']]);
    $pdo->prepare("UPDATE tickets SET status='call', counter=?, called_at=? WHERE id=?")
        ->execute([$counter, now_str(), $t['id']]);
    $t['counter'] = $counter;
    record_call($t, $counter);
}

$result = ['ok' => true];
tx_begin();
try {
    switch ($action) {
        case 'next':
            $st = $pdo->prepare("SELECT * FROM tickets WHERE qdate=? AND dept_id=? AND status='wait' ORDER BY priority DESC, created_at, id LIMIT 1");
            $st->execute([today(), $deptId]);
            $t = $st->fetch();
            if (!$t) {
                tx_rollback();
                json_out(['ok' => false, 'error' => 'ไม่มีคิวรอเรียก']);
            }
            call_ticket($t, $counter);
            $result['called'] = $t['label'];
            break;
        case 'call':
            $t = own_ticket($id, $deptId);
            call_ticket($t, $counter);
            $result['called'] = $t['label'];
            break;
        case 'recall':
            $t = own_ticket($id, $deptId);
            if ($t['status'] !== 'call') {
                call_ticket($t, $counter);
            } else {
                record_call($t, $t['counter'] ?: $counter);
            }
            $result['called'] = $t['label'];
            break;
        case 'done':
        case 'skip':
            $t = own_ticket($id, $deptId);
            $pdo->prepare('UPDATE tickets SET status=?, finished_at=? WHERE id=?')->execute([$action, now_str(), $id]);
            break;
        case 'requeue':
            $t = own_ticket($id, $deptId);
            $pdo->prepare("UPDATE tickets SET status='wait', counter=NULL, called_at=NULL, finished_at=NULL WHERE id=?")->execute([$id]);
            break;
        case 'priority':
            $t = own_ticket($id, $deptId);
            $pdo->prepare('UPDATE tickets SET priority = 1 - priority WHERE id=?')->execute([$id]);
            break;
        case 'transfer':
            $t = own_ticket($id, $deptId);
            $target = department((int)(isset($in['target']) ? $in['target'] : 0));
            if (!$target || !$target['active'] || (int)$target['id'] === $deptId) {
                throw new InvalidArgumentException('เลือกแผนกปลายทางไม่ถูกต้อง');
            }
            // กันส่งซ้ำ: คนนี้รออยู่ในแผนกปลายทางแล้ว
            $chk = $pdo->prepare("SELECT 1 FROM tickets WHERE qdate=? AND dept_id=? AND label=? AND status IN ('wait','call')");
            $chk->execute([today(), $target['id'], $t['label']]);
            if ($chk->fetchColumn()) {
                throw new InvalidArgumentException('คิว ' . $t['label'] . ' รออยู่ที่ ' . $target['name'] . ' แล้ว');
            }
            // คิวเดิมในแผนกนี้ปิดเป็น "เสร็จ" พร้อมบันทึกว่าส่งต่อไปไหน
            $pdo->prepare("UPDATE tickets SET status='done', finished_at=?, note=? WHERE id=?")
                ->execute([$t['status'] === 'done' ? $t['finished_at'] : now_str(), 'ส่งต่อไป ' . $target['name'], $id]);
            $note = trim(mb_substr((string)(isset($in['note']) ? $in['note'] : ''), 0, 100));
            $result['new_id'] = ticket_create((int)$target['id'], [
                'label' => $t['label'], 'pid' => $t['pid'], 'hn' => $t['hn'], 'seq' => $t['seq'],
                'fullname' => $t['fullname'], 'source' => 'transfer',
                'priority' => !empty($in['priority']) ? 1 : (int)$t['priority'],
                'note' => 'จาก ' . $dept['name'] . ($note !== '' ? ' · ' . $note : ''),
            ]);
            $result['to'] = $target['name'];
            break;
        case 'add':
            $name = trim(preg_replace('/\s+/u', ' ', mb_substr((string)(isset($in['fullname']) ? $in['fullname'] : ''), 0, 120)));
            $hn = trim(mb_substr((string)(isset($in['hn']) ? $in['hn'] : ''), 0, 20));
            // ป้องกันคิวซ้ำ: HN หรือ ชื่อ-นามสกุลเดียวกันมีคิววันนี้แล้ว
            $dup = find_duplicate_ticket($hn, null, $name);
            if ($dup && empty($in['force'])) {
                tx_rollback();
                json_out(['ok' => false, 'duplicate' => [
                    'label' => $dup['label'], 'fullname' => $dup['fullname'], 'hn' => $dup['hn'],
                    'dept' => $dup['dept_name'], 'status' => status_text($dup['status']), 'match' => $dup['match'],
                ], 'error' => 'มีคิววันนี้แล้ว: ' . $dup['label']]);
            }
            $newId = ticket_create($deptId, ['fullname' => $name !== '' ? $name : null, 'hn' => $hn !== '' ? $hn : null, 'source' => 'manual', 'priority' => !empty($in['priority'])]);
            $result['label'] = ticket($newId)['label'];
            $result['new_id'] = $newId;
            break;
        default:
            throw new InvalidArgumentException('ไม่รู้จักคำสั่ง');
    }
    tx_commit();
} catch (InvalidArgumentException $e) {
    tx_rollback();
    json_out(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Exception $e) {
    tx_rollback();
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'บันทึกไม่สำเร็จ'], 500);
}
$result['state'] = dept_state($deptId);
json_out($result);
