<?php /** @var array $products @var string $q @var array $stores @var int $branchId @var string $base */ ?>
<h1>Katalog</h1>
<form method="get" action="<?= e($base) ?>/katalog" class="filters panel">
    <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama kain, bahan, atau warna"></label>
    <label><span>Ambil di</span><select name="cabang"><?php foreach ($stores as $id => $s): ?><option value="<?= (int) $id ?>"<?= $id === $branchId ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
    <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Cari</button>
</form>
<?php if (!$products): ?><section class="panel empty"><p class="muted">Produk tidak ditemukan.</p></section><?php endif; ?>
<div class="catalog-grid">
    <?php foreach ($products as $p): ?>
    <a class="catalog-card" href="<?= e($base) ?>/p/<?= (int) $p['id'] ?>">
        <?php if ($p['photo_path']): ?><img src="/katalog/<?= e(strtolower($company['code'])) ?>/foto/<?= (int) $p['id'] ?>" alt="" loading="lazy" width="320" height="240"><?php endif; ?>
        <b translate="no"><?= e($p['name']) ?></b><small><?= e(trim(($p['category'] ?? '') . ' · ' . $p['variants'] . ' varian', ' ·')) ?></small>
    </a>
    <?php endforeach; ?>
</div>
