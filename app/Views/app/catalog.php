<?php /** @var array $products @var array $filter @var array $categories @var bool $canManage @var bool $hasAny @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('package') ?></span>
    <div>
        <p class="eyebrow">Products</p>
        <h1>Product Catalog</h1>
        <p class="muted">Master produk dan varian perusahaan. Stok yang tampil <?= $user['branch'] ? 'di ' . e($user['branch']['name']) : 'dari semua lokasi' ?>.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/products/catalog/new"><?= icon('plus') ?> Tambah Produk</a></div><?php endif; ?>
</div>

<?php if (!$hasAny): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('package') ?></span>
    <h2>Katalog masih kosong</h2>
    <p class="muted">Tambahkan produk pertama, atau isi data demo untuk langsung mencoba POS: 8 produk kain dan aksesori, 17 varian, serta roll dengan panjang berbeda di setiap lokasi aktif.</p>
    <?php if ($canManage): ?>
    <div class="actions-row">
        <a class="btn btn-primary" href="/app/products/catalog/new"><?= icon('plus') ?> Tambah Produk</a>
        <form method="post" action="/app/products/catalog" data-confirm="Buat produk, varian, dan roll demo di semua lokasi aktif?">
            <?= csrf_field() ?><input type="hidden" name="action" value="seed_demo">
            <button class="btn btn-ghost" type="submit"><?= icon('package') ?> Isi Data Demo</button>
        </form>
    </div>
    <?php else: ?><p class="muted">Minta Admin HO untuk mengisi katalog.</p><?php endif; ?>
</section>
<?php else: ?>
<section class="panel">
    <form method="get" action="/app/products/catalog" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nama, kode, brand, SKU, barcode, atau warna"></label>
        <label><span>Kategori</span><select name="category" data-autosubmit><option value="">Semua</option>
            <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"<?= $filter['category'] === $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label><span>Mode jual</span><select name="mode" data-autosubmit><option value="">Semua</option><option value="length"<?= $filter['mode'] === 'length' ? ' selected' : '' ?>>Kain (meter)</option><option value="unit"<?= $filter['mode'] === 'unit' ? ' selected' : '' ?>>Satuan (pcs)</option></select></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option><option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Aktif</option><option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($products) ?> produk</span>
    </form>
    <?php if (!$products): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('search') ?></span><h3>Tidak ada produk</h3><p class="muted">Tidak ada produk yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Produk</th><th>Kategori</th><th>Varian</th><th class="num">Harga</th><th class="num">Stok</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($products as $p): $isLen = $p['sell_mode'] === 'length'; ?>
            <tr>
                <td><div class="person">
                    <?php if ($p['photo_path']): ?><img class="thumb" src="/app/files/product/<?= (int) $p['id'] ?>" alt="" loading="lazy" width="44" height="44">
                    <?php else: ?><span class="thumb ph"><?= icon($isLen ? 'roll' : 'package') ?></span><?php endif; ?>
                    <div><a class="row-link" href="/app/products/catalog/<?= (int) $p['id'] ?>"><b><?= e($p['name']) ?></b></a>
                    <small><span class="mono"><?= e($p['code']) ?></span><?= $p['brand'] ? ' · ' . e($p['brand']) : '' ?><?= $p['material'] ? ' · ' . e($p['material']) : '' ?><?= $p['width_cm'] ? ' · ' . (float) $p['width_cm'] . ' cm' : '' ?></small></div></div></td>
                <td><?= e($p['category_name'] ?: '—') ?></td>
                <td><span class="swatch-row"><?php foreach (array_slice(explode(',', (string) $p['swatches']), 0, 8) as $hex): if ($hex === '') continue; ?><i class="sw" style="background:<?= e($hex) ?>"></i><?php endforeach; ?></span><small><?= (int) $p['variant_count'] ?> varian</small></td>
                <td class="num nowrap"><?php if ($p['price_min'] !== null): ?>Rp <?= Num::format($p['price_min']) ?><?= $p['price_max'] !== $p['price_min'] ? '–' . Num::format($p['price_max']) : '' ?><small>/<?= $isLen ? 'm' : 'pcs' ?></small><?php else: ?>—<?php endif; ?></td>
                <td class="num nowrap"><?= $isLen ? Num::length($p['roll_stock']) . ' m' : Num::format($p['unit_stock']) . ' pcs' ?></td>
                <td><span class="badge <?= $p['is_active'] ? 'ok' : 'off' ?>"><?= $p['is_active'] ? 'Aktif' : 'Nonaktif' ?></span><small><?= $isLen ? 'Kain · per meter' : 'Satuan · per pcs' ?></small></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>
