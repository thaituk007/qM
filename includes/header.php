<?php
/** โครงหน้า Dashboard V35 (Sidebar ไอคอนลอย) — ต้องตั้ง $pageTitle และ $activeNav ก่อน include */
$__u = current_user();
$__s = app_settings();
$__icons = [
    'home'     => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
    'console'  => 'M3 11v2a2 2 0 002 2h1l5 4V5L6 9H5a2 2 0 00-2 2zm13-3a5 5 0 010 8m2.5-10.5a9 9 0 010 13',
    'tv'       => 'M3 5h18v11H3zM8 20h8M12 16v4',
    'depts'    => 'M4 21V8l8-5 8 5v13M9 21v-6h6v6M9 10h.01M15 10h.01',
    'screens'  => 'M3 4h18v12H3zM7 20h10M9 8h6M9 11h4',
    'settings' => 'M12 15a3 3 0 100-6 3 3 0 000 6zm7.4-3a7.4 7.4 0 00-.1-1.2l2-1.6-2-3.4-2.4 1a7 7 0 00-2-1.2L14.5 2h-5l-.4 2.6a7 7 0 00-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 000 2.4l-2 1.6 2 3.4 2.4-1a7 7 0 002 1.2l.4 2.6h5l.4-2.6a7 7 0 002-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2z',
    'flow'     => 'M4 19.5V5a2 2 0 012-2h13v16H6a2 2 0 00-2 2zm0 0A2 2 0 006 21h13M9 7h6M9 11h4',
    'logout'   => 'M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10',
    'update'   => 'M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2',
    'menu'     => 'M4 6h16M4 12h16M4 18h16',
    'report'   => 'M4 20V10M10 20V4M16 20v-7M21 20H3',
    'key'      => 'M15 7a4 4 0 11-3.9 4.9L4 19v2h3v-2h2v-2h2l1.1-1.1A4 4 0 0115 7zm1 3h.01',
];
$__lic = license_state();
$__svg = function ($k) use ($__icons) {
    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . h($__icons[$k]) . '"/></svg>';
};
$__screens = array_values(array_filter(screens(), function ($s) { return (int)$s['active'] === 1; }));
$__name = $__u['display_name'] ?: $__u['username'];
// จำนวนคิวรอทั้งหมด (ป้ายแดงบนไอคอนเรียกคิว)
$__w = store()->prepare("SELECT COUNT(*) FROM tickets WHERE qdate = ? AND status = 'wait'");
$__w->execute([today()]);
$__waitAll = (int)$__w->fetchColumn();
$__item = function ($key, $href, $label, $icon, $extra = '') use ($activeNav, $__svg) {
    return '<a class="sb-item' . ($activeNav === $key ? ' on' : '') . '" href="' . h($href) . '" data-tip="' . h($label) . '" aria-label="' . h($label) . '">' . $__svg($icon) . $extra . '</a>';
};
?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<title><?= h($pageTitle) ?> · <?= APP_NAME ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Prompt:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css?v=<?= APP_VERSION ?>-35c">
</head>
<body class="app layout-sb">
<aside class="sidebar" id="sidebar" aria-label="เมนูหลัก">
  <a class="sb-logo" href="index.php" title="<?= APP_TITLE ?>">m<span>Q</span></a>
  <nav class="sb-nav">
    <?= $__item('home', 'index.php', 'ภาพรวม', 'home') ?>
    <?= $__item('console', 'console.php', 'เรียกคิว', 'console', $__waitAll ? '<span class="cnt">' . ($__waitAll > 99 ? '99+' : $__waitAll) . '</span>' : '') ?>
    <?= $__item('reports', 'reports.php', 'รายงานระบบคิว', 'report') ?>
    <?php if ($__screens): ?>
    <div class="sb-fly-wrap">
      <a class="sb-item" href="<?= is_admin() ? 'screens.php' : '#' ?>" data-tip="เปิดจอแสดงผล" aria-label="เปิดจอแสดงผล"><?= $__svg('tv') ?></a>
      <div class="sb-fly"><b>เปิดจอแสดงผล</b>
        <?php foreach ($__screens as $__sc): ?>
        <a href="display.php?s=<?= h(urlencode($__sc['slug'])) ?>" target="_blank"><?= h($__sc['name']) ?><small>↗</small></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php if (is_admin()): ?>
    <span class="sb-sep"></span>
    <?= $__item('depts', 'departments.php', 'แผนก', 'depts') ?>
    <?= $__item('screens', 'screens.php', 'จัดการจอแสดงผล', 'screens') ?>
    <?= $__item('settings', 'settings.php', 'ตั้งค่า', 'settings') ?>
    <?php $__gitNew = git_has_update(); ?>
    <?= $__item('update', 'update.php', $__gitNew ? 'อัปเดตโปรแกรม · มีเวอร์ชันใหม่ v' . $__gitNew . ' บน GitHub' : 'อัปเดตโปรแกรม', 'update', $__gitNew ? '<span class="cnt" style="background:#16a34a">ใหม่</span>' : '') ?>
    <?php if ($__lic['test']): ?><?= $__item('license', 'license.php', 'รหัสทดสอบ', 'key', in_array($__lic['status'], ['valid', 'full'], true) ? '' : '<span class="cnt">!</span>') ?><?php endif; ?>
    <?php endif; ?>
    <span class="sb-sep"></span>
    <?= $__item('flow', 'flow.php', 'ขั้นตอน & คู่มือ', 'flow') ?>
  </nav>
  <?= $__item('logout', 'logout.php', 'ออกจากระบบ', 'logout') ?>
</aside>
<div class="sb-backdrop" id="sbBackdrop"></div>
<div class="main">
  <header class="topbar">
    <button class="icon-btn sb-toggle" id="sbToggle" aria-label="เปิดเมนู"><?= $__svg('menu') ?></button>
    <div class="crumb"><span class="app">m<span>Q</span></span><span class="sep">›</span><span class="cur"><?= h($pageTitle) ?></span></div>
    <div class="live-time" data-live-time></div>
    <div class="topbar-right">
      <a class="icon-btn" href="flow.php#manual" title="คู่มือ"><?= $__svg('flow') ?></a>
      <div class="user-chip"><span class="avatar"><?= h(mb_substr($__name, 0, 1)) ?></span>
        <span><b><?= h($__name) ?></b><small><?= is_admin() ? 'ผู้ดูแลระบบ' : 'เจ้าหน้าที่' ?> · <?= h($__s['unit_name']) ?></small></span></div>
    </div>
  </header>
  <main class="wrap">
<?php if ($__lic['test'] && $__lic['status'] !== 'valid' && $activeNav !== 'license'): ?>
  <div class="lic-bar <?= $__lic['locked'] || $__lic['status'] === 'grace' ? 'bad' : 'warn' ?>"><b><?= $__lic['locked'] ? '⏸ รุ่นทดสอบถูกล็อก — หยุดดึงคิวและเรียกคิวชั่วคราว' : ($__lic['status'] === 'grace' ? '⚠ รุ่นทดสอบหมดอายุ' : '⏳ รุ่นทดสอบใกล้หมดอายุ') ?></b><span><?= h($__lic['msg']) ?></span>
    <?php if (is_admin()): ?><a class="btn sm" href="license.php">ใส่รหัสทดสอบ</a><?php else: ?><small>แจ้งผู้ดูแลระบบ</small><?php endif; ?></div>
<?php endif; ?>
