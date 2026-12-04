/* helper ร่วม: fetch JSON พร้อม CSRF, toast */
(function (w) {
  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }
  function postJSON(url, data) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify(data || {})
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'HTTP ' + r.status }; });
    });
  }
  function getJSON(url) {
    return fetch(url, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); });
  }
  /* ---------- การแจ้งเตือน (toast) แบบใหม่: ไอคอน · ปุ่มปิด · แถบเวลา ---------- */
  var box;
  var ICON = { ok: '✓', err: '!', warn: '!', info: 'i' };
  function toast(msg, type, ms) {
    type = type || 'info';
    if (!box) { box = document.createElement('div'); box.className = 'toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    while (box.children.length >= 4) box.firstChild.remove();
    var life = ms || (type === 'err' ? 6000 : 3200);
    var t = document.createElement('div');
    t.className = 'toast ' + type;
    t.setAttribute('role', type === 'err' ? 'alert' : 'status');
    t.innerHTML = '<span class="t-ic">' + (ICON[type] || 'i') + '</span><div class="t-msg"></div><button type="button" class="t-x" aria-label="ปิด">×</button><i class="t-bar" style="animation-duration:' + life + 'ms"></i>';
    t.querySelector('.t-msg').textContent = msg;
    box.appendChild(t);
    var gone = false, timer;
    function close() { if (gone) return; gone = true; t.classList.add('out'); setTimeout(function () { t.remove(); }, 320); }
    function arm(left) { timer = setTimeout(close, left); }
    var start = Date.now(), left = life;
    arm(life);
    t.addEventListener('mouseenter', function () { clearTimeout(timer); left -= Date.now() - start; t.classList.add('hold'); });
    t.addEventListener('mouseleave', function () { start = Date.now(); t.classList.remove('hold'); arm(Math.max(800, left)); });
    t.querySelector('.t-x').addEventListener('click', close);
    return t;
  }

  /* ---------- กล่องยืนยันแบบใหม่ (แทน confirm ของเบราว์เซอร์) ---------- */
  function confirmBox(opt) {
    opt = typeof opt === 'string' ? { text: opt } : (opt || {});
    return new Promise(function (resolve) {
      var d = document.createElement('dialog');
      var kind = opt.kind || 'danger';
      d.className = 'mdl mdl-confirm ' + kind;
      d.innerHTML = '<div class="mdl-ic">' + (opt.icon || (kind === 'danger' ? '🗑️' : kind === 'warn' ? '⚠️' : '❔')) + '</div>' +
        '<h2 class="mdl-t"></h2><p class="mdl-p"></p>' +
        '<div class="mdl-act"><button type="button" class="btn ghost" data-v="0"></button><button type="button" class="btn ' + (kind === 'danger' ? 'btn-del' : '') + '" data-v="1"></button></div>';
      d.querySelector('.mdl-t').textContent = opt.title || 'ยืนยันการทำรายการ';
      d.querySelector('.mdl-p').textContent = opt.text || '';
      d.querySelector('[data-v="0"]').textContent = opt.cancel || 'ยกเลิก';
      d.querySelector('[data-v="1"]').textContent = opt.ok || 'ยืนยัน';
      document.body.appendChild(d);
      var done = false;
      function fin(v) { if (done) return; done = true; d.classList.add('closing'); setTimeout(function () { d.close(); d.remove(); }, 180); resolve(v); }
      d.addEventListener('click', function (e) {
        var b = e.target.closest('[data-v]');
        if (b) fin(b.getAttribute('data-v') === '1');
        else if (e.target === d) fin(false);       // คลิกพื้นหลัง
      });
      d.addEventListener('cancel', function (e) { e.preventDefault(); fin(false); });
      d.showModal();
      d.querySelector(kind === 'danger' ? '[data-v="0"]' : '[data-v="1"]').focus();
    });
  }
  // ฟอร์มที่มี data-confirm="ข้อความ" จะถามด้วยกล่องยืนยันแบบใหม่ก่อนส่ง
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f.hasAttribute || !f.hasAttribute('data-confirm') || f.__ok) return;
    e.preventDefault();
    confirmBox({ text: f.getAttribute('data-confirm'), title: f.getAttribute('data-confirm-title') || undefined,
      ok: f.getAttribute('data-confirm-ok') || undefined, kind: f.getAttribute('data-confirm-kind') || 'danger' }).then(function (yes) {
      if (yes) { f.__ok = true; if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
    });
  }, true);

  // ปิดกล่อง <dialog class="mdl"> เมื่อคลิกพื้นหลัง หรือปุ่ม [data-close]
  document.addEventListener('click', function (e) {
    var d = e.target.closest && e.target.closest('dialog.mdl');
    if (!d || d.classList.contains('mdl-confirm')) return;
    if (e.target === d || e.target.closest('[data-close]')) d.close();
  });

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  w.Q = { postJSON: postJSON, getJSON: getJSON, toast: toast, confirm: confirmBox, esc: esc, csrf: csrf };
})(window);
