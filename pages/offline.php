<?php
/**
 * "On this device": lessons saved for offline (assets/js/player.js, sw.js), the space they use,
 * unsent progress, and the data saver switch. Everything here lives in the browser, so the list
 * is drawn by the script below from localStorage and the Cache API.
 */
require __DIR__ . '/../includes/layout.php';

require_login();

render_page([
    'title' => 'offline.title',
], function () { ?>
  <p class="text-body-secondary"><?= e(t('offline.intro')) ?></p>

  <div class="device">
    <section class="panel panel__body device__card" aria-labelledby="d-saver">
      <h2 class="panel__title" id="d-saver"><i class="bi bi-speedometer" aria-hidden="true"></i> <?= e(t('offline.saver_title')) ?></h2>
      <label class="profile__switch form-switch" for="d-save-data">
        <input class="form-check-input" type="checkbox" role="switch" id="d-save-data" data-save-data-toggle>
        <span><strong><?= e(t('offline.saver_label')) ?></strong><small><?= e(t('offline.saver_hint')) ?></small></span>
      </label>
    </section>

    <section class="panel device__card" aria-labelledby="d-saved">
      <div class="panel__head">
        <h2 class="panel__title" id="d-saved"><i class="bi bi-cloud-check" aria-hidden="true"></i> <?= e(t('offline.saved_title')) ?></h2>
        <small class="text-body-secondary" id="d-usage"></small>
      </div>
      <ul class="notif-list" id="d-list"></ul>
      <p class="panel__body text-body-secondary mb-0" id="d-empty" hidden><?= e(t('offline.none')) ?></p>
      <div class="panel__body pt-0" id="d-clear-box" hidden>
        <button class="btn btn-sm btn-ghost" type="button" id="d-clear"><i class="bi bi-trash3 me-1" aria-hidden="true"></i><?= e(t('offline.clear')) ?></button>
      </div>
    </section>

    <section class="panel panel__body device__card" aria-labelledby="d-sync">
      <h2 class="panel__title" id="d-sync"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> <?= e(t('offline.sync_title')) ?></h2>
      <p class="mb-0" id="d-queue" data-none="<?= e(t('offline.sync_none')) ?>" data-some="<?= e(t('offline.sync_some')) ?>"></p>
      <button class="btn btn-sm btn-ghost" type="button" id="d-sync-now" hidden><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i><?= e(t('offline.sync_now')) ?></button>
    </section>

    <section class="panel panel__body device__card" aria-labelledby="d-install">
      <h2 class="panel__title" id="d-install"><i class="bi bi-phone" aria-hidden="true"></i> <?= e(t('offline.install_title')) ?></h2>
      <p class="mb-0 text-body-secondary"><?= e(t('offline.install_text')) ?></p>
      <button class="btn btn-sm btn-grad" type="button" id="d-install-btn" hidden><i class="bi bi-download me-1" aria-hidden="true"></i><?= e(t('offline.install')) ?></button>
    </section>
  </div>

  <script>
    (function () {
      var lang = document.documentElement.lang;
      var list = document.getElementById('d-list');
      var read = function () { try { return JSON.parse(localStorage.getItem('sp.offline') || '{}'); } catch (e) { return {}; } };
      var mb = function (b) { return (Math.round(b / 104857.6) / 10).toLocaleString(lang) + ' MB'; };
      var removeLabel = <?= json_encode(t('offline.remove')) ?>;

      function draw() {
        var saved = read(), keys = Object.keys(saved);
        list.innerHTML = '';
        keys.forEach(function (k) {
          var s = saved[k], li = document.createElement('li'), a = document.createElement('a'), small = document.createElement('small'), btn = document.createElement('button');
          li.className = 'notif';
          li.innerHTML = '<span class="notif__icon" aria-hidden="true"><i class="bi bi-play-btn"></i></span>';
          a.className = 'notif__text'; a.href = s.url; a.textContent = s.title;
          small.className = 'd-block text-body-secondary fw-normal'; small.textContent = s.course + (s.bytes ? ' · ' + mb(s.bytes) : '');
          a.appendChild(small);
          btn.type = 'button'; btn.className = 'btn btn-sm btn-ghost'; btn.textContent = removeLabel;
          btn.addEventListener('click', function () {
            SP.offline.remove(k).then(draw);
          });
          li.appendChild(a); li.appendChild(btn); list.appendChild(li);
        });
        document.getElementById('d-empty').hidden = keys.length > 0;
        document.getElementById('d-clear-box').hidden = keys.length === 0;
        if (navigator.storage && navigator.storage.estimate) {
          navigator.storage.estimate().then(function (est) {
            document.getElementById('d-usage').textContent = <?= json_encode(t('offline.usage')) ?>.replace(':used', mb(est.usage || 0)).replace(':free', mb(Math.max(0, (est.quota || 0) - (est.usage || 0))));
          });
        }
        var n = window.SP && SP.queued ? SP.queued() : 0, q = document.getElementById('d-queue');
        q.textContent = n ? q.dataset.some.replace(':n', n) : q.dataset.none;
        document.getElementById('d-sync-now').hidden = !n || !navigator.onLine;
      }
      document.getElementById('d-clear').addEventListener('click', function () {
        SP.offline.clear().then(draw);
      });
      document.getElementById('d-sync-now').addEventListener('click', function () { SP.flush().then(draw); });
      document.addEventListener('sp:synced', draw);
      window.addEventListener('load', draw);
      draw();

      // "Install the app" button where the browser offers it (Chrome, Edge, Samsung Internet on Android).
      var prompt = null, install = document.getElementById('d-install-btn');
      window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); prompt = e; install.hidden = false; });
      install.addEventListener('click', function () { if (prompt) { prompt.prompt(); prompt = null; install.hidden = true; } });
    })();
  </script>
<?php });
