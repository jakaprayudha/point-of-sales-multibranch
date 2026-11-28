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

    // Konfirmasi sebelum aksi penting (nonaktifkan, kirim reset).
    // Tombol submit dengan konfirmasi sendiri (beberapa aksi dalam satu form).
    document.querySelectorAll('button[data-confirm]').forEach(function (btn) {
        btn.addEventListener('click', function (ev) {
            if (!window.confirm(btn.getAttribute('data-confirm'))) ev.preventDefault();
        });
    });
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                ev.preventDefault();
                ev.stopImmediatePropagation();
            }
        }, true);
    });

    // Kirim struk lewat WhatsApp: nomor lokal 08… diubah ke 628….
    var waPhone = document.getElementById('wa-phone'), waSend = document.getElementById('wa-send');
    if (waPhone && waSend) {
        var waUpdate = function () {
            var d = waPhone.value.replace(/\D/g, '');
            if (d.charAt(0) === '0') d = '62' + d.slice(1);
            waSend.href = 'https://wa.me/' + d + '?text=' + encodeURIComponent(waSend.dataset.text);
        };
        waPhone.addEventListener('input', waUpdate);
        waUpdate();
    }

    // Tombol salin (kunci API).
    document.querySelectorAll('[data-copy]').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = document.querySelector(b.getAttribute('data-copy'));
            if (!el || !navigator.clipboard) return;
            navigator.clipboard.writeText((el.innerText || el.textContent).trim()).then(function () { b.textContent = 'Tersalin'; });
        });
    });

    // Tab laporan aktif digulir ke dalam layar (mobile).
    var activeTab = document.querySelector('.report-tabs [aria-current]');
    if (activeTab) activeTab.scrollIntoView({ block: 'nearest', inline: 'center' });

    // Filter laporan: memilih preset periode mengisi tanggal; mengubah tanggal menghapus preset.
    document.querySelectorAll('[data-range-select]').forEach(function (sel) {
        var form = sel.form;
        sel.addEventListener('change', function () { if (sel.value) form.submit(); });
        form.querySelectorAll('[data-range-date]').forEach(function (d) {
            d.addEventListener('change', function () { sel.value = ''; });
        });
    });

    // Link "Buka gudang baru" memilih jenis lokasi yang sesuai di form.
    document.querySelectorAll('[data-pick-type]').forEach(function (link) {
        link.addEventListener('click', function () {
            var radio = document.querySelector('input[name="type"][value="' + link.getAttribute('data-pick-type') + '"]');
            if (radio) radio.checked = true;
        });
    });

    // Tombol "Semua" mengisi jumlah maksimum ke input di sebelahnya.
    document.querySelectorAll('[data-fill]').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = b.parentNode.querySelector('input');
            input.value = b.getAttribute('data-fill');
            input.focus();
        });
    });

    // Kotak centang "pilih semua" dalam tabel.
    document.querySelectorAll('[data-check-all]').forEach(function (all) {
        all.addEventListener('change', function () {
            all.closest('table').querySelectorAll('tbody input[type=checkbox]').forEach(function (c) { c.checked = all.checked; });
        });
    });

    // Filter dropdown langsung diterapkan saat dipilih.
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // Buat password acak yang memenuhi aturan (huruf besar, kecil, angka, simbol).
    document.querySelectorAll('[data-generate-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-generate-password'));
            var sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '#@%+=!'];
            var all = sets.join('');
            var rand = function (n) { var a = new Uint32Array(1); window.crypto.getRandomValues(a); return a[0] % n; };
            var chars = sets.map(function (set) { return set[rand(set.length)]; });
            while (chars.length < 14) chars.push(all[rand(all.length)]);
            for (var i = chars.length - 1; i > 0; i--) { var j = rand(i + 1); var t = chars[i]; chars[i] = chars[j]; chars[j] = t; }
            input.value = chars.join('');
            input.type = 'text';
            var toggle = input.parentNode.querySelector('[data-toggle-password]');
            if (toggle) { toggle.setAttribute('aria-pressed', 'true'); toggle.setAttribute('aria-label', 'Sembunyikan password'); toggle.querySelector('svg').innerHTML = eyeOff; }
            input.focus();
            input.select();
        });
    });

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

    // Tutup menu dropdown (pengguna, pilih cabang) saat klik di luar atau tekan Escape.
    var dropdowns = document.querySelectorAll('details.usermenu, details.branch-switch, details.helpmenu');
    document.addEventListener('click', function (ev) {
        dropdowns.forEach(function (d) { if (d.open && !d.contains(ev.target)) d.open = false; });
    });
    dropdowns.forEach(function (d) {
        d.addEventListener('toggle', function () {
            if (d.open) dropdowns.forEach(function (o) { if (o !== d) o.open = false; });
        });
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        dropdowns.forEach(function (d) { if (d.open) { d.open = false; d.querySelector('summary').focus(); } });
        if (sidebar && sidebar.classList.contains('open')) setSidebar(false);
    });
})();

/* Users & Roles dan System Settings. */
(function () {
    'use strict';
    // Peran cakupan perusahaan tidak memakai penugasan lokasi.
    var role = document.querySelector('[data-role-select]');
    if (role) {
        var sync = function () {
            var opt = role.options[role.selectedIndex];
            var loc = document.querySelector('[data-locations]');
            if (loc) loc.hidden = !!opt && opt.dataset.scope === 'company';
            var desc = document.querySelector('[data-role-desc]');
            if (desc && opt && opt.value) desc.textContent = opt.dataset.desc || '';
        };
        role.addEventListener('change', sync);
    }
    // Matriks hak akses: "Akses penuh grup" mengunci pilihan per menu.
    document.querySelectorAll('[data-group-all]').forEach(function (box) {
        box.addEventListener('change', function () {
            box.closest('tbody').querySelectorAll('input[type=radio]').forEach(function (r) {
                r.disabled = box.checked;
                if (box.checked && r.value === 'manage') r.checked = true;
            });
        });
    });
    // Contoh nomor dokumen mengikuti awalan yang diketik.
    document.querySelectorAll('[data-prefix-sample]').forEach(function (input) {
        input.addEventListener('input', function () {
            var el = document.querySelector('[data-sample="' + input.dataset.prefixSample + '"]');
            if (!el) return;
            var rest = el.textContent.split('/').slice(1).join('/');
            el.textContent = (input.value.toUpperCase() || input.dataset.prefixSample) + '/' + rest;
        });
    });

    // ------------------------------------------------------------ PWA: service worker aplikasi, tombol pasang, status koneksi.
    if ('serviceWorker' in navigator && location.pathname.indexOf('/app') === 0 && location.pathname.indexOf('/app/sales/') !== 0) {
        window.addEventListener('load', function () { navigator.serviceWorker.register('/app/sw.js', { scope: '/app/' }).catch(function () {}); });
    }
    var installBtn = document.getElementById('pwa-install'), deferred = null;
    window.addEventListener('beforeinstallprompt', function (ev) {
        ev.preventDefault();
        deferred = ev;
        if (installBtn) installBtn.hidden = false;
    });
    if (installBtn) installBtn.addEventListener('click', function () {
        if (!deferred) return;
        deferred.prompt();
        deferred.userChoice.finally(function () { deferred = null; installBtn.hidden = true; });
    });
    window.addEventListener('appinstalled', function () { if (installBtn) installBtn.hidden = true; });
    var pill = document.getElementById('net-pill');
    function net() { if (pill) pill.hidden = navigator.onLine; }
    window.addEventListener('online', net);
    window.addEventListener('offline', net);
    net();
    document.querySelectorAll('[data-reload]').forEach(function (a) { a.addEventListener('click', function (ev) { ev.preventDefault(); location.reload(); }); });

    // Tutup shift: hitung per pecahan mengisi "uang tunai yang dihitung".
    document.querySelectorAll('[data-denoms]').forEach(function (box) {
        var form = box.closest('form'), target = form && form.querySelector('[name=closing_cash]'), out = box.querySelector('[data-denom-total]');
        function sum() {
            var total = 0;
            box.querySelectorAll('[data-denom]').forEach(function (i) { total += (parseInt(i.value, 10) || 0) * parseInt(i.dataset.denom, 10); });
            if (out) out.textContent = 'Rp ' + total.toLocaleString('id-ID');
            if (target && total > 0) target.value = String(total);
        }
        box.addEventListener('input', sum);
        sum();
    });

    // Tur terpandu: langkah dari <script type="application/json" id="tour-data">; elemen yang tidak tampil dilewati.
    var tourData = document.getElementById('tour-data');
    if (tourData) {
        var tour = JSON.parse(tourData.textContent);
        var box = null, idx = 0, current = null;
        var visible = function (el) { return el && el.offsetParent !== null && !el.closest('[hidden]'); };
        var steps = function () { return tour.steps.filter(function (s) { return visible(document.querySelector(s[0])); }); };
        var end = function () {
            if (current) current.classList.remove('tour-target');
            if (box) box.remove();
            box = null; current = null;
            try { localStorage.setItem('tour:' + tour.key, '1'); } catch (e) {}
            document.removeEventListener('keydown', onKey);
        };
        var onKey = function (e) { if (e.key === 'Escape') end(); };
        var show = function (i) {
            var list = steps();
            if (!list.length || i >= list.length) { end(); return; }
            idx = Math.max(0, i);
            var s = list[idx];
            if (current) current.classList.remove('tour-target');
            current = document.querySelector(s[0]);
            current.classList.add('tour-target');
            current.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (!box) {
                box = document.createElement('div');
                box.className = 'tour-box';
                box.setAttribute('role', 'dialog');
                box.setAttribute('aria-live', 'polite');
                document.body.appendChild(box);
                document.addEventListener('keydown', onKey);
            }
            box.innerHTML = '';
            var h = document.createElement('b'); h.textContent = s[1];
            var p = document.createElement('p'); p.textContent = s[2];
            var nav = document.createElement('div'); nav.className = 'tour-nav';
            var count = document.createElement('small'); count.textContent = (idx + 1) + ' / ' + list.length;
            var mk = function (label, cls, fn) { var b = document.createElement('button'); b.type = 'button'; b.className = 'btn btn-sm ' + cls; b.textContent = label; b.addEventListener('click', fn); return b; };
            nav.appendChild(count);
            nav.appendChild(mk('Tutup', 'btn-ghost', end));
            if (idx > 0) nav.appendChild(mk('Kembali', 'btn-ghost', function () { show(idx - 1); }));
            nav.appendChild(mk(idx === list.length - 1 ? 'Selesai' : 'Lanjut', 'btn-primary', function () { show(idx + 1); }));
            box.appendChild(h); box.appendChild(p); box.appendChild(nav);
            var r = current.getBoundingClientRect();
            var top = r.bottom + 10 + window.scrollY;
            if (r.bottom + 180 > window.innerHeight) top = Math.max(window.scrollY + 10, r.top + window.scrollY - box.offsetHeight - 10);
            box.style.top = top + 'px';
            box.style.left = Math.max(10, Math.min(r.left + window.scrollX, window.innerWidth - box.offsetWidth - 10)) + 'px';
            nav.lastChild.focus();
        };
        document.querySelectorAll('[data-tour-start]').forEach(function (b) {
            // Elemen tur belum tampil (misalnya POS sebelum shift dibuka): tombol disembunyikan.
            if (!steps().length) { b.hidden = true; return; }
            b.addEventListener('click', function () {
                var d = b.closest('details'); if (d) d.open = false;
                show(0);
            });
        });
        if (/[?&]tour=1\b/.test(location.search)) setTimeout(function () { show(0); }, 300);
    }
})();
