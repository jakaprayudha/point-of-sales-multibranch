<?php /** @var array $meta @var string $content Layout cetak A4 untuk dokumen (GRN, PO, packing list, surat jalan). */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEB; font: 12px/1.5 Inter, system-ui, sans-serif; color: #111; }
        .sheet { width: 210mm; min-height: 280mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 4px 20px rgba(0,0,0,.12); }
        .doc-head { display: flex; justify-content: space-between; gap: 20px; padding-bottom: 10px; border-bottom: 2px solid #0D5962; }
        .doc-head h1 { margin: 0; font-size: 20px; letter-spacing: .02em; }
        .doc-head p, .meta p { margin: 0; }
        .muted { color: #555; }
        .mono { font-family: ui-monospace, Menlo, monospace; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 24px; margin: 14px 0; }
        .meta b { display: block; font-size: 11px; color: #555; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ccc; text-align: left; vertical-align: top; }
        th { background: #F1F4F4; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        .num { text-align: right; white-space: nowrap; }
        .totals { margin-left: auto; width: 45%; margin-top: 10px; }
        .totals td { border: 0; padding: 3px 8px; }
        .totals tr:last-child td { font-weight: 700; font-size: 14px; border-top: 1px solid #111; }
        .signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 24px; margin-top: 40px; text-align: center; }
        .signs div { padding-top: 56px; border-bottom: 1px solid #111; }
        .signs small { display: block; margin-top: 4px; }
        .actions { width: 210mm; margin: 0 auto 24px; display: flex; gap: 8px; }
        .actions button, .actions a { padding: 10px 18px; border: 1px solid #0D5962; border-radius: 8px; background: #0D5962; color: #fff; font: 600 14px system-ui, sans-serif; text-decoration: none; cursor: pointer; }
        .actions a { background: #fff; color: #0D5962; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } .actions { display: none; } }
    </style>
</head>
<body>
<?= $content ?>
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
</body>
</html>
