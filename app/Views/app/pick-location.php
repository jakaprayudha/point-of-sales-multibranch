<?php /** @var array $module @var array $locations @var string $back @var string $kind store|warehouse|any */
$label = ['store' => 'cabang', 'warehouse' => 'gudang', 'any' => 'lokasi'][$kind] ?? 'lokasi'; ?>
<div class="page-title">
    <span class="ico-tile lg <?= $kind === 'any' ? '' : $kind ?>"><?= icon($module['icon']) ?></span>
    <div>
        <p class="eyebrow"><?= e($module['groupLabel']) ?></p>
        <h1><?= e($module['label']) ?></h1>
        <p class="muted">Pilih <?= $label ?> tempat Anda bekerja untuk melanjutkan.</p>
    </div>
</div>
<?php if (!$locations): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span>
    <h2>Belum ada <?= $label ?> aktif</h2>
    <?php if (Auth::can('admin.branches.manage')): ?><a class="btn btn-primary" href="/app/admin/branches#tambah"><?= icon('plus') ?> Buka Lokasi</a><?php endif; ?>
</section>
<?php else: ?>
<div class="branch-cards">
    <?php foreach ($locations as $b): $k = Company::kind($b['type']); ?>
    <form method="post" action="/app/branch/switch" class="branch-card">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit"><span class="ico-tile <?= $k ?>"><?= icon($k === 'store' ? 'store' : 'warehouse') ?></span>
            <span><b><?= e($b['name']) ?></b><small class="mono"><?= e($b['code']) ?></small></span><?= icon('arrow') ?></button>
    </form>
    <?php endforeach; ?>
</div>
<?php endif; ?>
