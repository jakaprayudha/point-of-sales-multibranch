/*
 * POS Joinner POS.
 * Panjang dihitung dalam milimeter (bilangan bulat) dan uang dalam rupiah (bilangan bulat),
 * dengan pembulatan yang sama seperti server. Server tetap menghitung ulang semua harga dan stok.
 */
(function () {
    'use strict';
    // Terjemahan UI (kamus dari server, kosong untuk Bahasa Indonesia).
    var I18N = {};
    try { I18N = JSON.parse((document.getElementById('i18n-js') || {}).textContent || '{}'); } catch (e) { I18N = {}; }
    var T = function (s) { return I18N[s] || s; };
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
        customer: null,       // pelanggan terdaftar {id, name, group_id, credit_available, ...}
        voucher: null,        // {code, amount}
        promo: { total: 0, applied: [], key: '' }, // promo otomatis dari server untuk isi keranjang (key = isi keranjang saat dihitung)
        busy: false
    };
    var groupParam = function () {
        return [state.customer && state.customer.group_id ? 'group=' + state.customer.group_id : '', state.customer ? 'customer=' + state.customer.id : ''].filter(Boolean).join('&');
    };
    function qs() { return [orderParam, groupParam()].filter(Boolean).join('&'); }
    /** Harga terendah dari tingkatan harga (pricing engine server) untuk kuantitas dalam per seribu (mm / pcs×1000). */
    function priceFor(tiers, milliQty) {
        var best = null;
        (tiers || []).forEach(function (t) { if (t.min <= milliQty && (best === null || t.price < best.price)) best = t; });
        return best;
    }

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
            return r.json().catch(function () { return { error: T('Respons server tidak valid.') }; })
                .then(function (data) { data._status = r.status; return data; });
        });
    }

    // ------------------------------------------------------------ Offline (Fase 6)
    /*
     * Saat koneksi putus, pencarian dan detail barang memakai katalog lokal (paket dari server),
     * dan transaksi disimpan terenkripsi (AES-GCM, kunci tidak dapat diekspor) di IndexedDB.
     * Antrean dikirim ke /app/sales/pos/sync saat online. Idempotency key membuat pengiriman ulang aman.
     */
    var branchId = root.dataset.branchId, branchCode = String(root.dataset.branchCode || 'POS').toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 10);
    var off = { db: null, key: null, pack: null, queue: 0, syncing: false, authLost: false };

    function idb() {
        if (off.db) return Promise.resolve(off.db);
        return new Promise(function (resolve, reject) {
            if (!window.indexedDB) { reject(new Error('IndexedDB tidak tersedia')); return; }
            var req = indexedDB.open('joinner-pos', 1);
            req.onupgradeneeded = function () {
                req.result.createObjectStore('kv');
                req.result.createObjectStore('queue', { keyPath: 'offline_no' });
            };
            req.onsuccess = function () { off.db = req.result; resolve(off.db); };
            req.onerror = function () { reject(req.error); };
        });
    }
    function tx(store, mode, fn) {
        return idb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var t = db.transaction(store, mode), st = t.objectStore(store), out = fn(st);
                t.oncomplete = function () { resolve(out && 'result' in out ? out.result : out); };
                t.onerror = function () { reject(t.error); };
            });
        });
    }
    function kvGet(k) { return tx('kv', 'readonly', function (st) { return st.get(k); }); }
    function kvSet(k, v) { return tx('kv', 'readwrite', function (st) { st.put(v, k); }); }

    /** Kunci enkripsi per perangkat: dibuat sekali, tidak dapat diekspor dari browser. */
    function cryptoKey() {
        if (off.key) return Promise.resolve(off.key);
        return kvGet('cryptoKey').then(function (k) {
            if (k) return (off.key = k);
            return crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']).then(function (nk) {
                off.key = nk;
                return kvSet('cryptoKey', nk).then(function () { return nk; });
            });
        });
    }
    function encrypt(obj) {
        return cryptoKey().then(function (k) {
            var iv = crypto.getRandomValues(new Uint8Array(12));
            return crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, k, new TextEncoder().encode(JSON.stringify(obj)))
                .then(function (buf) { return { iv: iv, data: buf }; });
        });
    }
    function decrypt(rec) {
        return cryptoKey().then(function (k) { return crypto.subtle.decrypt({ name: 'AES-GCM', iv: rec.iv }, k, rec.data); })
            .then(function (buf) { return JSON.parse(new TextDecoder().decode(buf)); });
    }

    /** Muat katalog offline dari perangkat, lalu perbarui dari server bila online. */
    function loadPack() {
        return kvGet('pack:' + branchId).then(function (p) { if (p && !off.pack) off.pack = p; }).catch(function () {}).then(refreshPack);
    }
    var packTimer = null;
    function refreshPack() {
        if (!navigator.onLine) return Promise.resolve();
        return api('/app/sales/pos/offline-pack').then(function (data) {
            if (!data.variants) return;
            off.pack = data;
            return kvSet('pack:' + branchId, data);
        }).catch(function () {});
    }
    function refreshPackSoon() { clearTimeout(packTimer); packTimer = setTimeout(refreshPack, 1500); }

    function packVariant(id) {
        return off.pack ? off.pack.variants.filter(function (v) { return v.id === id; })[0] : null;
    }
    function localSearch(text) {
        var t = text.trim().toLowerCase(), pack = off.pack;
        if (!pack) return { error: T('Koneksi terputus dan katalog offline belum tersedia di perangkat ini.') };
        var rollVariant = pack.roll_codes[text.trim().toUpperCase()];
        var rows = pack.variants.filter(function (v) {
            if (rollVariant) return v.id === rollVariant;
            return v.sku.toLowerCase() === t || v.barcode === text.trim() || (v.label + ' ' + v.sku).toLowerCase().indexOf(t) >= 0;
        }).slice(0, 20).map(function (v) {
            var r = Object.assign({}, v);
            if (rollVariant) r.scanned_roll_id = (v.rolls.filter(function (x) { return x.code === text.trim().toUpperCase(); })[0] || {}).id;
            return r;
        });
        return { results: rows, offline: true };
    }
    function localVariant(id) {
        var v = packVariant(id);
        if (!v) return { error: T('Barang tidak ada di katalog offline.') };
        var out = Object.assign({}, v);
        out.siblings = off.pack.variants.filter(function (s) { return s.product_id === v.product_id; });
        return { variant: out, offline: true };
    }
    /** Panggil server; saat offline atau jaringan gagal, pakai data lokal. */
    function remote(url, fallback) {
        if (!navigator.onLine) return Promise.resolve(fallback());
        return api(url).catch(function () { return fallback(); });
    }
    /** Kurangi stok katalog lokal setelah transaksi offline agar kasir tidak menjual roll yang sama dua kali. */
    function consumeLocal(cart) {
        if (!off.pack) return;
        cart.forEach(function (l) {
            var v = packVariant(l.variant_id);
            if (!v) return;
            if (l.sell_mode === 'length') {
                l.allocs.forEach(function (a) {
                    v.rolls.forEach(function (r) { if (r.id === a.roll_id) r.remaining = String(Math.max(0, parseFloat(r.remaining) - a.mm / 1000)); });
                });
                v.rolls = v.rolls.filter(function (r) { return parseFloat(r.remaining) > 0; });
                v.stock = String(v.rolls.reduce(function (c, r) { return c + parseFloat(r.remaining); }, 0));
                v.roll_count = v.rolls.length;
            } else {
                v.stock = String(Math.max(0, parseFloat(v.stock) - l.pcs));
            }
        });
        kvSet('pack:' + branchId, off.pack).catch(function () {});
    }
    function nextOfflineNo() {
        return kvGet('device').then(function (dev) {
            dev = dev || { code: Math.random().toString(36).slice(2, 6).toUpperCase(), seq: 0 };
            dev.seq += 1;
            return kvSet('device', dev).then(function () { return 'OFF-' + branchCode + '-' + dev.code + '-' + String(dev.seq).padStart(4, '0'); });
        });
    }
    function saveOffline(payload) {
        return nextOfflineNo().then(function (no) {
            payload.offline_no = no;
            payload.offline_at = new Date().toISOString();
            return encrypt(payload).then(function (rec) {
                return tx('queue', 'readwrite', function (st) { st.put({ offline_no: no, branch_id: branchId, iv: rec.iv, data: rec.data }); });
            }).then(function () { return no; });
        });
    }
    function countQueue() {
        return tx('queue', 'readonly', function (st) { return st.count(); }).then(function (n) { off.queue = n; renderNet(); }).catch(function () {});
    }
    function renderNet(text) {
        var el = $('pos-net'), online = navigator.onLine;
        var state = off.authLost ? 'warn' : !online ? 'offline' : off.syncing ? 'sync' : off.queue ? 'warn' : 'online';
        el.dataset.state = state;
        $('pos-net-text').textContent = text || (off.authLost ? T('Login ulang untuk sinkron ') + off.queue + T(' transaksi')
            : !online ? T('Offline') + (off.queue ? ' · ' + off.queue + T(' tersimpan') : '')
            : off.syncing ? T('Menyinkronkan…') : off.queue ? off.queue + T(' menunggu sinkron') : T('Online'));
    }
    /** Kirim antrean satu per satu. Berhasil atau masuk antrean rekonsiliasi server: hapus dari perangkat. */
    function syncQueue() {
        if (off.syncing || !navigator.onLine) return Promise.resolve();
        off.syncing = true;
        renderNet();
        return tx('queue', 'readonly', function (st) { return st.getAll(); }).then(function (items) {
            items = (items || []).filter(function (i) { return String(i.branch_id) === String(branchId); });
            var chain = Promise.resolve(true);
            items.forEach(function (item) {
                chain = chain.then(function (cont) {
                    if (!cont) return false;
                    return decrypt(item).then(function (payload) { return sendSync(payload, true); }).then(function (res) {
                        if (res === 'done') return tx('queue', 'readwrite', function (st) { st.delete(item.offline_no); }).then(function () { return true; });
                        return false;
                    });
                });
            });
            return chain;
        }).catch(function () {}).then(function () {
            off.syncing = false;
            return countQueue();
        });
    }
    function sendSync(payload, retryToken) {
        return api('/app/sales/pos/sync', payload).then(function (data) {
            if (data._status === 401) { off.authLost = true; return 'stop'; }
            if (data._status === 419 && retryToken) {
                return api('/app/sales/pos/token').then(function (t) { if (t.csrf) csrf = t.csrf; return sendSync(payload, false); });
            }
            off.authLost = false;
            if (data.ok || data.conflict) return 'done';
            return 'stop';
        }).catch(function () { return 'stop'; });
    }
    window.addEventListener('online', function () { renderNet(); syncQueue().then(refreshPack); });
    window.addEventListener('offline', function () { renderNet(); });
    setInterval(function () { if (off.queue && navigator.onLine) syncQueue(); }, 20000);
    setInterval(refreshPack, 5 * 60 * 1000);
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/app/sales/pos-sw.js').catch(function () {});

    // ------------------------------------------------------------ Pencarian
    var q = $('pos-q'), resultsEl = $('pos-results'), timer = null, searchSeq = 0;

    /** QR label (tautan .../app/scan/KODE) dibaca sebagai kode saja. */
    function scanCode(text) {
        var m = /\/app\/scan\/([A-Za-z0-9_.%-]+)/.exec(text || '');
        return m ? decodeURIComponent(m[1]) : text;
    }
    function search(text, autoPick) {
        text = scanCode(text);
        if (text !== q.value && /\/app\/scan\//.test(q.value)) q.value = text;
        var seq = ++searchSeq;
        if (text.trim() === '') { resultsEl.hidden = true; return Promise.resolve(); }
        return remote('/app/sales/pos/search?q=' + encodeURIComponent(text) + (orderParam ? '&' + orderParam : ''), function () { return localSearch(text); }).then(function (data) {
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
                : (r.sell_mode === 'service' ? T('Jasa') : Number(r.stock).toLocaleString('id-ID') + ' pcs');
            var out = r.sell_mode === 'length' ? r.roll_count === 0 : (r.sell_mode !== 'service' && parseFloat(r.stock) <= 0);
            return '<button type="button" class="pos-result" role="option" data-i="' + i + '">' + swatch(r) +
                '<span><b>' + esc(r.label) + '</b><small class="mono">' + esc(r.sku) + '</small></span>' +
                '<span class="pos-result-side"><b>' + money(toRupiah(r.price)) + '<small>/' + (r.sell_mode === 'length' ? 'm' : 'pcs') + '</small></b>' +
                '<small class="' + (out ? 'warn-text' : '') + '">' + (out ? T('Stok habis') : stock) + '</small></span></button>';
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
        return remote('/app/sales/pos/variant/' + id + (qs() ? '?' + qs() : ''), function () { return localVariant(id); }).then(function (data) {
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
    // Meteran kain digital (Web Serial): bacaan stabil mengisi kolom panjang item kain yang sedang dibuka.
    var meter = null;
    function meterReading(v, stable) {
        var read = $('it-meter-read');
        read.hidden = false;
        read.textContent = T('Meteran: ') + String(v).replace('.', ',') + ' m' + (stable ? T(' (stabil)') : '');
        if (!stable || !state.variant || state.variant.sell_mode !== 'length' || $('pos-item').hidden) return;
        var uom = (document.querySelector('input[name=uom]:checked') || {}).value;
        var val = uom === 'yd' ? Math.round(v / 0.9144 * 100) / 100 : v;
        if ($('it-qty').value !== String(val).replace('.', ',')) {
            $('it-qty').value = String(val).replace('.', ',');
            $('it-qty').dispatchEvent(new Event('input', { bubbles: true }));
        }
    }
    function meterStart(ask) {
        if (!window.JoinnerMeter || !JoinnerMeter.supported()) return;
        var m = JoinnerMeter.create({ baud: +root.dataset.meterBaud || 9600, onReading: meterReading, onStatus: function (s) { var r = $('it-meter-read'); r.hidden = false; r.textContent = s; } });
        m.connect(ask).then(function () { meter = m; $('it-meter').textContent = T('Meteran ✓'); }, function (e) { if (ask) showError(T('Meteran tidak terhubung: ') + e.message); });
    }
    $('it-meter').addEventListener('click', function () { if (!meter) meterStart(true); });
    if (window.JoinnerMeter && JoinnerMeter.supported()) meterStart(false); // port yang pernah diizinkan tersambung otomatis

    function renderItem() {
        var v = state.variant, isLen = v.sell_mode === 'length';
        $('pos-hint').hidden = true;
        $('pos-item').hidden = false;
        $('it-swatch').style.background = v.color_hex || '#ccc';
        $('it-name').textContent = v.label;
        $('it-meta').textContent = [v.sku, v.material, v.width_cm ? T('lebar ') + v.width_cm + ' cm' : null].filter(Boolean).join(' · ');
        $('it-price').innerHTML = money(v.priceInt) + '<small>/' + (isLen ? 'm' : 'pcs') + '</small>';

        $('it-variants').innerHTML = v.siblings.map(function (s) {
            return '<button type="button" class="pos-variant' + (s.id === v.id ? ' on' : '') + '" data-id="' + s.id + '" aria-pressed="' + (s.id === v.id) + '">' +
                swatch(s) + esc(s.color + (s.pattern ? ' · ' + s.pattern : '')) + '</button>';
        }).join('');
        $('it-variants-label').hidden = $('it-variants').hidden = v.siblings.length < 2;

        $('it-length').hidden = !isLen;
        $('it-uom').hidden = !isLen;
        $('it-qty-label').textContent = isLen ? T('Panjang') : T('Jumlah (pcs)');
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
                    '<span class="mono">' + esc(r.code) + (r.remnant ? ' <span class="tag warn">Sisa</span>' : '') + '</span><b>' + len(left) + '</b>' +
                    '<span class="meter"><i style="width:' + pct + '%"></i></span>' +
                    '<small>' + esc(r.batch || '') + T(' · awal ') + len(init) + '</small></label>';
            }).join('') : '<p class="muted">Tidak ada roll di cabang ini.</p>';
        }
        $('it-qty').value = '1';
        $('it-meter').hidden = !(isLen && window.JoinnerMeter && JoinnerMeter.supported());
        $('it-meter-read').hidden = !(isLen && meter);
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
            if (!pcsMilli) return { error: T('Jumlah harus bilangan bulat.') };
            var pcs = pcsMilli / 1000, have = Math.floor(parseFloat(v.stock)) - (state.usedUnit[v.id] || 0);
            // Jasa (ongkos potong, jahit, ongkir) tidak punya stok.
            if (v.sell_mode !== 'service' && pcs > have) return { error: T('Stok tidak cukup: tersisa ') + have.toLocaleString('id-ID') + T(' pcs.') };
            var tp = priceFor(v.tiers, pcsMilli), up = tp ? tp.price : v.priceInt;
            return { variant_id: v.id, label: v.label, sku: v.sku, sell_mode: v.sell_mode === 'service' ? 'service' : 'unit', uom: 'pcs', qty: String(pcs), pcs: pcs, tiers: v.tiers, baseText: pcs + ' pcs',
                price: up, total: up * pcs, allocs: [], source: tp && tp.price < v.priceInt ? tp.source : '', text: pcs + ' pcs × ' + money(up) };
        }
        var uom = document.querySelector('#it-uom input:checked').value;
        var milli = parseMilli($('it-qty').value, decFor(uom));
        if (!milli) return { error: T('Panjang tidak valid, maksimal ') + decFor(uom) + T(' desimal. Contoh: 2,75') };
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
        if (!state.rollId) return { error: T('Tidak ada roll tersedia untuk barang ini.') };
        if (need > 0) return { error: T('Stok tidak cukup: total sisa semua roll ') + len(mm - need) + '.' };
        var qtyText = decimalStr(milli, decFor(uom));
        var shown = (milli / 1000).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 3 }) + (uom === 'yd' ? ' yd' : ' m');
        var tl = priceFor(v.tiers, mm), lp = tl ? tl.price : v.priceInt, src = tl && tl.price < v.priceInt ? tl.source : '';
        // Kain sisa: seluruh sisa satu roll pendek (belum terpakai di keranjang) dijual dengan harga kain sisa.
        var remnant = false;
        if (v.remnant_pct && allocs.length === 1) {
            var rr = v.rolls.filter(function (x) { return x.id === allocs[0].roll_id; })[0];
            var whole = rr && Math.round(parseFloat(rr.remaining) * 1000);
            if (rr && rr.remnant && mm === whole && rollLeft(rr) === whole) {
                var rp = Math.round(v.priceInt * (100 - v.remnant_pct) / 100);
                if (rp < lp) { lp = rp; src = T('kain sisa −') + v.remnant_pct + '%'; }
                remnant = true;
            }
        }
        // Harga roll utuh: setiap roll diambil seluruhnya dan belum pernah dipotong.
        if (!remnant && v.roll_price && allocs.length && allocs.every(function (a) {
            var r = v.rolls.filter(function (x) { return x.id === a.roll_id; })[0];
            var whole = r && Math.round(parseFloat(r.remaining) * 1000);
            return r && whole === Math.round(parseFloat(r.initial) * 1000) && a.mm === whole && rollLeft(r) === whole;
        }) && v.roll_price < lp) { lp = v.roll_price; src = T('harga roll utuh'); }
        var baseText = shown + (uom === 'yd' ? ' (' + len(mm) + ')' : '');
        return { variant_id: v.id, label: v.label, sku: v.sku, sell_mode: 'length', uom: uom, qty: qtyText, mm: mm, tiers: v.tiers, baseText: baseText, remnant: remnant, remnantPct: v.remnant_pct || 0,
            price: lp, total: lineTotal(lp, mm), allocs: allocs, source: src,
            text: baseText + ' × ' + money(lp) + '/m' };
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
        alloc.textContent = (d.sell_mode === 'length'
            ? (d.allocs.length > 1 ? T('Diambil dari ') + d.allocs.length + T(' roll: ') : T('Diambil dari ')) +
              d.allocs.map(function (a) { return a.code + ' ' + len(a.mm); }).join(' + ')
            : '') + (d.source ? (d.sell_mode === 'length' ? ' · ' : '') + T('Harga ') + money(d.price) + ' (' + d.source + ')' : '');
        $('it-line-total').textContent = money(d.total);
        $('it-add').disabled = false;
    }
    $('it-add').addEventListener('click', addToCart);

    function addToCart() {
        var d = draftLine();
        if ('error' in d) { updateItem(); return; } // termasuk error kosong: belum ada barang terpilih
        d.key = Date.now() + Math.random();
        state.cart.push(d);
        d.allocs.forEach(function (a) { state.usedRoll[a.roll_id] = (state.usedRoll[a.roll_id] || 0) + a.mm; });
        if (d.sell_mode === 'unit') state.usedUnit[d.variant_id] = (state.usedUnit[d.variant_id] || 0) + d.pcs;
        renderCart();
        renderItem();
        voucherSoon();
        q.focus();
    }

    // ------------------------------------------------------------ Keranjang & pembayaran
    // Layar pelanggan: siarkan keadaan ke monitor kedua (BroadcastChannel) dan, untuk tablet terpisah, ke server.
    var displayToken = root.dataset.display || '';
    var displayChannel = displayToken && 'BroadcastChannel' in window ? new BroadcastChannel('joinner-display-' + displayToken) : null;
    var displaySeq = 0, displayTimer = null, displayRemote = false;
    function pushDisplay(phase, extra) {
        if (!displayToken) return;
        var t = totals();
        var s = { phase: phase, seq: ++displaySeq, customer: state.customer ? state.customer.name : ($('customer').value || ''),
            lines: state.cart.map(function (l) { return { label: l.label, text: l.text, total: l.total }; }),
            subtotal: t.subtotal, discount: t.promo + t.discount + t.voucher, total: t.total, paid: t.paid, change: Math.max(0, t.change) };
        if (extra) Object.keys(extra).forEach(function (k) { s[k] = extra[k]; });
        if (displayChannel) displayChannel.postMessage(s);
        if (!displayRemote || !navigator.onLine) return;
        clearTimeout(displayTimer);
        displayTimer = setTimeout(function () { api('/app/sales/pos/display', s).catch(function () {}); }, phase === 'cart' ? 400 : 0);
    }
    var displayBtn = $('display-open');
    if (displayBtn) displayBtn.addEventListener('click', function () {
        // Monitor kedua: jendela baru di PC ini. Tablet: buka alamat yang sama (relay server aktif setelah tombol ini dipakai).
        displayRemote = true;
        window.open('/layar/' + displayToken, 'joinner-display', 'popup,width=1024,height=768');
        setTimeout(function () { pushDisplay(state.cart.length ? 'cart' : 'idle'); }, 800);
        displayBtn.title = location.origin + '/layar/' + displayToken;
    });

    function totals() {
        var subtotal = state.cart.reduce(function (s, l) { return s + l.total; }, 0);
        var discount = moneyInput($('discount'));
        var maxDiscount = Math.floor((subtotal * discountLimit + 50) / 100);
        var promo = state.promo.key === promoKey() ? Math.min(state.promo.total, subtotal) : 0;
        var voucher = state.voucher ? Math.min(state.voucher.amount, Math.max(0, subtotal - promo - discount)) : 0;
        var total = Math.max(0, subtotal - promo - discount - voucher);
        var dp = order ? order.dp : 0;
        var paid = dp, cash = 0;
        state.payments.forEach(function (p) { paid += p.amount; if (p.method === 'cash') cash += p.amount; });
        var credit = 0;
        state.payments.forEach(function (p) { if (p.method === 'tempo') credit += p.amount; });
        return { subtotal: subtotal, promo: promo, discount: discount, voucher: voucher, maxDiscount: maxDiscount, total: total, paid: paid, cash: cash, dp: dp, credit: credit, change: paid - total };
    }
    /** Isi keranjang untuk promo: [{v, q}] dengan q dalam meter (kain) atau pcs. */
    function promoLines() {
        return state.cart.map(function (l) {
            var base = l.sell_mode === 'length' ? l.allocs.reduce(function (s, a) { return s + a.mm; }, 0) / 1000 : l.pcs;
            return { v: l.variant_id, q: decimalStr(Math.round(base * 1000), 3) };
        });
    }
    function promoKey() { return JSON.stringify(promoLines()) + '|' + (state.customer && state.customer.group_id || '') + '|' + (state.customer ? state.customer.id : ''); }
    var promoTimer = null;
    /** Hitung ulang promo di server setelah keranjang berubah (offline: promo tidak berlaku kecuali keranjang sama dengan saat terakhir dihitung). */
    function promoSoon() {
        clearTimeout(promoTimer);
        var key = promoKey();
        if (!state.cart.length) { state.promo = { total: 0, applied: [], key: key }; return; }
        if (!navigator.onLine || key === state.promo.key) return;
        promoTimer = setTimeout(function () {
            api('/app/sales/pos/promotions?lines=' + encodeURIComponent(JSON.stringify(promoLines())) + (groupParam() ? '&' + groupParam() : '')).then(function (data) {
                if (data && !data.error && promoKey() === key) { state.promo = { total: data.total, applied: data.applied, key: key }; renderPay(); voucherSoon(); }
            }, function () {});
        }, 250);
    }
    function renderCart() {
        var cart = $('cart');
        cart.innerHTML = state.cart.map(function (l, i) {
            return '<li><div><b>' + esc(l.label) + '</b><small>' + esc(l.text) + (l.source ? ' · ' + esc(l.source) : '') + '</small>' +
                (l.allocs.length ? '<small class="mono">' + l.allocs.map(function (a) { return esc(a.code) + ' ' + len(a.mm); }).join(' + ') + '</small>' : '') +
                (l.locked ? '<small class="tag teal">Pesanan ' + esc(order.no) + '</small>' : '') +
                '</div><span class="cart-total">' + money(l.total) + '</span>' +
                (l.locked ? '<span class="icon-btn sm locked" title="Barang pesanan" aria-hidden="true">' + '&#128274;' + '</span>'
                          : '<button type="button" class="icon-btn sm danger" data-remove="' + i + '" aria-label="Hapus ' + esc(l.label) + '">×</button>') + '</li>';
        }).join('');
        $('cart-empty').hidden = state.cart.length > 0;
        $('cart-clear').hidden = !state.cart.some(function (l) { return !l.locked; });
        renderPay();
        promoSoon();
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
        if (!confirm(T('Kosongkan keranjang?'))) return;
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
            // Nominal awal: sisa yang belum dibayar (poin: dibulatkan ke bawah ke kelipatan nilai poin dan dibatasi saldo).
            var amt = Math.max(0, t.total - t.paid);
            var lo = state.customer && state.customer.loyalty;
            if (m === 'points' && lo) amt = Math.min(Math.floor(amt / lo.point_value), lo.points) * lo.point_value;
            if (m === 'saldo' && state.customer) amt = Math.min(amt, state.customer.saldo);
            state.payments.push({ method: m, amount: amt });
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
        $('sum-promo-row').hidden = !t.promo;
        if (t.promo) { $('sum-promo-label').textContent = state.promo.applied.map(function (a) { return a.name; }).join(', '); $('sum-promo').textContent = '− ' + money(t.promo); }
        $('sum-voucher-row').hidden = !state.voucher;
        if (state.voucher) { $('sum-voucher-label').textContent = T('Voucher ') + state.voucher.code; $('sum-voucher').textContent = '− ' + money(t.voucher); }
        // Tempo hanya untuk pelanggan terdaftar yang punya sisa limit kredit.
        var creditBtn = document.querySelector('.pay-method[data-method="tempo"]');
        var canCredit = !!(state.customer && state.customer.credit_available > 0);
        if (creditBtn) creditBtn.hidden = !canCredit;
        if (!canCredit && state.payments.some(function (p) { return p.method === 'tempo'; })) {
            state.payments = state.payments.filter(function (p) { return p.method !== 'tempo'; });
            keepInputs = false;
        }
        // Saldo pelanggan: hanya untuk pelanggan dengan saldo, dan saat online.
        var saldoBtn = document.querySelector('.pay-method[data-method="saldo"]');
        var canSaldo = !!(state.customer && state.customer.saldo > 0 && navigator.onLine);
        if (saldoBtn) { saldoBtn.hidden = !canSaldo; if (canSaldo) saldoBtn.textContent = T('Saldo (') + money(state.customer.saldo) + ')'; }
        if (!canSaldo && state.payments.some(function (p) { return p.method === 'saldo'; })) {
            state.payments = state.payments.filter(function (p) { return p.method !== 'saldo'; });
            keepInputs = false;
        }
        // Poin: pelanggan terdaftar dengan saldo minimal penukaran, dan hanya saat online.
        var lo = state.customer && state.customer.loyalty;
        var pointsBtn = document.querySelector('.pay-method[data-method="points"]');
        var canPoints = !!(lo && lo.points >= lo.min_redeem && navigator.onLine);
        if (pointsBtn) { pointsBtn.hidden = !canPoints; if (lo) pointsBtn.textContent = T('Poin (') + lo.points + ')'; }
        if (!canPoints && state.payments.some(function (p) { return p.method === 'points'; })) {
            state.payments = state.payments.filter(function (p) { return p.method !== 'points'; });
            keepInputs = false;
        }
        if (!keepInputs) {
            $('pay-rows').innerHTML = (t.dp ? '<li class="pay-dp"><span>Uang muka</span><b>' + money(t.dp) + '</b><span></span></li>' : '') + state.payments.map(function (p) {
                var qrBtn = p.method === 'qris' && qrisMode && navigator.onLine
                    ? (p.intent && p.intent.status === 'paid' ? '<span class="badge ok">Lunas</span>' : '<button type="button" class="btn btn-ghost btn-sm qr-btn" data-qris aria-label="Tampilkan QR">QR</button>') : '';
                return '<li><span>' + esc(methods[p.method]) + qrBtn + '</span><input inputmode="numeric" data-method="' + p.method + '" value="' + p.amount + '" aria-label="Nominal ' + esc(methods[p.method]) + '"' + (p.intent || p.locked ? ' readonly' : '') + '>' +
                    (p.locked ? '<span></span>' : '<button type="button" class="icon-btn sm" data-unpay="' + p.method + '" aria-label="Hapus pembayaran ' + esc(methods[p.method]) + '">×</button>') + '</li>';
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
        $('sum-change-label').textContent = t.change < 0 ? T('Kurang') : T('Kembalian');
        $('sum-change').textContent = money(Math.abs(t.change));
        $('sum-change').parentNode.classList.toggle('short', t.change < 0);
        pushDisplay('cart');

        var problem = '';
        if (!state.cart.length) problem = ' ';
        else if (t.discount > t.maxDiscount) problem = T('Diskon melebihi batas ') + discountLimit + T('% (maks ') + money(t.maxDiscount) + ').';
        else if (!state.payments.length && t.paid < t.total) problem = ' ';
        else if (t.change < 0) problem = ' ';
        else if (t.change > t.cash) problem = T('Pembayaran non-tunai melebihi total belanja.');
        else if (qrisMode && navigator.onLine && state.payments.some(function (p) { return p.method === 'qris' && p.amount > 0 && !(p.intent && p.intent.status === 'paid'); }))
            problem = T('Tampilkan QR dan tunggu pelanggan membayar QRIS.');
        else if (t.credit > 0 && state.customer && t.credit > state.customer.credit_available) problem = T('Tempo melebihi sisa limit kredit ') + money(state.customer.credit_available) + '.';
        else if (pointsProblem()) problem = pointsProblem();
        else if (state.customer && state.payments.some(function (p) { return p.method === 'saldo' && p.amount > state.customer.saldo; })) problem = T('Saldo pelanggan hanya ') + money(state.customer.saldo) + '.';
        else if (state.exchange && t.total < state.exchange.amount) problem = T('Total barang pengganti minimal ') + money(state.exchange.amount) + T(' (kredit tukar dipakai penuh).');
        $('pay-btn').disabled = problem !== '';
        showError(problem.trim());
    }
    /** Validasi pembayaran poin di sisi kasir (server memeriksa ulang saat checkout). */
    function pointsProblem() {
        var lo = state.customer && state.customer.loyalty, pp = state.payments.filter(function (p) { return p.method === 'points'; })[0];
        if (!pp || !pp.amount || !lo) return '';
        if (pp.amount % lo.point_value) return T('Nominal poin harus kelipatan ') + money(lo.point_value) + T(' (nilai 1 poin).');
        var n = pp.amount / lo.point_value;
        if (n < lo.min_redeem) return T('Minimal penukaran ') + lo.min_redeem + T(' poin.');
        if (n > lo.points) return T('Poin pelanggan hanya ') + lo.points + '.';
        return '';
    }
    function showError(msg) {
        var el = $('pos-error');
        el.textContent = msg || '';
        el.hidden = !msg;
    }

    // ------------------------------------------------------------ QRIS dinamis
    var qrisMode = root.dataset.qris || '', qrisTimer = null;
    function qrisPayment() { return state.payments.filter(function (p) { return p.method === 'qris'; })[0]; }
    function showQris(intent) {
        $('qris-amount').textContent = money(intent.amount);
        $('qris-code').innerHTML = window.JoinnerQR ? JoinnerQR.svg(intent.qr, { ecc: 'M', scale: 5, label: 'QRIS ' + money(intent.amount) }) : '<p>' + esc(intent.qr) + '</p>';
        $('qris-ref').textContent = 'Ref ' + intent.ref + T(' · berlaku sampai ') + new Date(intent.expires_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        $('qris-sim').hidden = intent.provider !== 'fake';
        $('qris').hidden = false;
        pushDisplay('qris', { qr: intent.qr, amount: intent.amount });
        updateQrisStatus(intent);
        clearInterval(qrisTimer);
        qrisTimer = setInterval(function () {
            api('/app/sales/pos/qris/' + intent.id).then(function (d) { if (d.intent) updateQrisStatus(d.intent); }).catch(function () {});
        }, 2000);
    }
    function updateQrisStatus(intent) {
        var p = qrisPayment();
        if (p && p.intent && p.intent.id === intent.id) p.intent = intent;
        var st = $('qris-status');
        st.className = 'qris-status ' + intent.status;
        st.textContent = { pending: T('Menunggu pembayaran…'), paid: T('Pembayaran diterima'), expired: T('QR kedaluwarsa. Tutup dan buat QR baru.'), failed: T('Pembayaran gagal.') }[intent.status] || intent.status;
        if (intent.status !== 'pending') {
            clearInterval(qrisTimer);
            if (intent.status !== 'paid' && p) delete p.intent;
            renderPay();
            if (intent.status === 'paid') setTimeout(function () { $('qris').hidden = true; $('pay-btn').focus(); }, 900);
        }
    }
    $('pay-rows').addEventListener('click', function (ev) {
        if (!ev.target.closest('[data-qris]')) return;
        var p = qrisPayment();
        if (!p || p.amount <= 0) return;
        if (p.intent && p.intent.status === 'pending' && p.intent.amount === p.amount) { showQris(p.intent); return; }
        api('/app/sales/pos/qris', { amount: String(p.amount) }).then(function (d) {
            if (d.error) { showError(d.error); return; }
            p.intent = d.intent;
            renderPay();
            showQris(d.intent);
        }).catch(function () { showError(T('Koneksi terputus. QRIS dinamis butuh internet.')); });
    });
    // Nominal berubah setelah QR dibuat: tagihan lama tidak dipakai.
    $('pay-rows').addEventListener('input', function (ev) {
        var p = qrisPayment();
        if (p && p.intent && ev.target.dataset.method === 'qris' && p.intent.amount !== p.amount && p.intent.status !== 'paid') delete p.intent;
    });
    $('done-bt').addEventListener('click', function () {
        var b = $('done-bt'), label = b.textContent;
        b.disabled = true; b.textContent = T('Mengirim ke printer…');
        JoinnerBT.print(b.dataset.url).then(function () { b.textContent = T('Struk tercetak'); }, function (e) { b.textContent = label; showError(T('Gagal mencetak: ') + (e && e.message ? e.message : e)); })
            .then(function () { b.disabled = false; setTimeout(function () { b.textContent = label; }, 2500); });
    });
    $('qris-close').addEventListener('click', function () { $('qris').hidden = true; clearInterval(qrisTimer); });
    $('qris-sim').addEventListener('click', function () {
        var p = qrisPayment();
        if (p && p.intent) api('/app/sales/pos/qris/' + p.intent.id + '/simulate', {}).then(function (d) { if (d.intent) updateQrisStatus(d.intent); });
    });

    // ------------------------------------------------------------ Struk sementara (offline)
    var lastOffline = null;
    $('done-print').addEventListener('click', function (ev) {
        if (!this.dataset.offline || !lastOffline) return;
        ev.preventDefault();
        var o = lastOffline, t = o.t, w = window.open('', '_blank', 'width=420,height=640');
        if (!w) return;
        var row = function (l, r) { return '<div class="row"><span>' + esc(l) + '</span><span>' + esc(r) + '</span></div>'; };
        var num = function (n) { return Number(n).toLocaleString('id-ID'); };
        var html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Struk sementara ' + esc(o.no) + '</title><style>' +
            '@page{size:80mm auto;margin:0}body{margin:0;font:12px/1.45 "Courier New",monospace}.paper{width:76mm;padding:4mm}' +
            '.c{text-align:center}hr{border:0;border-top:1px dashed #000;margin:6px 0}.row{display:flex;justify-content:space-between;gap:8px}.b{font-weight:700;font-size:14px}</style></head><body><div class="paper">' +
            '<p class="c"><b>' + esc(root.dataset.branchCode) + '</b><br>STRUK SEMENTARA (OFFLINE)</p><hr>' +
            row(o.no, '') + row(o.at.toLocaleString('id-ID'), '') + (o.customer ? row('Pelanggan: ' + o.customer, '') : '') + '<hr>' +
            o.cart.map(function (l) { return '<div>' + esc(l.label) + '</div>' + row('  ' + l.text, num(l.total)); }).join('') + '<hr>' +
            row('Subtotal', num(t.subtotal)) + (t.discount ? row('Diskon', '-' + num(t.discount)) : '') +
            '<div class="row b"><span>TOTAL</span><span>' + num(t.total) + '</span></div>' +
            o.payments.map(function (p) { return row(methods[p.method] || p.method, num(p.amount)); }).join('') + row('Kembali', num(Math.max(0, t.change))) +
            '<hr><p class="c">Nomor struk resmi dibuat saat koneksi pulih.</p></div><script>window.print()<\/script></body></html>';
        w.document.write(html);
        w.document.close();
    });

    // ------------------------------------------------------------ Bayar
    /** Kebijakan offline: tempo, voucher, pelanggan terdaftar, dan pesanan perlu validasi server. */
    function offlineProblem(t) {
        if (order) return T('Pesanan tidak dapat diselesaikan saat offline.');
        if (t.credit > 0) return T('Pembayaran tempo tidak tersedia saat offline.');
        if (state.voucher) return T('Voucher tidak dapat dipakai saat offline. Hapus voucher atau tunggu koneksi.');
        if (state.exchange) return T('Tukar barang memerlukan koneksi. Tunggu koneksi kembali.');
        if (state.payments.some(function (p) { return p.intent; })) return T('QRIS dinamis butuh koneksi. Pakai QRIS statis atau metode lain.');
        return '';
    }
    function pay() {
        if ($('pay-btn').disabled || state.busy) return;
        var t = totals();
        state.busy = true;
        $('pay-btn').disabled = true;
        $('pay-btn').classList.add('loading');
        var payload = {
            idempotency_key: state.key,
            order_id: order ? order.id : 0,
            customer_name: state.customer ? state.customer.name : $('customer').value,
            customer_id: state.customer ? state.customer.id : 0,
            voucher_code: state.voucher ? state.voucher.code : '',
            promotions: totals().promo > 0,
            discount: String(t.discount),
            lines: state.cart.filter(function (l) { return !l.locked; }).map(function (l) {
                return {
                    variant_id: l.variant_id, uom: l.uom, qty: l.qty, remnant: !!l.remnant,
                    rolls: l.allocs.map(function (a) { return { roll_id: a.roll_id, length: decimalStr(a.mm, 3) }; })
                };
            }),
            payments: state.payments.filter(function (p) { return p.amount > 0; }).map(function (p) {
                if (p.method === 'exchange') return { method: 'exchange', amount: String(p.amount), return_id: p.returnId };
                return p.intent ? { method: p.method, amount: String(p.amount), intent_id: p.intent.id } : { method: p.method, amount: String(p.amount) };
            })
        };
        var offlineBlock = offlineProblem(t);
        var goOffline = function () {
            if (offlineBlock) { showError(offlineBlock); return; }
            return saveOffline(payload).then(function (no) {
                consumeLocal(state.cart);
                countQueue();
                $('done-title').textContent = T('Tersimpan offline');
                $('done-no').textContent = no;
                $('done-offline').hidden = false;
                $('done-total').textContent = money(t.total);
                $('done-change').textContent = money(Math.max(0, t.change));
                pushDisplay('done', { total: t.total, change: Math.max(0, t.change) });
                // Struk sementara dari data perangkat; struk resmi tersedia setelah sinkron.
                lastOffline = { no: no, at: new Date(), cart: state.cart.slice(), t: t, payments: state.payments.slice(), customer: payload.customer_name };
                $('done-print').hidden = false;
                $('done-bt').hidden = true;
                $('done-print').dataset.offline = '1';
                $('done-print').removeAttribute('href');
                $('done').hidden = false;
                $('done-new').focus();
            }).catch(function () { showError(T('Koneksi terputus dan perangkat ini tidak dapat menyimpan transaksi offline. Coba lagi saat online.')); });
        };
        var req = !navigator.onLine ? Promise.resolve(null).then(goOffline) : api('/app/sales/pos/checkout', payload).then(function (data) {
            if (!data.ok) {
                // Penjualan tidak tersimpan; kunci idempotensi tetap sama agar aman bila dikirim ulang.
                showError(data.error || T('Transaksi gagal. Coba lagi.'));
                if (data._status === 401) location.href = '/app/login';
                return;
            }
            $('done-title').textContent = T('Transaksi berhasil') + (data.points_earned ? ' · +' + data.points_earned + T(' poin') : '');
            $('done-offline').hidden = true;
            $('done-print').hidden = false;
            delete $('done-print').dataset.offline;
            refreshPackSoon();
            $('done-no').textContent = data.sale_no;
            $('done-total').textContent = money(toRupiah(data.total));
            $('done-change').textContent = money(toRupiah(data.change));
            pushDisplay('done', { total: toRupiah(data.total), change: toRupiah(data.change) });
            $('done-print').href = data.receipt_url + '?print=1';
            $('done-bt').hidden = !(window.JoinnerBT && JoinnerBT.supported());
            $('done-bt').dataset.url = data.receipt_url + '/escpos';
            $('done').hidden = false;
            $('done-new').focus();
        }, function () {
            // Jaringan gagal di tengah jalan: simpan offline. Bila server ternyata sudah menyimpannya,
            // idempotency key yang sama membuat sinkronisasi mengembalikan transaksi yang ada, bukan ganda.
            return goOffline();
        });
        req.finally(function () {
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
        if (state.exchange) {
            state.exchange = null;
            history.replaceState(null, '', '/app/sales/pos');
        }
        state.usedRoll = {};
        state.usedUnit = {};
        $('discount').value = '0';
        $('customer').value = '';
        setCustomer(null, true);
        state.voucher = null;
        $('voucher').value = '';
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

    // ------------------------------------------------------------ Pelanggan terdaftar
    var custInput = $('customer'), custList = $('cust-results'), custTimer = null, custResults = [];
    custInput.addEventListener('input', function () {
        clearTimeout(custTimer);
        var text = custInput.value.trim();
        if (text.length < 2) { custList.hidden = true; return; }
        custTimer = setTimeout(function () {
            remote('/app/sales/pos/customers?q=' + encodeURIComponent(text), function () { return { results: [] }; }).then(function (data) {
                custResults = data.results || [];
                custList.innerHTML = custResults.length ? custResults.map(function (c, i) {
                    return '<button type="button" role="option" data-c="' + i + '"><b>' + esc(c.name) + '</b><small>' + esc([c.code, c.phone, c.group].filter(Boolean).join(' · ')) +
                        (c.credit_limit ? T(' · limit ') + money(c.credit_available) : '') + '</small></button>';
                }).join('') : '<p class="muted">Tidak ditemukan. Nama tetap dicatat sebagai pelanggan umum.</p>';
                custList.hidden = false;
                custInput.setAttribute('aria-expanded', 'true');
            });
        }, 250);
    });
    custList.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-c]');
        if (b) setCustomer(custResults[+b.dataset.c]);
    });
    function setCustomer(c, silent) {
        var oldGroup = state.customer ? state.customer.group_id + ':' + state.customer.id : null;
        state.customer = c;
        custList.hidden = true;
        custInput.setAttribute('aria-expanded', 'false');
        custInput.hidden = !!c;
        $('cust-chip').hidden = !c;
        if (c) {
            custInput.value = c.name;
            var lo = c.loyalty;
            $('cust-chip').innerHTML = '<span><b>' + esc(c.name) + '</b><small>' + esc([c.code, c.type, c.group].filter(Boolean).join(' · ')) +
                (c.credit_limit ? T(' · sisa limit tempo ') + money(c.credit_available) : '') +
                (lo ? ' · ' + esc(lo.tier) + ' · ' + lo.points + T(' poin (') + money(lo.points * lo.point_value) + ')' : '') +
                (lo && lo.vouchers.length ? T(' · voucher: ') + lo.vouchers.map(function (v) { return esc(v.code) + ' ' + money(v.value); }).join(', ') : '') + '</small></span>' +
                '<button type="button" class="icon-btn sm" id="cust-clear" aria-label="Ganti pelanggan">×</button>';
            $('cust-clear').addEventListener('click', function () { setCustomer(null); custInput.value = ''; custInput.focus(); });
        }
        // Kelompok atau pelanggan berubah: harga kelompok/harga khusus pelanggan dihitung ulang.
        if (!silent && (c ? c.group_id + ':' + c.id : null) !== oldGroup) repriceCart();
        renderPay();
    }
    /** Kelompok pelanggan berubah: ambil ulang tingkatan harga setiap barang di keranjang. */
    function repriceCart() {
        var ids = [];
        state.cart.forEach(function (l) { if (!l.locked && ids.indexOf(l.variant_id) < 0) ids.push(l.variant_id); });
        Promise.all(ids.map(function (id) { return api('/app/sales/pos/variant/' + id + (qs() ? '?' + qs() : '')); })).then(function (res) {
            var tiers = {};
            res.forEach(function (d) { if (d.variant) tiers[d.variant.id] = { tiers: d.variant.tiers, base: toRupiah(d.variant.price) }; });
            state.cart.forEach(function (l) {
                if (l.locked || !tiers[l.variant_id]) return;
                var info = tiers[l.variant_id], q = l.sell_mode === 'length' ? l.mm : l.pcs * 1000;
                var tp = priceFor(info.tiers, q);
                l.tiers = info.tiers;
                l.price = tp ? tp.price : info.base;
                l.source = tp && tp.price < info.base ? tp.source : '';
                if (l.remnant && l.remnantPct) {
                    var rp = Math.round(info.base * (100 - l.remnantPct) / 100);
                    if (rp < l.price) { l.price = rp; l.source = T('kain sisa −') + l.remnantPct + '%'; }
                }
                l.total = l.sell_mode === 'length' ? lineTotal(l.price, l.mm) : l.price * l.pcs;
                l.text = l.baseText + ' × ' + money(l.price) + (l.sell_mode === 'length' ? '/m' : '');
            });
            if (state.variant) selectVariant(state.variant.id, state.rollId);
            renderCart();
            refreshVoucher();
        });
    }

    // ------------------------------------------------------------ Voucher
    function refreshVoucher(code) {
        code = code || (state.voucher && state.voucher.code);
        if (!code) return;
        var t = totals();
        api('/app/sales/pos/voucher?code=' + encodeURIComponent(code) + '&subtotal=' + Math.max(0, t.subtotal - t.promo - t.discount) + (state.customer ? '&customer=' + state.customer.id : '')).then(function (data) {
            if (data.error) { state.voucher = null; showError(data.error); renderPay(); return; }
            state.voucher = { code: data.code, amount: data.amount };
            renderPay();
        });
    }
    $('voucher-apply').addEventListener('click', function () {
        var code = $('voucher').value.trim().toUpperCase();
        if (!code) { state.voucher = null; renderPay(); return; }
        refreshVoucher(code);
    });
    $('voucher').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); $('voucher-apply').click(); } });
    var voucherTimer = null;
    function voucherSoon() { clearTimeout(voucherTimer); if (state.voucher) voucherTimer = setTimeout(function () { refreshVoucher(); }, 300); }
    $('discount').addEventListener('input', voucherSoon);

    // ------------------------------------------------------------ Pintasan keyboard
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'F2') { ev.preventDefault(); q.focus(); q.select(); }
        if (ev.key === 'F9') { ev.preventDefault(); pay(); }
        if (ev.key === 'Escape' && !$('done').hidden) { $('done-new').click(); }
    });
    document.addEventListener('click', function (ev) {
        if (!resultsEl.contains(ev.target) && ev.target !== q) resultsEl.hidden = true;
        if (!custList.contains(ev.target) && ev.target !== custInput) custList.hidden = true;
    });

    loadOrder();
    renderCart();
    // Tukar barang: kredit dari retur dipakai penuh sebagai pembayaran "Tukar barang".
    var exchangeId = new URLSearchParams(location.search).get('exchange');
    if (exchangeId) {
        api('/app/sales/pos/exchange/' + encodeURIComponent(exchangeId)).then(function (ex) {
            if (!ex || ex.error) { showError(ex && ex.error || T('Kredit tukar tidak ditemukan.')); return; }
            methods.exchange = T('Tukar ') + ex.return_no;
            state.payments = state.payments.filter(function (p) { return p.method !== 'exchange'; });
            state.payments.unshift({ method: 'exchange', amount: ex.amount, returnId: ex.id, locked: true });
            state.exchange = ex;
            renderPay();
        });
    }
    // Dibuka dari pindai QR (/app/scan → /app/sales/pos?q=KODE).
    var startQ = new URLSearchParams(location.search).get('q');
    if (startQ) { q.value = startQ; search(startQ, true); }
    renderNet();
    loadPack().then(countQueue).then(syncQueue);
})();
