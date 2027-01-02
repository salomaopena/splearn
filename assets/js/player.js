/* =========================================================
   SP lesson player
   - custom controls on a native <video>, or YouTube through assets/js/youtube.js (keyboard, touch, fullscreen, PiP, captions, speed)
   - resume position, auto-complete at 90 %, "up next" countdown
   - progress, notes and preferences saved through api/progress.php (MySQL),
     or in localStorage when the page has no API (database not set up)
   ========================================================= */
(function () {
  'use strict';

  var dataEl = document.getElementById('lessonData');
  var player = document.getElementById('player');
  var video = document.getElementById('video');
  if (!dataEl || !player || !video) return;

  var data = JSON.parse(dataEl.textContent);
  var L = data.i18n;
  var $ = function (id) { return document.getElementById(id); };

  /* ---------- Storage: server API, or localStorage as a fallback ---------- */
  // Preferences are shared; progress and notes are kept per course (lesson ids repeat between courses).
  function lsKey(key) { return key === 'prefs' ? 'sp.prefs' : 'sp.' + data.course + '.' + key; }
  var local = {
    get: function (key, fallback) {
      try { var v = localStorage.getItem(lsKey(key)); return v === null ? fallback : JSON.parse(v); }
      catch (e) { return fallback; }
    },
    set: function (key, value) {
      try { localStorage.setItem(lsKey(key), JSON.stringify(value)); } catch (e) { /* private mode */ }
    }
  };

  var warned = false;
  function post(action, payload, keepalive) {
    var body = JSON.stringify(Object.assign({ action: action, csrf: data.csrf, course: data.course }, payload));
    return fetch(data.api, {
      method: 'POST', credentials: 'same-origin', keepalive: !!keepalive,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': data.csrf }, body: body
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok || !j.ok) throw new Error(j.error || 'HTTP ' + r.status);
        return j;
      });
    }).catch(function (err) {
      // No connection (fetch throws TypeError): keep the call and send it when the connection is back (app.js).
      if (err instanceof TypeError && window.SP && SP.queue && action !== 'note_delete') {
        SP.queue(data.api, JSON.parse(body));
        if (!warned) { warned = true; toast('<i class="bi bi-cloud-arrow-up"></i> ' + L.queued, 4000); }
        return action === 'note_add'
          ? { ok: true, queued: true, note: { id: 'tmp-' + Date.now(), t: payload.t, text: payload.text } }
          : { ok: true, queued: true };
      }
      if (!warned && !keepalive) { warned = true; toast('<i class="bi bi-wifi-off"></i> ' + L.saveFailed, 4000); }
      throw err;
    });
  }

  var saved = data.saved;
  var defaultPrefs = { volume: 1, muted: false, rate: 1, captions: false };
  var localNotesKey = 'notes.' + data.id;
  var backend = data.api && saved ? {
    prefs: saved.prefs,
    done: saved.done,
    position: saved.position,
    notes: saved.notes,
    savePrefs: function (p) { return post('prefs', p).catch(function () {}); },
    setDone: function (id, on) { return post('complete', { lesson: id, done: on }).catch(function () {}); },
    savePosition: function (t, dur, watched, keepalive) {
      return post('position', { lesson: data.id, t: t, duration: dur, watched: watched }, keepalive).catch(function () {});
    },
    addNote: function (t, text) { return post('note_add', { lesson: data.id, t: t, text: text }).then(function (j) { return j.note; }); },
    deleteNote: function (note) {
      if (String(note.id).indexOf('tmp-') === 0 && window.SP) {     // written offline, not sent yet
        SP.unqueue(function (b) { return b.action === 'note_add' && b.t === note.t && b.text === note.text; });
        return Promise.resolve();
      }
      return post('note_delete', { id: note.id });
    }
  } : {
    prefs: local.get('prefs', defaultPrefs),
    done: Object.keys(local.get('done', {})).filter(function (k) { return local.get('done', {})[k]; }),
    position: local.get('pos.' + data.id, 0),
    notes: local.get(localNotesKey, []),
    savePrefs: function (p) { local.set('prefs', p); return Promise.resolve(); },
    setDone: function (id, on) { var d = local.get('done', {}); d[id] = on; local.set('done', d); return Promise.resolve(); },
    savePosition: function (t) { local.set('pos.' + data.id, t); return Promise.resolve(); },
    addNote: function (t, text) {
      var note = { id: Date.now(), t: t, text: text };
      local.set(localNotesKey, local.get(localNotesKey, []).concat([note]));
      return Promise.resolve(note);
    },
    deleteNote: function (note) {
      local.set(localNotesKey, local.get(localNotesKey, []).filter(function (n) { return n.id !== note.id; }));
      return Promise.resolve();
    }
  };

  /* Preferences are saved 800 ms after the last change */
  var ready = false;
  var prefsTimer;
  function savePrefs() {
    if (!ready) return;
    clearTimeout(prefsTimer);
    prefsTimer = setTimeout(function () {
      backend.savePrefs({
        volume: Math.round(video.volume * 100) / 100,
        muted: video.muted,
        rate: video.playbackRate,
        captions: btnCC.getAttribute('aria-pressed') === 'true'
      });
    }, 800);
  }

  /* ---------- Helpers ---------- */
  function fmtTime(s) {
    if (!isFinite(s) || s < 0) s = 0;
    s = Math.floor(s);
    var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
    var mm = h ? String(m).padStart(2, '0') : String(m);
    return (h ? h + ':' : '') + mm + ':' + String(sec).padStart(2, '0');
  }
  function setIcon(btn, icon) {
    var i = btn.querySelector('i');
    if (i) i.className = 'bi ' + icon;
  }
  function setLabel(btn, text) {
    btn.setAttribute('aria-label', text);
    btn.title = text;
  }

  var toastEl = $('playerToast');
  var toastTimer;
  function toast(html, ms) {
    toastEl.innerHTML = html;
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.hidden = true; }, ms || 2200);
  }

  /* ---------- Play / pause ---------- */
  var btnPlay = $('btnPlay');
  var bigPlay = player.querySelector('.player__big');

  function toggle() {
    if (video.paused || video.ended) video.play().catch(function () {});
    else video.pause();
  }
  function syncPlay() {
    var paused = video.paused;
    player.classList.toggle('is-paused', paused);
    setIcon(btnPlay, paused ? 'bi-play-fill' : 'bi-pause-fill');
    setLabel(btnPlay, paused ? L.play : L.pause);
    setLabel(bigPlay, L.play);
    if (!paused) { player.classList.remove('is-ended'); hideEnd(); }
    poke();
  }
  video.addEventListener('play', syncPlay);
  video.addEventListener('pause', syncPlay);
  video.addEventListener('waiting', function () { player.classList.add('is-waiting'); });
  ['playing', 'canplay', 'seeked'].forEach(function (ev) {
    video.addEventListener(ev, function () { player.classList.remove('is-waiting'); });
  });

  function seekBy(sec) {
    if (!isFinite(video.duration)) return;
    video.currentTime = Math.min(Math.max(0, video.currentTime + sec), video.duration);
    toast((sec > 0 ? '+' : '−') + Math.abs(sec) + ' s', 700);
  }

  /* ---------- Timeline ---------- */
  var seek = $('playerSeek');
  var buffer = $('playerBuffer');
  var hoverTime = $('playerHoverTime');
  var scrubbing = false;

  function paintRange(input) {
    var min = +input.min, max = +input.max;
    input.style.setProperty('--val', ((input.value - min) / (max - min) * 100) + '%');
  }
  function syncTime() {
    var d = video.duration;
    $('timeCur').textContent = fmtTime(video.currentTime);
    $('noteTime').textContent = fmtTime(video.currentTime);
    if (isFinite(d) && d > 0) {
      if (!scrubbing) seek.value = Math.round(video.currentTime / d * 1000);
      seek.setAttribute('aria-valuetext', fmtTime(video.currentTime) + ' / ' + fmtTime(d));
      paintRange(seek);
    }
  }
  function syncBuffer() {
    var d = video.duration;
    if (!isFinite(d) || !video.buffered.length) return;
    var end = 0;
    for (var i = 0; i < video.buffered.length; i++) {
      if (video.buffered.start(i) <= video.currentTime + 0.5) end = Math.max(end, video.buffered.end(i));
    }
    buffer.style.width = (end / d * 100) + '%';
  }
  video.addEventListener('timeupdate', syncTime);
  video.addEventListener('progress', syncBuffer);
  video.addEventListener('loadedmetadata', function () {
    $('timeDur').textContent = fmtTime(video.duration);
    syncTime();
    resume();
  });

  seek.addEventListener('input', function () {
    scrubbing = true;
    paintRange(seek);
    if (isFinite(video.duration)) {
      var t = seek.value / 1000 * video.duration;
      $('timeCur').textContent = fmtTime(t);
      video.currentTime = t;
    }
  });
  seek.addEventListener('change', function () { scrubbing = false; });
  seek.addEventListener('pointermove', function (ev) {
    if (!isFinite(video.duration)) return;
    var r = seek.getBoundingClientRect();
    var ratio = Math.min(Math.max((ev.clientX - r.left) / r.width, 0), 1);
    hoverTime.textContent = fmtTime(ratio * video.duration);
    hoverTime.style.left = (ratio * 100) + '%';
    hoverTime.hidden = false;
  });
  seek.addEventListener('pointerleave', function () { hoverTime.hidden = true; });

  /* ---------- Volume ---------- */
  var btnMute = $('btnMute');
  var volume = $('playerVolume');
  video.volume = backend.prefs.volume;
  video.muted = !!backend.prefs.muted;

  function syncVolume() {
    var v = video.muted ? 0 : video.volume;
    volume.value = v;
    paintRange(volume);
    setIcon(btnMute, v === 0 ? 'bi-volume-mute-fill' : v < 0.5 ? 'bi-volume-down-fill' : 'bi-volume-up-fill');
    setLabel(btnMute, v === 0 ? L.unmute : L.mute);
    savePrefs();
  }
  volume.addEventListener('input', function () {
    video.volume = +volume.value;
    video.muted = +volume.value === 0;
  });
  video.addEventListener('volumechange', syncVolume);
  syncVolume();

  /* ---------- Speed ---------- */
  var btnSpeed = $('btnSpeed');
  function setRate(rate) {
    video.playbackRate = rate;
    btnSpeed.textContent = (rate + '').replace('.', SP.lang === 'pt' ? ',' : '.') + '×';
    player.querySelectorAll('[data-rate]').forEach(function (b) {
      b.classList.toggle('active', +b.dataset.rate === rate);
    });
    savePrefs();
  }
  player.querySelectorAll('[data-rate]').forEach(function (b) {
    b.addEventListener('click', function () { setRate(+b.dataset.rate); });
  });
  setRate(+backend.prefs.rate || 1);

  /* ---------- Captions ---------- */
  var btnCC = $('btnCaptions');
  function setCaptions(on) {
    var track = video.textTracks[0];
    if (!track) return;
    track.mode = on ? 'showing' : 'hidden';
    btnCC.setAttribute('aria-pressed', on ? 'true' : 'false');
    savePrefs();
  }
  if (!video.textTracks.length) btnCC.hidden = true;
  setCaptions(!!backend.prefs.captions);

  /* ---------- Picture in picture ---------- */
  var btnPip = $('btnPip');
  if (document.pictureInPictureEnabled && !video.disablePictureInPicture) {
    btnPip.classList.remove('d-none');
  }
  function togglePip() {
    if (document.pictureInPictureElement) document.exitPictureInPicture();
    else video.requestPictureInPicture().catch(function () {});
  }

  /* ---------- Fullscreen (iPhone: native player) ---------- */
  var btnFull = $('btnFull');
  function isFull() { return document.fullscreenElement || document.webkitFullscreenElement; }
  function toggleFull() {
    if (isFull()) {
      (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    } else if (player.requestFullscreen) {
      player.requestFullscreen().catch(function () {});
    } else if (player.webkitRequestFullscreen) {
      player.webkitRequestFullscreen();
    } else if (video.webkitEnterFullscreen) {
      video.webkitEnterFullscreen();
    }
  }
  function syncFull() {
    var full = !!isFull();
    setIcon(btnFull, full ? 'bi-fullscreen-exit' : 'bi-fullscreen');
    setLabel(btnFull, full ? L.exitFullscreen : L.fullscreen);
    if (screen.orientation && screen.orientation.lock && full && window.matchMedia('(pointer: coarse)').matches) {
      screen.orientation.lock('landscape').catch(function () {});
    }
  }
  document.addEventListener('fullscreenchange', syncFull);
  document.addEventListener('webkitfullscreenchange', syncFull);

  /* ---------- Buttons ---------- */
  var actions = {
    toggle: toggle,
    back: function () { seekBy(-10); },
    fwd: function () { seekBy(10); },
    mute: function () {
      if (video.muted || video.volume === 0) { video.muted = false; if (video.volume === 0) video.volume = 0.5; }
      else video.muted = true;
    },
    captions: function () { setCaptions(btnCC.getAttribute('aria-pressed') !== 'true'); },
    pip: togglePip,
    fullscreen: toggleFull,
    'cancel-next': function () { cancelNext(); hideEnd(); }
  };
  player.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-act]');
    if (btn && actions[btn.dataset.act]) { ev.stopPropagation(); actions[btn.dataset.act](); }
  });

  /* ---------- Mouse: click toggles, double click = fullscreen. Touch: tap shows controls, double tap sides = ±10 s ---------- */
  var lastTap = 0;
  var tapTimer;
  video.addEventListener('pointerup', function (ev) {
    if (ev.pointerType === 'mouse') return;
    var now = Date.now();
    var r = video.getBoundingClientRect();
    var x = (ev.clientX - r.left) / r.width;
    if (now - lastTap < 300) {
      clearTimeout(tapTimer);
      if (x < 0.35) seekBy(-10);
      else if (x > 0.65) seekBy(10);
      else toggle();
      lastTap = 0;
      return;
    }
    lastTap = now;
    tapTimer = setTimeout(function () {
      // Single tap: show controls, or hide them if they are showing while playing
      if (player.classList.contains('is-idle') || video.paused) poke();
      else player.classList.add('is-idle');
    }, 300);
  });
  video.addEventListener('click', function (ev) {
    if (ev.pointerType && ev.pointerType !== 'mouse') return;
    if (window.matchMedia('(pointer: coarse)').matches) return;
    toggle();
  });
  video.addEventListener('dblclick', function () {
    if (!window.matchMedia('(pointer: coarse)').matches) toggleFull();
  });

  /* Hide controls after 2.5 s without movement while playing */
  var idleTimer;
  function poke() {
    player.classList.remove('is-idle');
    clearTimeout(idleTimer);
    idleTimer = setTimeout(function () {
      if (!video.paused && !player.querySelector('.dropdown-menu.show')) player.classList.add('is-idle');
    }, 2500);
  }
  player.addEventListener('pointermove', poke);
  player.addEventListener('focusin', poke);

  /* ---------- Keyboard ---------- */
  document.addEventListener('keydown', function (ev) {
    if (ev.ctrlKey || ev.metaKey || ev.altKey) return;
    var t = ev.target;
    var tag = (t.tagName || '').toLowerCase();
    if (tag === 'textarea' || tag === 'select' || t.isContentEditable) return;
    if (tag === 'input' && t.type !== 'range') return;
    var inPlayer = player.contains(t);
    var key = ev.key.toLowerCase();
    var handled = true;

    switch (key) {
      case ' ':
        // Space activates focused buttons/links normally; elsewhere it plays/pauses
        if (!inPlayer && (tag === 'button' || tag === 'a')) { handled = false; break; }
        if (inPlayer && tag === 'button') { handled = false; break; }
        toggle(); break;
      case 'k': toggle(); break;
      case 'j': seekBy(-10); break;
      case 'l': seekBy(10); break;
      case 'arrowleft': if (tag === 'input') { handled = false; break; } seekBy(-5); break;
      case 'arrowright': if (tag === 'input') { handled = false; break; } seekBy(5); break;
      case 'arrowup': if (!inPlayer) { handled = false; break; } video.muted = false; video.volume = Math.min(1, video.volume + 0.1); break;
      case 'arrowdown': if (!inPlayer) { handled = false; break; } video.volume = Math.max(0, video.volume - 0.1); break;
      case 'm': actions.mute(); break;
      case 'f': toggleFull(); break;
      case 'c': actions.captions(); break;
      default:
        if (/^[0-9]$/.test(key) && isFinite(video.duration)) video.currentTime = video.duration * (+key / 10);
        else handled = false;
    }
    if (handled) { ev.preventDefault(); poke(); }
  });

  /* ---------- Errors ---------- */
  function showError() { $('playerError').hidden = false; player.classList.remove('is-waiting'); }
  video.addEventListener('error', showError);
  var lastSource = video.querySelector('source:last-of-type');
  if (lastSource) lastSource.addEventListener('error', showError);

  /* ---------- Completed lessons ---------- */
  var done = {};
  backend.done.forEach(function (id) { done[id] = true; });
  var btnDone = $('btnDone');

  function isDone(id) { return done[id] === true; }
  function renderDone() {
    var count = 0;
    var perModule = {};
    document.querySelectorAll('.pl-item').forEach(function (a) {
      var id = a.dataset.lessonId, m = a.dataset.module, ok = isDone(id);
      a.classList.toggle('is-done', ok);
      perModule[m] = perModule[m] || [0, 0];
      perModule[m][1]++;
      if (ok) { perModule[m][0]++; count++; }
    });
    Object.keys(perModule).forEach(function (m) {
      var el = document.querySelector('[data-module-count="' + m + '"]');
      if (el) el.textContent = perModule[m][0] + '/' + perModule[m][1];
    });
    $('courseBar').style.width = Math.round(count / data.total * 100) + '%';
    $('courseCount').textContent = L.progress.replace(':done', count).replace(':total', data.total);

    var me = isDone(data.id);
    btnDone.setAttribute('aria-pressed', me ? 'true' : 'false');
    btnDone.querySelector('span').textContent = me ? L.done : L.markDone;
    setIcon(btnDone, (me ? 'bi-check-circle-fill' : 'bi-check2-circle') + ' me-1');
  }
  function setDone(on, announce) {
    done[data.id] = on;
    backend.setDone(data.id, on);
    renderDone();
    if (on && announce) toast('<i class="bi bi-check-circle-fill" style="color:#22C55E"></i> ' + L.completed);
  }
  btnDone.addEventListener('click', function () { setDone(!isDone(data.id), true); });
  renderDone();

  /* ---------- Resume, watched time and auto-complete ---------- */
  var lastSave = 0;
  var lastT = null;
  var watched = 0;            // seconds of video actually played since the last save (seeking does not count)

  function resume() {
    var t = +backend.position || 0;
    if (video.currentTime > 0 && Math.abs(video.currentTime - t) > 3) return;      // opened at the time of a note or question
    if (t > 5 && t < video.duration - 5) {
      video.currentTime = t;
      toast(L.resumed.replace(':t', fmtTime(t)) + ' <button type="button" id="btnRestart">↺</button>', 5000);
      var restart = $('btnRestart');
      if (restart) restart.addEventListener('click', function (ev) { ev.stopPropagation(); video.currentTime = 0; toastEl.hidden = true; });
    }
  }
  function savePosition(keepalive, at) {
    var send = Math.floor(watched);
    watched -= send;
    lastSave = Date.now();
    var dur = isFinite(video.duration) ? Math.round(video.duration * 100) / 100 : null;
    var t = at !== undefined ? at : Math.round(video.currentTime * 100) / 100;
    return backend.savePosition(t, dur, Math.min(send, 30), keepalive);
  }
  video.addEventListener('timeupdate', function () {
    var t = video.currentTime;
    if (lastT !== null && !video.paused && !video.seeking) {
      var delta = t - lastT;
      if (delta > 0 && delta < 1.5) watched += delta;
    }
    lastT = t;
    if (Date.now() - lastSave > 10000 && !video.paused) savePosition(false);
    if (!isDone(data.id) && isFinite(video.duration) && t / video.duration >= 0.9) setDone(true, true);
  });
  video.addEventListener('seeking', function () { lastT = null; });
  video.addEventListener('pause', function () { if (!video.ended) savePosition(false); });
  window.addEventListener('pagehide', function () {
    // Video never loaded (data saver, text mode, YouTube not started): keep the saved position, do not send 0.
    if (!video.ended) savePosition(true, isFinite(video.duration) ? undefined : +backend.position || 0);
  });

  /* ---------- Up next ---------- */
  var endEl = $('playerEnd');
  var countdown;
  function hideEnd() { if (endEl) endEl.hidden = true; cancelNext(); }
  function cancelNext() { clearInterval(countdown); }
  video.addEventListener('ended', function () {
    savePosition(false, 0);
    player.classList.add('is-ended');
    if (!isDone(data.id)) setDone(true, true);
    if (!endEl || !data.next) return;
    endEl.hidden = false;
    var s = 5;
    var label = $('nextCountdown');
    label.textContent = L.nextIn.replace(':s', s);
    countdown = setInterval(function () {
      s--;
      label.textContent = L.nextIn.replace(':s', s);
      if (s <= 0) { cancelNext(); location.href = data.next.url; }
    }, 1000);
  });

  /* ---------- Notes (linked to a time in the video) ---------- */
  var notes = backend.notes.slice();
  var list = $('noteList');

  function renderNotes() {
    list.innerHTML = '';
    notes.sort(function (a, b) { return a.t - b.t || a.id - b.id; }).forEach(function (n) {
      var li = document.createElement('li');
      var time = document.createElement('button');
      time.type = 'button';
      time.className = 'note-time';
      time.textContent = fmtTime(n.t);
      time.setAttribute('aria-label', L.notesGoto.replace(':t', fmtTime(n.t)));
      time.addEventListener('click', function () {
        video.currentTime = n.t;
        video.play().catch(function () {});
        player.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
      var text = document.createElement('div');
      text.className = 'note-text';
      text.textContent = n.text;
      var del = document.createElement('button');
      del.type = 'button';
      del.className = 'note-del';
      del.innerHTML = '<i class="bi bi-trash3" aria-hidden="true"></i>';
      del.setAttribute('aria-label', L.notesDelete);
      del.addEventListener('click', function () {
        del.disabled = true;
        backend.deleteNote(n).then(function () {
          notes = notes.filter(function (x) { return x !== n; });
          renderNotes();
        }).catch(function () { del.disabled = false; });
      });
      li.append(time, text, del);
      list.appendChild(li);
    });
    $('notesCount').textContent = notes.length;
    $('notesEmpty').hidden = notes.length > 0;
  }
  $('noteForm').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var field = $('noteText');
    var text = field.value.trim();
    if (!text) { field.focus(); return; }
    var submit = ev.target.querySelector('[type="submit"]');
    submit.disabled = true;
    backend.addNote(Math.floor(video.currentTime), text).then(function (note) {
      notes.push(note);
      field.value = '';
      renderNotes();
    }).catch(function () {}).then(function () { submit.disabled = false; });
  });
  renderNotes();

  /* ---------- Playlist: keep the current lesson in view ---------- */
  var current = document.querySelector('.pl-item.is-current');
  var body = document.querySelector('.playlist__body');
  if (current && body && body.scrollHeight > body.clientHeight) {
    body.scrollTop = current.offsetTop - body.clientHeight / 3;
  }

  syncPlay();
  syncTime();
  ready = true;

  /* Small API for plugins (e.g. questions linked to a minute): window.SP.player */
  if (window.SP) {
    window.SP.player = {
      video: video,
      course: data.course,
      lesson: data.id,
      time: function () { return video.currentTime || 0; },
      seek: function (t, play) { video.currentTime = Math.max(0, +t || 0); if (play !== false && video.paused) video.play().catch(function () {}); },
      toast: function (html, ms) { toast(html, ms || 3000); }
    };
    document.dispatchEvent(new CustomEvent('sp:player', { detail: window.SP.player }));
  }

  /* =========================================================
     Transcript (from the captions): click a line to jump there; the line being spoken is marked
     ========================================================= */
  var transcript = $('transcript');
  if (transcript) {
    var cueBtns = Array.prototype.slice.call(transcript.querySelectorAll('.transcript__cue'));
    var cueTimes = cueBtns.map(function (b) { return +b.dataset.t; });
    var currentCue = -1;
    transcript.addEventListener('click', function (e) {
      var b = e.target.closest('.transcript__cue');
      if (!b) return;
      video.currentTime = +b.dataset.t;
      if (video.paused) video.play().catch(function () {});
    });
    video.addEventListener('timeupdate', function () {
      var t = video.currentTime, i = -1;
      while (i + 1 < cueTimes.length && cueTimes[i + 1] <= t + 0.25) i++;
      if (i === currentCue) return;
      if (cueBtns[currentCue]) { cueBtns[currentCue].classList.remove('is-current'); cueBtns[currentCue].removeAttribute('aria-current'); }
      currentCue = i;
      if (cueBtns[i]) {
        cueBtns[i].classList.add('is-current');
        cueBtns[i].setAttribute('aria-current', 'true');
        if (transcript.offsetParent) transcript.scrollTop = cueBtns[i].offsetTop - transcript.clientHeight / 3;   // only the list scrolls
      }
    });
  }

  /* =========================================================
     Save this lesson, or its whole module, for offline (SP.offline in app.js; served by sw.js)
     ========================================================= */
  var offBtn = $('btnOffline');
  if (offBtn && window.caches && window.SP && SP.offline) {
    var offState = $('offlineState');
    var key = data.course + '/' + data.id;
    var mb = function (b) { return (Math.round(b / 104857.6) / 10).toLocaleString(document.documentElement.lang) + ' MB'; };
    var big = function (bytes) { return bytes > 50 * 1048576 && !window.confirm(L.offlineConfirm.replace(':size', mb(bytes))); };
    var setState = function (saved) {
      offBtn.dataset.saved = saved ? '1' : '';
      offBtn.querySelector('span').textContent = saved ? L.offlineRemove : L.offlineSave;
      offBtn.querySelector('i').className = 'bi ' + (saved ? 'bi-trash3' : 'bi-cloud-download') + ' me-1';
      offBtn.setAttribute('aria-pressed', saved ? 'true' : 'false');
      if (saved) offState.textContent = L.offlineSaved + (saved.bytes ? ' · ' + mb(saved.bytes) : '');
      else offState.textContent = offBtn.dataset.size ? L.offlineSize.replace(':size', mb(+offBtn.dataset.size)) : '';
    };
    setState(SP.offline.list()[key]);

    offBtn.addEventListener('click', function () {
      if (SP.offline.has(key)) { SP.offline.remove(key).then(syncModule); setState(null); return; }
      if (big(+offBtn.dataset.size || 0)) return;
      offBtn.disabled = true;
      offState.textContent = L.offlineSaving;
      SP.offline.save({ key: key, url: offBtn.dataset.url || location.href, title: document.querySelector('.lesson__title').textContent.trim(),
                        course: offBtn.dataset.course || data.course, urls: JSON.parse(offBtn.dataset.urls || '[]') })
        .then(function (entry) { setState(entry); syncModule(); toast('<i class="bi bi-cloud-check"></i> ' + L.offlineDone, 3000); })
        .catch(function () { offState.textContent = L.offlineFailed; })
        .then(function () { offBtn.disabled = false; });
    });

    /* Whole module: one lesson after the other, so a weak connection is not flooded. */
    var modBtn = $('btnOfflineModule');
    var modLessons = modBtn ? JSON.parse(modBtn.dataset.lessons || '[]') : [];
    var modKeys = modLessons.map(function (l) { return data.course + '/' + l.id; });
    function syncModule() {
      if (!modBtn) return;
      var all = SP.offline.list(), n = modKeys.filter(function (k) { return all[k]; }).length;
      var done = n === modKeys.length;
      modBtn.dataset.saved = done ? '1' : '';
      modBtn.setAttribute('aria-pressed', done ? 'true' : 'false');
      modBtn.querySelector('i').className = 'bi ' + (done ? 'bi-trash3' : 'bi-collection-play') + ' me-1';
      modBtn.querySelector('span').textContent = done ? L.moduleRemove : L.moduleSave;
      var st = $('offlineModuleState');
      st.textContent = n && !done ? L.moduleSome.replace(':n', n).replace(':total', modKeys.length) : (done ? L.moduleDone : st.dataset.info || '');
    }
    if (modBtn) {
      syncModule();
      modBtn.addEventListener('click', function () {
        var state = $('offlineModuleState');
        if (modBtn.dataset.saved) {
          modKeys.reduce(function (p, k) { return p.then(function () { return SP.offline.remove(k); }); }, Promise.resolve())
            .then(function () { setState(SP.offline.list()[key]); syncModule(); });
          return;
        }
        var all = SP.offline.list();
        var todo = modLessons.filter(function (l) { return !all[data.course + '/' + l.id]; });
        var size = todo.reduce(function (s, l) { return s + (l.bytes || 0); }, 0);
        if (big(size)) return;
        modBtn.disabled = true;
        var i = 0, failed = 0;
        todo.reduce(function (p, l) {
          return p.then(function () {
            state.textContent = L.moduleSaving.replace(':n', ++i).replace(':total', todo.length);
            return SP.offline.save({ key: data.course + '/' + l.id, url: l.url, title: l.title, course: offBtn.dataset.course || data.course, urls: l.urls })
              .catch(function () { failed++; });
          });
        }, Promise.resolve()).then(function () {
          modBtn.disabled = false;
          setState(SP.offline.list()[key]);
          syncModule();
          if (failed) state.textContent = L.moduleFailed.replace(':n', failed);
          else toast('<i class="bi bi-cloud-check"></i> ' + L.moduleDone, 3000);
        });
      });
    }
  }
})();
