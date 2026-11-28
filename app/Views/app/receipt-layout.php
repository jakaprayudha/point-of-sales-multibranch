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
    // Cetak langsung ke printer thermal Bluetooth (ESC/POS) lewat Web Bluetooth: lihat assets/js/btprint.js.
    window.addEventListener('load', function () {
        var btn = document.getElementById('bt-print'), msg = document.getElementById('bt-msg');
        if (!btn) return;
        if (!window.JoinnerBT || !JoinnerBT.supported()) { btn.hidden = true; return; }
        btn.addEventListener('click', function () {
            msg.textContent = 'Menyiapkan struk…';
            JoinnerBT.print(btn.dataset.url).then(function () { msg.textContent = 'Struk terkirim ke printer.'; }, function (e) { msg.textContent = 'Gagal mencetak: ' + (e && e.message ? e.message : e); });
        });
    });
</script>
<script src="<?= e(asset('js/btprint.js')) ?>"></script>
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
</body>
</html>
