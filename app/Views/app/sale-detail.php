<?php /** @var array $sale */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/history">← Riwayat Penjualan</a></p>
        <h1 class="mono-title"><?= e($sale['sale_no']) ?></h1>
        <p class="muted"><?= e(format_datetime($sale['created_at'])) ?> · <?= e($sale['branch_name']) ?> · Kasir <?= e($sale['cashier_name']) ?> · <?= e($sale['customer_name'] ?: 'Walk-in customer') ?></p>
    </div>
    <div class="title-actions"><a class="btn btn-primary" href="/app/sales/receipt/<?= (int) $sale['id'] ?>?print=1" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak Struk</a></div>
</div>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Barang</h2><span class="badge ok">Selesai</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead>
                <tbody>
                <?php foreach ($sale['lines'] as $l): ?>
                <tr>
                    <td><b><?= e($l['description']) ?></b><small class="mono"><?= e($l['sku']) ?></small>
                        <?php foreach ($l['rolls'] ?? [] as $r): ?><small><?= icon('roll', 'ico tiny') ?> <span class="mono"><?= e($r['roll_code']) ?></span> · <?= Num::length($r['length']) ?> m</small><?php endforeach; ?></td>
                    <td class="num nowrap"><?= $l['uom'] === 'pcs' ? Num::format($l['qty']) . ' pcs' : Num::length($l['qty']) . ' ' . $l['uom'] . ($l['uom'] === 'yd' ? '<small>' . Num::length($l['base_qty']) . ' m</small>' : '') ?></td>
                    <td class="num nowrap">Rp <?= Num::format($l['unit_price']) ?><small>/<?= $l['uom'] === 'pcs' ? 'pcs' : 'm' ?></small></td>
                    <td class="num nowrap"><b>Rp <?= Num::format($l['line_total']) ?></b></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Pembayaran</h2></div>
        <dl class="kv">
            <div><dt>Subtotal</dt><dd>Rp <?= Num::format($sale['subtotal']) ?></dd></div>
            <div><dt>Diskon</dt><dd><?= (float) $sale['discount_total'] ? '− Rp ' . Num::format($sale['discount_total']) : 'Rp 0' ?></dd></div>
            <div class="kv-strong"><dt>Total</dt><dd>Rp <?= Num::format($sale['total']) ?></dd></div>
            <?php foreach ($sale['payments'] as $p): ?>
            <div><dt><?= e(Pos::PAYMENT_METHODS[$p['method']] ?? $p['method']) ?></dt><dd>Rp <?= Num::format($p['amount']) ?></dd></div>
            <?php endforeach; ?>
            <div><dt>Kembalian</dt><dd>Rp <?= Num::format($sale['change_amount']) ?></dd></div>
        </dl>
    </section>
</div>
