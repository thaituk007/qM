/* ตัวเลือกวันที่แบบไทย (พ.ศ. · ชื่อเดือนไทย · อา–ส) — แทน <input type="date"> ที่แสดงตามภาษาเบราว์เซอร์
 * ใช้: <div class="thdp" data-min="Y-m-d" data-max="Y-m-d"><input type="hidden" name="from" value="Y-m-d"></div>
 * ค่าที่ส่งไปกับฟอร์มยังเป็น ค.ศ. Y-m-d เหมือนเดิม
 */
(function () {
  var MF = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
  var MS = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
  var DW = ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'];
  var DWF = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
  var num = function (s) { return window.QTime && QTime.num ? QTime.num(String(s)) : String(s); };
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var iso = function (y, m, d) { return y + '-' + pad(m + 1) + '-' + pad(d); };
  var parse = function (s) { var m = /^(\d{4})-(\d\d)-(\d\d)$/.exec(s || ''); return m ? { y: +m[1], m: +m[2] - 1, d: +m[3] } : null; };
  var dow = function (y, m, d) { return new Date(Date.UTC(y, m, d)).getUTCDay(); };
  var dim = function (y, m) { return new Date(Date.UTC(y, m + 1, 0)).getUTCDate(); };
  function label(s) {
    var p = parse(s);
    return p ? 'วัน' + DWF[dow(p.y, p.m, p.d)] + 'ที่ ' + num(p.d) + ' ' + MS[p.m] + ' ' + num(p.y + 543) : 'เลือกวันที่';
  }

  function setup(box) {
    var input = box.querySelector('input[type=hidden]');
    var min = box.getAttribute('data-min') || '1900-01-01', max = box.getAttribute('data-max') || '2999-12-31';
    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'thdp-btn';
    btn.setAttribute('aria-haspopup', 'dialog');
    var pop = document.createElement('div');
    pop.className = 'thdp-pop'; pop.hidden = true; pop.setAttribute('role', 'dialog');
    box.appendChild(btn); box.appendChild(pop);
    var view = parse(input.value) || parse(max);

    function paintBtn() { btn.innerHTML = '<span class="thdp-ic">📅</span><span>' + label(input.value) + '</span>'; }
    function paint() {
      var y = view.y, m = view.m, first = dow(y, m, 1), n = dim(y, m), sel = input.value;
      var prevOk = iso(y, m, 1) > min, nextOk = iso(y, m, n) < max;
      var h = '<div class="thdp-h"><button type="button" data-nav="-1"' + (prevOk ? '' : ' disabled') + ' aria-label="เดือนก่อน">‹</button>' +
        '<b>' + MF[m] + ' ' + num(y + 543) + '</b><button type="button" data-nav="1"' + (nextOk ? '' : ' disabled') + ' aria-label="เดือนถัดไป">›</button></div><div class="thdp-g">';
      DW.forEach(function (w, i) { h += '<span class="w' + (i === 0 ? ' sun' : '') + '">' + w + '</span>'; });
      for (var i = 0; i < first; i++) h += '<span></span>';
      for (var d = 1; d <= n; d++) {
        var v = iso(y, m, d), off = v < min || v > max;
        h += '<button type="button" data-d="' + v + '"' + (off ? ' disabled' : '') + ' class="' + (v === sel ? 'on' : '') + (v === max ? ' today' : '') + '">' + num(d) + '</button>';
      }
      h += '</div><div class="thdp-f"><button type="button" data-d="' + max + '">วันนี้</button></div>';
      pop.innerHTML = h;
    }
    function open() { view = parse(input.value) || parse(max); paint(); pop.hidden = false; box.classList.add('open'); }
    function close() { pop.hidden = true; box.classList.remove('open'); }
    btn.addEventListener('click', function () { pop.hidden ? open() : close(); });
    pop.addEventListener('click', function (e) {
      e.stopPropagation();   // วาดปฏิทินใหม่แล้วปุ่มที่กดหายจากหน้า — กันไม่ให้ถือว่าคลิกนอกกล่อง
      var b = e.target.closest('button');
      if (!b || b.disabled) return;
      if (b.hasAttribute('data-nav')) {
        view.m += +b.getAttribute('data-nav');
        if (view.m < 0) { view.m = 11; view.y--; } else if (view.m > 11) { view.m = 0; view.y++; }
        paint();
      } else if (b.hasAttribute('data-d')) {
        input.value = b.getAttribute('data-d'); paintBtn(); close();
        input.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
    document.addEventListener('click', function (e) { if (!box.contains(e.target)) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    paintBtn();
  }
  [].forEach.call(document.querySelectorAll('.thdp'), setup);
})();
