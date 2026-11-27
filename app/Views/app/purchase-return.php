<?php /** @var array $ret */ $r = $ret; ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/returns">← Purchase Returns</a></p>
        <h1 class="mono"><?= e($r['return_no']) ?></h1>
        <p class="muted"><?= e($r['supplier_name']) ?> · <?= e($r['branch_name']) ?> · <?= e(format_datetime($r['created_at'])) ?> · <?= e($r['created_by_name']) ?></p>
    </div>
    <div class="title-actions"><a class="btn btn-ghost" href="/app/purchasing/returns/<?= (int) $r['id'] ?>/print" target="_blank" rel="noopener"><?= icon('receipt') ?> Nota retur</a></div>
</div>
<section class="info-grid">
    <div><small>Alasan</small><b><?= e(Purchasing::RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></b></div>
    <div><small>Nilai retur</small><b><?= rp($r['total']) ?></b></div>
    <div><small>Penyelesaian</small><b><?= e(Purchasing::SETTLEMENTS[$r['settlement']]) ?><?= $r['refund_method'] ? ' · ' . e(Purchasing::PAY_METHODS[$r['refund_method']] ?? '') : '' ?></b></div>
    <div><small><?= $r['payment_no'] ? 'Potongan hutang' : 'GRN asal' ?></small><b class="mono"><?= e($r['payment_no'] ?: ($r['grn_no'] ?? '—')) ?></b></div>
</section>
<?php if ($r['note']): ?><div class="notice info"><?= icon('alert') ?><span><?= e($r['note']) ?></span></div><?php endif; ?>
<section class="panel">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th>Roll</th><th class="num">Jumlah</th><th class="num">Harga beli</th><th class="num">Nilai</th></tr></thead>
        <tbody><?php foreach ($r['lines'] as $l): ?>
        <tr><td><?= e(variant_label($l)) ?><small class="block mono muted"><?= e($l['sku']) ?></small></td>
            <td class="mono small"><?= $l['roll_id'] ? '<a href="/app/inventory/rolls/' . (int) $l['roll_id'] . '">' . e($l['roll_code']) . '</a>' : '—' ?></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td><td class="num"><?= rp($l['unit_cost']) ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><td colspan="4"><b>Total</b></td><td class="num"><b><?= rp($r['total']) ?></b></td></tr></tfoot>
    </table></div>
</section>
