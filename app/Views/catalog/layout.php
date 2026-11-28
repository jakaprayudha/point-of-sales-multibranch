<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($meta['cfg']['catalog_indexable'] !== '1'): ?><meta name="robots" content="noindex"><?php endif; ?>
    <title><?= e($meta['title']) ?></title>
    <?php if (!empty($meta['refresh'])): ?><meta http-equiv="refresh" content="<?= (int) $meta['refresh'] ?>"><?php endif; ?>
    <meta name="theme-color" content="#0F2433">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="catalog-body">
<header class="catalog-head"><a href="/katalog/<?= e($meta['slug']) ?>"><b><?= e($meta['company']['name']) ?></b> <span>Katalog</span></a>
    <?php if (!empty($meta['collect'])): ?><a class="catalog-cart" href="/katalog/<?= e($meta['slug']) ?>/ambil">Keranjang (<?= count($_SESSION['collect'][(int) $meta['company']['id']]['cart'] ?? []) ?>)</a><?php endif; ?></header>
<main class="catalog-main"><?= $content ?></main>
<footer class="catalog-foot">Ketersediaan dan harga dapat berubah sewaktu-waktu. Dibuat dengan Joinner POS.</footer>
</body>
</html>
