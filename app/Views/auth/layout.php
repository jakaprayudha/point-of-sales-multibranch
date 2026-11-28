<?php /** @var array $meta @var string $content */ ?>
<!doctype html>
<html lang="<?= Lang::current() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <meta name="theme-color" content="#0F2433">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
    <link rel="manifest" href="/app/manifest.webmanifest">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Joinner">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="auth">
    <aside class="auth-brand">
        <a href="/" class="auth-logo"><img src="/assets/img/logo-white.svg" alt="Joinner POS" width="168" height="36"></a>
        <div class="auth-pitch">
            <h2>Kelola Setiap Meter Kain. <span>Kendalikan Semua Cabang.</span></h2>
            <ul>
                <li><?= icon('scan') ?> POS kain per meter, yard, roll, dan pcs</li>
                <li><?= icon('roll') ?> Stok per roll, batch, dan lokasi</li>
                <li><?= icon('branches') ?> Gudang pusat dan seluruh cabang</li>
                <li><?= icon('shield') ?> Akses sesuai peran dan audit trail</li>
            </ul>
        </div>
        <a class="auth-back" href="/"><?= icon('home') ?> Kembali ke website</a>
    </aside>
    <main class="auth-main">
        <div class="auth-mobile-logo"><a href="/"><img src="/assets/img/logo.svg" alt="Joinner POS" width="150" height="32"></a></div>
        <div class="auth-card">
            <?= flash_messages() ?>
            <?= $content ?>
        </div>
    </main>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
