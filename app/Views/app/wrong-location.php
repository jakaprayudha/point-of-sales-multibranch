<?php
/** @var array $module @var array $user */
$need = $module['location'];
$here = $user['branch'];
$targets = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === $need);
?>
<section class="panel empty">
    <span class="empty-ico"><?= icon($need === 'store' ? 'store' : 'warehouse') ?></span>
    <h1 class="h2"><?= e($module['label']) ?> tersedia di <?= $need === 'store' ? 'cabang' : 'gudang' ?></h1>
    <p class="muted">Anda sedang berada di <b><?= e($here['name']) ?></b> (<?= strtolower(Company::KIND_LABELS[Company::kind($here['type'])]) ?>).
        <?= $need === 'store' ? 'Menu penjualan hanya ada di cabang.' : 'Menu pembelian dan stok hanya ada di gudang.' ?></p>
    <?php if ($targets): ?>
    <div class="switch-list">
        <?php foreach ($targets as $b): ?>
        <form method="post" action="/app/branch/switch">
            <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="<?= e(Modules::href($module['group'], $module['slug'])) ?>">
            <button class="btn btn-ghost" type="submit"><?= icon('arrow') ?> Pindah ke <?= e($b['name']) ?></button>
        </form>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($user['scope'] !== 'branch'): ?>
    <form method="post" action="/app/branch/switch">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="0"><input type="hidden" name="back" value="<?= e(Modules::href($module['group'], $module['slug'])) ?>">
        <button class="btn btn-primary" type="submit"><?= icon('branches') ?> Lihat semua lokasi</button>
    </form>
    <?php endif; ?>
</section>
