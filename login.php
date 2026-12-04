<?php
$AUTH = 'public';
require_once __DIR__ . '/includes/bootstrap.php';
if (!has_admin()) {
    header('Location: install.php');
    exit;
}
if (current_user()) {
    header('Location: index.php');
    exit;
}
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $pdo = store();
    $pdo->prepare('DELETE FROM login_attempts WHERE at < ?')->execute([time() - 600]);
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ?');
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= 5) {
        $err = 'เข้าสู่ระบบผิดหลายครั้ง กรุณารอ 10 นาที';
    } else {
        $u = user_verify(trim((string)$_POST['username']), (string)$_POST['password']);
        if ($u) {
            $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'username' => $u['username'], 'display_name' => $u['display_name'], 'is_admin' => (int)$u['is_admin']];
            header('Location: index.php');
            exit;
        }
        $pdo->prepare('INSERT INTO login_attempts (ip, at) VALUES (?, ?)')->execute([$ip, time()]);
        $err = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
    }
}
$s = app_settings();
?><!DOCTYPE html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>เข้าสู่ระบบ · <?= APP_NAME ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="assets/img/icon-192.png">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css?v=1.0.0-35c"></head>
<body class="app auth">
<form class="card" method="post">
  <?= csrf_field() ?>
  <div class="brand" style="margin-bottom:20px"><span class="brand-mark">mQ</span><span><b><?= APP_TITLE ?></b><small><?= h($s['unit_name']) ?></small></span></div>
  <div class="mini-clock" data-thai-clock style="margin-bottom:16px"></div>
  <?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>
  <div class="field"><label>ชื่อผู้ใช้</label><input type="text" name="username" autofocus required></div>
  <div class="field"><label>รหัสผ่าน</label><input type="password" name="password" required></div>
  <button class="btn" style="width:100%">เข้าสู่ระบบ</button>
  <?php $__mf = manual_files(); if ($__mf['pdf']): ?>
  <p style="text-align:center;margin:14px 0 0"><a href="<?= h($__mf['pdf']) ?>" target="_blank">📘 คู่มือการติดตั้งและการใช้งาน (PDF)</a></p>
  <?php endif; ?>
  <p class="about">เวอร์ชัน <?= APP_VERSION ?> · พัฒนาโดย <?= APP_DEVELOPER ?><br><?= APP_DEV_POSITION ?> <?= APP_DEV_ORG ?></p>
</form>
<script>window.QTIME_THAI_DIGITS = <?= !empty(app_settings()['thai_digits']) ? 'true' : 'false' ?>;</script>
<script src="assets/js/thai-time.js?v=2"></script>
</body></html>
