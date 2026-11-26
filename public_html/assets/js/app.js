(function () {
    'use strict';

    // Tampilkan / sembunyikan password.
    var eye = '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
    var eyeOff = '<path d="M3 3l18 18M10.6 5.1A10.7 10.7 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-3.1 4M6.6 6.6A17 17 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/>';
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentNode.querySelector('input');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', String(show));
            btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
            btn.querySelector('svg').innerHTML = show ? eyeOff : eye;
        });
    });

    // Indikator kekuatan password (hanya petunjuk; validasi tetap di server).
    document.querySelectorAll('[data-strength]').forEach(function (input) {
        var meter = input.closest('.field').nextElementSibling;
        if (!meter || !meter.classList.contains('strength')) return;
        var bar = meter.querySelector('i');
        var label = meter.querySelector('span');
        input.addEventListener('input', function () {
            var v = input.value;
            var score = 0;
            if (v.length >= 10) score++;
            if (v.length >= 14) score++;
            if (/[a-z]/.test(v) && /[A-Z]/.test(v)) score++;
            if (/\d/.test(v)) score++;
            if (/[^A-Za-z0-9]/.test(v)) score++;
            var levels = [
                ['0%', '', ''],
                ['25%', '#B91C1C', 'Lemah'],
                ['50%', '#B45309', 'Cukup'],
                ['75%', '#0E8C8C', 'Kuat'],
                ['100%', '#15803D', 'Sangat kuat']
            ];
            var lv = v === '' ? levels[0] : (v.length < 10 ? levels[1] : levels[Math.min(4, Math.max(1, score - 1))]);
            bar.style.setProperty('--w', lv[0]);
            bar.style.setProperty('--c', lv[1]);
            label.textContent = lv[2];
        });
    });

    // Cegah kirim ganda dan tampilkan pesan bila kolom wajib kosong.
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.hasAttribute('data-validate')) {
                var firstEmpty = Array.prototype.find.call(form.querySelectorAll('[required]'), function (el) { return el.value.trim() === ''; });
                if (firstEmpty) {
                    ev.preventDefault();
                    var field = firstEmpty.closest('.field');
                    if (field && !field.querySelector('.error')) {
                        var p = document.createElement('p');
                        p.className = 'error';
                        p.id = firstEmpty.id + '-error';
                        p.textContent = 'Kolom ini wajib diisi.';
                        field.appendChild(p);
                        firstEmpty.setAttribute('aria-invalid', 'true');
                        firstEmpty.setAttribute('aria-describedby', ((firstEmpty.getAttribute('aria-describedby') || '') + ' ' + p.id).trim());
                    }
                    firstEmpty.focus();
                    return;
                }
            }
            var btn = form.querySelector('[type=submit]');
            if (btn) btn.disabled = true;
        });
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('[type=submit]').forEach(function (b) { b.disabled = false; });
    });
    var invalid = document.querySelector('[aria-invalid="true"]');
    if (invalid) invalid.focus();

    // Sidebar mobile.
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.querySelector('.sidebar-backdrop');
    var openBtn = document.querySelector('[data-sidebar-open]');
    function setSidebar(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('open', open);
        backdrop.classList.toggle('open', open);
        if (openBtn) openBtn.setAttribute('aria-expanded', String(open));
        if (open) sidebar.querySelector('a, button').focus();
        else if (openBtn) openBtn.focus();
    }
    if (openBtn) openBtn.addEventListener('click', function () { setSidebar(true); });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
        el.addEventListener('click', function () { setSidebar(false); });
    });

    // Tutup menu pengguna saat klik di luar atau tekan Escape.
    var usermenu = document.querySelector('.usermenu');
    document.addEventListener('click', function (ev) {
        if (usermenu && usermenu.open && !usermenu.contains(ev.target)) usermenu.open = false;
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        if (usermenu && usermenu.open) { usermenu.open = false; usermenu.querySelector('summary').focus(); }
        if (sidebar && sidebar.classList.contains('open')) setSidebar(false);
    });
})();
