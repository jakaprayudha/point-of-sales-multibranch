/* Tombol halaman cetak (tanpa handler inline agar lolos Content-Security-Policy). */
document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-print],[data-close]');
    if (!t) return;
    e.preventDefault();
    if (t.hasAttribute('data-print')) window.print(); else window.close();
});
