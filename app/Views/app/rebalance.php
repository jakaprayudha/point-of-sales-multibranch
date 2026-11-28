<?php /** @var array $user @var bool $canManage @var array $rows @var array $params */
$name = fn (int $id) => $names[$id] ?? $user['branches'][$id]['name'] ?? ('#' . $id);
$groups = [];
foreach ($rows as $r) { $groups[$r['from'] . '-' . $r['to']][] = $r; } ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Penyeimbangan Stok</h1>
        <p class="muted">Saran memindahkan warna/motif yang tidak laku di satu cabang ke cabang lain yang hampir kehabisan, dari laju jual <?= Rebalance::DAYS ?> hari terakhir. Barang yang sudah diminta atau dalam perjalanan ikut diperhitungkan.</p>
    </div>
</div>
<section class="panel">
    <form method="post" action="/app/inventory/rebalance" class="filters">
        <?= csrf_field() ?><input type="hidden" name="action" value="params">
        <label><span>Kurang bila stok &lt; (hari)</span><input name="rebalance_min_days" inputmode="numeric" size="4" value="<?= (int) $params['min'] ?>"<?= $canManage ? '' : ' disabled' ?>></label>
        <label><span>Isi sampai (hari)</span><input name="rebalance_target_days" inputmode="numeric" size="4" value="<?= (int) $params['target'] ?>"<?= $canManage ? '' : ' disabled' ?>></label>
        <label><span>Lebih bila stok &gt; (hari)</span><input name="rebalance_over_days" inputmode="numeric" size="4" value="<?= (int) $params['over'] ?>"<?= $canManage ? '' : ' disabled' ?>></label>
        <?php if ($canManage): ?><button class="btn btn-ghost btn-sm" type="submit">Simpan aturan</button><?php endif; ?>
        <span class="filters-count"><?= count($rows) ?> saran</span>
    </form>
</section>
<?php if (!$rows): ?>
<section class="panel empty"><span class="empty-ico"><?= icon('check') ?></span><h3>Stok antarcabang seimbang</h3><p class="muted">Tidak ada cabang yang hampir kehabisan sementara cabang lain kelebihan barang yang sama.</p></section>
<?php else: ?>
<form method="post" action="/app/inventory/rebalance">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <?php foreach ($groups as $pair => $list): [$from, $to] = array_map('intval', explode('-', $pair)); ?>
    <section class="panel">
        <div class="panel-head"><h2><?= e($name($from)) ?> → <?= e($name($to)) ?></h2><span class="pill-count"><?= count($list) ?> barang</span></div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th></th><th>Barang</th><th class="num">Stok asal (hari)</th><th class="num">Stok tujuan (hari)</th><th class="num">Laju tujuan / hari</th><th class="num">Pindahkan</th></tr></thead>
            <tbody><?php foreach ($list as $r): $k = $r['from'] . '-' . $r['to'] . '-' . $r['variant_id']; ?>
            <tr><td><input type="checkbox" name="pick[<?= e($k) ?>]" value="1" checked aria-label="Pilih <?= e($r['sku']) ?>"<?= $canManage ? '' : ' disabled' ?>></td>
                <td translate="no"><?= e($r['name']) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
                <td class="num"><?= $r['from_cover'] === null ? 'tidak laku' : (int) $r['from_cover'] ?></td>
                <td class="num warn-text"><?= e(number_format($r['to_cover'], 1, ',', '.')) ?></td>
                <td class="num"><?= e(Num::format((string) $r['rate_to'])) ?> <?= e($r['uom']) ?></td>
                <td class="num"><input name="qty[<?= e($k) ?>]" class="num-input" size="6" inputmode="decimal" value="<?= e(str_replace('.', ',', (string) (float) $r['qty'])) ?>"<?= $canManage ? '' : ' disabled' ?>> <?= e($r['uom']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <?php endforeach; ?>
    <?php if ($canManage): ?><button class="btn btn-primary" type="submit"><?= icon('swap') ?> Buat permintaan transfer</button><?php endif; ?>
</form>
<?php endif; ?>
