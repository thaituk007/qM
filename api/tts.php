<?php
/**
 * ไฟล์เสียงประกาศคิว (MP3) — เปิดสาธารณะสำหรับหน้าจอ แต่รับเฉพาะข้อความที่ระบบสร้างเอง
 * (ไม่รับข้อความอิสระ กันการใช้เป็นตัวกลางดึงเสียงข้อความอื่น)
 *   ?p=intro                          "ขอเชิญหมายเลข"
 *   ?p=label&v=A012                   "เอ หนึ่ง สอง"
 *   ?p=counter&d=<dept_id>&c=<ช่อง>    "ที่ ห้องตรวจ 1 ค่ะ"
 *   ?p=name&call=<call_id>            ชื่อผู้รับบริการ (เฉพาะจอที่ตั้งให้อ่านชื่อ)
 *   ?p=test                           ประโยคทดสอบ
 *   &check=1                          ตอบเป็น JSON ว่าดึงได้หรือไม่ (ใช้ในหน้าตั้งค่า)
 */
$AUTH = 'public';
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/tts.php';

$p = isset($_GET['p']) ? (string)$_GET['p'] : '';
$text = '';
switch ($p) {
    case 'intro':
        $text = 'ขอเชิญหมายเลข';
        break;
    case 'label':
        $text = tts_label_words(isset($_GET['v']) ? (string)$_GET['v'] : '');
        break;
    case 'counter':
        $dept = department((int)(isset($_GET['d']) ? $_GET['d'] : 0));
        $c = isset($_GET['c']) ? (string)$_GET['c'] : '';
        if ($dept && in_array($c, dept_counters($dept), true)) {
            $text = 'ที่ ' . $c . ' ค่ะ';
        }
        break;
    case 'name':
        // อ่านชื่อได้เฉพาะจอที่ตั้ง "อ่านชื่อด้วย" และใช้รูปแบบชื่อเดียวกับที่จอแสดง
        $screen = screen_by_slug(isset($_GET['s']) ? (string)$_GET['s'] : '');
        if ($screen && (int)$screen['tts'] === 2 && $screen['show_name'] !== 'none') {
            $st = store()->prepare('SELECT fullname, dept_id FROM calls WHERE id = ? AND created_at >= ?');
            $st->execute([(int)(isset($_GET['call']) ? $_GET['call'] : 0), today() . ' 00:00:00']);
            $row = $st->fetch();
            if ($row && in_array((int)$row['dept_id'], screen_dept_ids((int)$screen['id']), true)) {
                $n = mask_name($row['fullname'], $screen['show_name']);
                $n = trim(preg_replace('/\s\S\*\*\*$/u', '', $n)); // แบบปิดนามสกุล: อ่านแค่ชื่อ
                if ($n !== '') {
                    $text = $n; // อ่านชื่อตรง ๆ ไม่ใส่คำว่า "คุณ" 
                }
            }
        }
        break;
    case 'test':
        $text = 'ขอเชิญหมายเลข เอ หนึ่ง สอง ที่ ห้องตรวจ 1 ค่ะ';
        break;
}
if ($text === '') {
    http_response_code(404);
    exit;
}

$err = '';
$file = tts_file($text, $err);
if (!empty($_GET['check'])) {
    json_out($file ? ['ok' => true] : ['ok' => false, 'error' => $err ?: 'ดึงเสียงไม่สำเร็จ']);
}
if (!$file) {
    http_response_code(502);
    header('Content-Type: text/plain; charset=utf-8');
    exit($err);
}
header('Content-Type: audio/mpeg');
header('Content-Length: ' . filesize($file));
header('Cache-Control: public, max-age=2592000');
readfile($file);
