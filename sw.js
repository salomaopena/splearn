/* =========================================================
   SP service worker: the platform keeps working with a weak or no connection (docs/OFFLINE.md).
   - pages: network first (6 s), then the copy saved on the last visit, then offline.html
   - CSS, JS, fonts, icons: served from the cache and refreshed in the background
   - lessons saved with "Save for offline": video, captions and poster in "sp-media", the page in "sp-saved";
     are played from the device, including seeking (HTTP Range answered from the cache)
   Nothing is sent anywhere: progress made offline is queued by the page (assets/js/app.js).
   ========================================================= */
'use strict';

const VERSION = 'v1';
const STATIC = 'sp-static-' + VERSION;
const PAGES = 'sp-pages';
const MEDIA = 'sp-media';
const SAVED = 'sp-saved';   // pages of lessons saved for offline: never trimmed
const BASE = new URL('./', self.location).pathname;
const OFFLINE = BASE + 'offline.html';
const MAX_PAGES = 80;
const PAGE_TIMEOUT = 6000;

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC)
      .then((c) => c.addAll([OFFLINE, BASE + 'assets/img/favicon.svg', BASE + 'assets/img/icon-192.png']))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('sp-static-') && k !== STATIC).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

const isMedia = (req, url) =>
  ['video', 'audio', 'track'].includes(req.destination) || /\.(mp4|webm|m4a|mp3|vtt)$/i.test(url.pathname);

const isStatic = (url) =>
  (url.origin === self.location.origin && (url.pathname.startsWith(BASE + 'assets/') || url.pathname.startsWith(BASE + 'themes/'))) ||
  url.hostname === 'cdn.jsdelivr.net' || url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com';

// Pages that must never be stored: downloads, sign-in, admin actions (plain PHP version, then Laravel version).
const PRIVATE = ['auth/', 'api/', 'login', 'register', 'forgot-password', 'reset-password', 'install', 'profile/data'];
const isPrivatePage = (url) =>
  url.searchParams.has('export') || PRIVATE.some((p) => url.pathname.startsWith(BASE + p));

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);

  if (isMedia(req, url)) {
    event.respondWith(fromMediaCache(req));
  } else if (req.mode === 'navigate' && url.origin === self.location.origin && url.pathname.startsWith(BASE)) {
    event.respondWith(page(req, url));
  } else if (isStatic(url)) {
    event.respondWith(staleWhileRevalidate(req));
  }
});

/* Pages: network first with a time limit; the copy from the last visit when the network fails. */
async function page(req, url) {
  const cache = await caches.open(PAGES);
  try {
    const res = await Promise.race([
      fetch(req),
      new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), PAGE_TIMEOUT)),
    ]);
    if (res.ok && res.type === 'basic' && !isPrivatePage(url) && !res.redirected) {
      cache.put(req, res.clone()).then(() => trim(cache, MAX_PAGES));
      const saved = await caches.open(SAVED);
      if (await saved.match(req, { ignoreVary: true })) saved.put(req, res.clone());   // keep the saved copy fresh
    }
    return res;
  } catch (e) {
    const saved = (await caches.match(req, { cacheName: SAVED, ignoreVary: true })) || (await cache.match(req, { ignoreVary: true }));
    if (saved) return saved;
    return (await caches.match(OFFLINE)) || new Response('Offline', { status: 503 });
  }
}

async function trim(cache, max) {
  const keys = await cache.keys();
  for (let i = 0; i < keys.length - max; i++) await cache.delete(keys[i]);
}

async function staleWhileRevalidate(req) {
  const cache = await caches.open(STATIC);
  const cached = await cache.match(req);
  const network = fetch(req).then((res) => {
    if (res.ok || res.type === 'opaque') cache.put(req, res.clone());
    return res;
  }).catch(() => cached);
  return cached || network;
}

/* Media saved for offline: whole file in the cache, ranges cut from it. */
async function fromMediaCache(req) {
  const cache = await caches.open(MEDIA);
  const cached = await cache.match(req.url, { ignoreSearch: false, ignoreVary: true });
  if (!cached) return fetch(req);
  const range = req.headers.get('range');
  if (!range || cached.type === 'opaque') return cached;
  const blob = await cached.blob();
  const m = /bytes=(\d*)-(\d*)/.exec(range);
  let start = m && m[1] ? parseInt(m[1], 10) : 0;
  let end = m && m[2] ? parseInt(m[2], 10) : blob.size - 1;
  if (m && !m[1] && m[2]) { start = Math.max(0, blob.size - parseInt(m[2], 10)); end = blob.size - 1; }
  end = Math.min(end, blob.size - 1);
  if (start > end || start >= blob.size) {
    return new Response(null, { status: 416, headers: { 'Content-Range': `bytes */${blob.size}` } });
  }
  return new Response(blob.slice(start, end + 1), {
    status: 206,
    headers: {
      'Content-Type': cached.headers.get('Content-Type') || 'video/mp4',
      'Content-Range': `bytes ${start}-${end}/${blob.size}`,
      'Content-Length': String(end - start + 1),
      'Accept-Ranges': 'bytes',
    },
  });
}

/* The page asks to forget everything (sign-out on a shared device). */
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'clear-user-data') {
    event.waitUntil(Promise.all([caches.delete(PAGES), caches.delete(MEDIA), caches.delete(SAVED)]));
  }
});
