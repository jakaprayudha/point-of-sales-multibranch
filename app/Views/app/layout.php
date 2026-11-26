<?php
/** @var array $meta @var string $content @var array $user @var ?array $module */
$current = $meta['path'];
$roleName = implode(', ', $user['roles']) ?: 'Tanpa peran';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($meta['title']) ?></title>
    <meta name="theme-color" content="#0F2433">
    <link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="app-body">
<a class="skip" href="#konten">Lewati ke konten</a>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Menu aplikasi">
        <div class="sidebar-head">
            <a href="/app/dashboard" class="sidebar-logo"><img src="/assets/img/logo-white.svg" alt="Joinner POS" width="140" height="30"></a>
            <button class="icon-btn sidebar-close" type="button" data-sidebar-close aria-label="Tutup menu"><?= icon('plus') ?></button>
        </div>
        <div class="sidebar-company"><span><?= icon('store') ?></span><div><small>Perusahaan</small><b><?= e($user['company_name']) ?></b></div></div>
        <nav class="nav">
            <?php foreach (Modules::all() as $groupSlug => [$groupLabel, $items]):
                $visible = array_filter($items, fn ($_, $slug) => Auth::can("$groupSlug.$slug.view"), ARRAY_FILTER_USE_BOTH);
                if (!$visible) continue;
                $hasActive = false;
                foreach ($visible as $slug => $_) {
                    if (Modules::href($groupSlug, $slug) === $current) $hasActive = true;
                }
            ?>
            <details class="nav-group"<?= $hasActive || $groupSlug === 'overview' ? ' open' : '' ?>>
                <summary><?= e($groupLabel) ?><?= icon('chevron', 'ico chev') ?></summary>
                <?php foreach ($visible as $slug => [$label, $ic]): $href = Modules::href($groupSlug, $slug); ?>
                <a href="<?= e($href) ?>" class="nav-item"<?= $href === $current ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
                <?php endforeach; ?>
            </details>
            <?php endforeach; ?>
        </nav>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <div class="main">
        <header class="topbar">
            <button class="icon-btn menu-toggle" type="button" data-sidebar-open aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu"><?= icon('menu') ?></button>
            <nav class="crumbs" aria-label="Breadcrumb">
                <a href="/app/dashboard">Beranda</a>
                <?php if (!empty($module)): ?>
                <?= icon('chevron') ?><span><?= e($module['groupLabel']) ?></span>
                <?= icon('chevron') ?><span aria-current="page"><?= e($module['label']) ?></span>
                <?php endif; ?>
            </nav>
            <details class="usermenu">
                <summary>
                    <span class="avatar" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
                    <span class="usermenu-text"><b><?= e($user['name']) ?></b><small><?= e($roleName) ?></small></span>
                    <?= icon('chevron', 'ico chev') ?>
                </summary>
                <div class="usermenu-pop">
                    <p><b><?= e($user['name']) ?></b><small><?= e($user['email']) ?></small></p>
                    <span class="role-chip"><?= icon('shield') ?><?= e($roleName) ?></span>
                    <form method="post" action="/app/logout">
                        <?= csrf_field() ?>
                        <button type="submit" class="menu-row"><?= icon('logout') ?> Logout</button>
                    </form>
                </div>
            </details>
        </header>
        <main class="content" id="konten">
            <?= flash_messages() ?>
            <?= $content ?>
        </main>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
