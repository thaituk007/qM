<?php
$AUTH = 'admin';
require_once dirname(__DIR__) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'POST only'], 405);
}
csrf_check();
try {
    $res = source_today_visits(source_connect());
    $clin = [];
    foreach ($res['rows'] as $r) {
        if ($r['clinic'] !== '') {
            $clin[$r['clinic']] = isset($clin[$r['clinic']]) ? $clin[$r['clinic']] + 1 : 1;
        }
    }
    json_out(['ok' => true, 'count' => count($res['rows']), 'service_table' => $res['service_table'], 'person_table' => $res['person_table'], 'clinics' => $clin, 'warnings' => $res['warnings'], 'sample' => array_slice($res['rows'], 0, 5)]);
} catch (Exception $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()]);
}
