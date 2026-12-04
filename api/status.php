<?php
/** สถานะคิวของผู้รับบริการ (JSON) — สาธารณะ ใช้กับหน้า status.php */
$AUTH = 'public';
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/status.php';
header('Cache-Control: no-store');
json_out(status_data((string)(isset($_GET['d']) ? $_GET['d'] : ''), (string)(isset($_GET['q']) ? $_GET['q'] : ''), (string)(isset($_GET['k']) ? $_GET['k'] : '')));
