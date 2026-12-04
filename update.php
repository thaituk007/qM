<?php
/**
 * อัปเดตโปรแกรมจากไฟล์ zip (เฉพาะผู้ดูแลระบบ)
 * ขั้นตอน: อัปโหลด/เลือกไฟล์ -> ตรวจแพ็กเกจ + แสดงสิ่งที่จะเปลี่ยน -> ยืนยัน -> สำรอง -> ติดตั้ง
 */
$AUTH = 'admin';
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/updater.php';
$pageTitle = 'อัปเดตโปรแกรม';
$activeNav = 'update';
updater_dirs();
$msg = '';
$err = '';
$req = updater_requirements();

// ดาวน์โหลดไฟล์สำรอง
if (isset($_GET['download'])) {
    $b = basename((string)$_GET['download']);
    if (preg_match('/^mq-backup-[A-Za-z0-9.\-]+\.zip$/', $b) && is_file(BAK_DIR . '/' . $b)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $b . '"');
        header('Content-Length: ' . filesize(BAK_DIR . '/' . $b));
        readfile(BAK_DIR . '/' . $b);
        exit;
    }
    http_response_code(404);
    exit('ไม่พบไฟล์');
}

$pendingFile = function () {
    $p = isset($_SESSION['upd_pending']) ? basename((string)$_SESSION['upd_pending']) : '';
    return $p !== '' && is_file(UPD_DIR . '/' . $p) ? UPD_DIR . '/' . $p : null;
};
$stage = function ($src, $move, $kind) {
    $name = 'pending-' . bin2hex(random_bytes(6)) . '.zip';
    $dest = UPD_DIR . '/' . $name;
    $ok = $move ? @move_uploaded_file($src, $dest) : @copy($src, $dest);
    if (!$ok) {
        throw new RuntimeException('บันทึกไฟล์ไม่ได้ — ตรวจสิทธิ์เขียนโฟลเดอร์ data/');
    }
    if (!empty($_SESSION['upd_pending'])) {
        @unlink(UPD_DIR . '/' . basename($_SESSION['upd_pending']));
    }
    $_SESSION['upd_pending'] = $name;
    $_SESSION['upd_kind'] = $kind;
    return $dest;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = isset($_POST['act']) ? $_POST['act'] : '';
    try {
        if (!$req['zip']) {
            throw new RuntimeException('เซิร์ฟเวอร์ไม่มีส่วนขยาย PHP zip — เปิด extension=zip ใน php.ini แล้วรีสตาร์ตเว็บเซิร์ฟเวอร์');
        }
        if ($act === 'upload') {
            $f = isset($_FILES['pkg']) ? $_FILES['pkg'] : null;
            $codes = [
                UPLOAD_ERR_INI_SIZE => 'ไฟล์ใหญ่เกิน upload_max_filesize ของ PHP — ใช้วิธีวางไฟล์ในโฟลเดอร์ data/updates/ แทน',
                UPLOAD_ERR_FORM_SIZE => 'ไฟล์ใหญ่เกินกำหนด', UPLOAD_ERR_PARTIAL => 'อัปโหลดไม่ครบ ลองใหม่อีกครั้ง',
                UPLOAD_ERR_NO_FILE => 'ยังไม่ได้เลือกไฟล์', UPLOAD_ERR_NO_TMP_DIR => 'เซิร์ฟเวอร์ไม่มีโฟลเดอร์ชั่วคราว',
                UPLOAD_ERR_CANT_WRITE => 'เขียนไฟล์ชั่วคราวไม่ได้',
            ];
            if (!$f || !is_array($f) || (int)$f['error'] !== UPLOAD_ERR_OK) {
                $code = $f ? (int)$f['error'] : UPLOAD_ERR_NO_FILE;
                if (!$f && !empty($_SERVER['CONTENT_LENGTH'])) {
                    throw new RuntimeException('ไฟล์ใหญ่เกิน post_max_size ของ PHP — ใช้วิธีวางไฟล์ในโฟลเดอร์ data/updates/ แทน');
                }
                throw new RuntimeException(isset($codes[$code]) ? $codes[$code] : 'อัปโหลดไม่สำเร็จ (รหัส ' . $code . ')');
            }
            if (!preg_match('/\.zip$/i', (string)$f['name'])) {
                throw new RuntimeException('ต้องเป็นไฟล์ .zip เท่านั้น');
            }
            $path = $stage($f['tmp_name'], true, 'update');
            updater_inspect($path); // ตรวจทันที ถ้าไม่ใช่แพ็กเกจ mQ จะ error
        } elseif ($act === 'pick') {
            $b = basename((string)$_POST['file']);
            if (!preg_match('/\.zip$/i', $b) || strpos($b, 'pending-') === 0 || !is_file(UPD_DIR . '/' . $b)) {
                throw new RuntimeException('ไม่พบไฟล์');
            }
            $path = $stage(UPD_DIR . '/' . $b, false, 'update');
            updater_inspect($path);
        } elseif ($act === 'stage_restore') {
            $b = basename((string)$_POST['file']);
            if (!preg_match('/^mq-backup-[A-Za-z0-9.\-]+\.zip$/', $b) || !is_file(BAK_DIR . '/' . $b)) {
                throw new RuntimeException('ไม่พบไฟล์สำรอง');
            }
            $path = $stage(BAK_DIR . '/' . $b, false, 'restore');
            updater_inspect($path);
        } elseif ($act === 'cancel') {
            if ($pendingFile()) {
                @unlink($pendingFile());
            }
            unset($_SESSION['upd_pending'], $_SESSION['upd_kind']);
        } elseif ($act === 'apply') {
            $path = $pendingFile();
            if (!$path) {
                throw new RuntimeException('ไม่มีแพ็กเกจที่รอติดตั้ง');
            }
            $info = updater_inspect($path);
            $cmp = version_compare($info['version'], APP_VERSION);
            if ($cmp <= 0 && empty($_POST['confirm_old'])) {
                throw new RuntimeException('แพ็กเกจเป็นเวอร์ชัน' . ($cmp === 0 ? 'เดียวกัน' : 'เก่ากว่า') . ' — ติ๊กยืนยันก่อนติดตั้ง');
            }
            if (!$req['writable']) {
                throw new RuntimeException('เว็บเซิร์ฟเวอร์เขียนโฟลเดอร์โปรแกรมไม่ได้ — ให้สิทธิ์เขียน (Modify) กับโฟลเดอร์ mq ก่อน');
            }
            $old = APP_VERSION;
            $bak = updater_backup($cmp >= 0 ? 'before-' . $info['version'] : 'before-restore');
            $n = updater_apply($path, $info);
            @unlink($path);
            unset($_SESSION['upd_pending'], $_SESSION['upd_kind']);
            updater_log(($cmp < 0 ? 'คืนค่า/ย้อนเวอร์ชัน' : 'อัปเดต') . " v$old → v{$info['version']} ($n ไฟล์) · สำรองไว้ที่ " . basename($bak));
            $_SESSION['upd_done'] = ['from' => $old, 'to' => $info['version'], 'files' => $n, 'backup' => basename($bak)];
            header('Location: update.php?done=1');
            exit;
        } elseif ($act === 'git_save') {
            git_cfg_save($_POST);
            $gc = git_cfg();
            $msg = 'บันทึกการตั้งค่า GitHub แล้ว';
            if ($gc['repo'] !== '') {
                $r = git_check(true);
                $msg .= $r['error'] !== '' ? '' : ' — เวอร์ชันล่าสุดบน GitHub: v' . $r['latest']['version'];
                if ($r['error'] !== '') {
                    $err = 'ตรวจ GitHub ไม่สำเร็จ: ' . $r['error'];
                }
            }
        } elseif ($act === 'git_check') {
            $r = git_check(true);
            if ($r['error'] !== '') {
                throw new RuntimeException('ตรวจ GitHub ไม่สำเร็จ: ' . $r['error']);
            }
            $msg = $r['newer'] ? 'มีเวอร์ชันใหม่ v' . $r['latest']['version'] . ' บน GitHub' : 'ใช้เวอร์ชันล่าสุดอยู่แล้ว (GitHub: v' . $r['latest']['version'] . ')';
        } elseif ($act === 'git_fetch') {
            $latest = git_latest();
            $tmp = UPD_DIR . '/github-' . bin2hex(random_bytes(6)) . '.zip';
            try {
                git_download($latest, $tmp);
                $path = $stage($tmp, false, 'update');
            } finally {
                @unlink($tmp);
            }
            $info = updater_inspect($path);
            if ($info['version'] !== $latest['version']) {
                $msg = 'หมายเหตุ: เลขใน Release (' . $latest['tag'] . ') ต่างจากไฟล์ VERSION ในแพ็กเกจ (v' . $info['version'] . ') — ระบบใช้เลขจากไฟล์ VERSION';
            }
            updater_log('ดาวน์โหลดจาก GitHub ' . git_cfg()['repo'] . ' (' . $latest['tag'] . ') เพื่อตรวจแพ็กเกจ v' . $info['version']);
        } elseif ($act === 'delete_backup') {
            $b = basename((string)$_POST['file']);
            if (preg_match('/^mq-backup-[A-Za-z0-9.\-]+\.zip$/', $b) && is_file(BAK_DIR . '/' . $b)) {
                @unlink(BAK_DIR . '/' . $b);
                $msg = 'ลบไฟล์สำรองแล้ว';
            }
        }
    } catch (RuntimeException $e) {
        $err = $e->getMessage();
        if (in_array($act, ['upload', 'pick', 'stage_restore', 'git_fetch'], true) && $pendingFile()) {
            @unlink($pendingFile());
            unset($_SESSION['upd_pending'], $_SESSION['upd_kind']);
        }
    } catch (Exception $e) {
        error_log('update: ' . $e->getMessage());
        $err = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
    }
}

$done = isset($_GET['done']) && isset($_SESSION['upd_done']) ? $_SESSION['upd_done'] : null;
unset($_SESSION['upd_done']);
$pending = null;
if ($pendingFile()) {
    try {
        $pending = updater_inspect($pendingFile());
    } catch (Exception $e) {
        $err = $err ?: $e->getMessage();
    }
}
$kind = isset($_SESSION['upd_kind']) ? $_SESSION['upd_kind'] : 'update';
$dropped = array_values(array_filter(glob(UPD_DIR . '/*.zip') ?: [], function ($f) { return strpos(basename($f), 'pending-') !== 0; }));
$fmt = function ($b) { return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format($b / 1024, 0) . ' KB'; };
$log = setting_get('update_log', []);
$gc = git_cfg();
$gr = $gc['repo'] !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST' ? git_check(false) : json_decode((string)setting_get('git_check', ''), true);
if (is_array($gr)) {
    // เทียบกับเวอร์ชันที่ใช้อยู่ตอนนี้เสมอ (หลังอัปเดตแล้วป้าย "ใหม่" ต้องหาย)
    $gr['newer'] = !empty($gr['latest']) && version_compare($gr['latest']['version'], APP_VERSION) > 0;
}
include __DIR__ . '/includes/header.php';
?>
<div class="hero-h">
  <div>
    <span class="pill"><i></i>เวอร์ชันที่ใช้อยู่ v<?= h(APP_VERSION) ?></span>
    <h1>อัปเดต<em>โปรแกรม</em></h1>
    <p>ติดตั้งเวอร์ชันใหม่ของ <?= APP_NAME ?> จาก GitHub หรือไฟล์ zip · สำรองข้อมูลให้อัตโนมัติก่อนติดตั้งทุกครั้ง</p>
  </div>
</div>

<?php if ($done): ?>
<div class="alert ok">✓ อัปเดตสำเร็จ v<?= h($done['from']) ?> → <b>v<?= h($done['to']) ?></b> (<?= (int)$done['files'] ?> ไฟล์) · สำรองเวอร์ชันเดิมไว้แล้ว: <?= h($done['backup']) ?> — กด <b>Ctrl+F5</b> บนเครื่องเรียกคิวและจอแสดงผล</div>
<?php endif; ?>
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert err"><?= h($err) ?></div><?php endif; ?>

<?php if ($pending):
    $cmp = version_compare($pending['version'], APP_VERSION); ?>
<!-- ============ ตรวจแพ็กเกจแล้ว รอยืนยัน ============ -->
<div class="card" style="border:2px solid var(--primary)">
  <div class="card-h"><h2><?= $kind === 'restore' ? 'คืนค่าจากไฟล์สำรอง' : 'พร้อมติดตั้ง' ?></h2>
    <span class="badge <?= $cmp > 0 ? 'ok' : 'warn' ?>"><?= $cmp > 0 ? 'เวอร์ชันใหม่กว่า' : ($cmp === 0 ? 'เวอร์ชันเดียวกัน' : 'เวอร์ชันเก่ากว่า') ?></span></div>
  <div class="upd-vs">
    <div><small>ใช้อยู่</small><b>v<?= h(APP_VERSION) ?></b></div>
    <span>→</span>
    <div class="new"><small><?= $kind === 'restore' ? 'คืนค่าเป็น' : 'ติดตั้ง' ?></small><b>v<?= h($pending['version']) ?></b></div>
  </div>
  <p class="muted" style="margin:10px 0">ไฟล์โปรแกรม <?= count($pending['files']) ?> ไฟล์ (<?= $fmt($pending['bytes']) ?>) · <b>ไม่แตะ</b> ข้อมูลคิว การตั้งค่า ผู้ใช้ (data/), logs/ และ config.php<?= !is_file(__DIR__ . '/install.php') ? ' · ไม่ใส่ install.php กลับ' : '' ?></p>
  <?php if ($pending['changelog']): ?>
  <div class="changelog" style="margin:10px 0">
    <?php foreach ($pending['changelog'] as $c): ?>
    <div class="cl-item"><div class="cl-v"><b>v<?= h($c['version']) ?></b><small><?= h($c['date'] !== '' ? thai_date_full(strtotime($c['date'])) : '') ?></small></div>
      <ul><?php foreach ($c['items'] as $it): ?><li><?= h($it) ?></li><?php endforeach; ?></ul></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($pending['skipped']): ?>
  <details style="margin:6px 0"><summary class="muted" style="cursor:pointer;font-size:13px">ไฟล์ที่ข้าม (<?= count($pending['skipped']) ?>)</summary>
    <ul class="muted" style="font-size:13px"><?php foreach ($pending['skipped'] as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
  <form method="post" id="updApply" style="margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="act" value="apply">
    <?php if ($cmp <= 0): ?><label class="check" style="display:block;margin-bottom:10px"><input type="checkbox" name="confirm_old" value="1" required> ยืนยันติดตั้งเวอร์ชัน<?= $cmp === 0 ? 'เดียวกันซ้ำ' : 'ที่เก่ากว่า (ย้อนเวอร์ชัน)' ?></label><?php endif; ?>
  </form>
  <form method="post" id="updCancel"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"></form>
  <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
    <button class="btn" form="updApply" onclick="if(!this.form.reportValidity())return false;this.disabled=true;this.textContent='กำลังสำรองและติดตั้ง…';this.form.submit()"><?= $kind === 'restore' ? 'คืนค่าเวอร์ชันนี้' : 'สำรองข้อมูล แล้วติดตั้ง' ?></button>
    <button class="btn ghost" form="updCancel">ยกเลิก</button>
  </div>
</div>
<?php endif; ?>

<!-- ============ อัปเดตจาก GitHub ============ -->
<div class="card git-card" style="margin-top:16px">
  <div class="card-h"><h2><svg viewBox="0 0 16 16" width="20" height="20" fill="currentColor" style="vertical-align:-4px;margin-right:6px"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38v-1.33c-2.23.48-2.7-1.07-2.7-1.07-.36-.92-.89-1.17-.89-1.17-.73-.5.06-.49.06-.49.8.06 1.23.83 1.23.83.72 1.22 1.88.87 2.34.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82a7.6 7.6 0 014 0c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48v2.2c0 .21.15.46.55.38A8.01 8.01 0 0016 8c0-4.42-3.58-8-8-8z"/></svg>อัปเดตจาก GitHub</h2>
    <?php if ($gc['repo'] !== '' && is_array($gr) && !empty($gr['latest'])): ?>
      <span class="badge <?= !empty($gr['newer']) ? 'ok' : '' ?>"><?= !empty($gr['newer']) ? '🎉 มีเวอร์ชันใหม่' : '✓ เป็นเวอร์ชันล่าสุด' ?></span>
    <?php endif; ?></div>
  <?php if ($gc['repo'] === ''): ?>
    <p class="muted" style="margin-top:0">ตั้งค่า repository บน GitHub.com ที่เก็บโปรแกรม mQ แล้วระบบจะตรวจเวอร์ชันใหม่ให้อัตโนมัติทุก 6 ชั่วโมง และติดตั้งได้ด้วยปุ่มเดียว (ไม่ต้องติดตั้งโปรแกรม git บนเซิร์ฟเวอร์)</p>
  <?php else: ?>
    <div class="git-row">
      <div class="upd-vs" style="margin:0">
        <div><small>ใช้อยู่</small><b>v<?= h(APP_VERSION) ?></b></div>
        <span>→</span>
        <div class="<?= !empty($gr['newer']) ? 'new' : '' ?>"><small>GitHub <?= is_array($gr) && !empty($gr['latest']) ? h($gr['latest']['tag'] === $gc['branch'] ? $gr['latest']['name'] : 'Release ' . $gr['latest']['tag']) : ($gc['mode'] === 'branch' ? 'กิ่ง ' . h($gc['branch']) : 'ล่าสุด') ?></small><b><?= is_array($gr) && !empty($gr['latest']) ? 'v' . h($gr['latest']['version']) : '—' ?></b></div>
      </div>
      <div class="git-meta">
        <div><a href="https://github.com/<?= h($gc['repo']) ?>" target="_blank" rel="noopener"><b><?= h($gc['repo']) ?></b></a>
          <?= $gc['token'] !== '' ? '<span class="badge">🔒 ใช้ Token</span>' : '' ?></div>
        <small class="muted">ตรวจล่าสุด <?= is_array($gr) && !empty($gr['at']) ? h(thai_date_full((int)$gr['at']) . ' ' . date('H:i', (int)$gr['at'])) . ' น.' : '—' ?><?= $gc['auto'] ? ' · ตรวจอัตโนมัติทุก 6 ชม.' : '' ?>
          <?php if (is_array($gr) && !empty($gr['latest']['published'])): ?> · เผยแพร่ <?= h(thai_date_full(strtotime($gr['latest']['published']))) ?><?php endif; ?></small>
        <?php if (is_array($gr) && !empty($gr['latest']['warn'])): ?><div class="alert warn" style="margin:8px 0 0"><?= h($gr['latest']['warn']) ?></div><?php endif; ?>
        <?php if (is_array($gr) && $gr['error'] !== ''): ?><div class="alert err" style="margin:8px 0 0"><?= h($gr['error']) ?></div><?php endif; ?>
      </div>
      <div class="git-act">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="git_check"><button class="btn ghost">ตรวจสอบตอนนี้</button></form>
        <?php if (is_array($gr) && !empty($gr['latest'])): ?>
        <form method="post" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='กำลังดาวน์โหลดจาก GitHub…'"><?= csrf_field() ?><input type="hidden" name="act" value="git_fetch">
          <button class="btn" <?= $req['zip'] ? '' : 'disabled' ?>><?= !empty($gr['newer']) ? 'ดาวน์โหลด v' . h($gr['latest']['version']) . ' และตรวจแพ็กเกจ' : 'ดาวน์โหลดและตรวจแพ็กเกจ' ?></button></form>
        <?php endif; ?>
      </div>
    </div>
    <?php if (is_array($gr) && !empty($gr['latest']['notes'])): ?>
    <details class="git-notes" <?= !empty($gr['newer']) ? 'open' : '' ?>><summary>รายละเอียด <?= h($gr['latest']['name'] !== '' ? $gr['latest']['name'] : $gr['latest']['tag']) ?></summary>
      <div><?= nl2br(h(mb_substr($gr['latest']['notes'], 0, 3000))) ?></div></details>
    <?php endif; ?>
    <p class="muted" style="font-size:13px;margin:10px 0 0">กดดาวน์โหลดแล้ว ระบบจะตรวจแพ็กเกจและแสดงสิ่งที่จะเปลี่ยนก่อนเสมอ จากนั้นกด "สำรองข้อมูล แล้วติดตั้ง" เหมือนการติดตั้งจากไฟล์ zip</p>
  <?php endif; ?>

  <details class="git-set" <?= $gc['repo'] === '' ? 'open' : '' ?>><summary>ตั้งค่า GitHub</summary>
    <form method="post" autocomplete="off" class="git-form"><?= csrf_field() ?><input type="hidden" name="act" value="git_save">
      <div class="field"><label>Repository (owner/repo หรือวางลิงก์ GitHub)</label>
        <input name="repo" value="<?= h($gc['repo']) ?>" placeholder="thaituk007/qM"></div>
      <div class="field"><label>ดึงเวอร์ชันจาก</label>
        <select name="mode">
          <option value="auto" <?= $gc['mode'] === 'auto' ? 'selected' : '' ?>>อัตโนมัติ (แนะนำ) — Release ล่าสุด ถ้ายังไม่มีใช้ไฟล์ในกิ่ง</option>
          <option value="release" <?= $gc['mode'] === 'release' ? 'selected' : '' ?>>Release ล่าสุดเท่านั้น (ใช้ไฟล์แนบ mq-x.y.z.zip ถ้ามี)</option>
          <option value="branch" <?= $gc['mode'] === 'branch' ? 'selected' : '' ?>>ไฟล์ในกิ่ง (branch) — ไฟล์ mq-x.y.z.zip หรือไฟล์ VERSION</option>
        </select></div>
      <div class="field"><label>ชื่อกิ่ง (เมื่อดึงจากกิ่ง)</label><input name="branch" value="<?= h($gc['branch']) ?>" placeholder="main"></div>
      <div class="field"><label>โฟลเดอร์โปรแกรมใน repo (ถ้าไม่ได้อยู่ที่ราก เช่น mq)</label><input name="subdir" value="<?= h($gc['subdir']) ?>" placeholder="ว่าง = หาให้เอง (ราก repo หรือ mq/)"></div>
      <div class="field"><label>Personal access token (เฉพาะ repo ส่วนตัว)</label>
        <input name="token" type="password" placeholder="<?= $gc['token'] !== '' ? h(git_token_mask($gc['token'])) . ' (เว้นว่าง = ใช้ค่าเดิม)' : 'github_pat_… (repo สาธารณะเว้นว่างได้)' ?>">
        <?php if ($gc['token'] !== ''): ?><label class="check" style="margin-top:6px"><input type="checkbox" name="token_clear" value="1"> ลบ Token</label><?php endif; ?>
        <small class="muted">Fine-grained token เลือกเฉพาะ repo นี้ สิทธิ์ Contents: Read-only</small></div>
      <label class="check"><input type="checkbox" name="auto" value="1" <?= $gc['auto'] ? 'checked' : '' ?>> ตรวจเวอร์ชันใหม่อัตโนมัติทุก 6 ชั่วโมง และแสดงป้ายที่เมนู "อัปเดตโปรแกรม"</label>
      <div><button class="btn">บันทึกและตรวจสอบ</button></div>
    </form>
    <p class="muted" style="font-size:13px">วิธีเผยแพร่เวอร์ชันใหม่ (ผู้พัฒนา) เลือกแบบใดก็ได้:<br>
      ① อัปโหลดไฟล์ <code>mq-x.y.z.zip</code> (หรือ <code>mq-x.y.z-test.zip</code>, <code>mq-x.y.z-test-HOSPCODE.zip</code>) ขึ้น repo — ระบบเลือกเลขสูงสุด แพ็กเกจ -test-HOSPCODE ใช้เฉพาะหน่วยที่ HOSPCODE ตรง<br>
      ② สร้าง Release แท็ก <code>v1.11.1</code> แนบไฟล์ <code>mq-1.11.1.zip</code><br>
      ③ push ซอร์สโค้ดทั้งโฟลเดอร์ (ระบบอ่านเลขจากไฟล์ VERSION)<br>
      เครื่องรุ่นเต็มยังเป็นรุ่นเต็ม เครื่องรุ่นทดสอบยังเป็นรุ่นทดสอบ ไม่ว่าจะอัปเดตด้วยแพ็กเกจแบบไหน</p>
  </details>
</div>

<div class="grid g2" style="margin-top:16px">
  <!-- ============ อัปโหลด ============ -->
  <div class="card">
    <h2>ติดตั้งจากไฟล์ zip</h2>
    <div class="upd-req">
      <span class="badge <?= $req['zip'] ? 'ok' : 'err' ?>"><?= $req['zip'] ? '✓' : '✗' ?> PHP zip</span>
      <span class="badge <?= $req['writable'] ? 'ok' : 'err' ?>"><?= $req['writable'] ? '✓' : '✗' ?> เขียนโฟลเดอร์โปรแกรมได้</span>
      <span class="badge <?= $req['data'] ? 'ok' : 'err' ?>"><?= $req['data'] ? '✓' : '✗' ?> เขียน data/ ได้ (สำรอง)</span>
      <span class="badge">อัปโหลดได้สูงสุด <?= $fmt($req['max_upload']) ?></span>
    </div>
    <form method="post" enctype="multipart/form-data" id="upForm">
      <?= csrf_field() ?><input type="hidden" name="act" value="upload">
      <label class="drop" id="drop">
        <input type="file" name="pkg" accept=".zip,application/zip" required>
        <b>เลือกไฟล์ หรือ ลากไฟล์ mq-x.y.z.zip มาวางที่นี่</b>
        <small>ระบบจะตรวจแพ็กเกจและแสดงสิ่งที่จะเปลี่ยนก่อนติดตั้งเสมอ</small>
        <span class="fname" id="fname"></span>
      </label>
      <button class="btn" style="margin-top:10px" <?= $req['zip'] ? '' : 'disabled' ?>>ตรวจแพ็กเกจ</button>
    </form>
    <p class="muted" style="font-size:13px;margin:14px 0 6px"><b>ไฟล์ใหญ่เกินที่อัปโหลดได้?</b> คัดลอกไฟล์ zip ไปวางในโฟลเดอร์ <code>mq/data/updates/</code> บนเซิร์ฟเวอร์ แล้วรีเฟรชหน้านี้</p>
    <?php foreach ($dropped as $df): ?>
    <form method="post" class="screen-item" style="margin-top:6px"><?= csrf_field() ?><input type="hidden" name="act" value="pick"><input type="hidden" name="file" value="<?= h(basename($df)) ?>">
      <span><b><?= h(basename($df)) ?></b><small><?= $fmt(filesize($df)) ?> · วางไว้ใน data/updates/</small></span><button class="btn sm">ตรวจแพ็กเกจ</button></form>
    <?php endforeach; ?>
  </div>

  <!-- ============ สำรอง/คืนค่า ============ -->
  <div class="card">
    <h2>ไฟล์สำรอง (ย้อนเวอร์ชันได้)</h2>
    <p class="muted" style="font-size:13px;margin-top:0">สร้างอัตโนมัติก่อนอัปเดตทุกครั้ง เก็บ 10 ชุดล่าสุด · ในไฟล์มีโปรแกรมทั้งชุดและสำเนาฐานข้อมูลคิว (database/queue.sqlite)</p>
    <div class="screen-list">
      <?php foreach (updater_backups() as $b): ?>
      <div class="screen-item">
        <span><b>v<?= h($b['version']) ?></b><small><?= h(thai_date_full($b['time'])) ?> <?= h(date('H:i', $b['time'])) ?> น. · <?= $fmt($b['size']) ?></small></span>
        <span style="margin-left:auto;display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end">
          <a class="btn sm ghost" href="update.php?download=<?= h(urlencode($b['file'])) ?>">ดาวน์โหลด</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="stage_restore"><input type="hidden" name="file" value="<?= h($b['file']) ?>"><button class="btn sm ghost">คืนค่า</button></form>
          <form method="post" data-confirm="ลบไฟล์สำรองนี้? จะใช้คืนค่าเวอร์ชันนี้ไม่ได้อีก" data-confirm-title="ลบไฟล์สำรอง" data-confirm-ok="ลบไฟล์"><?= csrf_field() ?><input type="hidden" name="act" value="delete_backup"><input type="hidden" name="file" value="<?= h($b['file']) ?>"><button class="btn sm danger">ลบ</button></form>
        </span>
      </div>
      <?php endforeach; ?>
      <?php if (!updater_backups()): ?><div class="empty">ยังไม่มีไฟล์สำรอง</div><?php endif; ?>
    </div>
    <?php if ($log): ?>
    <h2 style="margin-top:18px">ประวัติการอัปเดต</h2>
    <ul class="timeline">
      <?php foreach (array_slice($log, 0, 8) as $l): ?>
      <li style="grid-template-columns:110px 1fr"><span class="tm"><?= h(thai_num(substr($l['at'], 0, 16))) ?></span><span style="font-size:13.5px"><?= h($l['msg']) ?> · <?= h($l['user']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var drop = document.getElementById('drop'), inp = drop.querySelector('input'), fn = document.getElementById('fname');
  inp.addEventListener('change', function () { fn.textContent = inp.files[0] ? '📦 ' + inp.files[0].name + ' (' + (inp.files[0].size / 1048576).toFixed(1) + ' MB)' : ''; });
  ['dragenter', 'dragover'].forEach(function (e) { drop.addEventListener(e, function (ev) { ev.preventDefault(); drop.classList.add('over'); }); });
  ['dragleave', 'drop'].forEach(function (e) { drop.addEventListener(e, function () { drop.classList.remove('over'); }); });
  drop.addEventListener('drop', function (ev) { ev.preventDefault(); if (ev.dataTransfer.files.length) { inp.files = ev.dataTransfer.files; inp.dispatchEvent(new Event('change')); } });
  document.getElementById('upForm').addEventListener('submit', function () { var b = this.querySelector('button'); b.disabled = true; b.textContent = 'กำลังอัปโหลดและตรวจ…'; });
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
