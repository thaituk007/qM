<?php
/**
 * อัปเดตโปรแกรม mQ จากไฟล์ zip
 * - ตรวจไฟล์ zip ก่อนติดตั้ง (ต้องเป็นแพ็กเกจ mQ, ไม่มี path อันตราย/ลิงก์, นามสกุลไฟล์ที่อนุญาตเท่านั้น)
 * - สำรองไฟล์โปรแกรม + ฐานข้อมูลคิวก่อนทุกครั้ง (data/backups/)
 * - ไม่แตะข้อมูลผู้ใช้: data/, logs/, config.php และไม่ใส่ install.php กลับ ถ้าถูกลบไปแล้ว
 */

define('UPD_DIR', dirname(__DIR__) . '/data/updates');
define('BAK_DIR', dirname(__DIR__) . '/data/backups');
define('APP_ROOT', dirname(__DIR__));

function updater_requirements(): array
{
    $root = APP_ROOT;
    $toBytes = function ($v) {
        $v = trim((string)$v);
        $n = (float)$v;
        $u = strtolower(substr($v, -1));
        return (int)($u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n)));
    };
    $max = min($toBytes(ini_get('upload_max_filesize')) ?: PHP_INT_MAX, $toBytes(ini_get('post_max_size')) ?: PHP_INT_MAX);
    return [
        'zip' => class_exists('ZipArchive'),
        'writable' => is_writable($root) && is_writable($root . '/includes') && is_writable($root . '/assets'),
        'data' => is_writable($root . '/data'),
        'max_upload' => $max,
        'uploads' => (bool)ini_get('file_uploads'),
    ];
}

function updater_dirs()
{
    foreach ([UPD_DIR, BAK_DIR] as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
    }
}

/** path ใน zip นี้ห้ามเขียนทับเด็ดขาด */
function updater_protected(string $rel): bool
{
    if ($rel === 'config.php') {
        return true;
    }
    foreach (['data/', 'logs/'] as $p) {
        if (strpos($rel, $p) === 0) {
            return true;
        }
    }
    // รุ่นทดสอบ: คงกุญแจผู้พัฒนาไว้ (อัปเดตด้วยแพ็กเกจปกติแล้วยังเป็นรุ่นทดสอบ — ผู้พัฒนาออกรหัสแบบไม่จำกัดเวลาให้แทน)
    if ($rel === 'includes/license_key.php' && license_keyinfo()['key'] !== '') {
        return true;
    }
    // ผู้ดูแลลบ install.php ไปแล้ว (เพื่อความปลอดภัย) -> ไม่ใส่กลับ
    if ($rel === 'install.php' && !is_file(APP_ROOT . '/install.php')) {
        return true;
    }
    return false;
}

function updater_allowed_ext(string $rel): bool
{
    $base = basename($rel);
    if (in_array($base, ['VERSION', '.htaccess'], true)) {
        return true;
    }
    return (bool)preg_match('/\.(php|js|css|md|txt|json|html|png|ico|jpg|jpeg|gif|svg|webp|pdf|docx|woff2?|ttf|mp3)$/i', $base);
}

/**
 * ตรวจไฟล์ zip -> ข้อมูลแพ็กเกจ หรือ throw RuntimeException พร้อมเหตุผลภาษาไทย
 * คืน ['version','prefix','files'=>[ [index, rel] ], 'skipped'=>[], 'changelog'=>[...] ]
 */
function updater_inspect(string $zipPath): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('เซิร์ฟเวอร์ไม่มีส่วนขยาย PHP zip (ZipArchive) — เปิด extension=zip ใน php.ini');
    }
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) {
        throw new RuntimeException('เปิดไฟล์ zip ไม่ได้ หรือไฟล์เสียหาย');
    }
    // หาโฟลเดอร์ราก: zip อาจมี mq/... หรือไฟล์อยู่ที่รากเลย
    $prefix = null;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = str_replace('\\', '/', (string)$z->getNameIndex($i));
        // รองรับ zip จาก GitHub: owner-repo-xxxx/ หรือ owner-repo-xxxx/mq/ (ลึกได้ 2 ชั้น เลือกชั้นที่ตื้นที่สุด)
        if (preg_match('#^((?:[^/]+/){0,2})includes/bootstrap\.php$#', $n, $m)) {
            if ($prefix === null || strlen($m[1]) < strlen($prefix)) {
                $prefix = $m[1];
            }
        }
    }
    if ($prefix === null) {
        $z->close();
        throw new RuntimeException('ไฟล์นี้ไม่ใช่แพ็กเกจโปรแกรม mQ (ไม่พบ includes/bootstrap.php)');
    }
    $ver = $z->getFromName($prefix . 'VERSION');
    $ver = $ver === false ? '' : trim($ver);
    if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) {
        $z->close();
        throw new RuntimeException('ไม่พบเลขเวอร์ชันในแพ็กเกจ (ไฟล์ VERSION)');
    }
    $boot = (string)$z->getFromName($prefix . 'includes/bootstrap.php');
    if (strpos($boot, "define('APP_NAME', 'mQ')") === false) {
        $z->close();
        throw new RuntimeException('แพ็กเกจนี้ไม่ใช่โปรแกรม mQ');
    }

    $files = [];
    $skipped = [];
    $total = 0;
    for ($i = 0; $i < $z->numFiles; $i++) {
        $st = $z->statIndex($i);
        $name = str_replace('\\', '/', (string)$st['name']);
        if (substr($name, -1) === '/') {
            continue; // โฟลเดอร์
        }
        if ($prefix !== '' && strpos($name, $prefix) !== 0) {
            continue; // ไฟล์นอกโฟลเดอร์โปรแกรม (เช่น __MACOSX)
        }
        $rel = substr($name, strlen($prefix));
        // กันการเขียนออกนอกโฟลเดอร์ (zip slip) และชื่อแปลก
        if ($rel === '' || $rel[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $rel) || strpos($rel, ':') !== false || strpos($rel, "\0") !== false) {
            $z->close();
            throw new RuntimeException('แพ็กเกจมี path ที่ไม่ปลอดภัย: ' . $rel);
        }
        // ปฏิเสธ symbolic link
        $opsys = 0;
        $attr = 0;
        if ($z->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && ((($attr >> 16) & 0170000) === 0120000)) {
            $z->close();
            throw new RuntimeException('แพ็กเกจมีลิงก์ (symlink) ซึ่งไม่อนุญาต: ' . $rel);
        }
        if (strpos($rel, '__MACOSX/') === 0 || basename($rel) === '.DS_Store') {
            continue;
        }
        // ไฟล์/โฟลเดอร์ของ git (.git, .github, .gitignore ...) ไม่ใช่ส่วนของโปรแกรม
        if (preg_match('#(^|/)\.(git|github|gitignore|gitattributes|editorconfig|vscode)(/|$)#', $rel)) {
            continue;
        }
        if (updater_protected($rel)) {
            $skipped[] = $rel;
            continue;
        }
        if (!updater_allowed_ext($rel)) {
            $skipped[] = $rel . ' (ชนิดไฟล์ไม่อนุญาต)';
            continue;
        }
        $total += (int)$st['size'];
        $files[] = [$i, $rel];
    }
    // changelog ของเวอร์ชันใหม่
    $cl = [];
    $md = $z->getFromName($prefix . 'CHANGELOG.md');
    if ($md !== false) {
        foreach (preg_split('/\R/', $md) as $line) {
            if (preg_match('/^##\s*\[([^\]]+)\]\s*-?\s*(.*)$/u', $line, $m)) {
                $cl[] = ['version' => $m[1], 'date' => trim($m[2]), 'items' => []];
            } elseif ($cl && preg_match('/^\s*-\s+(.+)$/u', $line, $m)) {
                $cl[count($cl) - 1]['items'][] = $m[1];
            }
        }
    }
    $z->close();
    if ($total > 200 * 1048576) {
        throw new RuntimeException('แพ็กเกจใหญ่ผิดปกติ');
    }
    return ['version' => $ver, 'prefix' => $prefix, 'files' => $files, 'skipped' => $skipped, 'bytes' => $total,
        'changelog' => array_values(array_filter($cl, function ($c) { return version_compare($c['version'], APP_VERSION, '>'); }))];
}

/** สำรองไฟล์โปรแกรมปัจจุบัน + สำเนาฐานข้อมูลคิว -> path ของไฟล์สำรอง */
function updater_backup(string $reason = 'update'): string
{
    updater_dirs();
    $file = BAK_DIR . '/mq-backup-v' . APP_VERSION . '-' . date('Ymd-His') . '-' . $reason . '.zip';
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('สร้างไฟล์สำรองไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ data/');
    }
    $root = APP_ROOT;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (strpos($rel, 'data/') === 0 || strpos($rel, 'logs/') === 0) {
            continue;
        }
        $z->addFile($f->getPathname(), 'mq/' . $rel);
    }
    // ฐานข้อมูลคิว (สำเนาแบบปลอดภัยด้วย SQLite backup ผ่าน VACUUM INTO ถ้ามี ไม่งั้นคัดลอกไฟล์)
    $db = $root . '/data/queue.sqlite';
    if (is_file($db)) {
        $tmp = BAK_DIR . '/queue-' . getmypid() . '.sqlite';
        @unlink($tmp);
        try {
            store()->exec('VACUUM INTO ' . store()->quote($tmp)); // SQLite 3.27+
        } catch (Exception $e) {
            try {
                store()->exec('PRAGMA wal_checkpoint(FULL)'); // รวมข้อมูลจาก WAL ก่อนคัดลอก
            } catch (Exception $e2) {
            }
            @copy($db, $tmp);
        }
        if (is_file($tmp)) {
            $z->addFile($tmp, 'database/queue.sqlite');
        }
    }
    $z->close();
    if (isset($tmp)) {
        @unlink($tmp);
    }
    // เก็บไฟล์สำรองล่าสุด 10 ชุด
    $all = glob(BAK_DIR . '/mq-backup-*.zip') ?: [];
    rsort($all);
    foreach (array_slice($all, 10) as $old) {
        @unlink($old);
    }
    return $file;
}

/** ติดตั้งไฟล์จาก zip (ผ่านการตรวจแล้ว) -> จำนวนไฟล์ที่เขียน */
function updater_apply(string $zipPath, array $info): int
{
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) {
        throw new RuntimeException('เปิดไฟล์ zip ไม่ได้');
    }
    $n = 0;
    foreach ($info['files'] as $f) {
        list($idx, $rel) = $f;
        $dest = APP_ROOT . '/' . $rel;
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('สร้างโฟลเดอร์ไม่ได้: ' . $rel);
        }
        $data = $z->getFromIndex($idx);
        if ($data === false) {
            throw new RuntimeException('อ่านไฟล์ในแพ็กเกจไม่ได้: ' . $rel);
        }
        // เขียนไฟล์ชั่วคราวแล้วค่อยแทนที่ (ไม่ให้ไฟล์ครึ่ง ๆ กลาง ๆ)
        $tmp = $dest . '.mqtmp';
        if (@file_put_contents($tmp, $data) === false) {
            throw new RuntimeException('เขียนไฟล์ไม่ได้: ' . $rel . ' — ตรวจสิทธิ์เขียนโฟลเดอร์โปรแกรม');
        }
        if (!@rename($tmp, $dest)) {
            @unlink($dest);
            if (!@rename($tmp, $dest)) {
                @unlink($tmp);
                throw new RuntimeException('แทนที่ไฟล์ไม่ได้: ' . $rel);
            }
        }
        $n++;
    }
    $z->close();
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    return $n;
}

function updater_log(string $msg)
{
    $log = setting_get('update_log', []);
    if (!is_array($log)) {
        $log = [];
    }
    array_unshift($log, ['at' => now_str(), 'user' => (string)(current_user()['username']), 'msg' => $msg]);
    setting_set('update_log', array_slice($log, 0, 30));
}

function updater_backups(): array
{
    updater_dirs();
    $out = [];
    $all = glob(BAK_DIR . '/mq-backup-*.zip') ?: [];
    rsort($all);
    foreach ($all as $f) {
        $b = basename($f);
        $ver = preg_match('/mq-backup-v([0-9.]+)-/', $b, $m) ? $m[1] : '?';
        $out[] = ['file' => $b, 'version' => $ver, 'size' => filesize($f), 'time' => filemtime($f)];
    }
    return $out;
}
