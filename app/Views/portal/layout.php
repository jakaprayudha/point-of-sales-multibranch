<?php /** @var array $meta @var string $content */
$base = $meta['base']; $logged = isset($_SESSION['portal']['id']) && (int) ($_SESSION['portal']['company'] ?? 0) === (int) $meta['company']['id'];
$cartN = count($_SESSION['portal']['cart'] ?? []); ?>
<!doctype html>
<html lang="<?= Lang::current() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <meta name="theme-color" content="#0F2433">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="catalog-body portal-body">
<header class="catalog-head portal-head">
    <a href="<?= e($base) ?>"><b><?= e($meta['company']['name']) ?></b> <span>Portal pelanggan</span></a>
    <?php if ($logged): ?>
    <nav class="portal-nav" aria-label="Menu portal">
        <a href="<?= e($base) ?>">Beranda</a><a href="<?= e($base) ?>/katalog">Katalog</a>
        <a href="<?= e($base) ?>/keranjang">Keranjang<?= $cartN ? " ($cartN)" : '' ?></a><a href="<?= e($base) ?>/pesanan">Pesanan</a><a href="<?= e($base) ?>/tagihan">Rekening koran</a>
        <form method="post" action="<?= e($base) ?>/logout" class="inline-form"><?= csrf_field() ?><button class="link-btn" type="submit">Keluar</button></form>
    </nav>
    <?php endif; ?>
</header>
<main class="catalog-main portal-main"><?= flash_messages() ?><?= $content ?></main>
<footer class="catalog-foot">Harga dan ketersediaan dapat berubah sampai pesanan dikonfirmasi toko. Dibuat dengan Joinner POS.</footer>
</body>
</html>
