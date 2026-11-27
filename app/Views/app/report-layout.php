<?php /** @var array $meta @var string $content Layout cetak laporan (A4 landscape). Simpan sebagai PDF dari dialog cetak browser. */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEB; font: 10.5px/1.45 Inter, system-ui, sans-serif; color: #111; }
        .sheet { width: 297mm; min-height: 200mm; margin: 16px auto; padding: 10mm; background: #fff; box-shadow: 0 4px 20px rgba(0,0,0,.12); }
        .head { display: flex; justify-content: space-between; gap: 16px; padding-bottom: 8px; border-bottom: 2px solid #0D5962; margin-bottom: 10px; }
        .head h1 { margin: 0 0 2px; font-size: 16px; }
        .head p { margin: 0; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #d5d5d5; text-align: left; vertical-align: top; }
        th { background: #F1F4F4; font-size: 9.5px; text-transform: uppercase; letter-spacing: .03em; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .mono { font-family: ui-monospace, Menlo, monospace; font-size: 9.5px; }
        tfoot td { font-weight: 700; border-top: 1.5px solid #111; border-bottom: 0; }
        tr.group-row td { font-weight: 700; background: #F7F7F7; }
        .note { margin-top: 10px; color: #444; }
        .actions { width: 297mm; margin: 0 auto 24px; display: flex; gap: 8px; align-items: center; }
        .actions button, .actions a { padding: 10px 18px; border: 1px solid #0D5962; border-radius: 8px; background: #0D5962; color: #fff; font: 600 14px system-ui, sans-serif; text-decoration: none; cursor: pointer; }
        .actions a { background: #fff; color: #0D5962; }
        .actions span { color: #444; font: 13px system-ui, sans-serif; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; } .actions { display: none; } }
        @media (max-width: 1100px) { .sheet, .actions { width: auto; margin: 12px; } .sheet { overflow-x: auto; } }
    </style>
</head>
<body>
<?= $content ?>
<script nonce="<?= csp_nonce() ?>">window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
</body>
</html>
