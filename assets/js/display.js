/* จอแสดงผลคิว: โพลข้อมูลทุก 2 วินาที, ประกาศเสียงภาษาไทย, นาฬิกาไทยเรียลไทม์ */
(function () {
  var slug = window.SCREEN.slug;
  var $ = function (id) { return document.getElementById(id); };
  var lastCallId = -1, data = null, audioOn = false, speaking = false, queue = [];
  var colorOf = {};

  /* ---------- วิดีโอ YouTube (ควบคุมผ่าน postMessage ของ IFrame API) ---------- */
  var yt = document.getElementById('yt');
  if (yt) yt.src = yt.getAttribute('data-src') + '&origin=' + encodeURIComponent(location.origin);
  function ytCmd(func, args) {
    if (!yt || !yt.contentWindow) return;
    try { yt.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: args || [] }), '*'); } catch (e) {}
  }
  /* ระดับเสียงวิดีโอ: ค่าตั้งต้นจากหน้าจัดการ ปรับที่จอได้ (จำไว้ในเครื่องจอ จนกว่าผู้ดูแลจะเปลี่ยนค่าใหม่) */
  var vKey = 'q.video.' + window.SCREEN.slug;
  var adminSig = window.SCREEN.video_sound + ':' + window.SCREEN.video_volume;
  var vol = { on: !!window.SCREEN.video_sound, level: window.SCREEN.video_volume };
  try {
    var saved = JSON.parse(localStorage.getItem(vKey) || 'null');
    if (saved && saved.sig === adminSig) vol = { on: saved.on, level: saved.level };
  } catch (e) {}
  var ducked = false, osdTimer = null;
  function videoSoundOn() { return audioOn && vol.on && vol.level > 0; }
  var ov = document.getElementById('obsv');   // วิดีโอจาก OBS (กล้องเสมือน / สตรีม)
  var hasVctl = !!document.getElementById('vctl');
  function applyVolume() {
    if (!yt && !ov) return;
    if (yt) {
      if (!videoSoundOn() || ducked) { ytCmd('mute'); }
      else { ytCmd('unMute'); ytCmd('setVolume', [vol.level]); }
    }
    if (ov) {
      ov.muted = !videoSoundOn() || ducked;
      try { ov.volume = Math.max(0, Math.min(1, vol.level / 100)); } catch (e) {}
    }
    if (!hasVctl) return;
    var shown = vol.on ? vol.level : 0;
    $('vFill').style.width = shown + '%';
    $('vTxt').textContent = vol.on ? vol.level + '%' : 'ปิดเสียง';
    $('vMute').textContent = !vol.on || vol.level === 0 ? '🔇' : vol.level < 50 ? '🔉' : '🔊';
  }
  function saveVolume() {
    try { localStorage.setItem(vKey, JSON.stringify({ sig: adminSig, on: vol.on, level: vol.level })); } catch (e) {}
  }
  function showCtl() {
    if (!hasVctl) return;
    $('vctl').classList.add('show');
    clearTimeout(osdTimer);
    osdTimer = setTimeout(function () { $('vctl').classList.remove('show'); }, 3500);
  }
  function changeVolume(action) {
    if (action === 'up') { vol.on = true; vol.level = Math.min(100, vol.level + 10); }
    if (action === 'down') { vol.level = Math.max(0, vol.level - 10); if (vol.level === 0) vol.on = false; }
    if (action === 'mute') { vol.on = !vol.on; if (vol.on && vol.level === 0) vol.level = 30; }
    saveVolume(); applyVolume(); showCtl();
  }

  /* ---------- สัญญาณจาก OBS ---------- */
  var media = window.SCREEN.media, retryTimer = null, pc = null, hls = null, camStream = null;
  function mediaMsg(t) {
    var m = $('mediaMsg');
    if (!m) return;
    m.firstChild.textContent = t || '';
    m.classList.toggle('show', !!t);
  }
  function retry(ms) {
    clearTimeout(retryTimer);
    retryTimer = setTimeout(startMedia, ms || 5000);
  }
  function stopMedia() {
    if (pc) { try { pc.close(); } catch (e) {} pc = null; }
    if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
    if (camStream) { camStream.getTracks().forEach(function (t) { t.stop(); }); camStream = null; }
    if (ov) { ov.removeAttribute('src'); ov.srcObject = null; }
  }
  function playOv() {
    applyVolume();
    var p = ov.play();
    if (p && p.catch) p.catch(function () {});
  }
  // กล้องเสมือนของ OBS / การ์ดจับภาพ (ต้องเป็น localhost หรือ https ตามกฎความปลอดภัยของเบราว์เซอร์)
  function startCam() {
    if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      mediaMsg('เบราว์เซอร์ไม่อนุญาตให้เปิดกล้องบนลิงก์ ' + location.origin + ' — เปิด Chrome/Edge ด้วย --unsafely-treat-insecure-origin-as-secure=' + location.origin + ' หรือเปิดจอผ่าน https / localhost หรือใช้แบบ "สตรีมจาก OBS" (ดูวิธีใน README)');
      return;
    }
    var want = String(media.label || 'OBS Virtual Camera').toLowerCase();
    navigator.mediaDevices.getUserMedia({ video: true, audio: false }).then(function (tmp) {
      return navigator.mediaDevices.enumerateDevices().then(function (ds) {
        var cams = ds.filter(function (d) { return d.kind === 'videoinput'; });
        var hit = cams.filter(function (d) { return d.label.toLowerCase().indexOf(want) >= 0; })[0];
        if (!hit) {
          tmp.getTracks().forEach(function (t) { t.stop(); });
          mediaMsg('ไม่พบกล้อง "' + media.label + '" — ใน OBS กด Start Virtual Camera · กล้องที่พบ: ' + (cams.map(function (d) { return d.label || 'ไม่ทราบชื่อ'; }).join(', ') || 'ไม่มี'));
          retry(5000);
          return null;
        }
        var t0 = tmp.getVideoTracks()[0];
        var cur = t0 && t0.getSettings ? t0.getSettings().deviceId : '';
        tmp.getTracks().forEach(function (t) { t.stop(); });
        return navigator.mediaDevices.getUserMedia({ audio: false, video: { deviceId: { exact: hit.deviceId }, width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30 } } });
      });
    }).then(function (stream) {
      if (!stream) return;
      camStream = stream;
      ov.srcObject = stream;
      playOv();
      mediaMsg('');
      stream.getVideoTracks()[0].addEventListener('ended', function () { mediaMsg('สัญญาณกล้องหยุด — กำลังลองใหม่…'); stopMedia(); retry(3000); });
    }).catch(function (e) {
      mediaMsg(e && e.name === 'NotAllowedError' ? 'กรุณากด "อนุญาต" ให้ใช้กล้อง (หรือเปิด Chrome ด้วย --use-fake-ui-for-media-stream)' : 'เปิดกล้องไม่ได้: ' + (e && (e.message || e.name)));
      retry(5000);
    });
  }
  // WebRTC WHEP (เช่น MediaMTX) — หน่วงต่ำกว่า 1 วินาที
  function startWhep() {
    var p = new RTCPeerConnection();
    pc = p;
    p.addTransceiver('video', { direction: 'recvonly' });
    p.addTransceiver('audio', { direction: 'recvonly' });
    p.ontrack = function (e) {
      if (e.streams && e.streams[0] && ov.srcObject !== e.streams[0]) { ov.srcObject = e.streams[0]; playOv(); }
      mediaMsg('');
    };
    p.onconnectionstatechange = function () {
      if (pc !== p) return;
      if (p.connectionState === 'failed' || p.connectionState === 'closed' || p.connectionState === 'disconnected') {
        mediaMsg('สัญญาณจาก OBS หลุด — กำลังเชื่อมต่อใหม่…');
        stopMedia(); retry(3000);
      }
    };
    p.createOffer().then(function (o) { return p.setLocalDescription(o); }).then(function () {
      // รอรวบรวม ICE (ในวงแลนเสร็จเร็ว) สูงสุด 2 วินาที
      return new Promise(function (res) {
        if (p.iceGatheringState === 'complete') return res();
        var t = setTimeout(res, 2000);
        p.addEventListener('icegatheringstatechange', function () { if (p.iceGatheringState === 'complete') { clearTimeout(t); res(); } });
      });
    }).then(function () {
      return fetch(media.url, { method: 'POST', headers: { 'Content-Type': 'application/sdp' }, body: p.localDescription.sdp });
    }).then(function (r) {
      if (r.status === 404) throw new Error('ยังไม่มีสัญญาณ — ใน OBS กด Start Streaming');
      if (!r.ok) throw new Error('เซิร์ฟเวอร์สตรีมตอบ HTTP ' + r.status);
      return r.text();
    }).then(function (sdp) {
      if (pc !== p) return;
      return p.setRemoteDescription({ type: 'answer', sdp: sdp });
    }).catch(function (e) {
      if (pc !== p) return;
      mediaMsg('รอสัญญาณจาก OBS… (' + (e && e.message ? e.message : 'เชื่อมต่อไม่ได้') + ')');
      stopMedia(); retry(5000);
    });
  }
  // HLS (.m3u8) — หน่วง 3–8 วินาที
  function startHls() {
    if (ov.canPlayType('application/vnd.apple.mpegurl')) {
      ov.src = media.url; playOv(); return;
    }
    if (!window.Hls || !Hls.isSupported()) { mediaMsg('เบราว์เซอร์นี้เล่น HLS ไม่ได้ — ใช้ Chrome / Edge รุ่นใหม่'); return; }
    hls = new Hls({ liveSyncDurationCount: 2, lowLatencyMode: true, manifestLoadingMaxRetry: 2 });
    hls.on(Hls.Events.MANIFEST_PARSED, function () { mediaMsg(''); playOv(); });
    hls.on(Hls.Events.ERROR, function (ev, d) {
      if (!d.fatal) return;
      mediaMsg('รอสัญญาณจาก OBS… (HLS ' + (d.response && d.response.code ? 'HTTP ' + d.response.code : d.details) + ')');
      stopMedia(); retry(5000);
    });
    hls.loadSource(media.url);
    hls.attachMedia(ov);
  }
  function startMedia() {
    clearTimeout(retryTimer);
    if (!ov || !media) return;
    stopMedia();
    if (media.type === 'cam') startCam();
    else if (media.kind === 'hls') startHls();
    else startWhep();
  }
  // ภาพค้าง (สตรีมไม่ขยับ 15 วินาที) — เชื่อมต่อใหม่
  var lastT = -1, stall = 0;
  setInterval(function () {
    if (!ov || !media || media.type !== 'stream' || $('mediaMsg').classList.contains('show')) return;
    if (ov.currentTime === lastT) { if (++stall >= 3) { stall = 0; mediaMsg('ภาพค้าง — กำลังเชื่อมต่อใหม่…'); startMedia(); } }
    else { stall = 0; lastT = ov.currentTime; }
  }, 5000);
  /* ---------- Canva: หลายงาน สลับตามเวลา (โหลดงานถัดไปไว้ล่วงหน้าในกรอบที่ซ่อนอยู่) ---------- */
  if (media && media.type === 'canva' && media.urls.length > 1) {
    var cvIdx = 0, cvFr = [$('cv0'), $('cv1')], cvCur = 0;
    var cvNext = function () { return media.urls[(cvIdx + 1) % media.urls.length]; };
    cvFr[1].src = cvNext();
    setInterval(function () {
      var nxt = 1 - cvCur;
      cvFr[nxt].classList.add('on'); cvFr[cvCur].classList.remove('on');
      cvIdx = (cvIdx + 1) % media.urls.length; cvCur = nxt;
      // หลังเฟดเสร็จ ค่อยโหลดงานถัดไปในกรอบที่ถูกซ่อน
      setTimeout(function () { cvFr[1 - cvCur].src = cvNext(); }, 1500);
    }, Math.max(5, media.sec) * 1000);
  }
  if (ov) ov.addEventListener('playing', function () { mediaMsg(''); });
  if (ov) ov.addEventListener('error', function () {
    if (media && media.type === 'stream' && media.kind === 'hls' && !hls) { mediaMsg('รอสัญญาณจาก OBS… (HLS)'); stopMedia(); retry(5000); }
  });
  startMedia();

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /* ---------- นาฬิกา ---------- */
  function tickClock() {
    var t = QTime.time();
    $('clkTime').innerHTML = t.substr(0, 5) + '<small>:' + t.substr(6, 2) + ' น.</small>';
    $('clkDate').textContent = QTime.dateLong();
  }
  tickClock();
  setInterval(tickClock, 1000);

  /* ---------- แสดงผล ---------- */
  function render() {
    var depts = data.depts, html = '';
    var box = $('depts');
    box.className = 'depts n' + Math.min(depts.length, 8);
    depts.forEach(function (d) {
      colorOf[d.id] = d.color;
      var srv = d.current.length ? d.current.slice(0, 3).map(function (c, i) {
        return '<div class="srv' + (i === 0 && freshLabels[d.id + ':' + c.label] ? ' fresh' : '') + '"><div class="no">' + esc(c.label) + '</div><div class="ct">' +
          esc(c.counter) + (c.name ? '<small>' + esc(c.name) + '</small>' : '') + '</div></div>';
      }).join('') : '<div class="none">ยังไม่มีการเรียก</div>';
      var nx = d.waiting.length ? d.waiting.map(function (l) { return '<span>' + esc(l) + '</span>'; }).join('') : '<div class="none">ไม่มีคิวรอ</div>';
      html += '<article class="dept" style="--c:' + esc(d.color) + '"><div class="dept-h"><b>' + esc(d.name) + '</b><span>รอ ' + d.waiting_count + ' คิว</span></div>' +
        '<div class="dept-b"><div class="lbl">กำลังให้บริการ</div><div class="serving">' + srv + '</div>' +
        '<div class="lbl">คิวถัดไป</div><div class="nexts">' + nx + '</div></div></article>';
    });
    box.innerHTML = html || '<article class="dept"><div class="dept-b"><div class="none">ยังไม่ได้เลือกแผนกให้จอนี้</div></div></article>';

    document.querySelector('.recent').classList.toggle('empty', data.recent.length < 2);
    $('recent').innerHTML = data.recent.slice(1, 6).map(function (r) {
      return '<span style="--c:' + esc(colorOf[r.dept_id] || '') + '">' + esc(r.label) + '<small>' + esc(r.counter) + ' · ' + esc(QTime.num(r.time)) + '</small></span>';
    }).join('');
    $('unitName').textContent = data.unit_name;
    var m = data.screen.marquee || 'กรุณานั่งรอเรียกตามหมายเลขคิว';
    if ($('marquee').textContent !== m) $('marquee').textContent = m;
  }

  function setHero(c) {
    var hero = $('hero');
    hero.style.setProperty('--c', colorOf[c.dept_id] || '');
    $('heroNum').textContent = c.label;
    $('heroName').textContent = c.name || '';
    $('heroTo').textContent = 'เชิญที่ ' + c.counter;
    $('heroDept').textContent = c.dept;
    hero.classList.remove('pulse'); void hero.offsetWidth; hero.classList.add('pulse');
  }

  var freshLabels = {};

  /* ---------- เสียง ---------- */
  var actx = null;
  function chime() {
    try {
      actx = actx || new (window.AudioContext || window.webkitAudioContext)();
      [[880, 0], [660, .42]].forEach(function (n) {
        var o = actx.createOscillator(), g = actx.createGain(), t = actx.currentTime + n[1];
        o.type = 'sine'; o.frequency.value = n[0];
        g.gain.setValueAtTime(0.0001, t);
        g.gain.exponentialRampToValueAtTime(0.35, t + 0.03);
        g.gain.exponentialRampToValueAtTime(0.0001, t + 1.1);
        o.connect(g); g.connect(actx.destination); o.start(t); o.stop(t + 1.2);
      });
    } catch (e) {}
  }

  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function googleUrls(c) {
    var base = 'api/tts.php?';
    var u = [base + 'p=intro', base + 'p=label&v=' + encodeURIComponent(c.label)];
    if (data.screen.tts === 2 && c.id && ThaiVoice.speakableName(c.name)) u.push(base + 'p=name&s=' + encodeURIComponent(slug) + '&call=' + c.id);
    u.push(base + 'p=counter&d=' + c.dept_id + '&c=' + encodeURIComponent(c.counter));
    return u;
  }

  function announce(c) {
    var flash = $('flash');
    $('flashNum').textContent = c.label;
    $('flashName').textContent = c.name || '';
    $('flashTo').textContent = c.counter;
    $('flashDept').textContent = c.dept;
    flash.querySelector('.flash-card').style.setProperty('--c', colorOf[c.dept_id] || '');
    flash.classList.add('show');
    setHero(c);
    ducked = true; applyVolume(); // เงียบวิดีโอระหว่างประกาศ
    var v = data.voice, gender = 'female';
    var text = ThaiVoice.sentence(c.label, c.counter, data.screen.tts === 2 ? c.name : '', gender);
    var opt = { gender: gender, voiceName: gender === v.gender ? v.name : '', rate: v.rate };
    var rep = Math.max(1, Math.min(3, data.voice.repeat || 2)), p = Promise.resolve();
    if (audioOn && data.screen.tts) {
      chime();
      p = wait(1300);
      var useGoogle = v.engine === 'google' && gender === 'female' && !c.test;
      var urls = useGoogle ? googleUrls(c) : null;
      var speakOnce = function () {
        if (!urls) return ThaiVoice.say(text, opt);
        return ThaiVoice.playFiles(urls, v.rate).catch(function () {
          urls = null; // ดึงเสียง Google ไม่ได้ (เน็ตหลุด ฯลฯ) -> ใช้เสียงในเบราว์เซอร์แทน
          return ThaiVoice.say(text, opt);
        });
      };
      for (var i = 0; i < rep; i++) p = p.then(speakOnce).then(function () { return wait(500); });
    } else {
      p = wait(5000);
    }
    return p.then(function () { return wait(800); }).then(function () {
      flash.classList.remove('show');
      if (!queue.length) { ducked = false; applyVolume(); }
      return wait(500);
    });
  }

  function pump() {
    if (speaking || !queue.length) return;
    speaking = true;
    var c = queue.shift();
    announce(c).then(function () { speaking = false; pump(); });
  }

  /* ---------- รุ่นทดสอบ: ลายน้ำ + จอล็อกเมื่อหมดอายุ ---------- */
  function showLicense(l) {
    var b = $('licBadge'), o = $('licLock');
    if (!b || !o) return;
    b.textContent = l && l.badge ? l.badge : '';
    b.style.display = l && l.badge ? '' : 'none';
    o.classList.toggle('show', !!(l && l.locked));
    if (l && l.locked) $('licMsg').textContent = l.msg || '';
  }

  /* ---------- โพลข้อมูล ---------- */
  function poll() {
    fetch('api/display.php?s=' + encodeURIComponent(slug) + '&since=' + lastCallId, { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        $('net').classList.toggle('off', !r.ok);
        if (!r.ok) return;
        QTime.setServerNow(r.server_ms);
        data = r;
        if (r.screen.video_key !== window.SCREEN.video_key || r.screen.layout_key !== window.SCREEN.layout_key) {
          if (!speaking) location.reload(); // ผู้ดูแลเปลี่ยนวิดีโอ
        } else if (r.screen.video_sound + ':' + r.screen.video_volume !== adminSig) {
          // ผู้ดูแลปรับเสียงจากหน้าจัดการ -> ใช้ค่าใหม่ทันที
          adminSig = r.screen.video_sound + ':' + r.screen.video_volume;
          vol = { on: !!r.screen.video_sound, level: r.screen.video_volume };
          saveVolume(); applyVolume(); showCtl();
        }
        showLicense(r.license);
        r.calls.forEach(function (c) { freshLabels[c.dept_id + ':' + c.label] = true; });
        render();
        if (lastCallId === -1 && r.recent.length) {
          // โหลดครั้งแรก: แสดงคิวล่าสุดบน hero โดยไม่ประกาศเสียง
          var last = r.recent[0], d = r.depts.filter(function (x) { return x.id === last.dept_id; })[0];
          setHero({ label: last.label, counter: last.counter, dept_id: last.dept_id, dept: d ? d.name : '', name: d && d.current[0] && d.current[0].label === last.label ? d.current[0].name : '' });
        }
        r.calls.forEach(function (c) { queue.push(c); });
        lastCallId = r.last_call_id;
        pump();
        setTimeout(function () { freshLabels = {}; }, 8000);
      })
      .catch(function () { $('net').classList.add('off'); });
  }
  poll();
  setInterval(poll, 2000);

  /* ---------- เริ่มเสียง / เต็มจอ ---------- */
  $('start').addEventListener('click', function () {
    audioOn = true;
    this.classList.add('hide');
    ytCmd('playVideo');
    if (ov) playOv();
    applyVolume();
    try { actx = actx || new (window.AudioContext || window.webkitAudioContext)(); actx.resume(); } catch (e) {}
    if (window.speechSynthesis) { var u = new SpeechSynthesisUtterance(' '); u.volume = 0; speechSynthesis.speak(u); }
    try { if (!document.fullscreenElement) document.documentElement.requestFullscreen(); } catch (e) {}
  });
  $('fsBtn').addEventListener('click', function () {
    if (document.fullscreenElement) document.exitFullscreen(); else document.documentElement.requestFullscreen();
  });
  // ปุ่มปรับเสียงวิดีโอบนจอ (ขยับเมาส์/แตะจอให้ปุ่มขึ้น)
  if (hasVctl) {
    $('vctl').addEventListener('click', function (e) {
      var b = e.target.closest('[data-v]');
      if (b) { e.stopPropagation(); changeVolume(b.getAttribute('data-v')); }
    });
    ['mousemove', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, showCtl, { passive: true }); });
    // ส่งค่าเสียงซ้ำเมื่อ YouTube โหลดเสร็จ (คำสั่งที่ส่งก่อนโหลดจะหาย)
    if (yt) yt.addEventListener('load', function () { setTimeout(applyVolume, 800); setTimeout(applyVolume, 3000); });
    applyVolume();
  }

  // ทดสอบเสียง: กดปุ่ม T บนคีย์บอร์ดของเครื่องจอ
  document.addEventListener('keydown', function (e) {
    if (hasVctl) {
      if (e.code === 'ArrowUp' || e.key === '+' || e.code === 'NumpadAdd') { e.preventDefault(); changeVolume('up'); return; }
      if (e.code === 'ArrowDown' || e.key === '-' || e.code === 'NumpadSubtract') { e.preventDefault(); changeVolume('down'); return; }
      if (e.code === 'KeyM') { changeVolume('mute'); return; }
    }
    if (e.code === 'KeyT' && data) {
      var d = data.depts[0] || { id: 0, name: '' };
      queue.push({ label: 'A001', name: '', counter: 'ช่องบริการ 1', dept: d.name, dept_id: d.id, test: true });
      pump();
    }
  });
})();
