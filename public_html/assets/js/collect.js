/* Click & collect: gambar QRIS dari payload di halaman status pesanan. */
(function () {
    'use strict';
    var box = document.getElementById('collect-qr');
    if (box && window.JoinnerQR && box.dataset.qr) box.innerHTML = JoinnerQR.svg(box.dataset.qr, { ecc: 'M', scale: 6 });
})();
