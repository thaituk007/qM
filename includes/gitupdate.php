<?php
/**
 * อัปเดต mQ จาก GitHub.com
 *
 * แหล่งเวอร์ชันใหม่ 2 แบบ:
 *  - release : GitHub Releases ล่าสุด (แนะนำ) — ใช้ไฟล์แนบ mq-x.y.z.zip ถ้ามี ไม่งั้นใช้ซอร์สโค้ดของ release นั้น
 *  - branch  : ไฟล์ล่าสุดในกิ่ง (เช่น main) — อ่านเลขเวอร์ชันจากไฟล์ VERSION ในกิ่ง
 * ดาวน์โหลดเป็น zip ผ่าน HTTPS แล้วส่งเข้าขั้นตอนเดิมของหน้า "อัปเดตโปรแกรม" (ตรวจแพ็กเกจ -> สำรอง -> ติดตั้ง)
 * ไม่ต้องติดตั้งโปรแกรม git บนเซิร์ฟเวอร์ · repo ส่วนตัวใช้ Personal access token (สิทธิ์อ่าน Contents)
 */

if (!defined('MQ_GITHUB_API')) {
    define('MQ_GITHUB_API', 'https://api.github.com');
}
const GIT_CHECK_EVERY = 21600;   // ตรวจอัตโนมัติทุก 6 ชั่วโมง

function git_cfg(): array
{
    // ค่าเริ่มต้น: repo ทางการของ mQ (https://github.com/thaituk007/qM)
    $d = ['repo' => 'thaituk007/qM', 'mode' => 'auto', 'branch' => 'main', 'subdir' => '', 'token' => '', 'auto' => true];
    $v = json_decode((string)setting_get('git_update', ''), true);
    return is_array($v) ? array_merge($d, array_intersect_key($v, $d)) : $d;
}

function git_cfg_save(array $in): array
{
    $c = git_cfg();
    $repo = trim((string)(isset($in['repo']) ? $in['repo'] : ''));
    // รับได้ทั้ง owner/repo และลิงก์ https://github.com/owner/repo(.git)
    if (preg_match('#github\.com[/:]([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$#', $repo, $m)) {
        $repo = $m[1] . '/' . $m[2];
    }
    if ($repo !== '' && !preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        throw new RuntimeException('ชื่อ repository ต้องเป็นรูปแบบ owner/repo เช่น adisak/mq หรือวางลิงก์ GitHub');
    }
    $branch = trim((string)(isset($in['branch']) ? $in['branch'] : 'main'));
    if (!preg_match('#^[A-Za-z0-9_./-]{1,100}$#', $branch) || strpos($branch, '..') !== false) {
        throw new RuntimeException('ชื่อกิ่ง (branch) ไม่ถูกต้อง');
    }
    $sub = trim(str_replace('\\', '/', (string)(isset($in['subdir']) ? $in['subdir'] : '')), '/');
    if ($sub !== '' && (!preg_match('#^[A-Za-z0-9_./-]+$#', $sub) || strpos($sub, '..') !== false)) {
        throw new RuntimeException('โฟลเดอร์ย่อยไม่ถูกต้อง');
    }
    $c['repo'] = $repo;
    $c['mode'] = (isset($in['mode']) && in_array($in['mode'], ['auto', 'release', 'branch'], true)) ? $in['mode'] : 'auto';
    $c['branch'] = $branch;
    $c['subdir'] = $sub;
    $c['auto'] = !empty($in['auto']);
    if (!empty($in['token_clear'])) {
        $c['token'] = '';
    } elseif (isset($in['token']) && trim((string)$in['token']) !== '') {
        $c['token'] = trim((string)$in['token']);
    }
    setting_set('git_update', json_encode($c, JSON_UNESCAPED_SLASHES));
    setting_set('git_check', '');
    return $c;
}

/**
 * HTTP GET (curl หรือ stream) — คืน [status, body] หรือเขียนลงไฟล์เมื่อระบุ $toFile
 * ใช้ Proxy เดียวกับเสียง Google (ตั้งค่า -> Proxy)
 */
function git_http(string $url, array $headers = [], $toFile = null, int $timeout = 15): array
{
    $proxy = trim((string)app_settings()['tts_proxy']);
    $headers[] = 'User-Agent: mQ-updater/' . APP_VERSION;
    $max = 100 * 1024 * 1024;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $fh = null;
        $opts = [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYPEER => true,
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS | CURLPROTO_HTTP;
            // GitHub ส่งต่อไป codeload/objects ผ่าน https เท่านั้น (http ใช้ได้เฉพาะเมื่อทดสอบกับเซิร์ฟเวอร์จำลอง)
            $opts[CURLOPT_REDIR_PROTOCOLS] = strpos(MQ_GITHUB_API, 'http://') === 0 ? (CURLPROTO_HTTPS | CURLPROTO_HTTP) : CURLPROTO_HTTPS;
        }
        if ($proxy !== '') {
            $opts[CURLOPT_PROXY] = $proxy;
        }
        if ($toFile !== null) {
            $fh = fopen($toFile, 'wb');
            $opts[CURLOPT_FILE] = $fh;
            $opts[CURLOPT_NOPROGRESS] = false;
            $opts[CURLOPT_PROGRESSFUNCTION] = function ($c, $dt, $d) use ($max) {
                return $d > $max ? 1 : 0;
            };
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($fh) {
            fclose($fh);
        }
        if ($errno) {
            throw new RuntimeException('เชื่อมต่อ GitHub ไม่ได้: ' . $error . ' — ตรวจว่าเซิร์ฟเวอร์ออกอินเทอร์เน็ตได้ หรือตั้ง Proxy ในหน้าตั้งค่า');
        }
        return [$code, $toFile !== null ? '' : (string)$body];
    }
    $ctx = ['http' => ['method' => 'GET', 'header' => implode("\r\n", $headers), 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 1, 'max_redirects' => 5]];
    if ($proxy !== '') {
        $ctx['http']['proxy'] = 'tcp://' . preg_replace('#^https?://#', '', $proxy);
        $ctx['http']['request_fulluri'] = true;
    }
    $body = @file_get_contents($url, false, stream_context_create($ctx), 0, $max + 1);
    if ($body === false) {
        throw new RuntimeException('เชื่อมต่อ GitHub ไม่ได้ — เปิดส่วนขยาย curl หรือ openssl ของ PHP และตรวจว่าเซิร์ฟเวอร์ออกอินเทอร์เน็ตได้');
    }
    $code = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $hl) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $hl, $m)) {
                $code = (int)$m[1];   // บรรทัดสุดท้ายหลัง redirect
            }
        }
    }
    if (strlen($body) > $max) {
        throw new RuntimeException('ไฟล์ใหญ่เกิน 100 MB');
    }
    if ($toFile !== null) {
        file_put_contents($toFile, $body);
        $body = '';
    }
    return [$code, $body];
}

function git_headers(array $c, string $accept = 'application/vnd.github+json'): array
{
    $h = ['Accept: ' . $accept, 'X-GitHub-Api-Version: 2022-11-28'];
    if ($c['token'] !== '') {
        $h[] = 'Authorization: Bearer ' . $c['token'];
    }
    return $h;
}

function git_api_error(int $code, string $body, array $c): string
{
    $j = json_decode($body, true);
    $m = is_array($j) && isset($j['message']) ? (string)$j['message'] : '';
    if ($code === 401) {
        return 'Token ไม่ถูกต้องหรือหมดอายุ';
    }
    if ($code === 403 && stripos($m, 'rate limit') !== false) {
        return 'เรียก GitHub ถี่เกินกำหนด (จำกัด 60 ครั้ง/ชั่วโมงเมื่อไม่ใช้ Token) — รอสักครู่ หรือใส่ Token';
    }
    if ($code === 404) {
        return $c['mode'] === 'release'
            ? 'ไม่พบ repository ' . $c['repo'] . ' หรือยังไม่มี Release (ถ้าเป็น repo ส่วนตัวต้องใส่ Token · หรือเลือกดึงจากกิ่ง)'
            : 'ไม่พบไฟล์ VERSION ในกิ่ง ' . $c['branch'] . ($c['subdir'] !== '' ? ' โฟลเดอร์ ' . $c['subdir'] : '') . ' ของ ' . $c['repo'] . ' — ตรวจว่า push โปรแกรม mQ ขึ้น GitHub แล้ว (ถ้าเป็น repo ส่วนตัวต้องใส่ Token)';
    }
    return 'GitHub ตอบกลับ HTTP ' . $code . ($m !== '' ? ' — ' . $m : '');
}

/** ตรวจเวอร์ชันล่าสุดบน GitHub — คืน ['version','tag','name','notes','zip','asset','published','html'] */
function git_latest(array $c = null): array
{
    $c = $c ?: git_cfg();
    if ($c['repo'] === '') {
        throw new RuntimeException('ยังไม่ได้ตั้งค่า repository');
    }
    $api = MQ_GITHUB_API . '/repos/' . $c['repo'];
    if ($c['mode'] !== 'branch') {
        list($code, $body) = git_http($api . '/releases/latest', git_headers($c));
        if ($code === 404 && $c['mode'] === 'auto') {
            // ยังไม่มี Release -> ใช้กิ่งแทน
            return git_latest(array_merge($c, ['mode' => 'branch']));
        }
        if ($code !== 200) {
            throw new RuntimeException(git_api_error($code, $body, array_merge($c, ['mode' => 'release'])));
        }
        $r = json_decode($body, true);
        $tag = (string)$r['tag_name'];
        $ver = preg_replace('/^[^0-9]*/', '', $tag);
        $zip = (string)$r['zipball_url'];
        $asset = '';
        foreach ((array)(isset($r['assets']) ? $r['assets'] : []) as $a) {
            $n = (string)$a['name'];
            if (preg_match('/^mq-\d+\.\d+\.\d+\.zip$/i', $n)) {
                $zip = (string)$a['url'];          // API url — ใช้ได้ทั้ง repo สาธารณะและส่วนตัว
                $asset = $n;
                break;
            }
        }
        return ['version' => $ver, 'tag' => $tag, 'name' => (string)$r['name'], 'notes' => (string)$r['body'],
            'zip' => $zip, 'asset' => $asset, 'published' => substr((string)$r['published_at'], 0, 10), 'html' => (string)$r['html_url']];
    }
    // หาไฟล์ VERSION: ในโฟลเดอร์ที่ตั้งไว้ หรือถ้าไม่ได้ตั้ง ลองที่ราก repo แล้วโฟลเดอร์ mq/
    $tries = $c['subdir'] !== '' ? [$c['subdir'] . '/'] : ['', 'mq/'];
    $code = 0;
    $body = '';
    foreach ($tries as $pre) {
        list($code, $body) = git_http($api . '/contents/' . $pre . 'VERSION?ref=' . rawurlencode($c['branch']), git_headers($c, 'application/vnd.github.raw'));
        if ($code !== 404) {
            break;
        }
    }
    if ($code !== 200) {
        throw new RuntimeException(git_api_error($code, $body, array_merge($c, ['mode' => 'branch'])));
    }
    $ver = trim($body);
    if (!preg_match('/^\d+\.\d+\.\d+$/', $ver)) {
        throw new RuntimeException('ไฟล์ VERSION ในกิ่ง ' . $c['branch'] . ' ไม่ใช่เลขเวอร์ชัน');
    }
    return ['version' => $ver, 'tag' => $c['branch'], 'name' => 'กิ่ง ' . $c['branch'], 'notes' => '',
        'zip' => $api . '/zipball/' . rawurlencode($c['branch']), 'asset' => '', 'published' => '', 'html' => 'https://github.com/' . $c['repo'] . '/tree/' . $c['branch']];
}

/** ตรวจและเก็บผลไว้ (ใช้แสดงป้าย "มีเวอร์ชันใหม่" ที่เมนู) */
function git_check(bool $force = false): array
{
    $c = git_cfg();
    $old = json_decode((string)setting_get('git_check', ''), true);
    if (!$force && is_array($old) && time() - (int)$old['at'] < GIT_CHECK_EVERY) {
        return $old;
    }
    $res = ['at' => time(), 'latest' => null, 'error' => '', 'newer' => false];
    if ($c['repo'] === '') {
        $res['error'] = 'ยังไม่ได้ตั้งค่า repository';
    } else {
        try {
            $l = git_latest($c);
            $res['latest'] = $l;
            $res['newer'] = version_compare($l['version'], APP_VERSION) > 0;
        } catch (Exception $e) {
            $res['error'] = $e->getMessage();
        }
    }
    setting_set('git_check', json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $res;
}

/** มีเวอร์ชันใหม่บน GitHub ไหม (จากผลที่เก็บไว้ ไม่เรียกเครือข่าย) */
function git_has_update()
{
    $r = json_decode((string)setting_get('git_check', ''), true);
    if (!is_array($r) || empty($r['latest']) || empty($r['newer'])) {
        return null;
    }
    return version_compare($r['latest']['version'], APP_VERSION) > 0 ? $r['latest']['version'] : null;
}

function git_check_due(): bool
{
    $c = git_cfg();
    if ($c['repo'] === '' || !$c['auto']) {
        return false;
    }
    $r = json_decode((string)setting_get('git_check', ''), true);
    return !is_array($r) || time() - (int)$r['at'] >= GIT_CHECK_EVERY;
}

/** ดาวน์โหลด zip ของเวอร์ชันล่าสุดลงไฟล์ */
function git_download(array $latest, string $dest)
{
    $c = git_cfg();
    $accept = $latest['asset'] !== '' ? 'application/octet-stream' : 'application/vnd.github+json';
    list($code) = git_http($latest['zip'], git_headers($c, $accept), $dest, 300);
    if ($code !== 200 || !is_file($dest) || filesize($dest) < 100) {
        @unlink($dest);
        throw new RuntimeException('ดาวน์โหลดจาก GitHub ไม่สำเร็จ (HTTP ' . $code . ')');
    }
}

function git_token_mask(string $t): string
{
    return $t === '' ? '' : substr($t, 0, 4) . str_repeat('•', 8) . substr($t, -4);
}
