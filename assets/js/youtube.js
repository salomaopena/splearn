/* =========================================================
   YouTube lessons: gives <div id="video" data-youtube="ID"> the same interface as a native <video>
   (currentTime, duration, paused, play(), timeupdate, ended...), so assets/js/player.js and the plugins keep
   progress, notes, transcript and "up next" without knowing where the video comes from.
   - nothing is requested from YouTube until the student presses play (data and privacy);
   - YouTube's own controls are used, and nothing is drawn over its player, as its terms require.
   Loaded before player.js, only on lessons whose video is on YouTube (pages/lessons.php).
   ========================================================= */
(function () {
  'use strict';
  var el = document.getElementById('video');
  if (!el || !el.dataset.youtube) return;
  var box = document.getElementById('player');

  var yt = null;              // YT.Player, once it is ready
  var starting = false;
  var target = null;          // position asked for and not reached yet
  var targetAt = 0;
  var last = 0;
  var hasMeta = false;
  var poll;
  var state = { paused: true, ended: false, volume: 1, muted: false, rate: 1 };
  var emit = function (name) { el.dispatchEvent(new Event(name)); };

  function now() {
    var t = yt && hasMeta ? yt.getCurrentTime() || 0 : 0;
    if (target === null) return t;
    if (yt && hasMeta && (Math.abs(t - target) < 2 || Date.now() - targetAt > 5000)) { target = null; return t; }
    return target;
  }
  function seek(t) {
    target = Math.max(0, +t || 0);
    targetAt = Date.now();
    state.ended = false;
    emit('seeking');
    last = target;
    if (yt) yt.seekTo(target, true);
    emit('seeked');
    emit('timeupdate');
  }
  function prop(name, get, set) { Object.defineProperty(el, name, { configurable: true, get: get, set: set || function () {} }); }

  prop('paused', function () { return state.paused; });
  prop('ended', function () { return state.ended; });
  prop('seeking', function () { return false; });
  prop('duration', function () { return hasMeta ? yt.getDuration() : NaN; });
  prop('currentTime', now, seek);
  prop('textTracks', function () { return []; });
  prop('buffered', function () {
    return { length: hasMeta ? 1 : 0, start: function () { return 0; }, end: function () { return yt.getVideoLoadedFraction() * yt.getDuration(); } };
  });
  // Volume and speed start with the student's preferences; after that YouTube's own controls rule.
  prop('volume', function () { return state.volume; }, function (v) { state.volume = Math.min(1, Math.max(0, +v)); if (yt) yt.setVolume(state.volume * 100); });
  prop('muted', function () { return state.muted; }, function (m) { state.muted = !!m; if (yt) { if (m) yt.mute(); else yt.unMute(); } });
  prop('playbackRate', function () { return state.rate; }, function (r) { state.rate = +r || 1; if (yt) yt.setPlaybackRate(state.rate); });
  el.disablePictureInPicture = true;

  el.pause = function () { if (yt) yt.pauseVideo(); };
  el.play = function () {
    if (yt) { yt.playVideo(); return Promise.resolve(); }
    if (starting) return Promise.resolve();
    starting = true;
    box.classList.add('is-loading');
    return loadApi().then(create).catch(function () { failed(); });
  };

  function failed() {
    starting = false;
    box.classList.remove('is-loading');
    emit('error');
  }

  function loadApi() {
    if (window.YT && window.YT.Player) return Promise.resolve();
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      var timer = setTimeout(function () { s.remove(); reject(new Error('timeout')); }, 20000);
      window.onYouTubeIframeAPIReady = function () { clearTimeout(timer); resolve(); };
      s.src = 'https://www.youtube.com/iframe_api';
      s.onerror = function () { clearTimeout(timer); s.remove(); reject(new Error('network')); };
      document.head.appendChild(s);
    });
  }

  function create() {
    var mount = document.createElement('div');
    el.textContent = '';
    el.appendChild(mount);
    document.getElementById('playerError').hidden = true;
    var vars = { autoplay: 1, playsinline: 1, rel: 0, hl: document.documentElement.lang, cc_lang_pref: document.documentElement.lang, origin: location.origin };
    var start = target !== null ? target : +el.dataset.start || 0;       // asked for (a note), or where the student stopped
    if (start > 5) vars.start = Math.floor(start);
    var player = new window.YT.Player(mount, {
      host: 'https://www.youtube-nocookie.com',
      width: '100%', height: '100%', videoId: el.dataset.youtube, playerVars: vars,
      events: {
        onReady: function () {
          yt = player;
          targetAt = Date.now();
          box.classList.remove('is-loading');
          box.classList.add('is-loaded');
          yt.setVolume(state.volume * 100);
          if (state.muted) yt.mute();
          yt.setPlaybackRate(state.rate);
          yt.playVideo();
        },
        onStateChange: function (ev) { changed(ev.data); },
        onError: function () { failed(); }
      }
    });
  }

  function tick() {
    if (!yt) return;
    if (!hasMeta) {
      if (!(yt.getDuration() > 0)) return;
      hasMeta = true;
      emit('loadedmetadata');                       // player.js says where it continues from
      last = now();
    }
    var t = now();
    if (Math.abs(t - last) > 2) { emit('seeking'); emit('seeked'); }     // moved with YouTube's own controls
    last = t;
    emit('progress');
    emit('timeupdate');
  }

  function changed(s) {
    clearInterval(poll);
    if (s === 1) {                                                       // playing
      state.ended = false;
      var was = state.paused;
      state.paused = false;
      tick();
      if (was) emit('play');
      emit('playing');
      poll = setInterval(tick, 250);
    } else if (s === 2 || s === 0) {                                     // paused, ended
      tick();
      var playing = !state.paused;
      state.paused = true;
      state.ended = s === 0;
      if (playing) emit('pause');
      if (state.ended) emit('ended');
    } else if (s === 3 && !state.paused) {                               // buffering
      emit('waiting');
      poll = setInterval(tick, 250);
    }
  }
})();
