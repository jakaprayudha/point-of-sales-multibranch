<?php /** @var array $filter @var array $rolls @var bool $canManage @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('roll') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Roll Management</h1>
        <p class="muted">Setiap roll kain dengan panjang awal, sisa, batch, lokasi simpan, dan status · <?= $user['branch'] ? e($user['branch']['name']) : 'semua lokasi' ?>.</p>
    </div>
    <div class="title-actions"><a class="btn btn-ghost" href="/app/products/barcode?tab=roll"><?= icon('qr') ?> Cetak Label Roll</a></div>
</div>
<section class="panel">
    <form method="get" action="/app/inventory/rolls" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Kode roll, SKU, produk, warna, atau batch"></label>
        <label><span>Status</span><select name="status" data-autosubmit>
            <option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Semua aktif</option>
            <?php foreach (Stock::ROLL_STATUS as $s => [$label]): ?><option value="<?= $s ?>"<?= $filter['status'] === $s ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            <option value="all"<?= $filter['status'] === 'all' ? ' selected' : '' ?>>Semua, termasuk habis</option>
        </select></label>
        <label><span>Lokasi simpan</span><select name="bin" data-autosubmit><option value="">Semua</option><option value="none"<?= $filter['bin'] === 'none' ? ' selected' : '' ?>>Belum putaway</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($rolls) ?> roll</span>
    </form>
    <?php if (!$rolls): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('roll') ?></span><h3>Tidak ada roll</h3><p class="muted">Roll baru dibuat saat penerimaan barang (GRN).</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Roll</th><th>Barang</th><th>Lokasi</th><th class="num">Awal</th><th class="num">Sisa</th><th>Batch · supplier</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($rolls as $r): $pct = (float) $r['initial_length'] > 0 ? max(0, min(100, round((float) $r['remaining_length'] / (float) $r['initial_length'] * 100))) : 0; ?>
            <tr>
                <td><a class="mono" href="/app/inventory/rolls/<?= (int) $r['id'] ?>"><?= e($r['roll_code']) ?></a><small class="block muted">masuk <?= e(format_date($r['received_at'])) ?></small></td>
                <td><div class="person"><span class="sw" style="background:<?= e($r['color_hex'] ?: '#ccc') ?>"></span><div><?= e(variant_label($r)) ?><small class="mono"><?= e($r['sku']) ?></small></div></div></td>
                <td class="small"><span class="mono"><?= e($r['branch_code']) ?></span><?= $r['bin_location'] ? ' · <b class="mono">' . e($r['bin_location']) . '</b>' : '' ?></td>
                <td class="num"><?= Num::length($r['initial_length']) ?> m</td>
                <td class="num"><b><?= Num::length($r['remaining_length']) ?> m</b><span class="meter sm"><i style="width:<?= $pct ?>%"></i></span>
                    <?= (float) $r['order_reserved'] > 0 ? '<small class="block muted">pesanan ' . Num::length($r['order_reserved']) . ' m</small>' : '' ?></td>
                <td class="small"><?= e($r['batch'] ?: '—') ?><small class="block muted"><?= e($r['supplier_name'] ?? '') ?></small></td>
                <td><?= status_badge(Stock::ROLL_STATUS, $r['status']) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
