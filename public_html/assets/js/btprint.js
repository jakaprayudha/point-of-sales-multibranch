/*
 * Cetak ESC/POS ke printer thermal Bluetooth (Web Bluetooth: Chrome Android/desktop, HTTPS).
 * JoinnerBT.print(url) mengambil {escpos: base64} dari url lalu mengirimnya per 180 byte.
 * Printer yang pernah dipilih diingat (getDevices bila didukung) sehingga transaksi berikutnya tidak memilih ulang.
 */
(function (global) {
    'use strict';
    var SERVICES = ['000018f0-0000-1000-8000-00805f9b34fb', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2', '49535343-fe7d-4ae5-8fa9-9fafd205e455'];
    var cached = null, KEY = 'joinner:bt-printer';
    function remember(dev) { try { localStorage.setItem(KEY, dev.id); } catch (e) {} }
    function characteristic(dev) {
        dev.addEventListener('gattserverdisconnected', function () { cached = null; });
        return dev.gatt.connect().then(function (srv) { return srv.getPrimaryServices(); })
            .then(function (svcs) { return Promise.all(svcs.map(function (s) { return s.getCharacteristics().catch(function () { return []; }); })); })
            .then(function (lists) {
                var ch = [].concat.apply([], lists).filter(function (c) { return c.properties.write || c.properties.writeWithoutResponse; })[0];
                if (!ch) throw new Error('Printer tidak menyediakan karakteristik tulis.');
                remember(dev);
                return (cached = ch);
            });
    }
    function device() {
        if (cached && cached.service.device.gatt.connected) return Promise.resolve(cached);
        var id = null;
        try { id = localStorage.getItem(KEY); } catch (e) {}
        var known = id && navigator.bluetooth.getDevices ? navigator.bluetooth.getDevices().then(function (list) {
            return list.filter(function (d) { return d.id === id; })[0] || null;
        }).catch(function () { return null; }) : Promise.resolve(null);
        return known.then(function (dev) {
            return dev ? characteristic(dev).catch(function () { return null; }) : null;
        }).then(function (ch) {
            return ch || navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICES }).then(characteristic);
        });
    }
    function send(ch, bytes) {
        var chain = Promise.resolve();
        for (var i = 0; i < bytes.length; i += 180) {
            (function (part) { chain = chain.then(function () { return ch.properties.writeWithoutResponse ? ch.writeValueWithoutResponse(part) : ch.writeValue(part); }); })(bytes.slice(i, i + 180));
        }
        return chain;
    }
    global.JoinnerBT = {
        supported: function () { return !!navigator.bluetooth; },
        print: function (url) {
            return fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
                if (!d.escpos) throw new Error(d.error || 'Struk tidak tersedia.');
                var bytes = Uint8Array.from(atob(d.escpos), function (c) { return c.charCodeAt(0); });
                return device().then(function (ch) { return send(ch, bytes); });
            });
        }
    };
})(window);
