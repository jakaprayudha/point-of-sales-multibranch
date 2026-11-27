<?php /** @var array $variants @var array $filter @var array $categories @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('tag') ?></span>
    <div>
        <p class="eyebrow">Products</p>
        <h1>Variants</h1>
        <p class="muted">Semua varian (warna, motif, grade) dengan SKU, barcode, harga, dan stok <?= $user['branch'] ? 'di ' . e($user['branch']['name']) : 'di semua lokasi' ?>. Ubah varian melalui halaman produknya.</p>
    </div>
    <?php if ($user['scope'] === 'company' && Auth::can('products.variants.manage')): ?><div class="title-actions"><a class="btn btn-ghost" href="/app/products/merge"><?= icon('layers') ?> Gabung varian ganda</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/products/variants" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="SKU, barcode, warna, motif, atau nama produk"></label>
        <label><span>Kategori</span><select name="category" data-autosubmit><option value="">Semua</option>
            <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"<?= $filter['category'] === $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label><span>Stok</span><select name="stock" data-autosubmit><option value="">Semua</option><option value="available"<?= $filter['stock'] === 'available' ? ' selected' : '' ?>>Ada stok</option><option value="empty"<?= $filter['stock'] === 'empty' ? ' selected' : '' ?>>Kosong</option></select></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option><option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Aktif</option><option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($variants) ?> varian</span>
    </form>
    <?php if (!$variants): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('tag') ?></span><h3>Tidak ada varian</h3><p class="muted">Tidak ada varian yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Varian</th><th>SKU / Barcode</th><th>Kategori</th><th class="num">Harga</th><th class="num">Stok</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($variants as $v): $isLen = $v['sell_mode'] === 'length'; $active = $v['is_active'] && $v['product_active']; ?>
            <tr>
                <td><div class="person"><span class="sw lg" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></span>
                    <div><a class="row-link" href="/app/products/catalog/<?= (int) $v['product_id'] ?>"><b><?= e($v['product_name']) ?></b></a>
                    <small><?= e(implode(' · ', array_filter([$v['color_name'], $v['pattern'], $v['grade'] ? 'Grade ' . $v['grade'] : null]))) ?></small></div></div></td>
                <td><span class="mono"><?= e($v['sku']) ?></span><small class="mono"><?= e($v['barcode'] ?: '—') ?></small></td>
                <td><?= e($v['category_name'] ?: '—') ?></td>
                <td class="num nowrap">Rp <?= Num::format($v['price']) ?><small>/<?= $isLen ? 'm' : 'pcs' ?></small></td>
                <td class="num nowrap <?= (float) $v['stock'] <= 0 ? 'warn-text' : '' ?>"><?= $isLen ? Num::length($v['stock']) . ' m<small>' . (int) $v['rolls'] . ' roll</small>' : Num::format($v['stock']) . ' pcs' ?></td>
                <td><span class="badge <?= $active ? 'ok' : 'off' ?>"><?= $active ? 'Aktif' : ($v['product_active'] ? 'Nonaktif' : 'Produk nonaktif') ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
