<?php
/** @var array $meta @var string $content @var array $user @var ?array $module */
$current = $meta['path'];
$roleName = implode(', ', $user['roles']) ?: 'Tanpa peran';
$isVendor = Auth::isSuperAdmin() && $user['company_id'] === null;
$branchLabel = $user['branch']['name'] ?? 'Semua lokasi';
$branchKind = $user['branch'] ? Company::kind($user['branch']['type']) : null;
$kindWord = $branchKind ? Company::KIND_LABELS[$branchKind] : 'Lokasi';
$byKind = ['store' => [], 'warehouse' => []];
foreach ($user['branches'] as $b) {
    $byKind[Company::kind($b['type'])][] = $b;
}
?>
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
<body class="app-body">
<div class="net-pill" id="net-pill" role="status" hidden>Offline — data bisa tidak terbaru</div>
<a class="skip" href="#konten">Lewati ke konten</a>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Menu aplikasi">
        <div class="sidebar-head">
            <a href="/app/dashboard" class="sidebar-logo"><img src="/assets/img/logo-white.svg" alt="Joinner POS" width="140" height="30"></a>
            <button class="icon-btn sidebar-close" type="button" data-sidebar-close aria-label="Tutup menu"><?= icon('plus') ?></button>
        </div>
        <?php if ($isVendor): ?>
        <div class="sidebar-company vendor"><span><?= icon('shield') ?></span><div><small>Akun vendor</small><b>Platform Joinner POS</b></div></div>
        <?php else: ?>
        <div class="sidebar-company"><span><?= icon('store') ?></span><div><small>Perusahaan</small><b><?= e((string) $user['company_name']) ?></b><em><?= icon($branchKind === 'warehouse' ? 'warehouse' : 'pin') ?><?= e($branchLabel) ?></em></div></div>
        <?php endif; ?>
        <nav class="nav">
            <?php foreach (Modules::all() as $groupSlug => [$groupLabel, $items]):
                $visible = array_filter($items, fn ($_, $slug) => Auth::can("$groupSlug.$slug.view"), ARRAY_FILTER_USE_BOTH);
                if (!$visible) continue;
                $hasActive = false;
                foreach ($visible as $slug => $_) {
                    $h = Modules::href($groupSlug, $slug);
                    if ($h === $current || str_starts_with($current, $h . '/')) $hasActive = true;
                }
            ?>
            <details class="nav-group<?= $groupSlug === 'platform' ? ' platform' : '' ?>"<?= $hasActive || in_array($groupSlug, ['overview', 'platform'], true) ? ' open' : '' ?>>
                <summary><?= e($groupLabel) ?><?= icon('chevron', 'ico chev') ?></summary>
                <?php foreach ($visible as $slug => [$label, $ic]): $href = Modules::href($groupSlug, $slug); ?>
                <a href="<?= e($href) ?>" class="nav-item"<?= $href === $current || str_starts_with($current, $href . '/') ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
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
                <?= icon('chevron') ?><span<?= empty($module['crumb']) ? ' aria-current="page"' : '' ?>><?= e($module['label']) ?></span>
                <?php if (!empty($module['crumb'])): ?><?= icon('chevron') ?><span aria-current="page"><?= e($module['crumb']) ?></span><?php endif; ?>
                <?php endif; ?>
            </nav>
            <?php if ($user['company_id'] !== null): ?>
            <?php if ($user['scope'] === 'branch' && count($user['branches']) === 1): ?>
            <span class="branch-switch static <?= $branchKind ?>" title="Lokasi Anda"><?= icon($branchKind === 'warehouse' ? 'warehouse' : 'store') ?><span><small><?= $kindWord ?></small><b><?= e($branchLabel) ?></b></span></span>
            <?php else: ?>
            <details class="branch-switch <?= $branchKind ?>">
                <summary aria-label="Pilih lokasi, saat ini <?= e($branchLabel) ?>"><?= icon($branchKind === 'warehouse' ? 'warehouse' : ($branchKind ? 'store' : 'pin')) ?><span><small><?= $kindWord ?></small><b><?= e($branchLabel) ?></b></span><?= icon('chevron', 'ico chev') ?></summary>
                <div class="branch-pop">
                    <p class="pop-title">Lihat data</p>
                    <?php if ($user['scope'] !== 'branch'): ?>
                    <form method="post" action="/app/branch/switch">
                        <?= csrf_field() ?><input type="hidden" name="branch_id" value="0"><input type="hidden" name="back" value="<?= e($current) ?>">
                        <button type="submit" class="pop-row"<?= $user['branch'] ? '' : ' aria-current="true"' ?>><?= icon('branches') ?><span>Semua lokasi<small>Tampilan kantor pusat</small></span></button>
                    </form>
                    <?php endif; ?>
                    <?php foreach ($byKind as $k => $list): if (!$list) continue; ?>
                    <p class="pop-title"><?= $k === 'store' ? 'Cabang · penjualan' : 'Gudang · pembelian & stok' ?></p>
                    <?php foreach ($list as $b): ?>
                    <form method="post" action="/app/branch/switch">
                        <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($current) ?>">
                        <button type="submit" class="pop-row"<?= ($user['branch']['id'] ?? null) == $b['id'] ? ' aria-current="true"' : '' ?>><?= icon($k === 'store' ? 'store' : 'warehouse') ?><span><?= e($b['name']) ?><small class="mono"><?= e($b['code']) ?></small></span></button>
                    </form>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                    <?php if (!$user['branches']): ?><p class="pop-empty">Belum ada cabang atau gudang aktif.</p><?php endif; ?>
                    <?php if (Auth::can('admin.branches.manage')): ?><a class="pop-link" href="/app/admin/branches"><?= icon('plus') ?> Kelola cabang &amp; gudang</a><?php endif; ?>
                </div>
            </details>
            <?php endif; ?>
            <?php endif; ?>
            <?php if ($user['company_id'] !== null): $helpKey = Help::key($module ?? null); $helpTopic = $helpKey ? Help::topic($helpKey) : null; ?>
            <details class="helpmenu">
                <summary class="icon-btn" aria-label="Bantuan untuk halaman ini" data-help-open>?</summary>
                <div class="help-pop" role="dialog" aria-label="Bantuan">
                    <?php if ($helpTopic): ?>
                    <p class="pop-title"><?= e($helpTopic['group']) ?></p>
                    <h2><?= e($helpTopic['title']) ?></h2>
                    <p class="muted small"><?= e($helpTopic['summary']) ?></p>
                    <ol class="help-steps"><?php foreach ($helpTopic['steps'] as $st): ?><li><?= e($st) ?></li><?php endforeach; ?></ol>
                    <?php foreach ($helpTopic['faq'] as [$fq, $fa]): ?><details class="help-faq"><summary><?= e($fq) ?></summary><p><?= e($fa) ?></p></details><?php endforeach; ?>
                    <?php if ($helpTopic['tour']): ?><button type="button" class="btn btn-primary btn-sm" data-tour-start>Mulai tur halaman ini</button><?php endif; ?>
                    <?php else: ?>
                    <p class="muted small">Belum ada panduan khusus untuk halaman ini.</p>
                    <?php endif; ?>
                    <a class="pop-link" href="/app/help">Pusat bantuan · semua panduan</a>
                </div>
            </details>
            <?php if ($helpTopic && $helpTopic['tour']): ?><script type="application/json" id="tour-data"><?= json_encode(['key' => $helpKey, 'steps' => Help::TOURS[$helpKey]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script><?php endif; ?>
            <?php endif; ?>
            <?php if ($user['company_id'] !== null): $unreadN = Notifications::unread((int) $user['id']); ?>
            <a class="bell" href="/app/notifications" aria-label="Notifikasi<?= $unreadN ? ", $unreadN belum dibaca" : '' ?>"><?= icon('bell') ?><?php if ($unreadN): ?><span class="bell-count"><?= $unreadN > 99 ? '99+' : $unreadN ?></span><?php endif; ?></a>
            <?php endif; ?>
            <details class="usermenu">
                <summary>
                    <span class="avatar" aria-hidden="true"><?= e(initials($user['name'])) ?></span>
                    <span class="usermenu-text"><b><?= e($user['name']) ?></b><small><?= e($roleName) ?></small></span>
                    <?= icon('chevron', 'ico chev') ?>
                </summary>
                <div class="usermenu-pop">
                    <p><b><?= e($user['name']) ?></b><small><?= e((string) $user['username']) ?> · <?= e($user['email']) ?></small></p>
                    <span class="role-chip"><?= icon('shield') ?><?= e($roleName) ?></span>
                    <a class="menu-row" href="/app/account/password"><?= icon('lock') ?> Ganti password</a>
                    <a class="menu-row" href="/app/account/security"><?= icon('shield') ?> Login 2 langkah</a>
                    <a class="menu-row" href="/app/account/sessions"><?= icon('clock') ?> Perangkat & sesi</a>
                    <form method="post" action="/app/account/locale">
                        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($current) ?>">
                        <?php $other = Lang::current() === 'en' ? 'id' : 'en'; ?><input type="hidden" name="locale" value="<?= $other ?>">
                        <button type="submit" class="menu-row" translate="no"><?= icon('swap') ?> <?= $other === 'en' ? 'English' : 'Bahasa Indonesia' ?></button>
                    </form>
                    <button type="button" class="menu-row" id="pwa-install" hidden><?= icon('download') ?> Pasang aplikasi</button>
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
