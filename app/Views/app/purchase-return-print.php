<?php /** @var array $ret @var array $cfg */ $r = $ret; ?>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="/app/purchasing/returns/<?= (int) $r['id'] ?>">Kembali</a></div>
<div class="sheet">
    <div class="doc-head">
        <div><h1>NOTA RETUR PEMBELIAN</h1><p class="mono"><?= e($r['return_no']) ?></p></div>
        <div style="text-align:right"><p><b><?= e($r['branch_name']) ?></b></p><p class="muted"><?= e($r['branch_address'] ?? $cfg['address']) ?></p></div>
    </div>
    <div class="meta">
        <p><b>Kepada</b><?= e($r['supplier_name']) ?> (<?= e($r['supplier_code']) ?>)<br><?= e($r['supplier_address'] ?? '') ?></p>
        <p><b>Tanggal</b><?= e(format_datetime($r['created_at'])) ?></p>
        <p><b>Alasan</b><?= e(Purchasing::RETURN_REASONS[$r['reason']] ?? $r['reason']) ?><?= $r['note'] ? ' — ' . e($r['note']) : '' ?></p>
        <p><b>Penyelesaian</b><?= e(Purchasing::SETTLEMENTS[$r['settlement']]) ?><?= $r['grn_no'] ? ' · GRN ' . e($r['grn_no']) : '' ?></p>
    </div>
    <table>
        <thead><tr><th>Barang</th><th>Roll / batch</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Nilai</th></tr></thead>
        <tbody><?php foreach ($r['lines'] as $l): ?>
        <tr><td><?= e(variant_label($l)) ?><br><small class="mono"><?= e($l['sku']) ?></small></td><td class="mono"><?= e($l['roll_code'] ?? '—') ?><?= $l['batch'] ? '<br><small>' . e($l['batch']) . '</small>' : '' ?></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td><td class="num"><?= rp($l['unit_cost']) ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table>
    <table class="totals"><tr><td>Total retur</td><td class="num"><?= rp($r['total']) ?></td></tr></table>
    <div class="signs"><div></div><div></div><div></div></div>
    <div class="signs" style="margin-top:4px"><small>Admin Gudang</small><small>Pengirim</small><small>Supplier</small></div>
</div>
