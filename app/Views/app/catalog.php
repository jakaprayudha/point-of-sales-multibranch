<?php /** @var array $variants @var bool $canSeed @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('package') ?></span>
    <div>
        <p class="eyebrow">Products</p>
        <h1>Product Catalog</h1>
        <p class="muted">Produk, varian, harga, dan stok <?= $user['branch'] ? 'di ' . e($user['branch']['name']) : 'di semua lokasi' ?>. Form tambah dan ubah produk dibuat pada tahap berikutnya.</p>
    </div>
</div>
<?php if (!$variants): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('package') ?></span>
    <h2>Katalog masih kosong</h2>
    <p class="muted">Isi data demo untuk mencoba POS: 8 produk kain dan aksesori, 17 varian, serta roll dengan panjang berbeda di setiap cabang dan gudang aktif.</p>
    <?php if ($canSeed): ?>
    <form method="post" action="/app/products/catalog" data-confirm="Buat produk, varian, dan roll demo di semua lokasi aktif?">
        <?= csrf_field() ?><input type="hidden" name="action" value="seed_demo">
        <button class="btn btn-primary" type="submit"><?= icon('package') ?> Isi Data Demo</button>
    </form>
    <?php else: ?><p class="muted">Minta Admin HO untuk mengisi katalog.</p><?php endif; ?>
</section>
<?php else: ?>
<section class="panel">
    <div class="panel-head"><h2>Varian produk</h2><span class="pill-count"><?= count($variants) ?> varian</span></div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Produk</th><th>SKU / Barcode</th><th>Kategori</th><th class="num">Harga</th><th class="num">Stok</th></tr></thead>
            <tbody>
            <?php foreach ($variants as $v): $isLen = $v['sell_mode'] === 'length'; ?>
            <tr>
                <td><div class="person"><span class="sw lg" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></span>
                    <div><b><?= e($v['name']) ?> <?= e($v['color_name']) ?><?= $v['pattern'] ? ' · ' . e($v['pattern']) : '' ?></b>
                    <small><?= e(implode(' · ', array_filter([$v['material'], $v['width_cm'] ? 'lebar ' . (float) $v['width_cm'] . ' cm' : null]))) ?></small></div></div></td>
                <td><span class="mono"><?= e($v['sku']) ?></span><small class="mono"><?= e($v['barcode']) ?></small></td>
                <td><?= e($v['category']) ?></td>
                <td class="num nowrap">Rp <?= Num::format($v['price']) ?><small>/<?= $isLen ? 'm' : 'pcs' ?></small></td>
                <td class="num nowrap"><?= $isLen ? Num::length($v['roll_stock']) . ' m<small>' . (int) $v['roll_count'] . ' roll</small>' : Num::format($v['unit_stock']) . ' pcs' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
