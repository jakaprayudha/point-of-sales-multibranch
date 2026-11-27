/*
 * Scan dari ponsel (Fase 6): kamera untuk input bertanda data-scan, dan halaman hitung opname.
 * Kamera memakai BarcodeDetector (Chrome/Edge Android, Safari terbaru). Tanpa itu, input tetap
 * menerima scanner Bluetooth/USB (berperilaku seperti keyboard) atau ketik manual.
 */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var hasDetector = 'BarcodeDetector' in window && navigator.mediaDevices && navigator.mediaDevices.getUserMedia;

    // ------------------------------------------------------------ Kamera
    function openCamera(input) {
        var overlay = document.createElement('div');
        overlay.className = 'cam-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-label', 'Scan dengan kamera');
        overlay.innerHTML = '<video playsinline muted></video><div class="cam-frame" aria-hidden="true"></div>' +
            '<p class="cam-hint">Arahkan kamera ke barcode atau QR label</p><button type="button" class="btn btn-ghost cam-close">Tutup</button>';
        document.body.appendChild(overlay);
        var video = overlay.querySelector('video'), stream = null, stop = false;
        function close() {
            stop = true;
            if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
            overlay.remove();
            input.focus();
        }
        overlay.querySelector('.cam-close').addEventListener('click', close);
        var detector = new BarcodeDetector({ formats: ['code_128', 'ean_13', 'ean_8', 'qr_code', 'code_39', 'upc_a'] });
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) {
            stream = s;
            video.srcObject = s;
            return video.play();
        }).then(function tick() {
            if (stop) return;
            detector.detect(video).then(function (codes) {
                if (codes.length && codes[0].rawValue) {
                    if (navigator.vibrate) navigator.vibrate(60);
                    input.value = codes[0].rawValue.trim();
                    close();
                    input.dispatchEvent(new CustomEvent('scanned', { bubbles: true }));
                    var form = input.form;
                    if (form && input.hasAttribute('data-scan-submit')) form.requestSubmit ? form.requestSubmit() : form.submit();
                } else {
                    requestAnimationFrame(tick);
                }
            }).catch(function () { requestAnimationFrame(tick); });
        }).catch(function () {
            overlay.querySelector('.cam-hint').textContent = 'Kamera tidak dapat dibuka. Izinkan akses kamera (perlu HTTPS), atau pakai scanner/ketik kode.';
        });
    }
    document.querySelectorAll('input[data-scan]').forEach(function (input) {
        if (!hasDetector) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'icon-btn cam-btn';
        b.setAttribute('aria-label', 'Scan dengan kamera');
        b.innerHTML = '<svg viewBox="0 0 24 24" class="ico" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 12h10"/></svg>';
        b.addEventListener('click', function () { openCamera(input); });
        input.insertAdjacentElement('afterend', b);
    });

    // ------------------------------------------------------------ Hitung opname
    var app = $('count-app');
    if (!app || !$('scan-form')) return;
    var url = app.dataset.url, csrf = app.dataset.csrf, blind = app.dataset.blind === '1';
    var lines = JSON.parse($('count-lines').textContent), current = null;

    function post(body) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify(body)
        }).then(function (r) { return r.json().catch(function () { return { error: 'Respons server tidak valid.' }; }); })
          .catch(function () { return { error: 'Koneksi terputus. Coba lagi.' }; });
    }
    function err(msg) { var e = $('scan-error'); e.textContent = msg || ''; e.hidden = !msg; }
    function show(line) {
        current = line;
        err('');
        $('scan-card').hidden = false;
        $('sc-sw').style.background = line.color_hex || '#ccc';
        $('sc-label').textContent = line.label;
        $('sc-meta').textContent = [line.roll, line.sku].filter(Boolean).join(' · ');
        $('sc-system-row').hidden = blind || line.system === null;
        $('sc-system').textContent = line.system + ' ' + line.unit;
        $('sc-counted').textContent = line.counted === null ? 'Belum' : line.counted + ' ' + line.unit;
        $('sc-unit').textContent = line.unit;
        $('sc-qty-label').textContent = line.unit === 'm' ? 'Panjang fisik (m)' : 'Jumlah fisik (pcs)';
        $('sc-qty').value = line.counted_raw !== null ? String(+line.counted_raw).replace('.', ',') : '';
        $('sc-reason').value = line.reason || '';
        $('sc-same').hidden = blind || line.system_raw === null;
        $('sc-add').hidden = line.unit !== 'pcs' || line.counted_raw === null;
        $('sc-msg').textContent = '';
        $('sc-qty').focus();
        $('sc-qty').select();
    }
    function save(mode, qty) {
        if (!current) return;
        qty = qty !== undefined ? qty : $('sc-qty').value;
        if (String(qty).trim() === '') { $('sc-msg').textContent = 'Isi hasil hitung.'; return; }
        post({ line_id: current.id, qty: String(qty), mode: mode, reason: $('sc-reason').value }).then(function (d) {
            if (d.error) { err(d.error); return; }
            current = d.line;
            lines = lines.map(function (l) { return l.id === d.line.id ? d.line : l; });
            $('sc-counted').textContent = d.line.counted + ' ' + d.line.unit;
            var diff = d.line.system_raw !== null && d.line.counted_raw !== null && parseFloat(d.line.counted_raw) !== parseFloat(d.line.system_raw);
            $('sc-msg').textContent = 'Tersimpan: ' + d.line.counted + ' ' + d.line.unit + (diff && !blind ? ' · ada selisih, isi alasan' : '');
            $('sc-msg').className = 'scan-msg ' + (diff && !blind ? 'warn-text' : 'ok-text');
            $('count-progress').textContent = d.progress.counted + '/' + d.progress.total;
            $('count-bar').style.width = Math.round(d.progress.counted / d.progress.total * 100) + '%';
            var li = document.querySelector('#left-list [data-line="' + d.line.id + '"]');
            if (li) li.remove();
            $('left-count').textContent = document.querySelectorAll('#left-list li').length;
            if (navigator.vibrate) navigator.vibrate(30);
            if (!diff || blind) { $('scan-code').value = ''; $('scan-code').focus(); }
        });
    }
    $('scan-form').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var code = $('scan-code').value.trim();
        var qm = /\/app\/scan\/([A-Za-z0-9_.%-]+)/.exec(code);
        if (qm) { code = decodeURIComponent(qm[1]); $('scan-code').value = code; }
        if (!code) return;
        post({ code: code }).then(function (d) {
            if (d.error) { err(d.error); $('scan-card').hidden = true; $('scan-code').select(); return; }
            show(d.line);
        });
    });
    $('scan-code').addEventListener('scanned', function () { $('scan-form').requestSubmit(); });
    $('sc-save').addEventListener('click', function () { save('set'); });
    $('sc-add').addEventListener('click', function () { save('add'); });
    $('sc-same').addEventListener('click', function () { save('set', current.system_raw); });
    $('sc-qty').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); save('set'); } });
    $('left-list').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-pick]');
        if (!b) return;
        var line = lines.filter(function (l) { return l.id === +b.dataset.pick; })[0];
        if (line) { show(line); window.scrollTo({ top: 0, behavior: 'smooth' }); }
    });
})();
