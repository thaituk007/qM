<?php
$AUTH = 'public';
require_once __DIR__ . '/includes/bootstrap.php';
$slug = isset($_GET['s']) ? (string)$_GET['s'] : '';
$screen = screen_by_slug($slug);
if (!$screen) {
    http_response_code(404);
}
$s = app_settings();
$media = $screen ? screen_media($screen) : null;
$yt = $media && $media['type'] === 'youtube' ? $media['yt'] : null;
$jsMedia = $media ? ($media['type'] === 'youtube' ? ['type' => 'youtube'] : $media) : null;
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($screen ? $screen['name'] : 'ไม่พบจอ') ?> · <?= APP_NAME ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/display.css?v=<?= h(APP_VERSION) ?>">
</head>
<body class="theme-<?= h($screen ? $screen['theme'] : 'dark') ?><?= $media ? ' layout-video ' . ((int)$screen['video_size'] >= 55 ? 'vid-large' : 'vid-small') : '' ?>"<?= $media ? ' style="--vidw:' . (int)$screen['video_size'] . '%"' : '' ?>>
<?php if (!$screen): ?>
  <div class="notfound"><h1>ไม่พบจอแสดงผล “<?= h($slug) ?>”</h1><p>ตรวจสอบลิงก์จากหน้า “จอแสดงผล” ในระบบ</p></div>
<?php else: ?>
<div class="screen">
  <header class="hd">
    <div class="unit">
      <div class="logo">mQ</div>
      <div><div class="unit-name" id="unitName"><?= h($s['unit_name']) ?></div><div class="screen-name"><?= h($screen['name']) ?> <span class="app-ver"><?= APP_NAME ?> v<?= APP_VERSION ?></span></div></div>
    </div>
    <div class="clock">
      <div class="time" id="clkTime">--:--<small>:--</small></div>
      <div class="date" id="clkDate"></div>
    </div>
  </header>

  <main class="bd">
    <?php if ($media): ?>
    <section class="media media-<?= h($media['type']) ?>">
      <?php if ($media['type'] !== 'cam' && $media['type'] !== 'canva'): ?>
      <div class="vctl" id="vctl">
        <button type="button" data-v="mute" id="vMute" title="ปิด/เปิดเสียง (M)">🔊</button>
        <button type="button" data-v="down" title="ลดเสียง (↓)">−</button>
        <div class="vbar"><i id="vFill"></i></div>
        <button type="button" data-v="up" title="เพิ่มเสียง (↑)">+</button>
        <span id="vTxt">60%</span>
      </div>
      <?php endif; ?>
      <?php if ($media['type'] === 'canva'): ?>
      <?php foreach (array_slice($media['urls'], 0, 2) as $ci => $cu): ?>
      <iframe class="cv<?= $ci === 0 ? ' on' : '' ?>" id="cv<?= $ci ?>" src="<?= h($ci === 0 ? $cu : 'about:blank') ?>" title="Canva" loading="eager" allow="fullscreen; autoplay" referrerpolicy="strict-origin-when-cross-origin"></iframe>
      <?php endforeach; ?>
      <?php elseif ($yt): ?>
      <iframe id="yt" data-src="<?= h(youtube_embed_src($yt)) ?>" title="วิดีโอ" allow="autoplay; encrypted-media; picture-in-picture" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
      <?php else: ?>
      <video id="obsv" autoplay muted playsinline disablepictureinpicture></video>
      <div class="media-msg show" id="mediaMsg"><span><?= $media['type'] === 'cam' ? 'กำลังเปิดภาพจาก ' . h($media['label']) . '…' : 'กำลังเชื่อมต่อสัญญาณจาก OBS…' ?></span></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="hero" id="hero">
      <div class="hero-cap">กำลังเรียก</div>
      <div class="hero-num" id="heroNum">—</div>
      <div class="hero-name" id="heroName"></div>
      <div class="hero-to" id="heroTo">รอเรียกคิว</div>
      <div class="hero-dept" id="heroDept"></div>
      <div class="recent">
        <div class="recent-cap">เรียกล่าสุด</div>
        <div class="recent-list" id="recent"></div>
      </div>
    </section>
    <section class="depts" id="depts"></section>
  </main>

  <?php if (!empty($screen['show_qr'])): require_once __DIR__ . '/includes/status.php'; ?>
  <aside class="qr-corner"><?= qr_svg(status_lookup_url(), 2) ?><div><b>📱 ตรวจสอบคิว</b><span>สแกน แล้วกรอกเลขคิว</span></div></aside>
  <?php endif; ?>
  <footer class="ft">
    <div class="ft-tag">ประกาศ</div>
    <div class="marquee"><span id="marquee"><?= h($screen['marquee'] ?: 'กรุณานั่งรอเรียกตามหมายเลขคิว') ?></span></div>
    <div class="net" id="net" title="สถานะการเชื่อมต่อ"></div>
  </footer>
</div>
<div class="lic-badge" id="licBadge"<?= license_is_test() ? '' : ' style="display:none"' ?>><?= h(license_badge()) ?></div>
<div class="lic-lock<?= license_locked() ? ' show' : '' ?>" id="licLock"><div><b>⏸ ระบบเรียกคิวรุ่นทดสอบหยุดชั่วคราว</b><p id="licMsg"><?= h(license_is_test() ? license_state()['msg'] : '') ?></p><small>ผู้ดูแลระบบใส่รหัสทดสอบใหม่ที่เมนู “รหัสทดสอบ” แล้วจอจะกลับมาทำงานเอง</small></div></div>

<div class="flash" id="flash" aria-live="assertive">
  <div class="flash-card">
    <div class="flash-cap">ขอเชิญหมายเลข</div>
    <div class="flash-num" id="flashNum"></div>
    <div class="flash-name" id="flashName"></div>
    <div class="flash-to">ที่ <b id="flashTo"></b></div>
    <div class="flash-dept" id="flashDept"></div>
  </div>
</div>

<div class="start" id="start">
  <div class="start-card">
    <div class="start-icon"><svg viewBox="0 0 24 24"><path d="M3 11v2a2 2 0 002 2h1l5 4V5L6 9H5a2 2 0 00-2 2zm13-3a5 5 0 010 8m2.5-10.5a9 9 0 010 13"/></svg></div>
    <h2>แตะหน้าจอเพื่อเริ่มใช้งาน</h2>
    <p>เบราว์เซอร์ต้องการให้แตะ 1 ครั้งก่อนเปิดเสียงเรียกคิว</p>
  </div>
</div>
<button class="fs-btn" id="fsBtn" title="เต็มจอ">⛶</button>

<script>window.SCREEN = <?= json_encode(['slug' => $screen['slug'], 'media' => $jsMedia, 'video_key' => screen_media_key($screen), 'video_sound' => (int)$screen['video_sound'], 'video_volume' => (int)$screen['video_volume'], 'layout_key' => md5($screen['counter_filter'] . '|' . $screen['video_size'] . '|' . $screen['theme'])], JSON_UNESCAPED_UNICODE) ?>;</script>
<script>window.QTIME_THAI_DIGITS = <?= !empty(app_settings()['thai_digits']) ? 'true' : 'false' ?>;</script>
<script src="assets/js/thai-time.js?v=2"></script>
<script src="assets/js/thai-voice.js?v=4"></script>
<?php if ($media && $media['type'] === 'stream' && $media['kind'] === 'hls'): ?><script src="assets/js/vendor/hls.light.min.js"></script><?php endif; ?>
<script src="assets/js/display.js?v=<?= h(APP_VERSION) ?>"></script>
<?php endif; ?>
</body>
</html>
