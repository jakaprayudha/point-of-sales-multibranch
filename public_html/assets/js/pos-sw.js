/*
 * Service worker POS Joinner (dilayani dari /app/sales/pos-sw.js, scope /app/sales/).
 * Hanya halaman POS dan aset statis yang disimpan, agar POS tetap terbuka saat internet putus.
 * Data transaksi offline TIDAK disimpan di sini; pos.js menyimpannya terenkripsi di IndexedDB.
 */
var CACHE = 'joinner-pos-v1';

// Simpan halaman POS sejak pemasangan, agar POS bisa dibuka offline walau baru sekali dikunjungi.
self.addEventListener('install', function (ev) {
    ev.waitUntil(caches.open(CACHE).then(function (c) {
        return fetch('/app/sales/pos', { credentials: 'same-origin' }).then(function (res) {
            if (res.ok && !res.redirected) return c.put('/app/sales/pos', res);
        });
    }).catch(function () {}).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (ev) {
    ev.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('joinner-pos-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (ev) {
    var req = ev.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    if (url.origin !== location.origin) return;

    // Halaman POS: jaringan dulu (selalu data terbaru), cadangan dari cache saat offline.
    if (req.mode === 'navigate' && url.pathname === '/app/sales/pos' && !url.search) {
        ev.respondWith(fetch(req).then(function (res) {
            if (res.ok && !res.redirected) {
                var copy = res.clone();
                caches.open(CACHE).then(function (c) { c.put('/app/sales/pos', copy); });
            }
            return res;
        }).catch(function () {
            return caches.match('/app/sales/pos').then(function (hit) {
                return hit || new Response('<!doctype html><meta charset="utf-8"><title>Offline</title><p style="font:16px system-ui;padding:24px">POS belum pernah dibuka di perangkat ini saat online. Buka POS sekali saat ada koneksi agar mode offline tersedia.</p>',
                    { headers: { 'Content-Type': 'text/html; charset=UTF-8' } });
            });
        }));
        return;
    }
    // Aset statis (CSS, JS, font, ikon): cache dulu, perbarui di latar.
    if (url.pathname.indexOf('/assets/') === 0) {
        ev.respondWith(caches.open(CACHE).then(function (c) {
            return c.match(req).then(function (hit) {
                var net = fetch(req).then(function (res) { if (res.ok) c.put(req, res.clone()); return res; }).catch(function () { return hit; });
                return hit || net;
            });
        }));
    }
});
