/*
 * Service worker aplikasi Joinner (dilayani dari /app/sw.js, scope /app/).
 * - Aset statis (CSS, JS, ikon, font): disimpan dan diperbarui di latar agar aplikasi cepat dibuka.
 * - Halaman aplikasi: selalu dari jaringan dan TIDAK disimpan (data bisnis per pengguna; perangkat bisa dipakai bergantian).
 *   Saat offline, tampil halaman "Tidak ada koneksi" dengan tautan ke POS offline.
 * - /app/sales/ ditangani service worker POS (pos-sw.js) yang menyimpan halaman POS untuk mode offline.
 */
var CACHE = 'joinner-app-v1';
var OFFLINE = '/app/offline';

self.addEventListener('install', function (ev) {
    ev.waitUntil(caches.open(CACHE).then(function (c) { return c.addAll([OFFLINE, '/assets/img/icon-192.png', '/assets/img/logo-mark.svg']); }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener('activate', function (ev) {
    ev.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('joinner-app-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (ev) {
    var req = ev.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    if (url.origin === location.origin && url.pathname.indexOf('/app/sales/') === 0) return;

    if (req.mode === 'navigate' && url.origin === location.origin) {
        ev.respondWith(fetch(req).catch(function () { return caches.match(OFFLINE); }));
        return;
    }
    var isAsset = url.origin === location.origin ? url.pathname.indexOf('/assets/') === 0 : /^https:\/\/fonts\.(googleapis|gstatic)\.com$/.test(url.origin);
    if (isAsset) {
        ev.respondWith(caches.open(CACHE).then(function (c) {
            return c.match(req).then(function (hit) {
                var net = fetch(req).then(function (res) { if (res.ok || res.type === 'opaque') c.put(req, res.clone()); return res; }).catch(function () { return hit; });
                return hit || net;
            });
        }));
    }
});
