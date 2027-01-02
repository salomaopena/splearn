/* SP.learn · theme toggle, responsive tabs, "/" search shortcut, offline mode (sw.js), data saver */
(function () {
  'use strict';

  var root = document.documentElement;
  var desktop = window.matchMedia('(min-width: 768px)');

  /* ---------- Theme (buttons in the top bar and in the drawer) ---------- */
  document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-bs-theme', next);
      localStorage.setItem('theme', next);
      var meta = document.querySelector('meta[name="theme-color"]');
      if (meta) meta.content = next === 'dark' ? '#0B1120' : '#F8FAFC';
      document.dispatchEvent(new CustomEvent('themechange', { detail: next }));
    });
  });

  /* ---------- Tabs ----------
     Phones: the list scrolls sideways; bring the active tab into view.
     Tablets and up: tabs that do not fit are moved into the "…" menu. */
  var list = document.getElementById('tabsList');
  var more = document.getElementById('tabsMore');

  function resetTabs() {
    Array.prototype.forEach.call(list.children, function (li) { li.hidden = false; });
    more.querySelectorAll('li[data-tab]').forEach(function (li) { li.hidden = true; });
    more.hidden = true;
  }

  function layoutTabs() {
    if (!list || !more) return;
    resetTabs();

    if (!desktop.matches) {
      var active = list.querySelector('.is-active');
      if (active) list.scrollLeft = active.parentElement.offsetLeft - 12;
      return;
    }
    if (list.scrollWidth <= list.clientWidth) return;

    more.hidden = false;
    var available = list.clientWidth;
    var used = 0;
    var overflow = false;

    Array.prototype.forEach.call(list.children, function (li) {
      used += li.offsetWidth + 3; // gap
      if (overflow || used > available) {
        overflow = true;
        li.hidden = true;
        var twin = more.querySelector('li[data-tab="' + li.dataset.tab + '"]');
        if (twin) twin.hidden = false;
      }
    });
  }

  if (list && more) {
    layoutTabs();
    if ('ResizeObserver' in window) {
      new ResizeObserver(layoutTabs).observe(list.parentElement);
    } else {
      window.addEventListener('resize', layoutTabs);
    }
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(layoutTabs);
  }

  /* ---------- "/" focuses search ---------- */
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    var tag = (ev.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || ev.target.isContentEditable) return;
    var search = document.getElementById('appSearch');
    if (!search || search.offsetParent === null) return; // hidden on phones
    ev.preventDefault();
    search.focus();
  });

  /* Phone search row: focus the field when it opens */
  var row = document.getElementById('searchRow');
  if (row) {
    row.addEventListener('shown.bs.collapse', function () {
      var input = row.querySelector('input');
      if (input) input.focus();
    });
  }

  /* ---------- Show / hide password ---------- */
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    var input = document.getElementById(btn.dataset.togglePassword);
    if (!input) return;
    var showLabel = btn.getAttribute('aria-label');
    var hideLabel = btn.dataset.hideLabel || showLabel;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? hideLabel : showLabel);
      btn.querySelector('i').className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye');
      input.focus();
    });
  });

  /* ---------- Forms that ask first (<form data-confirm="...">), e.g. leave a course ---------- */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    var btn = e.submitter;
    var ask = btn && btn.hasAttribute('data-confirm') ? btn.getAttribute('data-confirm')
            : (form.matches && form.matches('form[data-confirm]') ? form.getAttribute('data-confirm') : null);
    if (ask && !window.confirm(ask)) {
      e.preventDefault();
      e.stopImmediatePropagation();          // the form's own handlers (editor.js) do not run
    }
  }, true);                                // capture: asks before any other submit handler

  /* ---------- Helpers for pages with charts ---------- */
  window.SP = {
    /** Read a CSS custom property from the current theme. */
    cssVar: function (name) {
      return getComputedStyle(root).getPropertyValue(name).trim();
    },
    lang: root.lang || 'pt',
    font: 'Rajdhani, system-ui, sans-serif'
  };

  /* =========================================================
     Offline mode (docs/OFFLINE.md)
     ========================================================= */
  var meta = function (name) { var m = document.querySelector('meta[name="' + name + '"]'); return m ? m.content : ''; };
  var base = meta('app-base') || '/';
  var QUEUE = 'sp.queue';

  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(function () {});
  }

  function readQueue() { try { return JSON.parse(localStorage.getItem(QUEUE) || '[]'); } catch (e) { return []; } }
  function writeQueue(q) { try { localStorage.setItem(QUEUE, JSON.stringify(q)); } catch (e) { /* full or private */ } }
  // Laravel pages say who is signed in: what one person did offline is never sent as another one.
  var who = meta('user');
  function mine(item) { return (item.user || '') === who; }

  /** Keeps an API call made without connection; positions of the same lesson replace each other. */
  SP.queue = function (api, body) {
    var q = readQueue().filter(function (item) {
      return !(body.action === 'position' && item.body.action === 'position' && mine(item) && item.body.course === body.course && item.body.lesson === body.lesson);
    });
    var entry = { api: api, body: body, at: Date.now() };
    if (who) entry.user = who;
    q.push(entry);
    writeQueue(q.slice(-500));
  };
  SP.unqueue = function (test) { writeQueue(readQueue().filter(function (item) { return !test(item.body); })); };
  SP.queued = function () { return readQueue().filter(mine).length; };

  var flushing = false;
  SP.flush = function () {
    if (flushing || !navigator.onLine) return Promise.resolve();
    if (!SP.queued()) return Promise.resolve();
    flushing = true;
    var csrf = meta('csrf');
    var sent = 0;
    function next() {
      var item = readQueue().filter(mine)[0];
      if (!item) return Promise.resolve();
      item.body.csrf = csrf || item.body.csrf;
      return fetch(item.api, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': item.body.csrf }, body: JSON.stringify(item.body)
      }).then(function (r) {
        // Signed out meanwhile: it waits until the same person signs in again.
        if (who && (r.status === 401 || r.status === 419)) return;
        // Sent, or refused for good (e.g. 403 not enrolled any more): either way it leaves the queue.
        if (r.ok || (r.status >= 400 && r.status < 500 && r.status !== 408 && r.status !== 429)) {
          writeQueue(readQueue().filter(function (x) { return x.at !== item.at || x.body.action !== item.body.action; }));
          if (r.ok) sent++;
          return next();
        }
      });
    }
    return next().catch(function () {}).then(function () {
      flushing = false;
      if (sent) document.dispatchEvent(new CustomEvent('sp:synced', { detail: sent }));
    });
  };

  /* Lessons saved on this device. Metadata in localStorage "sp.offline"; files in the caches
     "sp-media" (video, captions, poster) and "sp-saved" (the lesson page, never trimmed by sw.js). */
  var SAVED = 'sp.offline';
  var readSaved = function () { try { return JSON.parse(localStorage.getItem(SAVED) || '{}'); } catch (e) { return {}; } };
  var writeSaved = function (all) { try { localStorage.setItem(SAVED, JSON.stringify(all)); } catch (e) {} };
  var absolute = function (u) { return new URL(u, location.href).href; };
  var fetchForCache = function (u) {
    return fetch(u, { mode: 'cors', credentials: 'same-origin' }).catch(function () { return fetch(u, { mode: 'no-cors' }); });
  };
  SP.offline = {
    list: readSaved,
    has: function (key) { return !!readSaved()[key]; },
    /** item: {key, url, title, course, urls: [files]} → resolves with the entry saved (bytes included). */
    save: function (item) {
      if (!window.caches) return Promise.reject(new Error('no cache'));
      var bytes = 0, urls = (item.urls || []).map(absolute), page = absolute(item.url);
      return caches.open('sp-media').then(function (cache) {
        return urls.reduce(function (p, u) {
          return p.then(function () {
            return cache.match(u).then(function (hit) {
              if (hit) { bytes += +(hit.headers.get('Content-Length') || 0); return; }   // shared by another lesson
              return fetchForCache(u).then(function (res) {
                if (!res.ok && res.type !== 'opaque') throw new Error('HTTP ' + res.status);
                bytes += +(res.headers.get('Content-Length') || 0);
                return cache.put(u, res);
              });
            });
          });
        }, Promise.resolve());
      }).then(function () {
        return caches.open('sp-saved').then(function (c) {
          return fetch(page, { credentials: 'same-origin' }).then(function (res) {
            if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
            return c.put(page, res);
          });
        });
      }).then(function () {
        var all = readSaved();
        all[item.key] = { url: page, title: item.title, course: item.course, urls: urls, bytes: bytes, at: Date.now() };
        writeSaved(all);
        return all[item.key];
      });
    },
    /** Forgets a lesson; files still used by another saved lesson stay. */
    remove: function (key) {
      var all = readSaved(), entry = all[key];
      delete all[key];
      writeSaved(all);
      if (!entry || !window.caches) return Promise.resolve();
      var inUse = {};
      Object.keys(all).forEach(function (k) { (all[k].urls || []).forEach(function (u) { inUse[u] = true; }); });
      return Promise.all([
        caches.open('sp-media').then(function (c) { return Promise.all((entry.urls || []).filter(function (u) { return !inUse[u]; }).map(function (u) { return c.delete(u); })); }),
        caches.open('sp-saved').then(function (c) { return c.delete(entry.url); }),
      ]);
    },
    clear: function () {
      try { localStorage.removeItem(SAVED); } catch (e) {}
      if (!window.caches) return Promise.resolve();
      return Promise.all([caches.delete('sp-media'), caches.delete('sp-saved'), caches.delete('sp-pages')]);
    }
  };

  /* Connection banner */
  var banner;
  function syncOnline() {
    var off = !navigator.onLine;
    root.classList.toggle('is-offline', off);
    if (off && !banner) {
      banner = document.createElement('div');
      banner.className = 'offline-banner';
      banner.setAttribute('role', 'status');
      banner.innerHTML = '<i class="bi bi-wifi-off" aria-hidden="true"></i> <span></span>';
      banner.querySelector('span').textContent = root.lang === 'en'
        ? 'No connection. You are seeing the copy saved on this device; your progress is sent when you are back online.'
        : 'Sem ligação. Estás a ver a cópia guardada neste aparelho; o progresso é enviado quando a ligação voltar.';
      document.body.prepend(banner);
    }
    if (banner) banner.hidden = !off;
    if (!off) SP.flush();
  }
  window.addEventListener('online', syncOnline);
  window.addEventListener('offline', syncOnline);
  syncOnline();

  /* Signing out: forget pages and lessons saved on this device (shared phones, school computers). */
  document.querySelectorAll('form[action$="auth/logout.php"], form[action$="/logout"]').forEach(function (form) {
    form.addEventListener('submit', function () {
      try { localStorage.removeItem(QUEUE); } catch (e) {}
      SP.offline.clear();
      if (navigator.serviceWorker && navigator.serviceWorker.controller) navigator.serviceWorker.controller.postMessage({ type: 'clear-user-data' });
    });
  });

  /* Data saver switch (profile page): a cookie the server reads (no web fonts, no video preload). */
  document.querySelectorAll('[data-save-data-toggle]').forEach(function (input) {
    input.checked = root.hasAttribute('data-save-data');
    input.addEventListener('change', function () {
      document.cookie = 'sp_save_data=' + (input.checked ? '1' : '0') + '; path=' + base + '; max-age=31536000; SameSite=Lax';
      location.reload();
    });
  });
})();
