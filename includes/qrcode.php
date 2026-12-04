<?php
/**
 * ตัวสร้าง QR Code (เขียนเองตามมาตรฐาน ISO/IEC 18004) — โหมด Byte (UTF-8, ECI ได้) · ระดับแก้ไขข้อผิดพลาด L / M · เวอร์ชัน 1–20
 * ไม่ต้องใช้อินเทอร์เน็ตหรือไลบรารีภายนอก · ส่งออกเป็น SVG
 *   echo qr_svg('http://192.168.1.10/mq/status.php?...', 4);
 */

/** ตาราง ECC: ระดับ => เวอร์ชัน => [ECC ต่อบล็อก, บล็อกกลุ่ม 1, ข้อมูลต่อบล็อกกลุ่ม 1, บล็อกกลุ่ม 2, ข้อมูลต่อบล็อกกลุ่ม 2] */
function qr_ecc_table(string $ecl = 'M'): array
{
    $t = [
        'L' => [
            1 => [7, 1, 19, 0, 0], 2 => [10, 1, 34, 0, 0], 3 => [15, 1, 55, 0, 0], 4 => [20, 1, 80, 0, 0], 5 => [26, 1, 108, 0, 0],
            6 => [18, 2, 68, 0, 0], 7 => [20, 2, 78, 0, 0], 8 => [24, 2, 97, 0, 0], 9 => [30, 2, 116, 0, 0], 10 => [18, 2, 68, 2, 69],
            11 => [20, 4, 81, 0, 0], 12 => [24, 2, 92, 2, 93], 13 => [26, 4, 107, 0, 0], 14 => [30, 3, 115, 1, 116], 15 => [22, 5, 87, 1, 88],
            16 => [24, 5, 98, 1, 99], 17 => [28, 1, 107, 5, 108], 18 => [30, 5, 120, 1, 121], 19 => [28, 3, 113, 4, 114], 20 => [28, 3, 107, 5, 108],
        ],
        'M' => [
            1 => [10, 1, 16, 0, 0], 2 => [16, 1, 28, 0, 0], 3 => [26, 1, 44, 0, 0], 4 => [18, 2, 32, 0, 0], 5 => [24, 2, 43, 0, 0],
            6 => [16, 4, 27, 0, 0], 7 => [18, 4, 31, 0, 0], 8 => [22, 2, 38, 2, 39], 9 => [22, 3, 36, 2, 37], 10 => [26, 4, 43, 1, 44],
            11 => [30, 1, 50, 4, 51], 12 => [22, 6, 36, 2, 37], 13 => [22, 8, 37, 1, 38], 14 => [24, 4, 40, 5, 41], 15 => [24, 5, 41, 5, 42],
            16 => [28, 7, 45, 3, 46], 17 => [28, 10, 46, 1, 47], 18 => [26, 9, 43, 4, 44], 19 => [26, 3, 44, 11, 45], 20 => [26, 3, 41, 13, 42],
        ],
    ];
    return $t[$ecl === 'L' ? 'L' : 'M'];
}

function qr_align_pos(int $v): array
{
    $t = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50],
        11 => [6, 30, 54], 12 => [6, 32, 58], 13 => [6, 34, 62], 14 => [6, 26, 46, 66], 15 => [6, 26, 48, 70], 16 => [6, 26, 50, 74],
        17 => [6, 30, 54, 78], 18 => [6, 30, 56, 82], 19 => [6, 30, 58, 86], 20 => [6, 34, 62, 90]];
    return $t[$v];
}

/* ---------- Reed–Solomon บน GF(256) poly 0x11D ---------- */
function qr_gf(): array
{
    static $t = null;
    if ($t === null) {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }
        $t = [$exp, $log];
    }
    return $t;
}

function qr_rs_ecc(array $data, int $n): array
{
    list($exp, $log) = qr_gf();
    // พหุนามตัวสร้าง: (x - a^0)(x - a^1)...(x - a^(n-1))
    $g = [1];
    for ($i = 0; $i < $n; $i++) {
        $ng = array_fill(0, count($g) + 1, 0);
        foreach ($g as $j => $c) {
            $ng[$j] ^= $c;
            if ($c) {
                $ng[$j + 1] ^= $exp[$log[$c] + $i];
            }
        }
        $g = $ng;
    }
    $res = array_fill(0, $n, 0);
    foreach ($data as $b) {
        $f = $b ^ $res[0];
        array_shift($res);
        $res[] = 0;
        if ($f) {
            for ($j = 0; $j < $n; $j++) {
                if ($g[$j + 1]) {
                    $res[$j] ^= $exp[$log[$g[$j + 1]] + $log[$f]];
                }
            }
        }
    }
    return $res;
}

/** สร้างเมทริกซ์ QR: คืน array[แถว][คอลัมน์] = 1 (ดำ) / 0 (ขาว) */
function qr_matrix(string $text, string $ecl = 'M', bool $eci = false): array
{
    $bytes = array_values(unpack('C*', $text) ?: []);
    $len = count($bytes);
    $tbl = qr_ecc_table($ecl);
    $eciBits = $eci ? 12 : 0;   // ECI 26 = UTF-8 (มือถือแสดงภาษาไทยถูกต้อง)
    $ver = 0;
    foreach ($tbl as $v => $e) {
        $dataCw = $e[1] * $e[2] + $e[3] * $e[4];
        $bits = $eciBits + 4 + ($v < 10 ? 8 : 16) + 8 * $len;
        if ($bits <= $dataCw * 8) {
            $ver = $v;
            break;
        }
    }
    if (!$ver) {
        throw new RuntimeException('ข้อความยาวเกินไปสำหรับ QR');
    }
    list($eccN, $b1, $d1, $b2, $d2) = $tbl[$ver];
    $dataCw = $b1 * $d1 + $b2 * $d2;

    // ---- บิตข้อมูล ----
    $bits = ($eci ? '0111' . '00011010' : '') . '0100' . str_pad(decbin($len), $ver < 10 ? 8 : 16, '0', STR_PAD_LEFT);
    foreach ($bytes as $b) {
        $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
    }
    $cap = $dataCw * 8;
    $bits .= str_repeat('0', min(4, $cap - strlen($bits)));
    if (strlen($bits) % 8) {
        $bits .= str_repeat('0', 8 - strlen($bits) % 8);
    }
    $cw = [];
    foreach (str_split($bits, 8) as $chunk) {
        $cw[] = bindec($chunk);
    }
    for ($p = 0; count($cw) < $dataCw; $p++) {
        $cw[] = $p % 2 ? 0x11 : 0xEC;
    }

    // ---- แบ่งบล็อก + ECC + สลับลำดับ ----
    $blocks = [];
    $eccs = [];
    $pos = 0;
    for ($i = 0; $i < $b1 + $b2; $i++) {
        $n = $i < $b1 ? $d1 : $d2;
        $blk = array_slice($cw, $pos, $n);
        $pos += $n;
        $blocks[] = $blk;
        $eccs[] = qr_rs_ecc($blk, $eccN);
    }
    $final = [];
    for ($k = 0; $k < max($d1, $d2); $k++) {
        foreach ($blocks as $blk) {
            if ($k < count($blk)) {
                $final[] = $blk[$k];
            }
        }
    }
    for ($k = 0; $k < $eccN; $k++) {
        foreach ($eccs as $e) {
            $final[] = $e[$k];
        }
    }
    $stream = '';
    foreach ($final as $b) {
        $stream .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
    }
    $stream .= str_repeat('0', $ver >= 2 && $ver <= 6 ? 7 : ($ver >= 14 && $ver <= 20 ? 3 : 0));

    // ---- วางรูปแบบคงที่ ----
    $size = 17 + 4 * $ver;
    $m = array_fill(0, $size, array_fill(0, $size, 0));
    $fixed = array_fill(0, $size, array_fill(0, $size, false));
    $set = function ($r, $c, $v) use (&$m, &$fixed, $size) {
        if ($r >= 0 && $c >= 0 && $r < $size && $c < $size) {
            $m[$r][$c] = $v ? 1 : 0;
            $fixed[$r][$c] = true;
        }
    };
    foreach ([[0, 0], [0, $size - 7], [$size - 7, 0]] as $f) {
        for ($r = -1; $r <= 7; $r++) {
            for ($c = -1; $c <= 7; $c++) {
                $in = $r >= 0 && $r <= 6 && $c >= 0 && $c <= 6;
                $dark = $in && ($r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4));
                $set($f[0] + $r, $f[1] + $c, $dark);
            }
        }
    }
    for ($i = 8; $i < $size - 8; $i++) {
        $set(6, $i, $i % 2 === 0);
        $set($i, 6, $i % 2 === 0);
    }
    $ap = qr_align_pos($ver);
    foreach ($ap as $ar) {
        foreach ($ap as $ac) {
            $first = $ap[0];
            $last = $ap[count($ap) - 1];
            if (($ar === $first && $ac === $first) || ($ar === $first && $ac === $last) || ($ar === $last && $ac === $first)) {
                continue;   // 3 มุมที่ทับตัวหาตำแหน่ง
            }
            for ($r = -2; $r <= 2; $r++) {
                for ($c = -2; $c <= 2; $c++) {
                    $set($ar + $r, $ac + $c, max(abs($r), abs($c)) !== 1);
                }
            }
        }
    }
    $set(4 * $ver + 9, 8, true);   // โมดูลดำบังคับ
    // จองพื้นที่ format / version
    for ($i = 0; $i < 9; $i++) {
        if (!$fixed[8][$i]) { $set(8, $i, false); }
        if (!$fixed[$i][8]) { $set($i, 8, false); }
    }
    for ($i = 0; $i < 8; $i++) {
        $set(8, $size - 1 - $i, false);
        if ($size - 1 - $i !== 4 * $ver + 9) {
            $set($size - 1 - $i, 8, false);
        }
    }
    if ($ver >= 7) {
        $vb = $ver << 12;
        for ($i = 17; $i >= 12; $i--) {
            if (($vb >> $i) & 1) {
                $vb ^= 0x1F25 << ($i - 12);
            }
        }
        $vinfo = ($ver << 12) | $vb;
        for ($i = 0; $i < 18; $i++) {
            $bit = ($vinfo >> $i) & 1;
            $a = intdiv($i, 3);
            $b = $size - 11 + $i % 3;
            $set($a, $b, $bit);
            $set($b, $a, $bit);
        }
    }

    // ---- วางข้อมูลแบบซิกแซก ----
    $order = [];
    $up = true;
    for ($c = $size - 1; $c > 0; $c -= 2) {
        if ($c === 6) {
            $c = 5;
        }
        for ($k = 0; $k < $size; $k++) {
            $r = $up ? $size - 1 - $k : $k;
            for ($d = 0; $d < 2; $d++) {
                if (!$fixed[$r][$c - $d]) {
                    $order[] = [$r, $c - $d];
                }
            }
        }
        $up = !$up;
    }
    $L = strlen($stream);
    foreach ($order as $i => $rc) {
        $m[$rc[0]][$rc[1]] = $i < $L ? (int)$stream[$i] : 0;
    }

    // ---- ลองมาสก์ 0–7 เลือกที่ค่าปรับต่ำสุด ----
    $masks = [
        function ($r, $c) { return ($r + $c) % 2 === 0; },
        function ($r, $c) { return $r % 2 === 0; },
        function ($r, $c) { return $c % 3 === 0; },
        function ($r, $c) { return ($r + $c) % 3 === 0; },
        function ($r, $c) { return (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0; },
        function ($r, $c) { return ($r * $c) % 2 + ($r * $c) % 3 === 0; },
        function ($r, $c) { return (($r * $c) % 2 + ($r * $c) % 3) % 2 === 0; },
        function ($r, $c) { return (($r + $c) % 2 + ($r * $c) % 3) % 2 === 0; },
    ];
    $best = null;
    $bestScore = PHP_INT_MAX;
    foreach ($masks as $mi => $maskFn) {
        $t = $m;
        foreach ($order as $rc) {
            if ($maskFn($rc[0], $rc[1])) {
                $t[$rc[0]][$rc[1]] ^= 1;
            }
        }
        qr_put_format($t, $size, $mi, $ecl);
        $s = qr_penalty($t, $size);
        if ($s < $bestScore) {
            $bestScore = $s;
            $best = $t;
        }
    }
    return $best;
}

function qr_put_format(array &$m, int $size, int $mask, string $ecl = 'M')
{
    $data = (($ecl === 'L' ? 0b01 : 0b00) << 3) | $mask;   // ระดับ L = 01, M = 00
    $v = $data << 10;
    for ($i = 14; $i >= 10; $i--) {
        if (($v >> $i) & 1) {
            $v ^= 0x537 << ($i - 10);
        }
    }
    $f = (($data << 10) | $v) ^ 0x5412;
    for ($i = 0; $i < 15; $i++) {
        $bit = ($f >> $i) & 1;
        // ชุดที่ 1: รอบตัวหาตำแหน่งซ้ายบน
        if ($i <= 5) { $m[$i][8] = $bit; }
        elseif ($i === 6) { $m[7][8] = $bit; }
        elseif ($i === 7) { $m[8][8] = $bit; }
        elseif ($i === 8) { $m[8][7] = $bit; }
        else { $m[8][14 - $i] = $bit; }
        // ชุดที่ 2: แถว 8 ด้านขวา / คอลัมน์ 8 ด้านล่าง
        if ($i < 8) { $m[8][$size - 1 - $i] = $bit; }
        else { $m[$size - 15 + $i][8] = $bit; }
    }
    $m[$size - 8][8] = 1;
}

function qr_penalty(array $m, int $size): int
{
    $p = 0;
    for ($pass = 0; $pass < 2; $pass++) {
        for ($i = 0; $i < $size; $i++) {
            $run = 1;
            for ($j = 1; $j < $size; $j++) {
                $a = $pass ? $m[$j][$i] : $m[$i][$j];
                $b = $pass ? $m[$j - 1][$i] : $m[$i][$j - 1];
                if ($a === $b) {
                    $run++;
                } else {
                    if ($run >= 5) { $p += $run - 2; }
                    $run = 1;
                }
            }
            if ($run >= 5) { $p += $run - 2; }
            $line = '';
            for ($j = 0; $j < $size; $j++) {
                $line .= $pass ? $m[$j][$i] : $m[$i][$j];
            }
            $p += 40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101'));
        }
    }
    $dark = 0;
    for ($r = 0; $r < $size; $r++) {
        for ($c = 0; $c < $size; $c++) {
            $dark += $m[$r][$c];
            if ($r < $size - 1 && $c < $size - 1) {
                $s = $m[$r][$c] + $m[$r + 1][$c] + $m[$r][$c + 1] + $m[$r + 1][$c + 1];
                if ($s === 0 || $s === 4) { $p += 3; }
            }
        }
    }
    $p += 10 * intdiv(abs((int)round($dark * 100 / ($size * $size)) - 50), 5);
    return $p;
}

/** SVG ของ QR (ขาวดำ คมชัดทุกขนาด พิมพ์บนกระดาษความร้อนได้) */
function qr_svg(string $text, int $quiet = 4, string $class = 'qr', string $ecl = 'M', bool $eci = false): string
{
    $m = qr_matrix($text, $ecl, $eci);
    $n = count($m);
    $full = $n + 2 * $quiet;
    $d = '';
    for ($r = 0; $r < $n; $r++) {
        for ($c = 0; $c < $n; $c++) {
            if ($m[$r][$c]) {
                $d .= 'M' . ($c + $quiet) . ' ' . ($r + $quiet) . 'h1v1h-1z';
            }
        }
    }
    return '<svg class="' . htmlspecialchars($class, ENT_QUOTES) . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $full . ' ' . $full . '" shape-rendering="crispEdges" role="img" aria-label="QR Code">'
        . '<rect width="' . $full . '" height="' . $full . '" fill="#fff"/><path fill="#000" d="' . $d . '"/></svg>';
}
