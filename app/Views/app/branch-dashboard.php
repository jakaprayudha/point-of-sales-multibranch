<?php
/** @var array $user @var ?array $branch @var array $admins */
$groupsByKind = ['store' => [], 'warehouse' => []];
foreach ($user['branches'] as $b) {
    $groupsByKind[Company::kind($b['type'])][] = $b;
}
?>
<?php if (!$branch): ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('pin') ?></span>
    <div>
        <p class="eyebrow">Overview</p>
        <h1>Dashboard Lokasi</h1>
        <p class="muted">Pilih cabang untuk melihat penjualan, atau gudang untuk melihat pembelian dan stok.</p>
    </div>
</div>
<?php if (!$user['branches']): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('store') ?></span>
    <h2>Belum ada cabang atau gudang aktif</h2>
    <p class="muted"><?= $user['company_id'] === null ? 'Lokasi dikelola oleh Admin HO di setiap perusahaan klien.' : 'Buka cabang atau gudang pertama untuk mulai mengelola data per lokasi.' ?></p>
    <?php if (Auth::can('admin.branches.manage') && $user['company_id'] !== null): ?><a class="btn btn-primary" href="/app/admin/branches#tambah"><?= icon('plus') ?> Buka Lokasi</a><?php endif; ?>
</section>
<?php else: ?>
<?php foreach ($groupsByKind as $kind => $list): if (!$list) continue; ?>
<section class="location-group">
    <h2 class="group-title"><span class="ico-tile sm <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span><?= $kind === 'store' ? 'Cabang · penjualan' : 'Gudang · pembelian &amp; stok' ?></h2>
    <div class="branch-cards">
        <?php foreach ($list as $b): ?>
        <form method="post" action="/app/branch/switch" class="branch-card">
            <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="/app/overview/cabang">
            <button type="submit">
                <span class="ico-tile <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span>
                <span><b><?= e($b['name']) ?></b><small><span class="mono"><?= e($b['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$b['type']] ?? '') ?></small></span>
                <?= icon('arrow') ?>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<?php endif; ?>

<?php else:
    $kind = Company::kind($branch['type']);
    $isStore = $kind === 'store';
    $stats = $isStore
        ? [['Penjualan hari ini', 'chart'], ['Transaksi', 'receipt'], ['Kas kasir', 'cash'], ['Transfer masuk', 'truck']]
        : [['Total stok', 'roll'], ['Penerimaan hari ini', 'package'], ['PO tertunda', 'clipboard'], ['Pengiriman ke cabang', 'truck']];
    $quick = $isStore
        ? [['sales', 'pos'], ['sales', 'history'], ['sales', 'returns'], ['customers', 'list'], ['finance', 'cash'], ['transfers', 'receiving']]
        : [['purchasing', 'orders'], ['warehouse', 'receiving'], ['inventory', 'rolls'], ['inventory', 'opname'], ['warehouse', 'dispatch'], ['transfers', 'requests']];
?>
<div class="page-title">
    <span class="ico-tile lg <?= $kind ?>"><?= icon($isStore ? 'store' : 'warehouse') ?></span>
    <div>
        <p class="eyebrow"><?= $isStore ? 'Dashboard Cabang · Penjualan' : 'Dashboard Gudang · Pembelian & stok' ?></p>
        <h1><?= e($branch['name']) ?></h1>
        <p class="muted"><span class="mono"><?= e($branch['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$branch['type']] ?? '') ?><?= $branch['region'] ? ' · ' . e($branch['region']) : '' ?><?= $branch['address'] ? ' · ' . e($branch['address']) : '' ?></p>
    </div>
    <?php if ($user['scope'] !== 'branch'): ?>
    <form method="post" action="/app/branch/switch" class="title-actions">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="0"><input type="hidden" name="back" value="/app/dashboard">
        <button class="btn btn-ghost" type="submit"><?= icon('branches') ?> Kembali ke semua lokasi</button>
    </form>
    <?php endif; ?>
</div>

<section class="stats" aria-label="Ringkasan <?= $isStore ? 'cabang' : 'gudang' ?>">
    <?php foreach ($stats as [$label, $ic]): ?>
    <div class="stat"><span class="ico-tile <?= $kind ?>"><?= icon($ic) ?></span><div><small><?= $label ?></small><strong>—</strong><em>Belum ada data</em></div></div>
    <?php endforeach; ?>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2><?= $isStore ? 'Menu penjualan' : 'Menu pembelian & stok' ?></h2></div>
        <div class="quick-grid">
            <?php foreach ($quick as [$g, $i]):
                if (!Auth::can("$g.$i.view")) continue; $m = Modules::find($g, $i); ?>
            <a class="quick" href="<?= e(Modules::href($g, $i)) ?>"><span class="ico-tile sm <?= $kind ?>"><?= icon($m['icon']) ?></span><span><b><?= e($m['label']) ?></b><small><?= e($m['description']) ?></small></span></a>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="panel">
        <div class="panel-head"><h2><?= $isStore ? 'Admin Cabang' : 'Admin Gudang' ?></h2><?php if (Auth::can('admin.branches.manage')): ?><a class="btn btn-ghost btn-sm" href="/app/admin/branches/<?= (int) $branch['id'] ?>">Kelola</a><?php endif; ?></div>
        <?php if (!$admins): ?>
        <p class="muted">Belum ada admin di lokasi ini.</p>
        <?php else: ?>
        <ul class="people">
            <?php foreach ($admins as $a): ?>
            <li><span class="avatar sm" aria-hidden="true"><?= e(initials($a['name'])) ?></span><span><b><?= e($a['name']) ?></b><small><?= e((string) $a['role_names']) ?> · Login terakhir: <?= e(format_datetime($a['last_login_at'])) ?></small></span>
                <span class="badge <?= $a['is_active'] ? 'ok' : 'off' ?>"><?= $a['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>
