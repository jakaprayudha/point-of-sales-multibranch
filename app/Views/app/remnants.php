<?php
/** @var array $user @var array $f @var array $cfg @var array $rows @var array $shrink @var bool $edit */
$on = bccomp($cfg['max'], '0', 3) > 0 && bccomp($cfg['pct'], '0', 2) > 0;
$sumV = array_reduce($rows, fn ($c, $r) => bcadd($c, $r['value'], 0), '0');
$sumM = array_reduce($rows, fn ($c, $r) => bcadd($c, $r['remaining_length'], 3), '0');
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('roll') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Kain Sisa</h1>
        <p class="muted"><?= $on ? 'Roll dengan sisa ≤ ' . e(str_replace('.', ',', $cfg['max'])) . ' m ditandai "Sisa" di POS. Menjual seluruh sisa satu roll otomatis mendapat diskon ' . e(str_replace('.', ',', $cfg['pct'])) . '%.' : 'Fitur kain sisa nonaktif.' ?> Susut potong membandingkan panjang terjual dengan panjang yang hilang karena koreksi, opname, atau write-off.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan">
    <div class="stat"><span class="ico-tile warehouse"><?= icon('roll') ?></span><div><small>Roll kain sisa</small><strong><?= count($rows) ?></strong><em><?= Num::length($sumM) ?> m</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('tag') ?></span><div><small>Nilai harga normal</small><strong><?= rp($sumV) ?></strong><em>sebelum diskon kain sisa</em></div></div>
    <?php $ts = array_sum(array_map(fn ($r) => (float) $r['shrink'], $shrink)); $tsold = array_sum(array_map(fn ($r) => (float) $r['sold'], $shrink)); ?>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('alert') ?></span><div><small>Susut potong</small><strong><?= $ts + $tsold > 0 ? e(number_format(100 * $ts / ($ts + $tsold), 2, ',', '.')) : '0' ?>%</strong><em><?= Num::length((string) $ts) ?> m dari <?= Num::length((string) ($ts + $tsold)) ?> m keluar</em></div></div>
</section>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Daftar kain sisa</h2></div>
        <?php if (!$rows): ?><p class="muted">Tidak ada kain sisa di lokasi ini.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Roll</th><th>Barang</th><th class="num">Sisa</th><th class="num">Harga normal</th><th class="num">Harga kain sisa</th></tr></thead>
            <tbody><?php foreach ($rows as $r): ?>
            <tr><td><a class="mono" href="/app/inventory/rolls/<?= (int) $r['id'] ?>"><?= e($r['roll_code']) ?></a><small class="block muted"><?= e($r['branch_code']) ?><?= $r['bin_location'] ? ' · ' . e($r['bin_location']) : '' ?></small></td>
                <td class="small"><?= e($r['product_name']) ?> <?= e((string) $r['color_name']) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
                <td class="num"><?= Num::length($r['remaining_length']) ?> m</td><td class="num"><?= rp($r['value']) ?></td><td class="num"><b><?= rp($r['remnant_value']) ?></b></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Susut potong</h2></div>
        <form method="get" action="/app/inventory/remnants" class="filters">
            <label><span>Periode</span><select name="range" data-autosubmit><?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        </form>
        <?php if (!$shrink): ?><p class="muted">Belum ada pergerakan kain pada periode ini.</p><?php else: ?>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Produk</th><th class="num">Terjual</th><th class="num">Susut</th><th class="num">%</th></tr></thead>
            <tbody><?php foreach (array_slice($shrink, 0, 30) as $s): ?><tr><td class="small"><?= e($s['name']) ?><small class="block mono muted"><?= e($s['code']) ?></small></td>
                <td class="num"><?= Num::length((string) $s['sold']) ?> m</td><td class="num"><?= Num::length((string) $s['shrink']) ?> m</td>
                <td class="num <?= $s['pct'] >= 3 ? 'neg' : '' ?>"><?= e(number_format($s['pct'], 2, ',', '.')) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($edit): ?>
        <p class="form-section">Pengaturan</p>
        <form method="post" action="/app/inventory/remnants" class="field-row">
            <?= csrf_field() ?>
            <?= form_field('remnant_max_length', 'Batas kain sisa (m, 0 = nonaktif)', 'text', str_replace('.', ',', $cfg['max']), null, ['inputmode' => 'decimal']) ?>
            <?= form_field('remnant_discount_pct', 'Diskon kain sisa (%)', 'text', str_replace('.', ',', $cfg['pct']), null, ['inputmode' => 'decimal']) ?>
            <button class="btn btn-ghost" type="submit">Simpan</button>
        </form>
        <?php endif; ?>
    </section>
</div>
