/*
 * POS Joinner POS.
 * Panjang dihitung dalam milimeter (bilangan bulat) dan uang dalam rupiah (bilangan bulat),
 * dengan pembulatan yang sama seperti server. Server tetap menghitung ulang semua harga dan stok.
 */
(function () {
    'use strict';
    var root = document.getElementById('pos');
    if (!root) return;

    var csrf = root.dataset.csrf;
    var methods = JSON.parse(root.dataset.methods);
    var discountLimit = parseInt(root.dataset.discountLimit, 10) || 0;
    var lenDec = parseInt(root.dataset.lengthDecimals, 10) || 3;          // presisi panjang (System Settings)
    function decFor(uom) { return uom === 'yd' ? Math.min(2, lenDec) : lenDec; }
    // Pesanan yang sedang diproses: barangnya masuk keranjang (terkunci) dan uang muka dihitung sebagai sudah dibayar.
    var order = root.dataset.order ? JSON.parse(root.dataset.order) : null;
    var orderParam = order ? 'order=' + order.id : '';
    var $ = function (id) { return document.getElementById(id); };

    var state = {
        key: uuid(),
        variant: null,        // detail varian yang sedang dipilih
        rollId: null,         // roll sumber yang dipilih
        results: [],
        cart: [],
        usedRoll: {},         // roll_id -> mm yang sudah ada di keranjang
        usedUnit: {},         // variant_id -> pcs yang sudah ada di keranjang
        payments: [],         // [{method, amount}]
        busy: false
    };

    // ------------------------------------------------------------ Helper angka
    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        var b = new Uint8Array(16); crypto.getRandomValues(b);
        b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }
    /** "2,75" -> 2750 (per seribu). null bila tidak valid. */
    function parseMilli(text, decimals) {
        text = String(text).trim().replace(',', '.');
        var re = new RegExp('^\\d{1,6}' + (decimals > 0 ? '(\\.\\d{1,' + decimals + '})?' : '') + '$');
        if (!re.test(text)) return null;
        var parts = text.split('.');
        var frac = (parts[1] || '').padEnd(3, '0');
        return parseInt(parts[0], 10) * 1000 + parseInt(frac, 10);
    }
    function decimalStr(milli, decimals) {
        var whole = Math.floor(milli / 1000), frac = String(milli % 1000).padStart(3, '0');
        return whole + '.' + frac.slice(0, decimals);
    }
    function toRupiah(dec) { return Math.round(parseFloat(dec)); }
    function money(n) { return 'Rp ' + Number(n).toLocaleString('id-ID'); }
    function len(mm) {
        return (mm / 1000).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 3 }) + ' m';
    }
    /** Meter dalam milimeter dari input: meter langsung, yard x 0,9144 (dibulatkan setengah ke atas). */
    function baseMm(milli, uom) { return uom === 'yd' ? Math.floor((milli * 9144 + 5000) / 10000) : milli; }
    function lineTotal(price, mm) { return Math.floor((price * mm + 500) / 1000); }
    function moneyInput(el) { return parseInt(String(el.value).replace(/\D/g, ''), 10) || 0; }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function swatch(v) {
        return '<span class="sw" style="background:' + esc(v.color_hex || '#ccc') + '"></span>';
    }
    function api(url, body) {
        var opts = { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
        if (body) {
            opts.method = 'POST';
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = csrf;
            opts.body = JSON.stringify(body);
        }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return { error: 'Respons server tidak valid.' }; })
                .then(function (data) { data._status = r.status; return data; });
        });
    }

    // ------------------------------------------------------------ Pencarian
    var q = $('pos-q'), resultsEl = $('pos-results'), timer = null, searchSeq = 0;

    function search(text, autoPick) {
        var seq = ++searchSeq;
        if (text.trim() === '') { resultsEl.hidden = true; return Promise.resolve(); }
        return api('/app/sales/pos/search?q=' + encodeURIComponent(text) + (orderParam ? '&' + orderParam : '')).then(function (data) {
            if (seq !== searchSeq) return;
            if (data.error) { showError(data.error); return; }
            state.results = data.results || [];
            var exact = state.results.filter(function (r) {
                return r.scanned_roll_id || r.sku.toLowerCase() === text.trim().toLowerCase() || r.barcode === text.trim();
            });
            if (autoPick && (exact.length === 1 || state.results.length === 1)) {
                var pick = exact[0] || state.results[0];
                resultsEl.hidden = true;
                q.value = '';
                selectVariant(pick.id, pick.scanned_roll_id);
                return;
            }
            renderResults();
        });
    }
    function renderResults() {
        if (!state.results.length) {
            resultsEl.innerHTML = '<p class="muted pos-noresult">Barang tidak ditemukan.</p>';
            resultsEl.hidden = false;
            return;
        }
        resultsEl.innerHTML = state.results.map(function (r, i) {
            var stock = r.sell_mode === 'length'
                ? len(Math.round(parseFloat(r.stock) * 1000)) + ' · ' + r.roll_count + ' roll'
                : Number(r.stock).toLocaleString('id-ID') + ' pcs';
            var out = r.sell_mode === 'length' ? r.roll_count === 0 : parseFloat(r.stock) <= 0;
            return '<button type="button" class="pos-result" role="option" data-i="' + i + '">' + swatch(r) +
                '<span><b>' + esc(r.label) + '</b><small class="mono">' + esc(r.sku) + '</small></span>' +
                '<span class="pos-result-side"><b>' + money(toRupiah(r.price)) + '<small>/' + (r.sell_mode === 'length' ? 'm' : 'pcs') + '</small></b>' +
                '<small class="' + (out ? 'warn-text' : '') + '">' + (out ? 'Stok habis' : stock) + '</small></span></button>';
        }).join('');
        resultsEl.hidden = false;
    }
    q.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () { search(q.value, false); }, 200);
    });
    q.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); clearTimeout(timer); search(q.value, true); }
        if (ev.key === 'ArrowDown') {
            var first = resultsEl.querySelector('.pos-result');
            if (first) { ev.preventDefault(); first.focus(); }
        }
        if (ev.key === 'Escape') { resultsEl.hidden = true; }
    });
    resultsEl.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.pos-result');
        if (!btn) return;
        var r = state.results[+btn.dataset.i];
        resultsEl.hidden = true;
        q.value = '';
        selectVariant(r.id, r.scanned_roll_id);
    });
    resultsEl.addEventListener('keydown', function (ev) {
        var btns = Array.prototype.slice.call(resultsEl.querySelectorAll('.pos-result'));
        var i = btns.indexOf(document.activeElement);
        if (ev.key === 'ArrowDown' && i < btns.length - 1) { ev.preventDefault(); btns[i + 1].focus(); }
        if (ev.key === 'ArrowUp') { ev.preventDefault(); (i > 0 ? btns[i - 1] : q).focus(); }
        if (ev.key === 'Escape') { resultsEl.hidden = true; q.focus(); }
    });

    // ------------------------------------------------------------ Barang terpilih
    function selectVariant(id, rollId) {
        return api('/app/sales/pos/variant/' + id + (orderParam ? '?' + orderParam : '')).then(function (data) {
            if (data.error) { showError(data.error); return; }
            state.variant = data.variant;
            state.variant.priceInt = toRupiah(data.variant.price);
            state.rollId = rollId || null;
            renderItem();
            var qty = $('it-qty');
            qty.focus();
            qty.select();
        });
    }
    function rollLeft(r) {
        return Math.round(parseFloat(r.remaining) * 1000) - (state.usedRoll[r.id] || 0);
    }
    function renderItem() {
        var v = state.variant, isLen = v.sell_mode === 'length';
        $('pos-hint').hidden = true;
        $('pos-item').hidden = false;
        $('it-swatch').style.background = v.color_hex || '#ccc';
        $('it-name').textContent = v.label;
        $('it-meta').textContent = [v.sku, v.material, v.width_cm ? 'lebar ' + v.width_cm + ' cm' : null].filter(Boolean).join(' · ');
        $('it-price').innerHTML = money(v.priceInt) + '<small>/' + (isLen ? 'm' : 'pcs') + '</small>';

        $('it-variants').innerHTML = v.siblings.map(function (s) {
            return '<button type="button" class="pos-variant' + (s.id === v.id ? ' on' : '') + '" data-id="' + s.id + '" aria-pressed="' + (s.id === v.id) + '">' +
                swatch(s) + esc(s.color + (s.pattern ? ' · ' + s.pattern : '')) + '</button>';
        }).join('');
        $('it-variants-label').hidden = $('it-variants').hidden = v.siblings.length < 2;

        $('it-length').hidden = !isLen;
        $('it-uom').hidden = !isLen;
        $('it-qty-label').textContent = isLen ? 'Panjang' : 'Jumlah (pcs)';
        if (isLen) {
            var available = v.rolls.filter(function (r) { return rollLeft(r) > 0; });
            if (!state.rollId || !available.some(function (r) { return r.id === state.rollId; })) {
                state.rollId = available.length ? available[0].id : null;
            }
            $('it-rolls').innerHTML = v.rolls.length ? v.rolls.map(function (r) {
                var left = rollLeft(r), init = Math.round(parseFloat(r.initial) * 1000);
                var pct = Math.max(0, Math.round(left / init * 100));
                return '<label class="pos-roll' + (left <= 0 ? ' off' : '') + '">' +
                    '<input type="radio" name="roll" value="' + r.id + '"' + (r.id === state.rollId ? ' checked' : '') + (left <= 0 ? ' disabled' : '') + '>' +
                    '<span class="mono">' + esc(r.code) + '</span><b>' + len(left) + '</b>' +
                    '<span class="meter"><i style="width:' + pct + '%"></i></span>' +
                    '<small>' + esc(r.batch || '') + ' · awal ' + len(init) + '</small></label>';
            }).join('') : '<p class="muted">Tidak ada roll di cabang ini.</p>';
        }
        $('it-qty').value = '1';
        updateItem();
    }
    $('it-variants').addEventListener('click', function (ev) {
        var b = ev.target.closest('.pos-variant');
        if (b && +b.dataset.id !== state.variant.id) selectVariant(+b.dataset.id);
    });
    $('it-rolls').addEventListener('change', function (ev) {
        if (ev.target.name === 'roll') { state.rollId = +ev.target.value; updateItem(); }
    });
    $('it-uom').addEventListener('change', updateItem);
    $('it-qty').addEventListener('input', updateItem);
    $('it-qty').addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); addToCart(); }
    });
    document.querySelectorAll('.qty-step').forEach(function (b) {
        b.addEventListener('click', function () {
            var input = $('it-qty'), isLen = state.variant && state.variant.sell_mode === 'length';
            var milli = parseMilli(input.value, lenDec) || 0;
            var step = isLen ? 500 : 1000;   // 0,5 m atau 1 pcs
            milli = Math.max(step, milli + step * +b.dataset.step);
            input.value = isLen ? (milli / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 }) : String(milli / 1000);
            updateItem();
        });
    });
    $('it-whole').addEventListener('click', function () {
        var r = state.variant.rolls.filter(function (x) { return x.id === state.rollId; })[0];
        if (!r) return;
        document.querySelector('#it-uom input[value="m"]').checked = true;
        var unit = Math.pow(10, 3 - lenDec), whole = Math.floor(rollLeft(r) / unit) * unit;
        $('it-qty').value = (whole / 1000).toLocaleString('id-ID', { maximumFractionDigits: lenDec });
        updateItem();
    });

    /** Hitung baris yang sedang disiapkan. Mengembalikan objek baris, atau {error}. */
    function draftLine() {
        var v = state.variant;
        if (!v) return { error: '' };
        if (v.sell_mode !== 'length') {
            var pcsMilli = parseMilli($('it-qty').value, 0);
            if (!pcsMilli) return { error: 'Jumlah harus bilangan bulat.' };
            var pcs = pcsMilli / 1000, have = Math.floor(parseFloat(v.stock)) - (state.usedUnit[v.id] || 0);
            if (pcs > have) return { error: 'Stok tidak cukup: tersisa ' + have.toLocaleString('id-ID') + ' pcs.' };
            return { variant_id: v.id, label: v.label, sku: v.sku, sell_mode: 'unit', uom: 'pcs', qty: String(pcs), pcs: pcs,
                price: v.priceInt, total: v.priceInt * pcs, allocs: [], text: pcs + ' pcs × ' + money(v.priceInt) };
        }
        var uom = document.querySelector('#it-uom input:checked').value;
        var milli = parseMilli($('it-qty').value, decFor(uom));
        if (!milli) return { error: 'Panjang tidak valid, maksimal ' + decFor(uom) + ' desimal. Contoh: 2,75' };
        var mm = baseMm(milli, uom);
        // Alokasi: roll terpilih lebih dulu, sisanya dari roll lain (urutan terlama).
        var order = v.rolls.slice().sort(function (a, b) { return (b.id === state.rollId) - (a.id === state.rollId); });
        var need = mm, allocs = [];
        order.forEach(function (r) {
            var left = rollLeft(r);
            if (need <= 0 || left <= 0) return;
            var take = Math.min(left, need);
            allocs.push({ roll_id: r.id, code: r.code, mm: take });
            need -= take;
        });
        if (!state.rollId) return { error: 'Tidak ada roll tersedia untuk barang ini.' };
        if (need > 0) return { error: 'Stok tidak cukup: total sisa semua roll ' + len(mm - need) + '.' };
        var qtyText = decimalStr(milli, decFor(uom));
        var shown = (milli / 1000).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 3 }) + (uom === 'yd' ? ' yd' : ' m');
        return { variant_id: v.id, label: v.label, sku: v.sku, sell_mode: 'length', uom: uom, qty: qtyText, mm: mm,
            price: v.priceInt, total: lineTotal(v.priceInt, mm), allocs: allocs,
            text: shown + (uom === 'yd' ? ' (' + len(mm) + ')' : '') + ' × ' + money(v.priceInt) + '/m' };
    }
    function updateItem() {
        var d = draftLine(), alloc = $('it-alloc');
        alloc.classList.toggle('bad', !!d.error);
        if (d.error) {
            alloc.textContent = d.error;
            $('it-line-total').textContent = money(0);
            $('it-add').disabled = true;
            return;
        }
        alloc.textContent = d.sell_mode === 'length'
            ? (d.allocs.length > 1 ? 'Diambil dari ' + d.allocs.length + ' roll: ' : 'Diambil dari ') +
              d.allocs.map(function (a) { return a.code + ' ' + len(a.mm); }).join(' + ')
            : '';
        $('it-line-total').textContent = money(d.total);
        $('it-add').disabled = false;
    }
    $('it-add').addEventListener('click', addToCart);

    function addToCart() {
        var d = draftLine();
        if (d.error) { updateItem(); return; }
        d.key = Date.now() + Math.random();
        state.cart.push(d);
        d.allocs.forEach(function (a) { state.usedRoll[a.roll_id] = (state.usedRoll[a.roll_id] || 0) + a.mm; });
        if (d.sell_mode === 'unit') state.usedUnit[d.variant_id] = (state.usedUnit[d.variant_id] || 0) + d.pcs;
        renderCart();
        renderItem();
        q.focus();
    }

    // ------------------------------------------------------------ Keranjang & pembayaran
    function totals() {
        var subtotal = state.cart.reduce(function (s, l) { return s + l.total; }, 0);
        var discount = moneyInput($('discount'));
        var maxDiscount = Math.floor((subtotal * discountLimit + 50) / 100);
        var total = Math.max(0, subtotal - discount);
        var dp = order ? order.dp : 0;
        var paid = dp, cash = 0;
        state.payments.forEach(function (p) { paid += p.amount; if (p.method === 'cash') cash += p.amount; });
        return { subtotal: subtotal, discount: discount, maxDiscount: maxDiscount, total: total, paid: paid, cash: cash, dp: dp, change: paid - total };
    }
    function renderCart() {
        var cart = $('cart');
        cart.innerHTML = state.cart.map(function (l, i) {
            return '<li><div><b>' + esc(l.label) + '</b><small>' + esc(l.text) + '</small>' +
                (l.allocs.length ? '<small class="mono">' + l.allocs.map(function (a) { return esc(a.code) + ' ' + len(a.mm); }).join(' + ') + '</small>' : '') +
                (l.locked ? '<small class="tag teal">Pesanan ' + esc(order.no) + '</small>' : '') +
                '</div><span class="cart-total">' + money(l.total) + '</span>' +
                (l.locked ? '<span class="icon-btn sm locked" title="Barang pesanan" aria-hidden="true">' + '&#128274;' + '</span>'
                          : '<button type="button" class="icon-btn sm danger" data-remove="' + i + '" aria-label="Hapus ' + esc(l.label) + '">×</button>') + '</li>';
        }).join('');
        $('cart-empty').hidden = state.cart.length > 0;
        $('cart-clear').hidden = !state.cart.some(function (l) { return !l.locked; });
        renderPay();
    }
    $('cart').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-remove]');
        if (!b || state.cart[+b.dataset.remove].locked) return;
        var l = state.cart.splice(+b.dataset.remove, 1)[0];
        l.allocs.forEach(function (a) { state.usedRoll[a.roll_id] -= a.mm; });
        if (l.sell_mode === 'unit') state.usedUnit[l.variant_id] -= l.pcs;
        renderCart();
        if (state.variant) renderItem();
    });
    $('cart-clear').addEventListener('click', function () {
        if (!confirm('Kosongkan keranjang?')) return;
        resetSale(false);
    });
    $('discount').addEventListener('input', renderPay);

    $('pay-methods').innerHTML = Object.keys(methods).map(function (m) {
        return '<button type="button" class="pay-method" data-method="' + m + '">' + esc(methods[m]) + '</button>';
    }).join('');
    $('pay-methods').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-method]');
        if (!b) return;
        var t = totals(), m = b.dataset.method;
        var existing = state.payments.filter(function (p) { return p.method === m; })[0];
        if (!existing) {
            // Nominal awal: sisa yang belum dibayar.
            state.payments.push({ method: m, amount: Math.max(0, t.total - t.paid) });
        }
        renderPay();
        var input = document.querySelector('#pay-rows input[data-method="' + m + '"]');
        if (input) { input.focus(); input.select(); }
    });
    $('pay-rows').addEventListener('input', function (ev) {
        var m = ev.target.dataset.method;
        state.payments.forEach(function (p) { if (p.method === m) p.amount = moneyInput(ev.target); });
        renderPay(true);
    });
    $('pay-rows').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-unpay]');
        if (!b) return;
        state.payments = state.payments.filter(function (p) { return p.method !== b.dataset.unpay; });
        renderPay();
    });
    $('pay-quick').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-cash]');
        if (!b) return;
        var cash = state.payments.filter(function (p) { return p.method === 'cash'; })[0];
        if (!cash) { cash = { method: 'cash', amount: 0 }; state.payments.push(cash); }
        var t = totals(), other = t.paid - cash.amount;
        cash.amount = b.dataset.cash === 'exact' ? Math.max(0, t.total - other) : +b.dataset.cash;
        renderPay();
    });

    function renderPay(keepInputs) {
        var t = totals();
        $('sum-subtotal').textContent = money(t.subtotal);
        $('sum-discount').textContent = t.discount ? '− ' + money(t.discount) : money(0);
        $('sum-total').textContent = money(t.total);
        if (!keepInputs) {
            $('pay-rows').innerHTML = (t.dp ? '<li class="pay-dp"><span>Uang muka</span><b>' + money(t.dp) + '</b><span></span></li>' : '') + state.payments.map(function (p) {
                return '<li><span>' + esc(methods[p.method]) + '</span><input inputmode="numeric" data-method="' + p.method + '" value="' + p.amount + '" aria-label="Nominal ' + esc(methods[p.method]) + '">' +
                    '<button type="button" class="icon-btn sm" data-unpay="' + p.method + '" aria-label="Hapus pembayaran ' + esc(methods[p.method]) + '">×</button></li>';
            }).join('');
        }
        document.querySelectorAll('.pay-method').forEach(function (b) {
            b.classList.toggle('on', state.payments.some(function (p) { return p.method === b.dataset.method; }));
        });
        // Tombol uang tunai cepat: uang pas dan pecahan di atas total.
        var quick = [];
        if (t.total > 0) {
            [10000, 20000, 50000, 100000].forEach(function (unit) {
                var v = Math.ceil(t.total / unit) * unit;
                if (v > t.total && quick.indexOf(v) < 0 && quick.length < 3) quick.push(v);
            });
        }
        $('pay-quick').innerHTML = t.total > 0 ? '<button type="button" class="chip-btn" data-cash="exact">Uang pas</button>' +
            quick.map(function (v) { return '<button type="button" class="chip-btn" data-cash="' + v + '">' + money(v) + '</button>'; }).join('') : '';
        $('sum-paid').textContent = money(t.paid);
        $('sum-change-label').textContent = t.change < 0 ? 'Kurang' : 'Kembalian';
        $('sum-change').textContent = money(Math.abs(t.change));
        $('sum-change').parentNode.classList.toggle('short', t.change < 0);

        var problem = '';
        if (!state.cart.length) problem = ' ';
        else if (t.discount > t.maxDiscount) problem = 'Diskon melebihi batas ' + discountLimit + '% (maks ' + money(t.maxDiscount) + ').';
        else if (!state.payments.length && t.paid < t.total) problem = ' ';
        else if (t.change < 0) problem = ' ';
        else if (t.change > t.cash) problem = 'Pembayaran non-tunai melebihi total belanja.';
        $('pay-btn').disabled = problem !== '';
        showError(problem.trim());
    }
    function showError(msg) {
        var el = $('pos-error');
        el.textContent = msg || '';
        el.hidden = !msg;
    }

    // ------------------------------------------------------------ Bayar
    function pay() {
        if ($('pay-btn').disabled || state.busy) return;
        var t = totals();
        state.busy = true;
        $('pay-btn').disabled = true;
        $('pay-btn').classList.add('loading');
        api('/app/sales/pos/checkout', {
            idempotency_key: state.key,
            order_id: order ? order.id : 0,
            customer_name: $('customer').value,
            discount: String(t.discount),
            lines: state.cart.filter(function (l) { return !l.locked; }).map(function (l) {
                return {
                    variant_id: l.variant_id, uom: l.uom, qty: l.qty,
                    rolls: l.allocs.map(function (a) { return { roll_id: a.roll_id, length: decimalStr(a.mm, 3) }; })
                };
            }),
            payments: state.payments.filter(function (p) { return p.amount > 0; }).map(function (p) {
                return { method: p.method, amount: String(p.amount) };
            })
        }).then(function (data) {
            if (!data.ok) {
                // Penjualan tidak tersimpan; kunci idempotensi tetap sama agar aman bila dikirim ulang.
                showError(data.error || 'Transaksi gagal. Coba lagi.');
                if (data._status === 401) location.href = '/app/login';
                return;
            }
            $('done-no').textContent = data.sale_no;
            $('done-total').textContent = money(toRupiah(data.total));
            $('done-change').textContent = money(toRupiah(data.change));
            $('done-print').href = data.receipt_url + '?print=1';
            $('done').hidden = false;
            $('done-new').focus();
        }).catch(function () {
            showError('Koneksi terputus. Tekan Bayar lagi; transaksi tidak akan tercatat dua kali.');
        }).finally(function () {
            state.busy = false;
            $('pay-btn').classList.remove('loading');
            renderPay(true);
        });
    }
    $('pay-btn').addEventListener('click', pay);

    function resetSale(newKey) {
        if (newKey) state.key = uuid();
        state.cart = [];
        state.payments = [];
        state.usedRoll = {};
        state.usedUnit = {};
        $('discount').value = '0';
        $('customer').value = '';
        loadOrder();
        renderCart();
    }
    /** Masukkan barang pesanan ke keranjang (terkunci) dan tandai roll yang direservasi sebagai terpakai. */
    function loadOrder() {
        if (!order) return;
        order.cart.forEach(function (l) {
            var line = JSON.parse(JSON.stringify(l));
            line.key = 'order-' + Math.random();
            state.cart.push(line);
            line.allocs.forEach(function (a) { state.usedRoll[a.roll_id] = (state.usedRoll[a.roll_id] || 0) + a.mm; });
            if (line.sell_mode === 'unit') state.usedUnit[line.variant_id] = (state.usedUnit[line.variant_id] || 0) + line.pcs;
        });
        $('customer').value = order.customer;
    }
    $('done-new').addEventListener('click', function () {
        // Pesanan sudah selesai: kembali ke POS biasa.
        if (order) { location.href = '/app/sales/pos'; return; }
        $('done').hidden = true;
        resetSale(true);
        // Muat ulang stok barang yang sedang dipilih setelah transaksi.
        if (state.variant) selectVariant(state.variant.id);
        q.focus();
    });

    // ------------------------------------------------------------ Pintasan keyboard
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'F2') { ev.preventDefault(); q.focus(); q.select(); }
        if (ev.key === 'F9') { ev.preventDefault(); pay(); }
        if (ev.key === 'Escape' && !$('done').hidden) { $('done-new').click(); }
    });
    document.addEventListener('click', function (ev) {
        if (!resultsEl.contains(ev.target) && ev.target !== q) resultsEl.hidden = true;
    });

    loadOrder();
    renderCart();
})();
