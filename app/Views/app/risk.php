<?php /** @var array $user @var array $f @var array $rows @var ?array $who @var ?array $detail */
$keep = array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to'], 'branch' => $f['branch'] ?: null]);
$fmt = fn (string $m, $v) => $m === 'short_value' ? rp($v) : ($m === 'short_count' ? (int) $v . '×' : e(str_replace('.', ',', (string) round((float) $v, 2))) . '%');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow">Reports</p>
        <h1>Risiko Kasir</h1>
        <p class="muted">Indikator per kasir dibanding median rekan satu cabang. Ditandai bila ≥ 2× median dan melewati ambang minimum (minimal 20 transaksi). Ini petunjuk untuk diperiksa, bukan bukti kecurangan.</p>
    </div>
</div>
<form method="get" action="/app/reports/risk" class="filters panel">
    <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
        <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
    <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
</form>
<section class="panel">
    <?php if (!$rows): ?><p class="muted">Belum ada transaksi kasir pada periode ini.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Kasir</th><th class="num">Transaksi</th><?php foreach (Risk::METRICS as $m => [$label, $unit]): ?><th class="num"><?= e($label) ?><small class="block muted"><?= e($unit) ?></small></th><?php endforeach; ?><th>Status</th></tr></thead>
        <tbody><?php foreach ($rows as $r): ?>
        <tr><td><a href="/app/reports/risk?<?= e(http_build_query($keep + ['user' => $r['uid'], 'branch_id' => $r['branch_id']])) ?>#rincian"><b><?= e($r['name']) ?></b></a><small class="block mono muted"><?= e($r['branch']) ?></small></td>
            <td class="num"><?= (int) $r['trx'] ?></td>
            <?php foreach (array_keys(Risk::METRICS) as $m): $hit = in_array($m, $r['flags'], true); ?>
            <td class="num<?= $hit ? ' neg' : '' ?>"><?= $hit ? '<b>' . $fmt($m, $r[$m]) . '</b>' : $fmt($m, $r[$m]) ?><small class="block muted">median <?= $fmt($m, $r['median'][$m]) ?></small></td>
            <?php endforeach; ?>
            <td><span class="badge <?= ['high' => 'bad', 'watch' => 'warn', 'ok' => 'ok'][$r['level']] ?>"><?= ['high' => 'Periksa', 'watch' => 'Pantau', 'ok' => 'Wajar'][$r['level']] ?></span></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($who): ?>
<section class="panel" id="rincian">
    <div class="panel-head"><h2>Rincian · <?= e($who['name']) ?> (<?= e($who['branch']) ?>)</h2></div>
    <div class="dash-cols even">
        <div><p class="form-section">Transaksi di-void (<?= count($detail['voids']) ?>)</p>
            <ul class="doc-list"><?php foreach ($detail['voids'] as $v): ?><li><span><a class="mono" href="/app/sales/history/<?= (int) $v['id'] ?>"><?= e($v['sale_no']) ?></a><small><?= e(format_datetime($v['created_at'])) ?> → void <?= e(format_datetime($v['voided_at'])) ?> · <?= e((string) $v['void_reason']) ?></small></span><b><?= rp($v['total']) ?></b></li><?php endforeach; ?></ul>
            <p class="form-section">Refund tunai (<?= count($detail['refunds']) ?>)</p>
            <ul class="doc-list"><?php foreach ($detail['refunds'] as $v): ?><li><span><a class="mono" href="/app/sales/history/<?= (int) $v['sale_id'] ?>"><?= e($v['return_no']) ?></a><small><?= e(format_datetime($v['created_at'])) ?> · <?= e($v['sale_no']) ?></small></span><b><?= rp($v['refund_amount']) ?></b></li><?php endforeach; ?></ul></div>
        <div><p class="form-section">Diskon manual terbesar</p>
            <ul class="doc-list"><?php foreach ($detail['discounts'] as $v): ?><li><span><a class="mono" href="/app/sales/history/<?= (int) $v['id'] ?>"><?= e($v['sale_no']) ?></a><small><?= e(format_datetime($v['created_at'])) ?> · subtotal <?= rp($v['subtotal']) ?></small></span><b><?= rp($v['discount_total']) ?></b></li><?php endforeach; ?></ul>
            <p class="form-section">Shift dengan kas kurang</p>
            <ul class="doc-list"><?php foreach ($detail['shifts'] as $v): ?><li><span><?= e(format_datetime($v['opened_at'])) ?><small>seharusnya <?= rp($v['expected_cash']) ?> · dihitung <?= rp($v['closing_cash']) ?></small></span><b class="neg"><?= rp($v['difference']) ?></b></li><?php endforeach; ?></ul></div>
    </div>
</section>
<?php endif; ?>
