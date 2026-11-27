<?php
/** @var array $user @var array $f @var string $view @var ?array $pl @var ?array $bs @var ?string $from */
$mon = fn (string $m) => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][(int) substr($m, 5) - 1] . ' ' . substr($m, 2, 2);
$money = fn (float $v) => $v < 0 ? '<span class="neg">(' . Num::format((string) round(-$v)) . ')</span>' : Num::format((string) round($v));
$keep = array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to'], 'branch' => $f['branch'] ?: null]);
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('chart') ?></span>
    <div>
        <p class="eyebrow">Reports</p>
        <h1>Laporan Keuangan</h1>
        <p class="muted">Disusun otomatis dari jurnal (penjualan, retur, pembelian, biaya, setoran, penyesuaian stok). Bukan pengganti laporan akuntan; saldo awal sebelum memakai Joinner tidak termasuk.</p>
    </div>
</div>
<nav class="tabs" aria-label="Jenis laporan">
    <a href="/app/reports/financials?<?= e(http_build_query($keep)) ?>"<?= $view === 'pl' ? ' aria-current="page"' : '' ?>>Laba rugi</a>
    <a href="/app/reports/financials?<?= e(http_build_query($keep + ['view' => 'balance'])) ?>"<?= $view === 'balance' ? ' aria-current="page"' : '' ?>>Neraca</a>
</nav>
<form method="get" action="/app/reports/financials" class="filters panel">
    <?php if ($view === 'balance'): ?><input type="hidden" name="view" value="balance"><?php endif; ?>
    <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
        <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
    <label><span><?= $view === 'balance' ? 'Per tanggal' : 'Sampai' ?></span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
    <?php if (count($f['locations']) > 1): ?><label><span>Lokasi</span><select name="branch"><option value="">Semua lokasi</option><?php foreach ($f['locations'] as $id => $b): ?><option value="<?= $id ?>"<?= $f['branch'] === $id ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
    <?php if ($view === 'pl'): ?><a class="btn btn-ghost btn-sm" href="/app/reports/financials?<?= e(http_build_query($keep + ['export' => 'csv'])) ?>"><?= icon('files') ?> CSV</a><?php endif; ?>
</form>

<?php if ($view === 'pl'): $t = $pl['totals']; ?>
<section class="panel">
    <div class="panel-head"><h2>Laba rugi · <?= e(format_date($from)) ?> – <?= e(format_date($f['to'])) ?></h2></div>
    <div class="table-wrap"><table class="table compact fin">
        <thead><tr><th>Akun</th><?php foreach ($pl['months'] as $m): ?><th class="num"><?= e($mon($m)) ?></th><?php endforeach; ?><th class="num">Total</th></tr></thead>
        <tbody>
        <?php foreach (['4' => 'Pendapatan', '5' => 'Harga pokok', '6' => 'Beban operasional'] as $c => $label): ?>
            <tr class="fin-head"><td colspan="<?= count($pl['months']) + 2 ?>"><?= $label ?></td></tr>
            <?php foreach ($pl['rows'] as $code => $r): if ($r['class'] !== (string) $c) continue; ?>
            <tr><td><span class="mono small"><?= e($code) ?></span> <?= e($r['name']) ?></td><?php foreach ($pl['months'] as $m): ?><td class="num"><?= $money($r['m'][$m]) ?></td><?php endforeach; ?><td class="num"><?= $money(array_sum($r['m'])) ?></td></tr>
            <?php endforeach; ?>
            <tr class="fin-sum"><td>Total <?= mb_strtolower($label) ?></td><?php foreach ($pl['months'] as $m): ?><td class="num"><?= $money($t[$c][$m]) ?></td><?php endforeach; ?><td class="num"><?= $money(array_sum($t[$c])) ?></td></tr>
            <?php if ((string) $c === '5'): ?><tr class="fin-total"><td>Laba kotor</td><?php foreach ($pl['months'] as $m): ?><td class="num"><?= $money($t['gross'][$m]) ?></td><?php endforeach; ?><td class="num"><?= $money(array_sum($t['gross'])) ?></td></tr><?php endif; ?>
        <?php endforeach; ?>
            <tr class="fin-total"><td>Laba bersih</td><?php foreach ($pl['months'] as $m): ?><td class="num"><?= $money($t['net'][$m]) ?></td><?php endforeach; ?><td class="num"><?= $money(array_sum($t['net'])) ?></td></tr>
        </tbody>
    </table></div>
</section>
<?php else: ?>
<section class="panel">
    <div class="panel-head"><h2>Neraca · per <?= e(format_date($bs['as_of'])) ?></h2></div>
    <div class="dash-cols even">
        <div><table class="table compact fin"><tbody>
            <tr class="fin-head"><td colspan="2">Aset</td></tr>
            <?php foreach ($bs['rows'] as $code => $r): if ($r['class'] !== '1') continue; ?><tr><td><span class="mono small"><?= e($code) ?></span> <?= e($r['name']) ?></td><td class="num"><?= $money($r['v']) ?></td></tr><?php endforeach; ?>
            <tr class="fin-total"><td>Total aset</td><td class="num"><?= $money($bs['assets']) ?></td></tr>
        </tbody></table></div>
        <div><table class="table compact fin"><tbody>
            <tr class="fin-head"><td colspan="2">Kewajiban</td></tr>
            <?php foreach ($bs['rows'] as $code => $r): if ($r['class'] !== '2') continue; ?><tr><td><span class="mono small"><?= e($code) ?></span> <?= e($r['name']) ?></td><td class="num"><?= $money($r['v']) ?></td></tr><?php endforeach; ?>
            <tr class="fin-sum"><td>Total kewajiban</td><td class="num"><?= $money($bs['liabilities']) ?></td></tr>
            <tr class="fin-head"><td colspan="2">Ekuitas</td></tr>
            <?php foreach ($bs['rows'] as $code => $r): if ($r['class'] !== '3') continue; ?><tr><td><span class="mono small"><?= e($code) ?></span> <?= e($r['name']) ?></td><td class="num"><?= $money($r['v']) ?></td></tr><?php endforeach; ?>
            <tr><td>Laba ditahan (dari jurnal)</td><td class="num"><?= $money($bs['earnings']) ?></td></tr>
            <tr><td>Ekuitas awal (selisih saldo awal)</td><td class="num"><?= $money($bs['opening']) ?></td></tr>
            <tr class="fin-total"><td>Total kewajiban &amp; ekuitas</td><td class="num"><?= $money($bs['liabilities'] + $bs['equity'] + $bs['earnings'] + $bs['opening']) ?></td></tr>
        </tbody></table></div>
    </div>
    <p class="note-box"><?= icon('alert') ?><span>"Ekuitas awal" menampung saldo awal (kas, persediaan, hutang/piutang) sebelum transaksi tercatat di Joinner. Untuk neraca resmi, minta akuntan memasukkan saldo awal melalui ekspor jurnal.</span></p>
</section>
<?php endif; ?>
