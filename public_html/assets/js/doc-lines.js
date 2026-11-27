/*
 * Editor baris dokumen (transfer, PR, PO, penerimaan, price list): cari barang, tambah baris dari template, hapus baris,
 * dan hitung total PO. Server tetap memvalidasi dan menghitung ulang semua angka.
 */
(function () {
    'use strict';
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    function num(v) { var n = parseFloat(String(v || '').replace(/\./g, '').replace(',', '.')); return isNaN(n) ? 0 : n; }
    function dec(v) { var n = parseFloat(String(v || '').replace(',', '.')); return isNaN(n) ? 0 : n; }

    document.querySelectorAll('[data-doc-lines]').forEach(function (box) {
        var input = box.querySelector('[data-line-search]');
        var list = box.querySelector('[data-line-results]');
        var rows = box.querySelector('[data-line-rows]');
        var tpl = box.querySelector('template[data-line-template]');
        var empty = box.querySelector('[data-line-empty]');
        var next = 1000 + rows.querySelectorAll('tr').length;
        var timer = null, results = [];

        function sync() {
            if (empty) empty.hidden = rows.querySelectorAll('tr').length > 0;
            if (box.dataset.mode === 'po') totals();
        }
        function add(vals) {
            vals.i = String(next++);
            var html = tpl.innerHTML.replace(/__([a-z_]+)__/g, function (m, k) { return esc(vals[k] != null ? vals[k] : ''); });
            rows.insertAdjacentHTML('beforeend', html);
            var tr = rows.lastElementChild;
            tr.querySelectorAll('[data-only]').forEach(function (el) { if (el.dataset.only !== vals.mode) el.remove(); });
            var first = tr.querySelector('input:not([type=hidden]), textarea');
            if (first) first.focus();
            sync();
        }
        if (input) {
            input.addEventListener('input', function () {
                clearTimeout(timer);
                var q = input.value.trim();
                if (q.length < 2) { list.hidden = true; return; }
                timer = setTimeout(function () {
                    fetch('/app/api/variants?q=' + encodeURIComponent(q) + (box.dataset.branch ? '&branch=' + box.dataset.branch : ''), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                        .then(function (r) { return r.json(); })
                        .then(function (d) {
                            results = d.results || [];
                            list.innerHTML = results.length ? results.map(function (r, i) {
                                return '<button type="button" data-r="' + i + '"><span class="sw" style="background:' + esc(r.color_hex || '#ccc') + '"></span><span><b>' + esc(r.label) + '</b><small class="mono">' + esc(r.sku) +
                                    (r.stock ? ' · stok ' + esc(r.stock) : '') + '</small></span></button>';
                            }).join('') : '<p class="muted">Barang tidak ditemukan.</p>';
                            list.hidden = false;
                        });
                }, 220);
            });
            input.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    if (results.length === 1) pick(0);
                }
                if (ev.key === 'Escape') list.hidden = true;
            });
            list.addEventListener('click', function (ev) {
                var b = ev.target.closest('[data-r]');
                if (b) pick(+b.dataset.r);
            });
            document.addEventListener('click', function (ev) { if (!list.contains(ev.target) && ev.target !== input) list.hidden = true; });
        }
        function pick(i) {
            var r = results[i];
            var exists = rows.querySelector('input[data-variant][value="' + r.id + '"]');
            if (exists && box.dataset.mode !== 'price') {
                exists.closest('tr').classList.add('flash');
                setTimeout(function () { exists.closest('tr').classList.remove('flash'); }, 900);
            } else {
                add({ vid: r.id, target: 'v' + r.id, label: r.label, sku: r.sku, unit: r.unit, mode: r.mode, cost: r.cost || '', price: money(r.price), hex: r.color_hex || '#ccc' });
            }
            input.value = '';
            list.hidden = true;
            input.focus();
        }
        // Diskon kategori (price list).
        var catBtn = box.querySelector('[data-add-cat]');
        if (catBtn) {
            catBtn.addEventListener('click', function () {
                var sel = box.querySelector('[data-cat-select]');
                if (!sel.value) return;
                add({ vid: '', target: 'c' + sel.value, label: 'Kategori: ' + sel.options[sel.selectedIndex].text.trim(), sku: '', unit: '', mode: 'category', cost: '', price: '', hex: 'transparent' });
                sel.value = '';
            });
        }
        rows.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-remove-line]');
            if (b) { b.closest('tr').remove(); sync(); }
        });
        rows.addEventListener('input', function () { if (box.dataset.mode === 'po') totals(); });
        var taxInput = document.querySelector('[data-po-tax]');
        if (taxInput) taxInput.addEventListener('input', totals);

        function totals() {
            var sub = 0;
            rows.querySelectorAll('tr').forEach(function (tr) {
                var q = dec(tr.querySelector('[data-qty]') && tr.querySelector('[data-qty]').value);
                var c = num(tr.querySelector('[data-cost]') && tr.querySelector('[data-cost]').value);
                var d = dec(tr.querySelector('[data-disc]') && tr.querySelector('[data-disc]').value);
                var t = Math.round(q * c * (100 - d) / 100);
                var out = tr.querySelector('[data-line-total]');
                if (out) out.textContent = money(t);
                sub += t;
            });
            var tax = Math.round(sub * dec(taxInput ? taxInput.value : 0) / 100);
            var set = function (sel, v) { var el = document.querySelector(sel); if (el) el.textContent = money(v); };
            set('[data-po-subtotal]', sub);
            set('[data-po-taxamt]', tax);
            set('[data-po-total]', sub + tax);
        }
        sync();
    });
})();
