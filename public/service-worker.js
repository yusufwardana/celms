// Bump this release version whenever a cached asset or cache policy changes.
const CELMS_CACHE_VERSION = 'v3';
const CELMS_STATIC_CACHE = `celms-static-${CELMS_CACHE_VERSION}`;
const CELMS_PAGES_CACHE = `celms-pages-${CELMS_CACHE_VERSION}`;
const CELMS_OFFLINE_URL = '/offline';
const CELMS_STATIC_ASSETS = [
  '/offline',
  '/manifest.webmanifest',
  '/celms-icon-192.png',
  '/celms-icon-512.png',
  '/assets/images/default-book.svg',
  '/css/custom.css',
  '/js/landing.js',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CELMS_STATIC_CACHE)
      .then((cache) => cache.addAll(CELMS_STATIC_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(
      keys
        .filter((key) => key.startsWith('celms-') && ![CELMS_STATIC_CACHE, CELMS_PAGES_CACHE].includes(key))
        .map((key) => caches.delete(key))
    )).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);

  // Never intercept mutations; CELMS has no offline transaction queue.
  if (request.method !== 'GET') {
    return;
  }

  // Only handle same-origin HTTP(S) requests.
  if (url.origin !== self.location.origin || !['http:', 'https:'].includes(url.protocol)) {
    return;
  }

  const path = url.pathname;
  const networkOnly = [
    /^\/login(?:\/|$)/,
    /^\/logout(?:\/|$)/,
    /^\/(?:dashboard|gls|sirkulasi|permohonan|denda|administrasi|anggota|koleksi|laporan|notifications)(?:\/|$)/,
    /^\/opac(?:\/|$)/,
    /^\/system(?:\/|$)/,
    /^\/install(?:\/|$)/,
    /^\/backup(?:\/|$)/,
    /^\/restore(?:\/|$)/,
  ];

  if (networkOnly.some((pattern) => pattern.test(path))) {
    event.respondWith(fetch(request));
    return;
  }

  if (path === '/' || path === '/home' || path === '/beranda') {
    event.respondWith(
      fetch(request).catch(() => caches.match(CELMS_OFFLINE_URL))
    );
    return;
  }

  if (/^\/(?:css|js|assets|icons)\//.test(path) || /^\/celms-icon-\d+\.png$/.test(path)) {
    event.respondWith(
      caches.match(request).then((cached) => cached || fetch(request).then((response) => {
        if (response.ok) {
          const copy = response.clone();
          caches.open(CELMS_STATIC_CACHE).then((cache) => cache.put(request, copy));
        }
        return response;
      }))
    );
  }
});
