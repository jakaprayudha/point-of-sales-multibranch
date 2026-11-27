<?php /** @var array $po @var array $cfg */ ?>
<div class="sheet">
    <div class="doc-head">
        <div><h1>PURCHASE ORDER</h1><p class="mono"><?= e($po['po_no']) ?></p></div>
        <div style="text-align:right"><b><?= e(db()->query('SELECT name FROM companies WHERE id = ' . (int) $po['company_id'])->fetchColumn()) ?></b>
            <p class="muted"><?= e($cfg['address']) ?></p><p class="muted"><?= e(trim($cfg['phone'] . ' ' . $cfg['email'])) ?></p><?= $cfg['tax_id'] ? '<p class="muted">NPWP ' . e($cfg['tax_id']) . '</p>' : '' ?></div>
    </div>
    <div class="meta">
        <p><b>Kepada</b><?= e($po['supplier_name']) ?> (<?= e($po['supplier_code']) ?>)<?= $po['supplier_address'] ? '<br><span class="muted">' . e($po['supplier_address']) . '</span>' : '' ?></p>
        <p><b>Kirim ke</b><?= e($po['branch_name']) ?><?= $po['branch_address'] ? '<br><span class="muted">' . e($po['branch_address']) . '</span>' : '' ?></p>
        <p><b>Tanggal / perkiraan datang</b><?= e(format_date($po['order_date'])) ?> · <?= e(format_date($po['expected_date'])) ?></p>
        <p><b>Termin pembayaran</b><?= (int) $po['payment_terms'] ?> hari</p>
    </div>
    <table>
        <thead><tr><th>SKU</th><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Disk.</th><th class="num">Subtotal</th></tr></thead>
        <tbody><?php foreach ($po['lines'] as $l): ?><tr><td class="mono"><?= e($l['sku']) ?></td><td><?= e(variant_label($l)) ?></td><td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td>
            <td class="num"><?= rp($l['unit_cost']) ?></td><td class="num"><?= (float) $l['discount_pct'] ? rtrim(rtrim($l['discount_pct'], '0'), '.') . '%' : '' ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr><?php endforeach; ?></tbody>
    </table>
    <table class="totals">
        <tr><td>Subtotal</td><td class="num"><?= rp($po['subtotal']) ?></td></tr>
        <tr><td>PPN</td><td class="num"><?= rp($po['tax_amount']) ?></td></tr>
        <tr><td>Total</td><td class="num"><?= rp($po['total']) ?></td></tr>
    </table>
    <?php if ($po['note']): ?><p><b>Catatan:</b> <?= e($po['note']) ?></p><?php endif; ?>
    <p class="muted" style="margin-top:8px">Kain dikirim dalam roll; mohon cantumkan panjang aktual setiap roll dan nomor batch pada surat jalan.</p>
    <div class="signs"><div><small>Dibuat</small></div><div><small>Disetujui</small></div><div><small>Supplier</small></div></div>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="/app/purchasing/orders/<?= (int) $po['id'] ?>">Kembali</a></div>
