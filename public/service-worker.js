const CACHE_PREFIX = 'hr-system-shell:' + self.location.pathname + ':';
const CACHE = CACHE_PREFIX + 'v7';
const ASSET_ROOT = new URL('public/assets/', self.location.href).pathname;
const SHELL = [
  'vendor/bootstrap/bootstrap.min.css',
  'vendor/bootstrap/bootstrap.bundle.min.js',
  'vendor/bootstrap-icons/bootstrap-icons.min.css',
  'vendor/bootstrap-icons/fonts/bootstrap-icons.woff2',
  'css/app.css',
  'js/app.js',
  'js/interactions.js',
  'js/search-select.js',
  'icon.svg'
].map(path => ASSET_ROOT + path);

self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(SHELL)).catch(() => undefined));
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  // Earlier shared cache versions could contain dashboard HTML.
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key =>
    (key.startsWith(CACHE_PREFIX) && key !== CACHE) || /^hr-system-shell-v[1-5]$/.test(key)
  ).map(key => caches.delete(key)))));
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.origin !== self.location.origin || !SHELL.includes(url.pathname)) return;
  event.respondWith(
    fetch(event.request)
      .then(response => {
        if (response.ok) {
          const copy = response.clone();
          caches.open(CACHE).then(cache => cache.put(event.request, copy));
        }
        return response;
      })
      .catch(() => caches.open(CACHE).then(cache => cache.match(event.request)
        .then(response => response || cache.match(url.pathname))))
  );
});
