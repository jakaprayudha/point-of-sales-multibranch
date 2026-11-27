<?php /** @var array $meta @var array $items @var string $q @var int $cat @var array $cats */ $show = $meta['cfg']['catalog_show_prices'] === '1'; ?>
<form method="get" action="/katalog/<?= e($meta['slug']) ?>" class="catalog-search">
    <label class="sr-only" for="cq">Cari</label><input id="cq" name="q" value="<?= e($q) ?>" placeholder="Cari kain, warna, bahan…">
    <label class="sr-only" for="ck">Kategori</label><select id="ck" name="kategori"><option value="">Semua kategori</option><?php foreach ($cats as $id => $label): ?><option value="<?= (int) $id ?>"<?= $cat === (int) $id ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    <button type="submit" class="btn btn-primary">Cari</button>
</form>
<p class="muted small"><?= count($items) ?> produk</p>
<div class="catalog-grid">
    <?php foreach ($items as $it): ?>
    <a class="catalog-card" href="/katalog/<?= e($meta['slug']) ?>/p/<?= (int) $it['id'] ?>">
        <?php if ($it['photo_path']): ?><img src="/katalog/<?= e($meta['slug']) ?>/foto/<?= (int) $it['id'] ?>" alt="<?= e($it['name']) ?>" loading="lazy"><?php else: ?><span class="catalog-noimg"><?= icon('roll') ?></span><?php endif; ?>
        <b><?= e($it['name']) ?></b>
        <small><?= e(implode(' · ', array_filter([$it['category'], $it['material'], $it['width_cm'] ? 'lebar ' . rtrim(rtrim((string) $it['width_cm'], '0'), '.') . ' cm' : null]))) ?></small>
        <small><?= (int) $it['variants'] ?> warna/motif<?= $show ? ' · mulai ' . rp($it['price_from']) . ($it['sell_mode'] === 'length' ? '/m' : '/pcs') : '' ?></small>
    </a>
    <?php endforeach; ?>
</div>
