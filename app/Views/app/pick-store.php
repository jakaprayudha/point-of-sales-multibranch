<?php /** @var array $module @var array $stores @var string $back */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon($module['icon']) ?></span>
    <div>
        <p class="eyebrow"><?= e($module['groupLabel']) ?></p>
        <h1><?= e($module['label']) ?></h1>
        <p class="muted">Menu ini dijalankan di cabang. Pilih cabang tempat Anda bertransaksi.</p>
    </div>
</div>
<?php if (!$stores): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('store') ?></span>
    <h2>Belum ada cabang aktif</h2>
    <p class="muted">Buka cabang (lokasi penjualan) terlebih dahulu.</p>
    <?php if (Auth::can('admin.branches.manage')): ?><a class="btn btn-primary" href="/app/admin/branches#tambah"><?= icon('plus') ?> Buka Cabang</a><?php endif; ?>
</section>
<?php else: ?>
<div class="branch-cards">
    <?php foreach ($stores as $b): ?>
    <form method="post" action="/app/branch/switch" class="branch-card">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit"><span class="ico-tile store"><?= icon('store') ?></span>
            <span><b><?= e($b['name']) ?></b><small class="mono"><?= e($b['code']) ?></small></span><?= icon('arrow') ?></button>
    </form>
    <?php endforeach; ?>
</div>
<?php endif; ?>
