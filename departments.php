<?php
$AUTH = 'admin';
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'จัดการแผนก';
$activeNav = 'depts';
$pdo = store();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = isset($_POST['act']) ? $_POST['act'] : '';
    $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
    if ($act === 'save') {
        $name = trim(mb_substr((string)$_POST['name'], 0, 80));
        $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)$_POST['prefix']));
        $prefix = substr($prefix, 0, 2) ?: 'A';
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)$_POST['color']) ? $_POST['color'] : '#0f766e';
        $counters = implode(',', array_filter(array_map(function ($x) { return trim(mb_substr($x, 0, 40)); }, explode(',', str_replace(["\n", '،'], ',', (string)$_POST['counters']))), 'strlen'));
        $clinics = implode(',', array_filter(array_map(function ($x) { return preg_replace('/[^A-Za-z0-9]/', '', $x); }, explode(',', (string)$_POST['clinic_codes'])), 'strlen'));
        $intake = !empty($_POST['is_intake']) ? 1 : 0;
        $active = !empty($_POST['active']) ? 1 : 0;
        $sort = (int)$_POST['sort'];
        if ($name === '') {
            $err = 'กรุณาระบุชื่อแผนก';
        } else {
            if ($intake) {
                $pdo->exec('UPDATE departments SET is_intake = 0'); // มีแผนกแรกรับได้แผนกเดียว
            }
            if ($id) {
                $pdo->prepare('UPDATE departments SET name=?, prefix=?, color=?, counters=?, clinic_codes=?, is_intake=?, active=?, sort=? WHERE id=?')
                    ->execute([$name, $prefix, $color, $counters ?: 'ช่องบริการ 1', $clinics, $intake, $active, $sort, $id]);
            } else {
                $pdo->prepare('INSERT INTO departments (name, prefix, color, counters, clinic_codes, is_intake, active, sort) VALUES (?,?,?,?,?,?,?,?)')
                    ->execute([$name, $prefix, $color, $counters ?: 'ช่องบริการ 1', $clinics, $intake, $active, $sort]);
            }
            $msg = 'บันทึกแผนกแล้ว';
        }
    } elseif ($act === 'delete' && $id) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE dept_id = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) {
            $err = 'แผนกนี้มีประวัติคิวแล้ว ลบไม่ได้ — ให้ปิดการใช้งานแทน';
        } else {
            $pdo->prepare('DELETE FROM departments WHERE id = ?')->execute([$id]);
            $msg = 'ลบแผนกแล้ว';
        }
    }
}
$edit = isset($_GET['edit']) ? department((int)$_GET['edit']) : null;
$f = $edit ?: ['id' => 0, 'name' => '', 'prefix' => '', 'color' => '#2563eb', 'counters' => 'ช่องบริการ 1', 'clinic_codes' => '', 'is_intake' => 0, 'active' => 1, 'sort' => count(departments()) + 1];
include __DIR__ . '/includes/header.php';
?>
<div class="page-head"><div><h1>จัดการแผนก</h1><p>แต่ละแผนกมีตัวอักษรนำหน้าคิว สี และช่องบริการของตัวเอง</p></div></div>
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
<div class="grid" style="grid-template-columns:minmax(0,1.5fr) minmax(0,1fr)">
  <div class="card">
    <table class="table">
      <tr><th>#</th><th>แผนก</th><th>คิว</th><th>ช่องบริการ</th><th>สถานะ</th><th></th></tr>
      <?php foreach (departments() as $d): ?>
      <tr>
        <td><?= (int)$d['sort'] ?></td>
        <td><span class="dot" style="background:<?= h($d['color']) ?>"></span><b><?= h($d['name']) ?></b>
          <?php if ($d['is_intake']): ?><br><span class="badge ok">แผนกแรกรับ (รับคิวจาก <?= h(source_label()) ?>)</span><?php endif; ?></td>
        <td><code><?= h($d['prefix']) ?></code></td>
        <td><small><?= h(implode(', ', dept_counters($d))) ?></small><?php if ($d['clinic_codes'] !== ''): ?><br><small class="muted">รหัสคลินิก: <?= h($d['clinic_codes']) ?></small><?php endif; ?></td>
        <td><?= $d['active'] ? '<span class="badge ok">ใช้งาน</span>' : '<span class="badge">ปิด</span>' ?></td>
        <td style="text-align:right;white-space:nowrap">
          <a class="btn sm ghost" href="?edit=<?= (int)$d['id'] ?>">แก้ไข</a>
          <form method="post" style="display:inline" data-confirm="ลบแผนกนี้? คิวเก่าของแผนกยังอยู่ในรายงาน" data-confirm-title="ลบแผนก" data-confirm-ok="ลบแผนก"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn sm danger">ลบ</button></form>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
    <h2><?= $f['id'] ? 'แก้ไขแผนก' : 'เพิ่มแผนกใหม่' ?></h2>
    <div class="field"><label>ชื่อแผนก</label><input type="text" name="name" value="<?= h($f['name']) ?>" required placeholder="เช่น ห้องตรวจโรค"></div>
    <div class="row">
      <div class="field"><label>อักษรนำหน้าคิว</label><input type="text" name="prefix" maxlength="2" value="<?= h($f['prefix']) ?>" placeholder="A"></div>
      <div class="field" style="flex:0"><label>สี</label><input type="color" name="color" value="<?= h($f['color']) ?>"></div>
      <div class="field"><label>ลำดับ</label><input type="number" name="sort" value="<?= (int)$f['sort'] ?>"></div>
    </div>
    <div class="field"><label>ช่องบริการ / ห้อง</label><input type="text" name="counters" value="<?= h($f['counters']) ?>"><small class="muted">คั่นด้วยจุลภาค เช่น ห้องตรวจ 1, ห้องตรวจ 2 — ใช้เป็นข้อความที่ประกาศเสียง</small></div>
    <div class="field"><label>รหัสคลินิก/แผนกจากฐานต้นทาง (MyPCU: CLINIC · HOSxP: main_dep)</label><input type="text" name="clinic_codes" value="<?= h($f['clinic_codes']) ?>" placeholder="เช่น 00100, 00200 (เว้นว่างได้)"><small class="muted">ผู้รับบริการที่บันทึกคลินิกนี้ในฐานต้นทาง จะเข้าคิวแผนกนี้โดยตรง — ดูรหัสที่ใช้จริงได้จากปุ่ม "ทดสอบ" ในหน้าตั้งค่า</small></div>
    <label class="check field"><input type="checkbox" name="is_intake" value="1" <?= $f['is_intake'] ? 'checked' : '' ?>> แผนกแรกรับ — ผู้รับบริการจากฐานต้นทาง (MyPCU/JHCIS/HOSxP PCU) เข้าคิวที่แผนกนี้อัตโนมัติ</label>
    <label class="check field"><input type="checkbox" name="active" value="1" <?= $f['active'] ? 'checked' : '' ?>> เปิดใช้งาน</label>
    <div class="row"><button class="btn">บันทึก</button><?php if ($f['id']): ?><a class="btn ghost" href="departments.php">ยกเลิก</a><?php endif; ?></div>
  </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
