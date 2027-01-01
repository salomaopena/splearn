/* Class questions (plugin "discussion"): the question takes the current minute of the video,
   times jump in the player, and a solved question is announced when the video reaches its minute. */
(function () {
  'use strict';
  function clock(s) { s = Math.floor(s); var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = ('0' + s % 60).slice(-2); return h ? h + ':' + ('0' + m).slice(-2) + ':' + x : m + ':' + x; }

  function start(player) {
    var time = document.getElementById('dqTime'), label = document.getElementById('dqTimeLabel');
    var tabBtn = document.querySelector('[data-bs-target="#paneQuestions"]');
    if (time && player) {
      var sync = function () { var t = Math.floor(player.time()); time.value = t; label.textContent = clock(t); };
      player.video.addEventListener('timeupdate', sync);
      player.video.addEventListener('seeked', sync);
      sync();
    }

    // Time links: jump in the player when it is on this page.
    document.addEventListener('click', function (e) {
      var a = e.target.closest('.dq-time[data-t]');
      if (!a || !player) return;
      e.preventDefault();
      player.seek(+a.dataset.t);
      document.getElementById('player').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });

    function showQuestion(q) {
      if (tabBtn && window.bootstrap) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
      setTimeout(function () { q.scrollIntoView({ block: 'center' }); q.classList.add('is-flash'); }, 150);
    }
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[href^="#q-"]'), q = a && document.querySelector(a.getAttribute('href'));
      if (q) { e.preventDefault(); showQuestion(q); }
    });

    // Opening a link to a question (#q-12) shows the tab.
    var target = location.hash.match(/^#q-\d+$/) && document.querySelector(location.hash);
    if ((target || location.hash === '#paneQuestions') && tabBtn && window.bootstrap) {
      if (target) showQuestion(target); else bootstrap.Tab.getOrCreateInstance(tabBtn).show();
    }

    // A question with a best answer pops up when the video reaches its minute.
    var list = document.getElementById('dqList');
    if (!list || !player) return;
    var solved = Array.prototype.slice.call(list.querySelectorAll('.dq-thread.is-solved'));
    var shown = {}, last = 0;
    player.video.addEventListener('timeupdate', function () {
      var t = player.time();
      if (Math.abs(t - last) > 2) { last = t; return; }          // a jump, not playing through
      solved.forEach(function (q) {
        var at = +q.dataset.t;
        if (!shown[q.id] && at > last && at <= t + 0.01) {
          shown[q.id] = true;
          var a = document.createElement('a');
          a.href = '#' + q.id;
          a.textContent = list.dataset.near + ': ' + q.dataset.summary;      // textContent: the question is never HTML
          player.toast('<i class="bi bi-chat-square-text"></i> ' + a.outerHTML, 6000);
        }
      });
      last = t;
    });
  }

  if (window.SP && SP.player) start(SP.player);
  else if (document.getElementById('player')) document.addEventListener('sp:player', function (e) { start(e.detail); });
  else start(null);
})();
