<?php
/** @var array $filter @var array $stock @var array $categories @var bool $canManage @var array $user */
$k = $stock['kpi'];
$where = $user['branch'] ? e($user['branch']['name']) : 'semua lokasi';
$filters = ['' => 'Ada stok', 'low' => 'Di bawah minimum (' . $k['low'] . ')', 'out' => 'Habis', 'transit' => 'Dalam perjalanan', 'damaged' => 'Rusak / karantina', 'dead' => 'Tidak bergerak ' . Stock::DEAD_DAYS . ' hari (' . $k['dead'] . ')'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('grid') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Stock Overview</h1>
        <p class="muted">Posisi stok di <?= $where ?>. Tersedia = stok fisik baik dikurangi reservasi pesanan dan roll yang dipilih untuk transfer.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan stok">
    <div class="stat"><span class="ico-tile"><?= icon('tag') ?></span><div><small>SKU berstok</small><strong><?= Num::format($k['skus']) ?></strong><em><?= Num::format($k['rolls']) ?> roll · <?= Num::format($k['pcs']) ?> pcs</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('roll') ?></span><div><small>Total panjang kain</small><strong><?= Num::length($k['length']) ?> m</strong><em>reserved <?= Num::length($k['reserved_len']) ?> m</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('truck') ?></span><div><small>Dalam perjalanan</small><strong><?= Num::length($k['transit_len']) ?> m</strong><em>rusak/karantina <?= Num::length($k['damaged_len']) ?> m</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>Nilai stok (HPP rata-rata)</small><strong><?= rp($k['value']) ?></strong><em><?= $k['low'] ?> di bawah minimum · <?= $k['out'] ?> habis</em></div></div>
</section>

<section class="panel">
    <form method="get" action="/app/inventory/overview" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="SKU, barcode, produk, atau warna"></label>
        <label><span>Kategori</span><select name="category" data-autosubmit><option value="">Semua</option>
            <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"<?= $filter['category'] === $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label><span>Tampilkan</span><select name="filter" data-autosubmit>
            <?php foreach ($filters as $kf => $label): ?><option value="<?= $kf ?>"<?= $filter['filter'] === $kf ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($stock['rows']) ?> varian</span>
    </form>
    <?php if (!$stock['rows']): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('grid') ?></span><h3>Tidak ada data</h3><p class="muted">Tidak ada stok yang sesuai filter. Stok masuk melalui penerimaan barang atau transfer.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Barang</th><th class="num">Fisik</th><th class="num">Reserved</th><th class="num">Tersedia</th><th class="num">Perjalanan</th><th class="num">Rusak</th><th class="num">Min / target</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($stock['rows'] as $r): $m = $r['sell_mode']; ?>
            <tr>
                <td><div class="person"><span class="sw" style="background:<?= e($r['color_hex'] ?: '#ccc') ?>"></span>
                    <div><?= stock_card_link((int) $r['id'], variant_label($r)) ?><small class="mono"><?= e($r['sku']) ?><?= $r['is_length'] ? ' · ' . $r['rolls'] . ' roll' : '' ?></small></div></div></td>
                <td class="num"><?= qty_text($r['on_hand'], $m) ?></td>
                <td class="num muted"><?= Num::isZero($r['reserved']) ? '—' : qty_text($r['reserved'], $m) ?></td>
                <td class="num"><b><?= qty_text($r['available'], $m) ?></b></td>
                <td class="num muted"><?= Num::isZero($r['transit']) ? '—' : qty_text($r['transit'], $m) ?></td>
                <td class="num muted"><?= Num::isZero($r['damaged']) ? '—' : qty_text($r['damaged'], $m) ?></td>
                <td class="num">
                    <?php if ($canManage && $user['branch']): ?>
                    <form method="post" action="/app/inventory/overview" class="rule-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="rule"><input type="hidden" name="variant_id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="q" value="<?= e($filter['q']) ?>"><input type="hidden" name="filter" value="<?= e($filter['filter']) ?>">
                        <input name="min_qty" value="<?= e(rtrim(rtrim($r['min_qty'], '0'), '.')) ?>" inputmode="decimal" aria-label="Stok minimum <?= e($r['sku']) ?>">
                        <input name="target_qty" value="<?= e(rtrim(rtrim($r['target_qty'], '0'), '.')) ?>" inputmode="decimal" aria-label="Stok target <?= e($r['sku']) ?>">
                        <button class="icon-btn sm" type="submit" title="Simpan"><?= icon('check') ?></button>
                    </form>
                    <?php else: ?><?= Num::isZero($r['min_qty']) ? '—' : qty_text($r['min_qty'], $m) . ' / ' . qty_text($r['target_qty'], $m) ?><?php endif; ?>
                </td>
                <td>
                    <?php if ($r['state'] === 'out'): ?><span class="badge off">Habis</span>
                    <?php elseif ($r['state'] === 'low'): ?><span class="badge warn">Di bawah minimum</span><?php if (!Num::isZero($r['suggest'])): ?><small class="block muted">saran isi <?= qty_text($r['suggest'], $m) ?></small><?php endif; ?>
                    <?php else: ?><span class="badge ok">Aman</span><?php endif; ?>
                    <?php if ($r['dead']): ?><small class="block warn-text">Tidak terjual <?= Stock::DEAD_DAYS ?>+ hari</small><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($canManage && !$user['branch']): ?><p class="note-box"><?= icon('pin') ?><span>Pilih satu lokasi di topbar untuk mengatur stok minimum dan target per lokasi.</span></p><?php endif; ?>
    <?php endif; ?>
</section>
