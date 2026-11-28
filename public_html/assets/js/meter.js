/*
 * Meteran kain digital lewat Web Serial (Chrome/Edge desktop, Android dengan USB OTG).
 * Alat mengirim baris teks berisi angka panjang, misalnya "  12.35 m", "1235 cm", "ST,+0012.35m", "13,5 yd".
 * JoinnerMeter.parse(baris) → meter (atau null); bacaan dianggap stabil bila 3 baris berturut-turut sama.
 * Meteran mode keyboard (HID) tidak memerlukan ini: angkanya langsung terketik di kolom panjang.
 */
(function (global) {
    'use strict';
    function parse(line) {
        var s = String(line || '').trim().toLowerCase();
        var m = s.match(/([-+]?\d+(?:[.,]\d+)?)\s*(mm|cm|m|yd|yard|y)?\b/);
        if (!m) return null;
        var v = parseFloat(m[1].replace(',', '.'));
        if (!isFinite(v) || v < 0) return null;
        var unit = m[2] || 'm';
        if (unit === 'mm') v = v / 1000;
        else if (unit === 'cm') v = v / 100;
        else if (unit === 'yd' || unit === 'yard' || unit === 'y') v = v * 0.9144;
        return Math.round(v * 1000) / 1000;
    }
    function Meter(opts) {
        this.baud = opts.baud || 9600;
        this.onReading = opts.onReading || function () {};
        this.onStatus = opts.onStatus || function () {};
        this.port = null; this.reader = null; this.last = []; this.stop = false;
    }
    Meter.prototype.connect = function (ask) {
        var self = this;
        var pick = ask ? navigator.serial.requestPort() : navigator.serial.getPorts().then(function (p) { return p[0] || Promise.reject(new Error('belum ada meteran')); });
        return pick.then(function (port) { self.port = port; return port.open({ baudRate: self.baud }); })
            .then(function () { self.onStatus('Meteran terhubung'); self.loop(); });
    };
    Meter.prototype.loop = function () {
        var self = this, buf = '';
        var decoder = new TextDecoderStream();
        self.port.readable.pipeTo(decoder.writable).catch(function () {});
        self.reader = decoder.readable.getReader();
        function read() {
            return self.reader.read().then(function (r) {
                if (r.done || self.stop) return;
                buf += r.value;
                var parts = buf.split(/\r?\n|\r/);
                buf = parts.pop();
                parts.forEach(function (line) {
                    var v = parse(line);
                    if (v === null) return;
                    self.last.push(v); if (self.last.length > 3) self.last.shift();
                    var stable = self.last.length === 3 && self.last[0] === v && self.last[1] === v;
                    self.onReading(v, stable);
                });
                return read();
            });
        }
        read().catch(function (e) { self.onStatus('Meteran terputus: ' + e.message); });
    };
    global.JoinnerMeter = { parse: parse, supported: function () { return 'serial' in navigator; }, create: function (o) { return new Meter(o); } };
    if (typeof module !== 'undefined') module.exports = global.JoinnerMeter;
})(typeof window !== 'undefined' ? window : globalThis);
