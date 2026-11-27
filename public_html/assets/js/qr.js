/*
 * Pembuat QR Code (Model 2) tanpa library pihak ketiga, untuk menampilkan QRIS dinamis di POS.
 * Mode byte (UTF-8), koreksi galat L/M/Q/H, versi 1–40, pemilihan mask otomatis (skor penalti standar).
 * Algoritme mengikuti ISO/IEC 18004; struktur mengacu pada implementasi referensi Project Nayuki.
 * Pemakaian: JoinnerQR.svg(teks, { ecc: 'M', scale: 6, border: 4 }) → string <svg>.
 */
(function (global) {
    'use strict';
    var ECC = { L: 0, M: 1, Q: 2, H: 3 };
    var FORMAT_BITS = { L: 1, M: 0, Q: 3, H: 2 };
    // Kata kode koreksi per blok dan jumlah blok, indeks [ecc][versi] (versi 0 tidak dipakai).
    var ECC_PER_BLOCK = [
        [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30]
    ];
    var NUM_BLOCKS = [
        [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81]
    ];

    function rawDataModules(ver) {
        var r = (16 * ver + 128) * ver + 64;
        if (ver >= 2) {
            var n = Math.floor(ver / 7) + 2;
            r -= (25 * n - 10) * n - 55;
            if (ver >= 7) r -= 36;
        }
        return r;
    }
    function dataCodewords(ver, ecl) {
        return Math.floor(rawDataModules(ver) / 8) - ECC_PER_BLOCK[ECC[ecl]][ver] * NUM_BLOCKS[ECC[ecl]][ver];
    }

    // ---- Reed–Solomon di GF(2^8), polinom 0x11D
    function rsMul(x, y) {
        var z = 0;
        for (var i = 7; i >= 0; i--) {
            z = (z << 1) ^ ((z >>> 7) * 0x11D);
            z ^= ((y >>> i) & 1) * x;
        }
        return z & 0xFF;
    }
    function rsDivisor(degree) {
        var result = [];
        for (var i = 0; i < degree - 1; i++) result.push(0);
        result.push(1);
        var root = 1;
        for (var k = 0; k < degree; k++) {
            for (var j = 0; j < result.length; j++) {
                result[j] = rsMul(result[j], root);
                if (j + 1 < result.length) result[j] ^= result[j + 1];
            }
            root = rsMul(root, 0x02);
        }
        return result;
    }
    function rsRemainder(data, divisor) {
        var result = divisor.map(function () { return 0; });
        data.forEach(function (b) {
            var factor = b ^ result.shift();
            result.push(0);
            divisor.forEach(function (coef, i) { result[i] ^= rsMul(coef, factor); });
        });
        return result;
    }

    function utf8(text) {
        var s = unescape(encodeURIComponent(text)), out = [];
        for (var i = 0; i < s.length; i++) out.push(s.charCodeAt(i));
        return out;
    }

    function encode(text, ecl) {
        ecl = ecl || 'M';
        var data = utf8(text), ver, cap;
        for (ver = 1; ver <= 40; ver++) {
            var ccBits = ver <= 9 ? 8 : 16;
            cap = dataCodewords(ver, ecl) * 8;
            if (4 + ccBits + data.length * 8 <= cap) break;
        }
        if (ver > 40) throw new Error('Teks terlalu panjang untuk QR.');
        // Bit stream: mode byte (0100), panjang, data, terminator, padding.
        var bits = [];
        function push(val, len) { for (var i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1); }
        push(4, 4);
        push(data.length, ver <= 9 ? 8 : 16);
        data.forEach(function (b) { push(b, 8); });
        push(0, Math.min(4, cap - bits.length));
        push(0, (8 - bits.length % 8) % 8);
        for (var pad = 0xEC; bits.length < cap; pad ^= 0xEC ^ 0x11) push(pad, 8);
        var codewords = [];
        for (var i = 0; i < bits.length; i += 8) {
            var v = 0;
            for (var j = 0; j < 8; j++) v = (v << 1) | bits[i + j];
            codewords.push(v);
        }
        var all = addEcc(codewords, ver, ecl);
        return build(ver, ecl, all);
    }

    function addEcc(data, ver, ecl) {
        var numBlocks = NUM_BLOCKS[ECC[ecl]][ver], blockEcc = ECC_PER_BLOCK[ECC[ecl]][ver];
        var rawCodewords = Math.floor(rawDataModules(ver) / 8);
        var numShort = numBlocks - rawCodewords % numBlocks, shortLen = Math.floor(rawCodewords / numBlocks);
        var blocks = [], div = rsDivisor(blockEcc), k = 0;
        for (var i = 0; i < numBlocks; i++) {
            var dat = data.slice(k, k + shortLen - blockEcc + (i < numShort ? 0 : 1));
            k += dat.length;
            var ecc = rsRemainder(dat, div);
            if (i < numShort) dat.push(0);
            blocks.push(dat.concat(ecc));
        }
        var result = [];
        for (var c = 0; c < blocks[0].length; c++) {
            blocks.forEach(function (b, bi) {
                if (c !== shortLen - blockEcc || bi >= numShort) result.push(b[c]);
            });
        }
        return result;
    }

    function build(ver, ecl, codewords) {
        var size = ver * 4 + 17, m = [], fn = [], i, j;
        for (i = 0; i < size; i++) { m.push(new Array(size).fill(false)); fn.push(new Array(size).fill(false)); }
        function set(x, y, dark) { m[y][x] = dark; fn[y][x] = true; }
        // Pola timing, finder, alignment, format, versi.
        for (i = 0; i < size; i++) { set(6, i, i % 2 === 0); set(i, 6, i % 2 === 0); }
        function finder(x, y) {
            for (var dy = -4; dy <= 4; dy++) for (var dx = -4; dx <= 4; dx++) {
                var d = Math.max(Math.abs(dx), Math.abs(dy)), xx = x + dx, yy = y + dy;
                if (xx >= 0 && xx < size && yy >= 0 && yy < size) set(xx, yy, d !== 2 && d !== 4);
            }
        }
        finder(3, 3); finder(size - 4, 3); finder(3, size - 4);
        var pos = alignmentPositions(ver), n = pos.length;
        for (i = 0; i < n; i++) for (j = 0; j < n; j++) {
            if ((i === 0 && j === 0) || (i === 0 && j === n - 1) || (i === n - 1 && j === 0)) continue;
            for (var ay = -2; ay <= 2; ay++) for (var ax = -2; ax <= 2; ax++) set(pos[i] + ax, pos[j] + ay, Math.max(Math.abs(ax), Math.abs(ay)) !== 1);
        }
        drawFormat(0);
        if (ver >= 7) {
            var rem = ver;
            for (i = 0; i < 12; i++) rem = (rem << 1) ^ ((rem >>> 11) * 0x1F25);
            var vbits = ver << 12 | rem;
            for (i = 0; i < 18; i++) {
                var bit = ((vbits >>> i) & 1) !== 0, a = size - 11 + i % 3, b = Math.floor(i / 3);
                set(a, b, bit); set(b, a, bit);
            }
        }
        function drawFormat(mask) {
            var data = FORMAT_BITS[ecl] << 3 | mask, rem = data;
            for (var k = 0; k < 10; k++) rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
            var bits = (data << 10 | rem) ^ 0x5412;
            var g = function (k) { return ((bits >>> k) & 1) !== 0; };
            for (k = 0; k <= 5; k++) set(8, k, g(k));
            set(8, 7, g(6)); set(8, 8, g(7)); set(7, 8, g(8));
            for (k = 9; k < 15; k++) set(14 - k, 8, g(k));
            for (k = 0; k < 8; k++) set(size - 1 - k, 8, g(k));
            for (k = 8; k < 15; k++) set(8, size - 15 + k, g(k));
            set(8, size - 8, true);
        }
        // Data zig-zag dari kanan bawah.
        var bitIdx = 0;
        for (var right = size - 1; right >= 1; right -= 2) {
            if (right === 6) right = 5;
            for (var vert = 0; vert < size; vert++) {
                for (j = 0; j < 2; j++) {
                    var x = right - j, upward = ((right + 1) & 2) === 0, y = upward ? size - 1 - vert : vert;
                    if (!fn[y][x] && bitIdx < codewords.length * 8) {
                        m[y][x] = ((codewords[bitIdx >>> 3] >>> (7 - (bitIdx & 7))) & 1) !== 0;
                        bitIdx++;
                    }
                }
            }
        }
        // Pilih mask dengan penalti terkecil.
        var best = 0, bestScore = Infinity;
        for (var mask = 0; mask < 8; mask++) {
            applyMask(mask); drawFormat(mask);
            var sc = penalty();
            if (sc < bestScore) { best = mask; bestScore = sc; }
            applyMask(mask);
        }
        applyMask(best); drawFormat(best);
        return m;

        function applyMask(mask) {
            for (var y = 0; y < size; y++) for (var x = 0; x < size; x++) {
                if (fn[y][x]) continue;
                var inv;
                switch (mask) {
                    case 0: inv = (x + y) % 2 === 0; break;
                    case 1: inv = y % 2 === 0; break;
                    case 2: inv = x % 3 === 0; break;
                    case 3: inv = (x + y) % 3 === 0; break;
                    case 4: inv = (Math.floor(x / 3) + Math.floor(y / 2)) % 2 === 0; break;
                    case 5: inv = x * y % 2 + x * y % 3 === 0; break;
                    case 6: inv = (x * y % 2 + x * y % 3) % 2 === 0; break;
                    default: inv = ((x + y) % 2 + x * y % 3) % 2 === 0;
                }
                if (inv) m[y][x] = !m[y][x];
            }
        }
        function penalty() {
            var score = 0, x, y, dark = 0;
            function lineScore(get) {
                for (var a = 0; a < size; a++) {
                    var run = 0, prev = null, hist = [0, 0, 0, 0, 0, 0, 0];
                    for (var b = 0; b < size; b++) {
                        var c = get(a, b);
                        if (c === prev) { run++; if (run === 5) score += 3; else if (run > 5) score++; }
                        else { prev = c; run = 1; }
                    }
                    // Pola mirip finder 1:1:3:1:1 dengan 4 modul terang di salah satu sisi.
                    var row = [];
                    for (b = 0; b < size; b++) row.push(get(a, b) ? 1 : 0);
                    var str = '0000' + row.join('') + '0000';
                    var re = /(?=(10111010000|00001011101))/g;
                    while (re.exec(str)) { score += 40; re.lastIndex++; }
                    hist = null;
                }
            }
            lineScore(function (a, b) { return m[a][b]; });
            lineScore(function (a, b) { return m[b][a]; });
            for (y = 0; y < size - 1; y++) for (x = 0; x < size - 1; x++) {
                var c = m[y][x];
                if (c === m[y][x + 1] && c === m[y + 1][x] && c === m[y + 1][x + 1]) score += 3;
            }
            for (y = 0; y < size; y++) for (x = 0; x < size; x++) if (m[y][x]) dark++;
            var total = size * size, k = Math.ceil(Math.abs(dark * 20 - total * 10) / total) - 1;
            return score + k * 10;
        }
    }

    function alignmentPositions(ver) {
        if (ver === 1) return [];
        var num = Math.floor(ver / 7) + 2, size = ver * 4 + 17;
        var step = ver === 32 ? 26 : Math.ceil((ver * 4 + 4) / (num * 2 - 2)) * 2;
        var result = [6];
        for (var p = size - 7; result.length < num; p -= step) result.splice(1, 0, p);
        return result;
    }

    function svg(text, opt) {
        opt = opt || {};
        var m = encode(text, opt.ecc || 'M'), border = opt.border == null ? 4 : opt.border, size = m.length + border * 2, path = '';
        for (var y = 0; y < m.length; y++) for (var x = 0; x < m.length; x++) if (m[y][x]) path += 'M' + (x + border) + ',' + (y + border) + 'h1v1h-1z';
        var px = size * (opt.scale || 6);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size + '" width="' + px + '" height="' + px + '" shape-rendering="crispEdges" role="img" aria-label="' +
            (opt.label || 'Kode QR') + '"><rect width="100%" height="100%" fill="#fff"/><path d="' + path + '" fill="#000"/></svg>';
    }

    global.JoinnerQR = { encode: encode, svg: svg };
})(window);
