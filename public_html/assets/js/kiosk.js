/* Kios absensi: QR berganti tiap 30 detik + daftar yang sudah absen hari ini. */
(function () {
    'use strict';
    var root = document.getElementById('kiosk');
    if (!root) return;
    var qr = document.getElementById('kiosk-qr'), list = document.getElementById('kiosk-list'), ttl = document.getElementById('kiosk-ttl');
    function draw(url) { qr.innerHTML = window.JoinnerQR ? JoinnerQR.svg(url, { ecc: 'M', scale: 7 }) : url; }
    function tick() {
        fetch(root.dataset.src, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
            if (!d.url) return;
            draw(d.url);
            ttl.textContent = 'Kode ' + d.code;
            list.innerHTML = '';
            d.board.forEach(function (p) {
                var li = document.createElement('li');
                li.textContent = p.name + (p.in ? ' · masuk ' + p.in + (p.late ? ' (+' + p.late + ' mnt)' : '') : ' · belum absen') + (p.out ? ' · pulang ' + p.out : '');
                if (!p.in) li.className = 'off';
                list.appendChild(li);
            });
            setTimeout(tick, Math.max(2, d.ttl) * 1000);
        }, function () { setTimeout(tick, 5000); });
    }
    window.addEventListener('load', function () { draw(qr.dataset.url); tick(); });
})();
