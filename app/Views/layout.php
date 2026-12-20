<?php
/** @var array $meta */
/** @var string $content */
$nav = ['/fitur' => 'Fitur', '/solusi' => 'Solusi', '/#cara-kerja' => 'Cara Kerja', '/tentang' => 'Tentang', '/kontak' => 'Kontak'];
$contact = array_filter((array) config('contact', []));
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($meta['title']) ?></title>
    <?php if (!empty($meta['description'])): ?>
    <meta name="description" content="<?= e($meta['description']) ?>">
    <?php endif; ?>
    <?php if (!empty($meta['noindex'])): ?>
    <meta name="robots" content="noindex">
    <?php else: ?>
    <link rel="canonical" href="<?= e(url($meta['path'])) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Joinner POS">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="<?= e($meta['title']) ?>">
    <meta property="og:description" content="<?= e($meta['description']) ?>">
    <meta property="og:url" content="<?= e(url($meta['path'])) ?>">
    <meta property="og:image" content="<?= e(url('/assets/img/og-image.png')) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <?php endif; ?>
    <meta name="theme-color" content="#0F2433">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body data-path="<?= e($meta['path']) ?>">
<a class="skip" href="#konten">Lewati ke konten</a>

<header class="header">
    <div class="wrap header-in">
        <a class="logo" href="/"><img src="/assets/img/logo.svg" alt="Joinner POS" width="150" height="32"></a>
        <button class="menu-btn" type="button" aria-expanded="false" aria-controls="menu">
            <span class="menu-lines" aria-hidden="true"></span> Menu
        </button>
        <nav id="menu" class="menu" aria-label="Navigasi utama">
            <?php foreach ($nav as $href => $label): ?>
            <a class="nav-link" href="<?= e($href) ?>"<?= $meta['path'] === $href ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
            <span class="menu-actions">
                <a class="btn btn-ghost" href="/app/login">Login</a>
                <a class="btn btn-primary" href="<?= e(demo_url()) ?>" target="_blank" rel="noopener" data-track="cta_demo">Minta Demo</a>
            </span>
        </nav>
    </div>
</header>

<main id="konten">
<?= $content ?>
</main>

<footer class="footer">
    <div class="wrap footer-top">
        <div class="footer-brand">
            <img src="/assets/img/logo-white.svg" alt="Joinner POS" width="168" height="36" loading="lazy">
            <p>Platform POS dan inventory untuk bisnis tekstil multi-cabang: dari potongan kain di kasir hingga laporan kantor pusat.</p>
            <a class="btn btn-coral" href="<?= e(demo_url()) ?>" target="_blank" rel="noopener" data-track="cta_demo">Minta Demo</a>
        </div>
        <div class="footer-grid">
            <div>
                <h2>Product</h2>
                <a href="/fitur#pos-tekstil">POS</a><a href="/fitur#roll-tracking">Inventory</a><a href="/fitur#multi-cabang">Multi-Branch</a><a href="/fitur#manajemen-gudang">Warehouse</a><a href="/fitur#laporan">Reports</a>
            </div>
            <div>
                <h2>Solutions</h2>
                <a href="/solusi#retail">Retail Toko Kain</a><a href="/solusi#distributor">Distributor Tekstil</a><a href="/solusi#jaringan">Jaringan Cabang</a>
            </div>
            <div>
                <h2>Company</h2>
                <a href="/tentang">Tentang</a><a href="/kontak">Kontak</a>
            </div>
            <div>
                <h2>Resources</h2>
                <a href="/#faq">FAQ</a><a href="/privacy">Privacy Policy</a><a href="/terms">Terms</a>
            </div>
            <?php if ($contact): ?>
            <div>
                <h2>Contact</h2>
                <?php if (!empty($contact['company'])): ?><p><?= e($contact['company']) ?></p><?php endif; ?>
                <?php if (!empty($contact['email'])): ?><a href="mailto:<?= e($contact['email']) ?>" data-track="contact_email"><?= e($contact['email']) ?></a><?php endif; ?>
                <?php if (!empty($contact['phone'])): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $contact['phone'])) ?>" data-track="contact_phone"><?= e($contact['phone']) ?></a><?php endif; ?>
                <?php if (!empty($contact['address'])): ?><p><?= e($contact['address']) ?></p><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="wrap footer-end">
        <span>© <?= date('Y') ?> Joinner POS</span>
        <span>Tampilan aplikasi di website ini menggunakan Demo Data.</span>
    </div>
</footer>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
</body>
</html>
