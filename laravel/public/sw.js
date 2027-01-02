// Offline use arrives with the lessons (stage 2). Until then this worker does nothing: it only keeps the one of the
// plain PHP version (/splearn/sw.js), which covers this address too, away from these pages.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
