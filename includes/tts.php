<?php
/**
 * เสียงผู้หญิงภาษาไทยจาก Google (เสียงเดียวกับ Google แปลภาษา)
 * เซิร์ฟเวอร์ดึงไฟล์ MP3 มาเก็บแคชไว้ที่ data/tts/ — ครั้งต่อไปเล่นจากแคชทันที ไม่ต้องต่อเน็ต
 * หมายเหตุ: ใช้ปลายทาง translate_tts ของ Google ซึ่งไม่ใช่ API ทางการ อาจถูกจำกัด/เปลี่ยนแปลงได้
 *           ถ้าดึงไม่ได้ หน้าจอจะกลับไปใช้เสียงในเบราว์เซอร์ให้อัตโนมัติ
 */

define('TTS_DIR', dirname(__DIR__) . '/data/tts');

/** "A012" -> "เอ หนึ่ง สอง" (ตรงกับฝั่ง JavaScript) */
function tts_label_words(string $label): string
{
    $letters = ['A' => 'เอ', 'B' => 'บี', 'C' => 'ซี', 'D' => 'ดี', 'E' => 'อี', 'F' => 'เอฟ', 'G' => 'จี', 'H' => 'เอช', 'I' => 'ไอ',
        'J' => 'เจ', 'K' => 'เค', 'L' => 'แอล', 'M' => 'เอ็ม', 'N' => 'เอ็น', 'O' => 'โอ', 'P' => 'พี', 'Q' => 'คิว', 'R' => 'อาร์',
        'S' => 'เอส', 'T' => 'ที', 'U' => 'ยู', 'V' => 'วี', 'W' => 'ดับเบิลยู', 'X' => 'เอ็กซ์', 'Y' => 'วาย', 'Z' => 'แซด'];
    $digits = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    if (!preg_match('/^([A-Za-z]{0,2})(\d{1,4})$/', $label, $m)) {
        return '';
    }
    $out = [];
    foreach (str_split(strtoupper($m[1])) as $ch) {
        if ($ch !== '') {
            $out[] = $letters[$ch];
        }
    }
    $num = ltrim($m[2], '0');
    if ($num === '') {
        $num = '0';
    }
    foreach (str_split($num) as $d) {
        $out[] = $digits[(int)$d];
    }
    return implode(' ', $out);
}

function tts_endpoints(): array
{
    $custom = (string)setting_get('tts_endpoint', '');
    if ($custom !== '') {
        return [$custom]; // สำหรับทดสอบ/เซิร์ฟเวอร์เสียงภายใน (ต้องมี {q} ใน URL)
    }
    return [
        'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=th&q={q}',
        'https://translate.googleapis.com/translate_tts?ie=UTF-8&client=gtx&tl=th&q={q}',
    ];
}

function tts_http_get(string $url, &$err)
{
    $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36';
    $proxy = trim((string)app_settings()['tts_proxy']);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => $ua, CURLOPT_REFERER => 'https://translate.google.com/',
        ]);
        if ($proxy !== '') {
            curl_setopt($ch, CURLOPT_PROXY, $proxy);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        if ($body === false) {
            $err = curl_error($ch);
        }
        curl_close($ch);
    } else {
        $opts = ['http' => ['timeout' => 8, 'header' => "User-Agent: $ua\r\nReferer: https://translate.google.com/\r\n", 'ignore_errors' => true]];
        if ($proxy !== '') {
            $opts['http']['proxy'] = 'tcp://' . preg_replace('#^https?://#', '', $proxy);
            $opts['http']['request_fulluri'] = true;
        }
        $body = @file_get_contents($url, false, stream_context_create($opts));
        $code = 0;
        $type = '';
        if (isset($http_response_header) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        foreach (isset($http_response_header) ? $http_response_header : [] as $hd) {
            if (stripos($hd, 'Content-Type:') === 0) {
                $type = trim(substr($hd, 13));
            }
        }
        if ($body === false) {
            $err = 'เชื่อมต่อไม่ได้ (ตรวจ allow_url_fopen / openssl หรือเปิด extension curl)';
        }
    }
    if ($body === false) {
        return false;
    }
    // ต้องเป็นไฟล์เสียงจริง (MP3) ไม่ใช่หน้า HTML ปฏิเสธ
    $isMp3 = strncmp($body, 'ID3', 3) === 0 || (strlen($body) > 1 && ord($body[0]) === 0xFF && (ord($body[1]) & 0xE0) === 0xE0);
    if ($code !== 200 || strlen($body) < 500 || (!$isMp3 && stripos($type, 'audio') === false)) {
        $err = 'ได้รับคำตอบที่ไม่ใช่ไฟล์เสียง (HTTP ' . $code . ')';
        return false;
    }
    return $body;
}

/** คืน path ไฟล์ MP3 ในแคช (ดึงจาก Google ถ้ายังไม่มี) หรือ false */
function tts_file(string $text, &$err)
{
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if ($text === '' || mb_strlen($text) > 180) {
        $err = 'ข้อความว่างหรือยาวเกินไป';
        return false;
    }
    if (!is_dir(TTS_DIR)) {
        @mkdir(TTS_DIR, 0775, true);
    }
    $file = TTS_DIR . '/' . md5('th-google|' . $text) . '.mp3';
    if (is_file($file) && filesize($file) > 500) {
        return $file;
    }
    $err = '';
    foreach (tts_endpoints() as $tpl) {
        $body = tts_http_get(str_replace('{q}', rawurlencode($text), $tpl), $err);
        if ($body !== false) {
            if (@file_put_contents($file . '.tmp', $body) !== false) {
                @rename($file . '.tmp', $file);
                return $file;
            }
            $err = 'เขียนแคชเสียงไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ data/tts';
            return false;
        }
    }
    error_log('tts: ' . $err . ' text=' . $text);
    return false;
}
