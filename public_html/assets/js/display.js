/* Layar pelanggan: terima keadaan dari POS lewat BroadcastChannel (PC yang sama) atau baca dari server (tablet). */
(function () {
    'use strict';
    var root = document.getElementById('display');
    if (!root) return;
    var token = root.dataset.token, lastSeq = -1, lastLocal = 0, doneTimer = null;
    var $ = function (id) { return document.getElementById(id); };
    var money = function (n) { return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID'); };
    var show = function (name) { ['idle', 'cart', 'qris', 'done'].forEach(function (k) { $('d-' + k).hidden = k !== name; }); };
    function render(s) {
        if (!s || (s.seq !== undefined && s.seq < lastSeq && s.phase !== 'idle')) return;
        lastSeq = s.seq || 0;
        if (s.store) $('d-store').textContent = s.store;
        $('d-customer').textContent = s.customer || '';
        clearTimeout(doneTimer);
        if (s.phase === 'idle' || (s.phase === 'cart' && !(s.lines || []).length)) { show('idle'); return; }
        if (s.phase === 'qris' && s.qr) {
            show('qris');
            $('d-qr').innerHTML = window.JoinnerQR ? JoinnerQR.svg(s.qr, { ecc: 'M', scale: 8 }) : '';
            $('d-amount').textContent = money(s.amount);
            return;
        }
        if (s.phase === 'done') {
            show('done');
            $('d-done-change').textContent = s.change > 0 ? 'Kembalian ' + money(s.change) : '';
            doneTimer = setTimeout(function () { show('idle'); }, 8000);
            return;
        }
        show('cart');
        var ul = $('d-lines');
        ul.innerHTML = '';
        (s.lines || []).forEach(function (l) {
            var li = document.createElement('li'), d = document.createElement('div'), b = document.createElement('b'), sm = document.createElement('small'), t = document.createElement('span');
            b.textContent = l.label; sm.textContent = l.text; t.textContent = money(l.total);
            d.appendChild(b); d.appendChild(sm); li.appendChild(d); li.appendChild(t); ul.appendChild(li);
        });
        ul.scrollTop = ul.scrollHeight;
        $('d-subtotal').textContent = money(s.subtotal);
        $('d-disc-row').hidden = !(s.discount > 0); $('d-discount').textContent = '− ' + money(s.discount);
        $('d-total').textContent = money(s.total);
        $('d-paid-row').hidden = !(s.paid > 0); $('d-paid').textContent = money(s.paid);
        $('d-change-row').hidden = !(s.paid > 0 && s.change > 0); $('d-change').textContent = money(s.change);
    }
    if ('BroadcastChannel' in window) {
        new BroadcastChannel('joinner-display-' + token).onmessage = function (e) { lastLocal = Date.now(); render(e.data); };
    }
    // Tablet terpisah (atau monitor yang belum menerima siaran): baca keadaan dari server tiap 1,5 detik.
    function poll() {
        if (Date.now() - lastLocal > 5000 && document.visibilityState !== 'hidden') {
            fetch('/layar/' + token + '/state', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(render, function () {});
        }
        setTimeout(poll, 1500);
    }
    poll();
})();
