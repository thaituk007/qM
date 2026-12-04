/* หน้าเรียกคิวของเจ้าหน้าที่ */
(function () {
  var C = window.CONSOLE, esc = Q.esc;
  var state = { wait: [], call: [], done: [], skip: [] }, srcLabel = 'ฐานต้นทาง', waitCounts = {};
  var tab = 'wait', busy = false, transferId = 0;
  var $ = function (id) { return document.getElementById(id); };
  var counterSel = $('counter');
  var key = 'q.counter.' + C.dept;
  try { if (localStorage.getItem(key)) counterSel.value = localStorage.getItem(key); } catch (e) {}
  counterSel.onchange = function () { try { localStorage.setItem(key, counterSel.value); } catch (e) {} render(); };
  document.querySelector('[data-today]').textContent = QTime.dateLong();

  /* ---------- เวลาที่อยู่ในคิว ---------- */
  var T = C.timing || { warn: 20, alert: 40, serve: 30 };
  function mins(s) {   // นาทีตั้งแต่เวลา "Y-m-d H:i:s" (เวลาไทย) ถึงตอนนี้ (เวลาเซิร์ฟเวอร์)
    if (!s) return null;
    var m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d):?(\d\d)?/.exec(s);
    if (!m) return null;
    var t = Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0));
    return Math.max(0, Math.floor((QTime.now().getTime() - t) / 60000));
  }
  function between(a, b) {
    var x = mins(a), y = mins(b);
    return x === null || y === null ? null : Math.max(0, x - y);
  }
  function dur(n) {
    if (n === null) return '–';
    if (n < 60) return QTime.num(String(n)) + ' นาที';
    return QTime.num(String(Math.floor(n / 60))) + ' ชม. ' + QTime.num(String(n % 60)) + ' นาที';
  }
  function chip(n, warn, alert, label) {
    var cls = n === null ? '' : n >= alert ? ' alert' : n >= warn ? ' warn' : ' ok';
    return '<span class="qtime' + cls + '" title="' + esc(label) + '"><small>' + esc(label) + '</small>' + dur(n) + '</span>';
  }
  function waitMin(t) { return mins(t.created_at); }
  function serveMin(t) { return mins(t.called_at); }

  function renderAlert() {
    var oldWait = state.wait.filter(function (t) { return waitMin(t) >= T.alert; });
    var longServe = state.call.filter(function (t) { return serveMin(t) >= T.serve; });
    var h = '';
    if (oldWait.length) {
      h += '<button type="button" data-goto="wait" class="qa-red">⚠️ มี <b>' + oldWait.length + '</b> คิวรอเกิน ' + T.alert + ' นาที — อาจถูกลืมเรียก: ' +
        oldWait.slice(0, 6).map(function (t) { return '<b>' + esc(t.label) + '</b>'; }).join(' ') + (oldWait.length > 6 ? ' …' : '') + '</button>';
    }
    if (longServe.length) {
      h += '<button type="button" data-goto="call" class="qa-amber">⏰ <b>' + longServe.length + '</b> คิวเรียกแล้วเกิน ' + T.serve + ' นาที ยังไม่กด "เสร็จสิ้น": ' +
        longServe.slice(0, 6).map(function (t) { return '<b>' + esc(t.label) + '</b> (' + esc(t.counter || '') + ')'; }).join(' ') + '</button>';
    }
    var el = $('qalert');
    el.innerHTML = h; el.hidden = !h;
  }

  function current() {
    for (var i = 0; i < state.call.length; i++) if (state.call[i].counter === counterSel.value) return state.call[i];
    return null;
  }

  function render() {
    var cur = current();
    $('nowCounter').textContent = counterSel.value;
    $('nowLabel').textContent = cur ? cur.label : '—';
    $('nowName').textContent = cur ? (cur.fullname || 'ไม่ระบุชื่อ') : 'ยังไม่มีคิวที่ช่องนี้';
    var sm = cur ? serveMin(cur) : null;
    $('nowMeta').innerHTML = cur ? ('เรียกเมื่อ ' + QTime.hm(cur.called_at) + ' น. · ให้บริการมา <b class="' + (sm >= T.serve ? 'late' : '') + '">' + dur(sm) + '</b>' +
      (sm >= T.serve ? ' — อย่าลืมกด "เสร็จสิ้น"' : '') + (cur.hn ? ' · HN ' + esc(cur.hn) : '')) : '';
    renderAlert();
    ['btnRecall', 'btnDone', 'btnSkip', 'btnTransfer', 'btnPrint'].forEach(function (b) { $(b).disabled = !cur; });
    $('btnNext').disabled = !state.wait.length;
    for (var k in state) document.querySelector('[data-cnt="' + k + '"]').textContent = state[k].length;

    var list = state[tab], html = '';
    list.forEach(function (t) {
      var ops = '';
      var pr = '<button class="btn sm ghost" data-op="qr" data-id="' + t.id + '" title="QR ติดตามสถานะคิว (ให้ผู้รับบริการสแกน)">QR</button><button class="btn sm ghost" data-op="print" data-id="' + t.id + '" title="พิมพ์บัตรคิว">🖨</button>';
      var tr = '<button class="btn sm ghost" data-op="transfer" data-id="' + t.id + '" title="ส่งต่อแผนกอื่น">ส่งต่อ ➜</button>';
      if (tab === 'wait') ops = tr + '<button class="btn sm ghost" data-op="priority" data-id="' + t.id + '">' + (+t.priority ? 'เลิกด่วน' : 'ด่วน') + '</button><button class="btn sm" data-op="call" data-id="' + t.id + '">เรียก</button>';
      if (tab === 'call') ops = tr + '<button class="btn sm amber" data-op="recall" data-id="' + t.id + '">เรียกซ้ำ</button><button class="btn sm ghost" data-op="done" data-id="' + t.id + '">เสร็จ</button>';
      if (tab === 'skip') ops = tr + '<button class="btn sm ghost" data-op="requeue" data-id="' + t.id + '">คืนคิว</button><button class="btn sm" data-op="call" data-id="' + t.id + '">เรียก</button>';
      if (tab === 'done' && !/^ส่งต่อไป/.test(t.note || '')) ops = tr;
      var time = tab === 'wait' ? QTime.hm(t.created_at) : tab === 'call' ? QTime.hm(t.called_at) : QTime.hm(t.finished_at);
      var src = t.source === 'mypcu' ? srcLabel : t.source === 'transfer' ? 'ส่งต่อ' : 'Walk-in';
      ops = pr + ops;
      var tm = tab === 'wait' ? chip(waitMin(t), T.warn, T.alert, 'รอมา')
        : tab === 'call' ? chip(serveMin(t), T.serve, T.serve, 'บริการ')
        : tab === 'done' ? chip(between(t.created_at, t.called_at), 1e9, 1e9, 'รอ') + chip(between(t.called_at, t.finished_at), 1e9, 1e9, 'บริการ')
        : chip(between(t.created_at, t.finished_at), 1e9, 1e9, 'รอ');
      var late = tab === 'wait' && waitMin(t) >= T.alert ? ' late' : tab === 'call' && serveMin(t) >= T.serve ? ' late' : '';
      html += '<li class="' + late + '"><span class="lb">' + esc(t.label) + '</span><div class="info"><div>' +
        (+t.priority === 1 ? '<span class="prio">● ด่วน </span>' : '') + esc(t.fullname || 'ไม่ระบุชื่อ') + '</div><small class="muted">' +
        time + ' น. · ' + src + (t.hn ? ' · HN ' + esc(t.hn) : '') + (t.counter && tab === 'call' ? ' · ' + esc(t.counter) : '') +
        (t.note ? ' · <b style="color:var(--primary-2);font-weight:500">' + esc(t.note) + '</b>' : '') +
        '</small></div><div class="qt-col">' + tm + '</div><div class="ops">' + ops + '</div></li>';
    });
    $('qlist').innerHTML = html || '<li class="empty" style="display:block">ไม่มีรายการ</li>';
  }

  // อัปเดตตัวเลขเวลาทุก 20 วินาที แม้ไม่มีข้อมูลใหม่
  setInterval(function () { render(); }, 20000);
  $('qalert').addEventListener('click', function (e) {
    var b = e.target.closest('[data-goto]');
    if (!b) return;
    var tb = document.querySelector('#tabs [data-tab="' + b.getAttribute('data-goto') + '"]');
    if (tb) tb.click();
  });

  function load() {
    return Q.getJSON('api/console.php?dept=' + C.dept).then(function (r) {
      if (!r.ok) { $('syncInfo').textContent = r.error || 'โหลดไม่สำเร็จ'; return; }
      QTime.setServerNow(r.server_ms);
      state = r.state;
      srcLabel = r.source_label || srcLabel;
      waitCounts = r.wait_counts || {};
      if (r.sync && r.sync.ok && r.sync.duplicates && r.sync.duplicates.length) {
        Q.toast('ข้ามคิวซ้ำ ' + r.sync.duplicates.length + ' ราย (มีคิววันนี้แล้ว: ' + r.sync.duplicates.map(function (x) { return x.label; }).join(', ') + ')');
      }
      if (r.sync && r.sync.ok && r.sync.imported) Q.toast('มีผู้รับบริการใหม่จาก ' + srcLabel + ' ' + r.sync.imported + ' ราย', 'ok');
      if (r.sync && !r.sync.ok) Q.toast(r.sync.error, 'err');
      $('syncInfo').textContent = r.last_sync ? 'ดึง ' + srcLabel + ' ล่าสุดเวลา ' + QTime.time(new Date(r.last_sync * 1000 + 7 * 3600000)) + ' น.' : 'ยังไม่ได้ดึงข้อมูล ' + srcLabel;
      render();
    }).catch(function () { $('syncInfo').textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้'; });
  }

  function act(action, extra) {
    if (busy) return;
    busy = true;
    var data = { action: action, dept: C.dept, counter: counterSel.value };
    for (var k in extra) data[k] = extra[k];
    Q.postJSON('api/console.php', data).then(function (r) {
      busy = false;
      if (!r.ok && r.duplicate) { showDup(r.duplicate, data); return; }
      if (!r.ok) { Q.toast(r.error || 'ผิดพลาด', 'err'); if (r.csrf) setTimeout(function () { location.reload(); }, 2500); return; }
      if (r.state) { state = r.state; render(); }
      if (r.called) Q.toast('เรียกคิว ' + r.called + ' → ' + counterSel.value, 'ok');
      if (r.to) Q.toast('ส่งต่อไป ' + r.to + ' แล้ว', 'ok');
      if (r.label) Q.toast('ออกคิว ' + r.label + ' แล้ว', 'ok');
      if (r.new_id && action === 'add' && data.print) printTicket(r.new_id);
      if (action === 'add' && r.ok) { $('addName').value = ''; $('addHn').value = ''; $('addPrio').checked = false; }
    }).catch(function () { busy = false; Q.toast('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้', 'err'); });
  }

  $('btnNext').onclick = function () { act('next'); };
  $('btnRecall').onclick = function () { var c = current(); if (c) act('recall', { id: c.id }); };
  $('btnDone').onclick = function () { var c = current(); if (c) act('done', { id: c.id }); };
  $('btnSkip').onclick = function () { var c = current(); if (c) act('skip', { id: c.id }); };
  $('btnAdd').onclick = function () {
    act('add', { fullname: $('addName').value, hn: $('addHn').value, priority: $('addPrio').checked ? 1 : 0, print: $('addPrint').checked ? 1 : 0 });
  };
  /* พิมพ์บัตรคิวผ่าน iframe ซ่อน (ไม่ต้องเปิดหน้าต่างใหม่) */
  function printTicket(id) {
    var f = document.createElement('iframe');
    f.style.cssText = 'position:fixed;width:0;height:0;border:0;right:0;bottom:0';
    f.src = 'print.php?auto=1&id=' + id;
    document.body.appendChild(f);
    setTimeout(function () { f.remove(); }, 60000);
    Q.toast('กำลังพิมพ์บัตรคิว…');
  }
  $('btnPrint').onclick = function () { var c = current(); if (c) printTicket(c.id); };
  /* แจ้งเตือนคิวซ้ำ: HN หรือ ชื่อ-นามสกุลเดียวกันมีคิววันนี้แล้ว */
  var dlgDup = $('dlgDup'), pendingAdd = null;
  function showDup(d, req) {
    pendingAdd = req;
    $('dupLabel').textContent = d.label;
    $('dupName').textContent = d.fullname || 'ไม่ระบุชื่อ';
    $('dupInfo').textContent = (d.hn ? 'HN ' + d.hn + ' · ' : '') + (d.dept || '') + ' · ' + d.status;
    $('dupMatch').textContent = d.match;
    if (dlgDup.showModal) dlgDup.showModal(); else dlgDup.setAttribute('open', '');
  }
  $('dupOk').onclick = function () {
    dlgDup.close(); pendingAdd = null;
    $('addName').value = ''; $('addHn').value = ''; $('addPrio').checked = false;
    Q.toast('ใช้คิวเดิม ' + $('dupLabel').textContent + ' — ไม่ได้ออกคิวใหม่');
  };
  $('dupForce').onclick = function () {
    dlgDup.close();
    if (!pendingAdd) return;
    var extra = { force: 1 };
    ['fullname', 'hn', 'priority', 'print'].forEach(function (k) { extra[k] = pendingAdd[k]; });
    pendingAdd = null;
    act('add', extra);
  };
  var dlg = $('dlgTransfer');
  function findTicket(id) {
    for (var k in state) for (var i = 0; i < state[k].length; i++) if (+state[k][i].id === +id) return state[k][i];
    return null;
  }
  function openTransfer(t) {
    if (!t) return;
    transferId = t.id;
    $('trLabel').textContent = t.label;
    $('trName').textContent = (t.fullname || 'ไม่ระบุชื่อ') + (t.hn ? ' · HN ' + t.hn : '');
    $('trNote').value = ''; $('trPrio').checked = !!(+t.priority);
    [].forEach.call(dlg.querySelectorAll('[data-wait]'), function (el) {
      var n = waitCounts[el.getAttribute('data-wait')] || 0;
      el.textContent = n ? 'รอ ' + n + ' คิว' : 'ไม่มีคิวรอ';
    });
    if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
  }
  $('btnTransfer').onclick = function () { openTransfer(current()); };

  /* ---------- QR ติดตามสถานะคิว ---------- */
  function showQr(id) {
    if (!id) return;
    var d = $('dlgQr');
    $('qrBox').innerHTML = '<div class="qr-load">กำลังสร้าง QR…</div>';
    $('qrWarn').hidden = true;
    if (d.showModal) d.showModal(); else d.setAttribute('open', '');
    Q.getJSON('api/qr.php?json=1&id=' + id).then(function (r) {
      if (!r.ok) { $('qrBox').textContent = r.error || 'สร้าง QR ไม่ได้'; return; }
      $('qrBox').innerHTML = r.svg;
      $('qrLabel').textContent = r.label;
      $('qrUrl').textContent = r.url || '';
      $('qrUrl').href = r.url || '#';
      $('qrUrl').hidden = !r.url;
      $('qrText').textContent = r.text || '';
      $('qrText').hidden = !r.text;
      $('qrHint').textContent = r.mode === 'link' ? 'ให้ผู้รับบริการสแกนด้วยกล้องมือถือ — เปิดหน้าติดตามคิว อัปเดตลำดับคิวและแจ้งเตือนเมื่อถึงคิว'
        : 'ให้ผู้รับบริการสแกนด้วยกล้องมือถือ — เห็นรายละเอียดคิวบนมือถือทันที ไม่ต้องเปิดเว็บ';
      $('qrWarn').hidden = !r.local;
    }).catch(function () { $('qrBox').textContent = 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้'; });
  }
  if ($('btnQr')) $('btnQr').onclick = function () { var c = current(); if (c) showQr(c.id); };
  $('trCancel').onclick = function () { dlg.close(); };
  dlg.addEventListener('click', function (e) {
    var b = e.target.closest('[data-target]');
    if (b) { dlg.close(); act('transfer', { id: transferId, target: +b.getAttribute('data-target'), note: $('trNote').value, priority: $('trPrio').checked ? 1 : 0 }); }
  });
  $('tabs').onclick = function (e) {
    var b = e.target.closest('[data-tab]'); if (!b) return;
    tab = b.getAttribute('data-tab');
    [].forEach.call(this.querySelectorAll('button'), function (x) { x.classList.toggle('on', x === b); });
    render();
  };
  $('qlist').onclick = function (e) {
    var b = e.target.closest('[data-op]'); if (!b) return;
    if (b.getAttribute('data-op') === 'print') { printTicket(+b.getAttribute('data-id')); return; }
    if (b.getAttribute('data-op') === 'qr') { showQr(+b.getAttribute('data-id')); return; }
    if (b.getAttribute('data-op') === 'transfer') { openTransfer(findTicket(+b.getAttribute('data-id'))); return; }
    act(b.getAttribute('data-op'), { id: +b.getAttribute('data-id') });
  };
  document.addEventListener('keydown', function (e) {
    if (/INPUT|TEXTAREA|SELECT/.test(e.target.tagName) || dlg.open || dlgDup.open) return;
    if (e.code === 'Space') { e.preventDefault(); if (!$('btnNext').disabled) act('next'); }
    if (e.code === 'KeyR') $('btnRecall').click(); // ใช้ได้ทั้งแป้นไทย/อังกฤษ
  });

  load();
  setInterval(load, 2000);
})();
