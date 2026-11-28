<?php /** @var array $sale */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('layers') ?></span>
    <div>
        <p class="eyebrow">Arsip penjualan</p>
        <h1 class="mono"><?= e($sale['sale_no']) ?></h1>
        <p class="muted"><?= e($sale['branch_name']) ?> · <?= e(format_datetime($sale['created_at'])) ?> · Kasir <?= e((string) $sale['cashier_name']) ?> · <?= e($sale['customer_name'] ?: 'Pelanggan umum') ?></p>
    </div>
    <div class="title-actions"><a class="btn btn-ghost btn-sm" href="/app/sales/history">← Riwayat</a></div>
</div>
<p class="note-box"><?= icon('alert') ?><span>Transaksi ini sudah diarsip: hanya bisa dilihat, tidak bisa diretur, di-void, atau dicetak ulang sebagai struk.<?= $sale['status'] === 'void' ? ' Status: VOID.' : '' ?></span></p>
<section class="panel">
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>SKU</th><th>Barang</th><th class="num">Qty</th><th class="num">Harga</th><th class="num">Jumlah</th></tr></thead>
        <tbody><?php foreach ($sale['lines'] as $l): ?><tr><td class="mono small"><?= e($l['sku']) ?></td><td><?= e($l['description']) ?></td>
            <td class="num"><?= e(Num::format($l['qty'])) ?> <?= e($l['uom']) ?></td><td class="num"><?= rp($l['unit_price']) ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr><?php endforeach; ?></tbody>
        <tfoot><tr><td colspan="4">Total</td><td class="num"><b><?= rp($sale['total']) ?></b></td></tr></tfoot>
    </table></div>
    <p class="muted small">Pembayaran: <?= e(implode(', ', array_map(fn ($p) => (Pos::PAYMENT_LABELS[$p['method']] ?? $p['method']) . ' ' . rp($p['amount']), $sale['payments']))) ?>
        <?php foreach ($sale['returns'] as $r): ?> · Retur <?= e($r['return_no']) ?> <?= rp($r['refund_amount']) ?><?php endforeach; ?></p>
</section>
