<?php /** @var array $grn */ ?>
<div class="sheet">
    <div class="doc-head">
        <div><h1>GOODS RECEIPT NOTE</h1><p class="mono"><?= e($grn['grn_no']) ?></p></div>
        <div style="text-align:right"><b><?= e($grn['branch_name']) ?></b><p class="muted"><?= e(format_datetime($grn['created_at'])) ?></p></div>
    </div>
    <div class="meta">
        <p><b>Supplier</b><?= e($grn['supplier_name'] ?? '—') ?></p>
        <p><b>Purchase order</b><span class="mono"><?= e($grn['po_no'] ?? 'Tanpa PO') ?></span></p>
        <p><b>Surat jalan</b><?= e($grn['supplier_ref'] ?: '—') ?></p>
        <p><b>Diterima oleh</b><?= e($grn['user_name']) ?></p>
    </div>
    <table>
        <thead><tr><th>SKU</th><th>Barang</th><th>Batch</th><th>Roll (panjang aktual)</th><th class="num">Baik</th><th class="num">Rusak</th></tr></thead>
        <tbody>
        <?php foreach ($grn['lines'] as $l): $rolls = array_filter($grn['rolls'], fn ($r) => (int) $r['variant_id'] === (int) $l['variant_id']); ?>
        <tr>
            <td class="mono"><?= e($l['sku']) ?></td><td><?= e(variant_label($l)) ?></td><td><?= e($l['batch'] ?? '') ?></td>
            <td class="mono"><?= e(implode(', ', array_map(fn ($r) => $r['roll_code'] . ' ' . Num::length($r['initial_length']) . ($r['status'] === 'damaged' ? ' (R)' : ''), $rolls))) ?></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td><td class="num"><?= Num::isZero($l['damaged_qty']) ? '—' : qty_text($l['damaged_qty'], $l['sell_mode']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($grn['note']): ?><p style="margin-top:12px"><b>Catatan:</b> <?= e($grn['note']) ?></p><?php endif; ?>
    <div class="signs"><div><small>Pengirim</small></div><div><small>Penerima gudang</small></div><div><small>Pemeriksa</small></div></div>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="/app/warehouse/receiving/<?= (int) $grn['id'] ?>">Kembali</a></div>
