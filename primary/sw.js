// Archie Learn Primary service worker.
// Caches ONLY the app shell (HTML, CSS, JS, icon) so the app opens without a connection.
// It never caches API responses: lessons and practice live in IndexedDB, managed by the app,
// so that one child's data is never served to another from a shared HTTP cache.
const VERSION = 'alp-shell-0.1.0-pilot-1';
const SHELL = [
  './', './index.html', './config.js', './manifest.webmanifest', './assets/icons/icon.svg',
  './assets/css/app.css', './assets/css/tokens.css',
  './assets/js/app.js', './assets/js/api.js', './assets/js/store.js', './assets/js/marker.js', './assets/js/sync.js',
  './assets/js/speech.js', './assets/js/visuals.js', './assets/js/ui.js', './assets/js/lesson.js', './assets/js/learner.js', './assets/js/adult.js',
];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);
  // Same-origin GETs for shell files only. Everything else (the API) goes straight to the network.
  if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;
  event.respondWith(
    caches.match(event.request, { ignoreSearch: true }).then((hit) => hit || fetch(event.request).catch(() => caches.match('./index.html'))),
  );
});
