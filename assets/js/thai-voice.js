/* เสียงพูดภาษาไทยจากเบราว์เซอร์ (Web Speech API) — mQ ใช้เสียงผู้หญิงเท่านั้น (ลงท้าย "ค่ะ")
 * เบราว์เซอร์ไม่บอกเพศของเสียงมาให้ จึงแยกจากชื่อเสียงไทยที่รู้จัก
 * ใช้ชื่อเสียงเพื่อเลือกเฉพาะเสียงผู้หญิง (ตัดเสียงชาย เช่น Niwat ออก)
 */
(function (w) {
  var MALE = /Niwat|นิวัฒน์|Male|ผู้ชาย/i;
  var FEMALE = /Premwadee|เปรมวดี|Pattara|ภัทรา|Achara|อัจฉรา|Kanya|กันยา|Narisa|นริศา|Google|Female|ผู้หญิง/i;
  var LETTERS = { A: 'เอ', B: 'บี', C: 'ซี', D: 'ดี', E: 'อี', F: 'เอฟ', G: 'จี', H: 'เอช', I: 'ไอ', J: 'เจ', K: 'เค', L: 'แอล', M: 'เอ็ม',
    N: 'เอ็น', O: 'โอ', P: 'พี', Q: 'คิว', R: 'อาร์', S: 'เอส', T: 'ที', U: 'ยู', V: 'วี', W: 'ดับเบิลยู', X: 'เอ็กซ์', Y: 'วาย', Z: 'แซด' };
  var DIGITS = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];

  function genderOf(v) {
    if (MALE.test(v.name)) return 'male';
    if (FEMALE.test(v.name)) return 'female';
    return 'female'; // เสียงไทยที่ไม่รู้จักส่วนใหญ่เป็นเสียงหญิง
  }
  function thaiVoices() {
    if (!w.speechSynthesis) return [];
    return speechSynthesis.getVoices().filter(function (v) { return /^th/i.test(v.lang); });
  }
  function quality(v) { return /Online|Natural|Google/i.test(v.name) ? 1 : 0; } // เสียงออนไลน์ฟังเป็นธรรมชาติกว่า

  /** เลือกเสียงตามเพศ (และชื่อที่ระบุ ถ้ามี) — คืน {voice, gender, fallback} */
  function pick(gender, preferName) {
    gender = 'female'; // mQ ใช้เสียงผู้หญิงเท่านั้น
    var vs = thaiVoices();
    if (preferName) {
      var f = vs.filter(function (v) { return v.name === preferName; })[0];
      if (f && genderOf(f) === gender) return { voice: f, gender: gender, fallback: false };
    }
    var same = vs.filter(function (v) { return genderOf(v) === gender; }).sort(function (a, b) { return quality(b) - quality(a); });
    if (same.length) return { voice: same[0], gender: gender, fallback: false };
    var any = vs.slice().sort(function (a, b) { return quality(b) - quality(a); });
    return { voice: any[0] || null, gender: gender, fallback: true };
  }

  // "A012" -> "เอ หนึ่ง สอง" (อ่านทีละหลัก ไม่อ่านศูนย์นำหน้า ฟังชัดกว่า)
  function label(lb) {
    var m = String(lb).match(/^([A-Za-z]*)(\d*)$/);
    if (!m) return lb;
    var out = m[1].toUpperCase().split('').map(function (ch) { return LETTERS[ch] || ch; });
    m[2].replace(/^0+(?=\d)/, '').split('').forEach(function (d) { out.push(DIGITS[+d]); });
    return out.join(' ');
  }

  function sentence(lbl, counter, name, gender) {
    name = speakableName(name);
    return 'ขอเชิญหมายเลข ' + label(lbl) + (name ? ' ' + name : '') + ' ที่ ' + counter + ' ค่ะ';
  }

  function say(text, opt) {
    opt = opt || {};
    return new Promise(function (res) {
      if (!w.speechSynthesis) return res();
      var p = pick(opt.gender, opt.voiceName);
      var u = new SpeechSynthesisUtterance(text);
      u.lang = 'th-TH';
      u.rate = opt.rate || 0.9;
      u.pitch = 1;
      if (p.voice) u.voice = p.voice;
      var done = false, fin = function () { if (!done) { done = true; res(); } };
      u.onend = fin; u.onerror = fin;
      setTimeout(fin, 12000);
      speechSynthesis.speak(u);
    });
  }

  /** เล่นไฟล์เสียงต่อกันตามลำดับ (เสียง Google ที่เซิร์ฟเวอร์แคชไว้) — reject ถ้าไฟล์ใดเล่นไม่ได้ */
  function playFiles(urls, rate) {
    return urls.reduce(function (p, url) {
      return p.then(function () {
        return new Promise(function (res, rej) {
          var a = new Audio(url), t = setTimeout(function () { a.pause(); rej(new Error('timeout')); }, 15000);
          a.playbackRate = Math.max(0.6, Math.min(1.4, (rate || 0.9) / 0.9));
          a.onended = function () { clearTimeout(t); res(); };
          a.onerror = function () { clearTimeout(t); rej(new Error('audio error')); };
          var pr = a.play();
          if (pr && pr.catch) pr.catch(function (e) { clearTimeout(t); rej(e); });
        });
      });
    }, Promise.resolve());
  }

  /** ตัดนามสกุลที่ถูกปิดไว้ ("สมชาย ใ***" -> "สมชาย") ก่อนอ่านออกเสียง */
  function speakableName(n) { return String(n || '').replace(/\s\S\*\*\*$/, '').trim(); }

  if (w.speechSynthesis) speechSynthesis.getVoices(); // กระตุ้นให้โหลดรายการเสียง
  w.ThaiVoice = { voices: thaiVoices, genderOf: genderOf, pick: pick, label: label, sentence: sentence, say: say, playFiles: playFiles, speakableName: speakableName };
})(window);
