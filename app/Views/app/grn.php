<?php /** @var array $grn */
$rollsBy = [];
foreach ($grn['rolls'] as $r) {
    $rollsBy[(int) $r['variant_id']][] = $r;
} ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('package') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/warehouse/receiving">← Receiving</a></p>
        <h1 class="mono"><?= e($grn['grn_no']) ?></h1>
        <p class="muted"><?= e(format_datetime($grn['created_at'])) ?> · <?= e($grn['branch_name']) ?> · oleh <?= e($grn['user_name']) ?></p>
    </div>
    <div class="title-actions">
        <a class="btn btn-ghost" href="/app/warehouse/receiving/<?= (int) $grn['id'] ?>?print=1" target="_blank"><?= icon('files') ?> Cetak GRN</a>
        <a class="btn btn-ghost" href="/app/warehouse/putaway"><?= icon('warehouse') ?> Putaway</a>
        <?php if (!empty($grn['supplier_id']) && Auth::can('purchasing.returns.manage')): ?><a class="btn btn-ghost" href="/app/purchasing/returns/new?supplier_id=<?= (int) $grn['supplier_id'] ?>"><?= icon('swap') ?> Retur ke supplier</a><?php endif; ?>
    </div>
</div>
<section class="info-grid">
    <div><small>Supplier</small><b><?= e($grn['supplier_name'] ?? '—') ?></b></div>
    <div><small>PO</small><b><?= $grn['po_no'] ? '<a href="/app/purchasing/orders/' . (int) $grn['po_id'] . '">' . e($grn['po_no']) . '</a>' : 'Tanpa PO' ?></b></div>
    <div><small>Surat jalan</small><b><?= e($grn['supplier_ref'] ?: '—') ?></b></div>
    <div><small>Nilai (barang baik<?= $grn['po_id'] ? ' + PPN' : '' ?>)</small><b><?= rp($grn['total_cost']) ?></b></div>
    <?php if ((float) ($grn['landed_cost'] ?? 0)): ?><div><small>Biaya tambahan (masuk HPP)</small><b><?= rp($grn['landed_cost']) ?></b></div><?php endif; ?>
</section>
<?php if ($grn['note']): ?><div class="notice info"><?= icon('files') ?><span><?= e($grn['note']) ?></span></div><?php endif; ?>
<section class="panel">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th>Batch</th><th class="num">Diterima baik</th><th class="num">Rusak</th><th class="num">Harga beli</th><th class="num">Nilai</th></tr></thead>
        <tbody>
        <?php foreach ($grn['lines'] as $l): ?>
        <tr>
            <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $l['variant_id'], variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div>
                <?php if (!empty($rollsBy[(int) $l['variant_id']])): ?><div class="roll-chips">
                    <?php foreach ($rollsBy[(int) $l['variant_id']] as $r): ?><a href="/app/inventory/rolls/<?= (int) $r['id'] ?>" class="tag<?= $r['status'] === 'damaged' ? ' warn' : '' ?>"><span class="mono"><?= e($r['roll_code']) ?></span> <?= Num::length($r['initial_length']) ?> m<?= $r['bin_location'] ? ' · ' . e($r['bin_location']) : '' ?></a><?php endforeach; ?>
                </div><?php endif; ?></td>
            <td class="small"><?= e($l['batch'] ?? '—') ?></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?><?= $l['roll_count'] ? '<small class="block muted">' . (int) $l['roll_count'] . ' roll</small>' : '' ?></td>
            <td class="num"><?= Num::isZero($l['damaged_qty']) ? '—' : '<span class="warn-text">' . qty_text($l['damaged_qty'], $l['sell_mode']) . '</span>' ?></td>
            <td class="num"><?= rp($l['unit_cost']) ?></td>
            <td class="num"><?= rp($l['line_total']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="note-box"><?= icon('shield') ?><span>Barang rusak tidak dihitung dalam hutang supplier. Roll rusak tersimpan berstatus "Rusak" untuk klaim ke supplier.</span></p>
</section>
