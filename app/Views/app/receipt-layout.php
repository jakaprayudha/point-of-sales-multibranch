<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEB; font: 12px/1.45 "Courier New", ui-monospace, monospace; color: #000; }
        .paper { width: 80mm; margin: 16px auto; padding: 5mm 4mm 8mm; background: #fff; box-shadow: 0 4px 20px rgba(0,0,0,.12); }
        .center { text-align: center; }
        h1 { margin: 0; font-size: 15px; }
        p { margin: 0; }
        hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .row { display: flex; justify-content: space-between; gap: 8px; }
        .item { margin: 4px 0; }
        .muted { color: #333; font-size: 11px; }
        .total { font-size: 14px; font-weight: 700; }
        .actions { width: 80mm; margin: 0 auto 24px; display: flex; gap: 8px; }
        .actions button, .actions a { flex: 1; padding: 10px; border: 1px solid #0D5962; border-radius: 8px; background: #0D5962; color: #fff; font: 600 14px system-ui, sans-serif; text-align: center; text-decoration: none; cursor: pointer; }
        .actions a { background: #fff; color: #0D5962; }
        @media print { body { background: #fff; } .paper { margin: 0; box-shadow: none; } .actions { display: none; } }
    </style>
</head>
<body>
<?= $content ?>
<script>
    if (new URLSearchParams(location.search).has('print')) window.addEventListener('load', function () { window.print(); });
</script>
</body>
</html>
