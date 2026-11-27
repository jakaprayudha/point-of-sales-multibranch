<?php /** @var string $tab @var array $items @var string $q @var array $sizes @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('qr') ?></span>
    <div>
        <p class="eyebrow">Products</p>
        <h1>Barcode &amp; Label</h1>
        <p class="muted">Cetak label barcode Code 128 untuk varian (dengan harga), label roll (barcode atau QR), dan label rak (QR)<?= $user['branch'] ? ' di ' . e($user['branch']['name']) : '' ?>. Label dapat dipindai di POS.</p>
    </div>
</div>
<nav class="tabs" aria-label="Jenis label">
    <a href="/app/products/barcode"<?= $tab === 'variant' ? ' aria-current="page"' : '' ?>><?= icon('tag') ?> Label varian</a>
    <a href="/app/products/barcode?tab=roll"<?= $tab === 'roll' ? ' aria-current="page"' : '' ?>><?= icon('roll') ?> Label roll</a>
    <a href="/app/products/barcode?tab=bin"<?= $tab === 'bin' ? ' aria-current="page"' : '' ?>><?= icon('grid') ?> Label rak</a>
</nav>
<section class="panel">
    <form method="get" action="/app/products/barcode" class="filters">
        <?php if ($tab !== 'variant'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= ['roll' => 'Kode roll, SKU, produk, atau warna', 'bin' => 'Kode rak', 'variant' => 'SKU, barcode, produk, atau warna'][$tab] ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($items) ?> <?= ['roll' => 'roll', 'bin' => 'rak', 'variant' => 'varian'][$tab] ?></span>
    </form>
    <?php if (!$items): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('qr') ?></span><h3>Tidak ada data</h3><p class="muted"><?= ['roll' => 'Tidak ada roll dengan stok di lokasi ini.', 'bin' => 'Belum ada rak aktif. Buat rak di Warehouse › Bin Locations.', 'variant' => 'Tidak ada varian aktif yang sesuai.'][$tab] ?></p></div>
    <?php else: ?>
    <form method="post" action="/app/products/barcode/print" target="_blank" class="label-form">
        <?= csrf_field() ?><input type="hidden" name="kind" value="<?= $tab ?>">
        <div class="table-wrap">
            <table class="table">
                <?php if ($tab === 'variant'): ?>
                <thead><tr><th>Varian</th><th>Barcode</th><th class="num">Harga</th><th class="num">Jumlah label</th></tr></thead>
                <tbody>
                <?php foreach ($items as $v): ?>
                <tr><td><span class="color"><i class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></i><b><?= e(trim($v['name'] . ' ' . $v['color_name'] . ' ' . ($v['pattern'] ?? ''))) ?></b></span><small class="mono"><?= e($v['sku']) ?></small></td>
                    <td class="mono"><?= e($v['barcode'] ?: $v['sku']) ?></td>
                    <td class="num nowrap">Rp <?= Num::format($v['price']) ?><small>/<?= $v['sell_mode'] === 'length' ? 'm' : 'pcs' ?></small></td>
                    <td class="num"><input class="label-qty" type="number" min="0" max="200" name="qty[<?= (int) $v['id'] ?>]" value="0" aria-label="Jumlah label <?= e($v['sku']) ?>"></td></tr>
                <?php endforeach; ?>
                </tbody>
                <?php elseif ($tab === 'bin'): ?>
                <thead><tr><th><input type="checkbox" data-check-all aria-label="Pilih semua rak"></th><th>Rak</th><th>Zona</th><th>Lokasi</th><th class="num">Roll</th></tr></thead>
                <tbody>
                <?php foreach ($items as $bn): ?>
                <tr><td><input type="checkbox" name="bin[]" value="<?= (int) $bn['id'] ?>" aria-label="Pilih rak <?= e($bn['code']) ?>"></td>
                    <td class="mono"><b><?= e($bn['code']) ?></b></td><td><?= e((string) $bn['zone']) ?></td><td><?= e($bn['loc']) ?></td><td class="num"><?= (int) $bn['rolls'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <?php else: ?>
                <thead><tr><th><input type="checkbox" data-check-all aria-label="Pilih semua roll"></th><th>Roll</th><th>Barang</th><th>Lokasi</th><th class="num">Sisa</th></tr></thead>
                <tbody>
                <?php foreach ($items as $r): ?>
                <tr><td><input type="checkbox" name="roll[]" value="<?= (int) $r['id'] ?>" aria-label="Pilih <?= e($r['roll_code']) ?>"></td>
                    <td class="mono"><b><?= e($r['roll_code']) ?></b><small><?= e($r['batch'] ?: '') ?></small></td>
                    <td><span class="color"><i class="sw" style="background:<?= e($r['color_hex'] ?: '#ccc') ?>"></i><?= e(trim($r['name'] . ' ' . $r['color_name'] . ' ' . ($r['pattern'] ?? ''))) ?></span><small class="mono"><?= e($r['sku']) ?></small></td>
                    <td><?= e($r['loc']) ?></td>
                    <td class="num nowrap"><?= Num::length($r['remaining_length']) ?> m<small>awal <?= Num::length($r['initial_length']) ?> m</small></td></tr>
                <?php endforeach; ?>
                </tbody>
                <?php endif; ?>
            </table>
        </div>
        <div class="label-bar">
            <label><span>Ukuran label</span><select name="size"><?php foreach ($sizes as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
            <?php if ($tab === 'roll'): ?><label><span>Kode</span><select name="format"><option value="barcode">Barcode Code 128</option><option value="qr">QR (pindai dengan kamera HP)</option></select></label><?php endif; ?>
            <?php if ($tab === 'variant'): ?><label class="check inline"><input type="checkbox" name="show_price" value="1" checked><span>Tampilkan harga</span></label><?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= icon('receipt') ?> Cetak Label</button>
        </div>
    </form>
    <?php endif; ?>
</section>
