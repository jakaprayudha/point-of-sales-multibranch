<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <?php $mm = ($meta['paper'] ?? '80') === '58' ? '58mm' : '80mm'; ?>
    <style>
        @page { size: <?= $mm ?> auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEB; font: 12px/1.45 "Courier New", ui-monospace, monospace; color: #000; }
        .paper { width: <?= $mm ?>; margin: 16px auto; padding: <?= $mm === '58mm' ? '4mm 2.5mm 7mm' : '5mm 4mm 8mm' ?>; background: #fff; box-shadow: 0 4px 20px rgba(0,0,0,.12); }
        .center { text-align: center; }
        h1 { margin: 0; font-size: 15px; }
        p { margin: 0; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .item { margin: 4px 0; }
        .muted { color: #333; font-size: 11px; }
        .total { font-size: 14px; font-weight: 700; }
        .actions { width: <?= $mm ?>; min-width: 260px; margin: 0 auto 24px; display: flex; flex-wrap: wrap; gap: 8px; }
        .bt-msg { width: <?= $mm ?>; min-width: 260px; margin: -14px auto 20px; font: 13px system-ui, sans-serif; color: #0D5962; text-align: center; }
        .actions button, .actions a { flex: 1; padding: 10px; border: 1px solid #0D5962; border-radius: 8px; background: #0D5962; color: #fff; font: 600 14px system-ui, sans-serif; text-align: center; text-decoration: none; cursor: pointer; }
        .actions a { background: #fff; color: #0D5962; }
        @media print { body { background: #fff; } .paper { margin: 0; box-shadow: none; } .actions { display: none; } }
    </style>
</head>
<body>
<?= $content ?>
<script nonce="<?= csp_nonce() ?>">
    if (new URLSearchParams(location.search).has('print')) window.addEventListener('load', function () { window.print(); });
    // Cetak langsung ke printer thermal Bluetooth (ESC/POS) lewat Web Bluetooth (Chrome/Edge, HTTPS).
    (function () {
        var btn = document.getElementById('bt-print'), msg = document.getElementById('bt-msg');
        if (!btn) return;
        if (!navigator.bluetooth) { btn.hidden = true; return; }
        var SERVICES = ['000018f0-0000-1000-8000-00805f9b34fb', 'e7810a71-73ae-499d-8c15-faa9aef0c3f2', '49535343-fe7d-4ae5-8fa9-9fafd205e455'];
        var cached = null;
        function say(t) { msg.textContent = t; }
        btn.addEventListener('click', function () {
            say('Menyiapkan struk…');
            fetch(btn.dataset.url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
                var bytes = Uint8Array.from(atob(d.escpos), function (c) { return c.charCodeAt(0); });
                var get = cached ? Promise.resolve(cached) : navigator.bluetooth.requestDevice({ acceptAllDevices: true, optionalServices: SERVICES })
                    .then(function (dev) { return dev.gatt.connect(); })
                    .then(function (srv) { return srv.getPrimaryServices(); })
                    .then(function (svcs) {
                        return Promise.all(svcs.map(function (s) { return s.getCharacteristics().catch(function () { return []; }); }));
                    }).then(function (lists) {
                        var ch = [].concat.apply([], lists).filter(function (c) { return c.properties.write || c.properties.writeWithoutResponse; })[0];
                        if (!ch) throw new Error('Printer tidak menyediakan karakteristik tulis.');
                        return (cached = ch);
                    });
                return get.then(function (ch) {
                    var chain = Promise.resolve();
                    for (var i = 0; i < bytes.length; i += 180) {
                        (function (part) { chain = chain.then(function () { return ch.properties.writeWithoutResponse ? ch.writeValueWithoutResponse(part) : ch.writeValue(part); }); })(bytes.slice(i, i + 180));
                    }
                    return chain;
                });
            }).then(function () { say('Struk terkirim ke printer.'); }).catch(function (e) { say('Gagal mencetak: ' + (e && e.message ? e.message : e)); });
        });
    })();
</script>
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
</body>
</html>
