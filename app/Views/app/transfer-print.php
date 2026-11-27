<?php /** @var array $t @var string $doc packing|delivery */
$isDelivery = $doc === 'delivery'; ?>
<div class="sheet">
    <div class="doc-head">
        <div><h1><?= $isDelivery ? 'SURAT JALAN' : 'PACKING LIST' ?></h1><p class="mono"><?= e($t['transfer_no']) ?></p></div>
        <div style="text-align:right"><p class="muted"><?= e(format_datetime($isDelivery ? ($t['dispatched_at'] ?? $t['picked_at']) : $t['picked_at'])) ?></p></div>
    </div>
    <div class="meta">
        <p><b>Dari</b><?= e($t['from_name']) ?> (<?= e($t['from_code']) ?>)<?= $t['from_address'] ? '<br><span class="muted">' . e($t['from_address']) . '</span>' : '' ?></p>
        <p><b>Ke</b><?= e($t['to_name']) ?> (<?= e($t['to_code']) ?>)<?= $t['to_address'] ? '<br><span class="muted">' . e($t['to_address']) . '</span>' : '' ?></p>
        <p><b>Disiapkan oleh</b><?= e($t['picked_by_name'] ?? '—') ?></p>
        <p><b>Pengiriman</b><?= e($t['shipping_ref'] ?? '—') ?></p>
    </div>
    <table>
        <thead><tr><th>SKU</th><th>Barang</th><th>Roll</th><?= $isDelivery ? '' : '<th>Lokasi simpan</th>' ?><th class="num">Jumlah</th><th style="width:22mm">Cek</th></tr></thead>
        <tbody>
        <?php foreach ($t['lines'] as $l): ?>
            <?php if ($l['rolls']): foreach ($l['rolls'] as $r): ?>
            <tr><td class="mono"><?= e($l['sku']) ?></td><td><?= e(variant_label($l)) ?></td><td class="mono"><?= e($r['roll_code']) ?></td><?= $isDelivery ? '' : '<td class="mono">' . e($r['bin_location'] ?? '') . '</td>' ?><td class="num"><?= Num::length($r['sent_length']) ?> m</td><td></td></tr>
            <?php endforeach; elseif (!Num::isZero($l['sent_qty'])): ?>
            <tr><td class="mono"><?= e($l['sku']) ?></td><td><?= e(variant_label($l)) ?></td><td>—</td><?= $isDelivery ? '' : '<td></td>' ?><td class="num"><?= qty_text($l['sent_qty'], $l['sell_mode']) ?></td><td></td></tr>
            <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php $rolls = array_sum(array_map(fn ($l) => count($l['rolls']), $t['lines'])); ?>
    <p style="margin-top:10px">Total: <b><?= $rolls ?> roll</b><?php $pcs = array_reduce($t['lines'], fn ($c, $l) => $l['sell_mode'] === 'unit' ? $c + (int) $l['sent_qty'] : $c, 0); echo $pcs ? ' · <b>' . Num::format($pcs) . ' pcs</b>' : ''; ?></p>
    <div class="signs"><div><small><?= $isDelivery ? 'Pengirim' : 'Picker' ?></small></div><div><small><?= $isDelivery ? 'Pengemudi / kurir' : 'Pemeriksa' ?></small></div><div><small><?= $isDelivery ? 'Penerima' : 'Kepala gudang' ?></small></div></div>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="/app/transfers/requests/<?= (int) $t['id'] ?>">Kembali</a></div>
