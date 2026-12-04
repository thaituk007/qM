<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only'], 405);
}
csrf_check();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
try {
    json_out(sync_from_mypcu(!empty($in['force'])));
} catch (Exception $e) {
    error_log($e->getMessage());
    json_out(['ok' => false, 'error' => 'เกิดข้อผิดพลาดในการบันทึกคิว'], 500);
}
