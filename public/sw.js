// Hanya berkas tampilan yang disimpan. Data pembukuan selalu diambil dari server.
const NAMA = 'akuntansi-1';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x !== NAMA).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => {
    const u = new URL(e.request.url);
    if (e.request.method !== 'GET' || u.origin !== location.origin) return;
    if (u.pathname.startsWith('/build/')) {
        e.respondWith(caches.open(NAMA).then(async (c) => (await c.match(e.request)) || fetch(e.request).then((r) => { if (r.ok) c.put(e.request, r.clone()); return r; })));
    } else if (e.request.mode === 'navigate') {
        e.respondWith(fetch(e.request).catch(() => new Response('<!DOCTYPE html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Tidak ada sambungan</title><body style="font:16px system-ui;padding:3rem;max-width:32rem"><h1>Tidak ada sambungan</h1><p>Data pembukuan diambil langsung dari server. Sambungkan internet, lalu muat ulang halaman ini.</p></body></html>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
    }
});
