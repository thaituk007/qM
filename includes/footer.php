  <footer class="app-foot"><?= APP_TITLE ?> <a href="flow.php#changelog">เวอร์ชัน <?= APP_VERSION ?></a> · พัฒนาโดย <?= APP_DEVELOPER ?> <?= APP_DEV_POSITION ?> <?= APP_DEV_ORG ?> · <a href="flow.php#manual">คู่มือ</a><?php if (license_is_test()): ?> · <a href="<?= is_admin() ? 'license.php' : '#' ?>" class="lic-foot"><?= h(license_badge()) ?></a><?php endif; ?></footer>
  </main>
</div>
<script>window.QTIME_THAI_DIGITS = <?= !empty(app_settings()['thai_digits']) ? 'true' : 'false' ?>;</script>
<script src="assets/js/thai-time.js?v=<?= h(APP_VERSION) ?>"></script>
<script src="assets/js/app.js?v=<?= h(APP_VERSION) ?>"></script>
<script>
/* เวลาไทยบนแถบบน + เมนูมือถือ */
(function () {
  var lt = document.querySelector('[data-live-time]');
  function t() { if (lt) lt.innerHTML = QTime.dayName() + 'ที่ ' + QTime.date() + ' · <b>' + QTime.time() + ' น.</b>'; }
  t(); setInterval(t, 1000);
  var html = document.documentElement, btn = document.getElementById('sbToggle'), bd = document.getElementById('sbBackdrop');
  if (btn) btn.onclick = function () { html.classList.toggle('sb-open'); };
  if (bd) bd.onclick = function () { html.classList.remove('sb-open'); };
})();
</script>
<?php if (is_admin() && git_check_due()): ?>
<script>/* ตรวจเวอร์ชันใหม่บน GitHub เบื้องหลัง (ทุก 6 ชม.) */ setTimeout(function () { fetch('api/git_check.php', { credentials: 'same-origin' }).catch(function () {}); }, 3000);</script>
<?php endif; ?>
<?php if (!empty($pageScripts)) foreach ($pageScripts as $__js): ?>
<script src="<?= h($__js) ?>"></script>
<?php endforeach; ?>
</body>
</html>
