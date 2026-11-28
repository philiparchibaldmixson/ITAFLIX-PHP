/* ITAFLIX — service worker leve: cache de assets estáticos e página offline.
   Nunca guarda páginas dinâmicas, APIs, admin ou vídeos. */
const VERSION = 'itaflix-v1';
const SCOPE = self.registration.scope;
const PRECACHE = ['assets/css/base.css', 'assets/css/app.css', 'assets/js/core.js', 'assets/js/app.js', 'assets/img/icons.svg', 'assets/img/favicon.svg'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(VERSION).then(c => c.addAll(PRECACHE.map(p => new Request(SCOPE + p, { cache: 'reload' })))).then(() => self.skipWaiting()).catch(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== VERSION).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', e => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin || !url.pathname.startsWith(new URL(SCOPE).pathname + 'assets/')) return;
  // Assets estáticos: stale-while-revalidate (as URLs têm ?v=mtime, então novas versões são buscadas)
  e.respondWith(caches.open(VERSION).then(cache => cache.match(req).then(hit => {
    const net = fetch(req).then(res => { if (res.ok) cache.put(req, res.clone()); return res; }).catch(() => hit);
    return hit || net;
  })));
});

self.addEventListener('message', e => { if (e.data === 'skipWaiting') self.skipWaiting(); });
