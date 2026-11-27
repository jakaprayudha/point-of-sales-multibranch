/* Form Sales Order: cari barang, isi jumlah, uang muka. Server memilih roll dan mereservasi stok. */
(function () {
    'use strict';
    var root = document.getElementById('order-form');
    if (!root) return;
    var $ = function (id) { return document.getElementById(id); };
    var csrf = root.dataset.csrf;
    var lenDec = parseInt(root.dataset.lengthDecimals, 10) || 3;
    var defaultUom = root.dataset.defaultUom === 'yd' ? 'yd' : 'm';
    var lines = [];
    var results = [];
    var timer = null, seq = 0;

    function money(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    /** "2,75" -> 2750 (per seribu), null bila tidak valid. */
    function milli(text, decimals) {
        text = String(text).trim().replace(',', '.');
        var re = new RegExp('^\\d{1,6}' + (decimals > 0 ? '(\\.\\d{1,' + decimals + '})?' : '') + '$');
        if (!re.test(text)) return null;
        var p = text.split('.');
        return parseInt(p[0], 10) * 1000 + parseInt((p[1] || '').padEnd(3, '0'), 10);
    }
    function lineTotal(l) {
        if (l.mode !== 'length') {
            var pcs = milli(l.qty, 0);
            return pcs === null ? null : (pcs / 1000) * l.price;
        }
        var m = milli(l.qty, l.uom === 'yd' ? Math.min(2, lenDec) : lenDec);
        if (m === null) return null;
        var mm = l.uom === 'yd' ? Math.floor((m * 9144 + 5000) / 10000) : m;
        return Math.floor((l.price * mm + 500) / 1000);
    }

    function search(text) {
        var my = ++seq;
        if (!text.trim()) { $('of-results').hidden = true; return; }
        fetch('/app/sales/pos/search?q=' + encodeURIComponent(text), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (my !== seq) return;
                results = d.results || [];
                $('of-results').innerHTML = results.length ? results.map(function (r, i) {
                    var isLen = r.sell_mode === 'length';
                    var stock = isLen ? Number(r.stock).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' m' : Number(r.stock).toLocaleString('id-ID') + ' pcs';
                    return '<button type="button" class="pos-result" data-i="' + i + '"><span class="sw" style="background:' + esc(r.color_hex || '#ccc') + '"></span>' +
                        '<span><b>' + esc(r.label) + '</b><small class="mono">' + esc(r.sku) + '</small></span>' +
                        '<span class="pos-result-side"><b>' + money(Math.round(r.price)) + '<small>/' + (isLen ? 'm' : 'pcs') + '</small></b><small>Tersedia ' + stock + '</small></span></button>';
                }).join('') : '<p class="muted pos-noresult">Barang tidak ditemukan.</p>';
                $('of-results').hidden = false;
            });
    }
    $('of-q').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { search($('of-q').value); }, 200); });
    $('of-q').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); search($('of-q').value); } });
    $('of-results').addEventListener('click', function (ev) {
        var b = ev.target.closest('.pos-result');
        if (!b) return;
        var r = results[+b.dataset.i];
        lines.push({ variant_id: r.id, label: r.label, sku: r.sku, mode: r.sell_mode, uom: r.sell_mode === 'length' ? defaultUom : 'pcs',
            qty: '1', price: Math.round(r.price), stock: r.stock });
        $('of-results').hidden = true;
        $('of-q').value = '';
        render();
        if (customer) reprice();
        var inputs = document.querySelectorAll('#of-lines input[data-qty]');
        if (inputs.length) { inputs[inputs.length - 1].focus(); inputs[inputs.length - 1].select(); }
    });

    function render() {
        var body = $('of-lines');
        if (!lines.length) {
            body.innerHTML = '<tr class="of-empty"><td colspan="5" class="muted">Belum ada barang. Cari dan klik barang untuk menambahkan.</td></tr>';
        } else {
            body.innerHTML = lines.map(function (l, i) {
                var uom = l.mode === 'length'
                    ? '<select data-uom="' + i + '" aria-label="Satuan"><option value="m"' + (l.uom === 'm' ? ' selected' : '') + '>m</option><option value="yd"' + (l.uom === 'yd' ? ' selected' : '') + '>yd</option></select>'
                    : '<span class="muted">pcs</span>';
                return '<tr><td><b>' + esc(l.label) + '</b><small class="mono">' + esc(l.sku) + '</small></td>' +
                    '<td><span class="qty-cell"><input data-qty="' + i + '" inputmode="decimal" value="' + esc(l.qty) + '" aria-label="Jumlah ' + esc(l.label) + '">' + uom + '</span></td>' +
                    '<td class="num nowrap">' + money(l.price) + '<small>/' + (l.mode === 'length' ? 'm' : 'pcs') + '</small></td>' +
                    '<td class="num nowrap" data-total="' + i + '"></td>' +
                    '<td class="actions-cell"><button type="button" class="icon-btn sm danger" data-remove="' + i + '" aria-label="Hapus ' + esc(l.label) + '">×</button></td></tr>';
            }).join('');
        }
        totals();
    }
    function totals() {
        var sum = 0, bad = false;
        lines.forEach(function (l, i) {
            var t = lineTotal(l), cell = document.querySelector('[data-total="' + i + '"]');
            if (t === null) { bad = true; if (cell) cell.innerHTML = '<span class="warn-text">Jumlah tidak valid</span>'; return; }
            sum += t;
            if (cell) cell.innerHTML = '<b>' + money(t) + '</b>';
        });
        $('of-total').textContent = money(sum);
        return { sum: sum, bad: bad };
    }
    $('of-lines').addEventListener('input', function (ev) {
        if (ev.target.dataset.qty !== undefined) { lines[+ev.target.dataset.qty].qty = ev.target.value; totals(); }
    });
    $('of-lines').addEventListener('change', function (ev) {
        if (ev.target.dataset.uom !== undefined) { lines[+ev.target.dataset.uom].uom = ev.target.value; totals(); }
    });
    $('of-lines').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-remove]');
        if (b) { lines.splice(+b.dataset.remove, 1); render(); }
    });

    // Pelanggan terdaftar: harga kelompok diambil dari pricing engine (sama dengan POS dan server).
    var customer = null, custTimer = null, custResults = [];
    function tierPrice(tiers, milli) {
        var best = null;
        (tiers || []).forEach(function (t) { if (t.min <= milli && (best === null || t.price < best.price)) best = t; });
        return best;
    }
    function reprice() {
        var q = customer && customer.group_id ? '?group=' + customer.group_id : '';
        Promise.all(lines.map(function (l) {
            return fetch('/app/sales/pos/variant/' + l.variant_id + q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); }).then(function (d) { if (d.variant) { l.tiers = d.variant.tiers; l.base = Math.round(d.variant.price); } });
        })).then(function () { lines.forEach(applyTier); render(); });
    }
    function applyTier(l) {
        if (!l.tiers) return;
        var milli = Math.round(parseFloat(String(l.qty).replace(',', '.')) * 1000) || 0;
        var t = tierPrice(l.tiers, milli);
        l.price = t ? t.price : (l.base || l.price);
    }
    var custInput = $('of-cust'), custList = $('of-cust-results');
    custInput.addEventListener('input', function () {
        clearTimeout(custTimer);
        var text = custInput.value.trim();
        if (text.length < 2) { custList.hidden = true; return; }
        custTimer = setTimeout(function () {
            fetch('/app/sales/pos/customers?q=' + encodeURIComponent(text), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (r) { return r.json(); }).then(function (d) {
                    custResults = d.results || [];
                    custList.innerHTML = custResults.length ? custResults.map(function (c, i) {
                        return '<button type="button" role="option" data-c="' + i + '"><b>' + esc(c.name) + '</b><small>' + esc([c.code, c.phone, c.group].filter(Boolean).join(' · ')) + '</small></button>';
                    }).join('') : '<p class="muted">Tidak ditemukan.</p>';
                    custList.hidden = false;
                });
        }, 250);
    });
    custList.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-c]');
        if (!b) return;
        setCustomer(custResults[+b.dataset.c]);
    });
    function setCustomer(c) {
        customer = c;
        custList.hidden = true;
        custInput.hidden = !!c;
        $('of-cust-chip').hidden = !c;
        if (c) {
            $('of-name').value = c.name;
            if (c.phone) $('of-phone').value = c.phone;
            $('of-cust-chip').innerHTML = '<span><b>' + esc(c.name) + '</b><small>' + esc([c.code, c.type, c.group].filter(Boolean).join(' · ')) + '</small></span>' +
                '<button type="button" class="icon-btn sm" id="of-cust-clear" aria-label="Ganti pelanggan">×</button>';
            $('of-cust-clear').addEventListener('click', function () { setCustomer(null); custInput.value = ''; custInput.focus(); });
        }
        reprice();
    }
    $('of-lines').addEventListener('input', function (ev) {
        if (ev.target.dataset.qty !== undefined) { var l = lines[+ev.target.dataset.qty]; applyTier(l); }
    });

    function fail(msg) { var e = $('of-error'); e.textContent = msg; e.hidden = !msg; }
    $('of-save').addEventListener('click', function () {
        var t = totals();
        if (!$('of-name').value.trim()) { fail('Isi nama pelanggan.'); $('of-name').focus(); return; }
        if (!lines.length) { fail('Tambahkan minimal satu barang.'); return; }
        if (t.bad) { fail('Periksa jumlah barang.'); return; }
        var dp = parseInt(String($('of-dp').value).replace(/\D/g, ''), 10) || 0;
        if (dp > t.sum) { fail('Uang muka tidak boleh melebihi total pesanan.'); return; }
        if (dp > 0 && root.dataset.shift !== '1') { fail('Buka shift kasir terlebih dahulu untuk menerima uang muka.'); return; }
        fail('');
        var btn = $('of-save');
        btn.disabled = true;
        fetch('/app/sales/orders/new', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, Accept: 'application/json' },
            body: JSON.stringify({
                customer_id: customer ? customer.id : 0,
                customer_name: $('of-name').value, customer_phone: $('of-phone').value, due_date: $('of-due').value,
                note: $('of-note').value, dp_amount: String(dp), dp_method: $('of-dp-method').value,
                lines: lines.map(function (l) { return { variant_id: l.variant_id, uom: l.uom, qty: l.qty }; })
            })
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (d.ok) { location.href = d.url; return; }
            fail(d.error || 'Pesanan gagal disimpan.');
            btn.disabled = false;
        }).catch(function () { fail('Koneksi terputus. Coba lagi.'); btn.disabled = false; });
    });
    document.addEventListener('click', function (ev) {
        if (!$('of-results').contains(ev.target) && ev.target !== $('of-q')) $('of-results').hidden = true;
    });
})();
