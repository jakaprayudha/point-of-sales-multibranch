<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="display-body"><?= $content ?>
<script src="<?= e(asset('js/qr.js')) ?>" defer></script>
<script src="<?= e(asset('js/display.js')) ?>" defer></script>
</body>
</html>
