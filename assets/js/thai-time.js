/* วันที่-เวลาแบบไทยเต็มรูปแบบ (พ.ศ.) แบบเรียลไทม์
 * - ใช้เวลาเซิร์ฟเวอร์เป็นหลัก กันนาฬิกาเครื่องจอเพี้ยน และคิดเป็นเวลาไทย (UTC+7) เสมอ
 * - ตั้ง window.QTIME_THAI_DIGITS = true ก่อนโหลดไฟล์นี้ เพื่อแสดงเลขไทย (๐-๙)
 */
(function (w) {
  var DAYS = ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'];
  var MONTHS = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
    'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
  var TH_DIGITS = ['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'];
  var offset = 0; // serverNow - clientNow (ms)

  function num(s) {
    s = String(s);
    return w.QTIME_THAI_DIGITS ? s.replace(/\d/g, function (d) { return TH_DIGITS[+d]; }) : s;
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function bkk() { return new Date(Date.now() + offset + 7 * 3600 * 1000); }

  var QTime = {
    setServerNow: function (ms) { if (ms) offset = ms - Date.now(); },
    now: bkk,
    num: num,
    /** "08:51:20" (sec=false -> "08:51") */
    time: function (d, sec) {
      d = d || bkk();
      return num(pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + (sec === false ? '' : ':' + pad(d.getUTCSeconds())));
    },
    dayName: function (d) { d = d || bkk(); return 'วัน' + DAYS[d.getUTCDay()]; },
    /** "วันพุธที่ 2 ธันวาคม พ.ศ. 2569" */
    dateLong: function (d) {
      d = d || bkk();
      return 'วัน' + DAYS[d.getUTCDay()] + 'ที่ ' + num(d.getUTCDate()) + ' ' + MONTHS[d.getUTCMonth()] + ' พ.ศ. ' + num(d.getUTCFullYear() + 543);
    },
    /** "2 ธันวาคม พ.ศ. 2569" (ไม่มีชื่อวัน) */
    date: function (d) {
      d = d || bkk();
      return num(d.getUTCDate()) + ' ' + MONTHS[d.getUTCMonth()] + ' พ.ศ. ' + num(d.getUTCFullYear() + 543);
    },
    /** "2026-12-02 08:21:05" -> "08:21" */
    hm: function (s) { return s ? num(String(s).substr(11, 5)) : ''; }
  };
  QTime.dateShort = QTime.date; // รองรับโค้ดเดิม
  w.QTime = QTime;

  function tick() {
    var els = document.querySelectorAll('[data-thai-clock]');
    for (var i = 0; i < els.length; i++) {
      els[i].innerHTML = '<span>' + QTime.dateLong() + '</span> <b>เวลา ' + QTime.time() + ' น.</b>';
    }
  }
  if (document.readyState !== 'loading') tick(); else document.addEventListener('DOMContentLoaded', tick);
  setInterval(tick, 1000);
})(window);
