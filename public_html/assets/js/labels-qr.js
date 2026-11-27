/* Label QR: gambar kode QR untuk setiap [data-qr] (tautan /app/scan/{kode}). */
document.querySelectorAll('[data-qr]').forEach(function (el) {
    if (window.JoinnerQR) el.innerHTML = JoinnerQR.svg(el.getAttribute('data-qr'), { ecc: 'M', scale: 4, border: 2, label: '' });
});
