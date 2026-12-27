self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', (event) => {
  // Dinamik PHP / API isteklerini her zaman sunucudan getir
  if (event.request.method !== 'GET') return;
  event.respondWith(fetch(event.request));
});
