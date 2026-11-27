<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #E9ECEB; font: 10px/1.2 Arial, Helvetica, sans-serif; color: #000; }
        .bar { position: sticky; top: 0; display: flex; gap: 12px; align-items: center; justify-content: center; padding: 10px; background: #0F2433; color: #fff; font: 14px system-ui, sans-serif; }
        .bar button { padding: 8px 18px; border: 0; border-radius: 8px; background: #E8743B; color: #0F2433; font: 700 14px system-ui, sans-serif; cursor: pointer; }
        .sheet { display: flex; flex-wrap: wrap; gap: 4mm; justify-content: center; padding: 8mm; }
        .label { display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; padding: 1.5mm 2mm; background: #fff; border: 1px dashed #bbb; break-inside: avoid; }
        .label .t { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .label .s { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .label .barcode { display: block; width: 100%; }
        .label .code { font-family: "Courier New", monospace; text-align: center; letter-spacing: .5px; }
        .label .p { font-weight: 700; text-align: right; }
        .qr-label { flex-direction: row; align-items: center; gap: 2mm; justify-content: flex-start; }
        .qr-label .qr { flex: none; height: 100%; aspect-ratio: 1; }
        .qr-label .qr svg { display: block; width: 100%; height: 100%; }
        .qr-label .qr-text { min-width: 0; display: flex; flex-direction: column; gap: 1mm; }
        .qr-label .code { text-align: left; font-weight: 700; }
        .qr-label.big .t { font-size: 1.6em; }
        .qr-label.big .code { font-size: 1.9em; }
        .size-50x30 .label { width: 50mm; height: 30mm; }
        .size-50x30 .barcode { height: 11mm; }
        .size-38x25 .label { width: 38mm; height: 25mm; font-size: 8px; }
        .size-38x25 .barcode { height: 9mm; }
        .size-a4 .label { width: 63.5mm; height: 33.9mm; }
        .size-a4 .barcode { height: 13mm; }
        .size-a4 { width: 210mm; margin: 0 auto; background: #fff; gap: 0; padding: 13mm 7mm; justify-content: flex-start; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .label { border: 0; }
            .size-50x30, .size-38x25 { display: block; padding: 0; }
            .size-50x30 .label, .size-38x25 .label { page-break-after: always; }
            .size-a4 { padding: 13mm 7mm; }
        }
    </style>
    <?php if (str_starts_with($size ?? '', '50')): ?><style>@page { size: 50mm 30mm; margin: 0; }</style>
    <?php elseif (($size ?? '') === '38x25'): ?><style>@page { size: 38mm 25mm; margin: 0; }</style>
    <?php else: ?><style>@page { size: A4; margin: 0; }</style><?php endif; ?>
</head>
<body>
<?= $content ?>
<script src="<?= e(asset('js/print.js')) ?>" defer></script>
<script src="<?= e(asset('js/qr.js')) ?>"></script>
<script src="<?= e(asset('js/labels-qr.js')) ?>" defer></script>
</body>
</html>
