<?php
/** ตรวจเวอร์ชันใหม่บน GitHub แบบเบื้องหลัง (เรียกจากท้ายหน้าเมื่อถึงรอบ 6 ชั่วโมง) — เฉพาะผู้ดูแลระบบ */
$AUTH = 'admin';
require_once __DIR__ . '/../includes/bootstrap.php';
session_write_close();
if (!git_check_due()) {
    json_out(['ok' => true, 'skipped' => true, 'newer' => git_has_update()]);
}
$r = git_check(false);
json_out(['ok' => $r['error'] === '', 'newer' => git_has_update(), 'error' => $r['error']]);
