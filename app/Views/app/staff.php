<?php
/** @var array $user @var string $period @var array $rows @var array $rates @var array $stores @var int $branchId @var bool $selfOnly @var bool $edit */
$sum = fn (string $k) => array_reduce($rows, fn ($c, $r) => bcadd($c, (string) $r[$k], 2), '0');
$months = [];
for ($i = 0; $i < 12; $i++) {
    $m = date('Y-m', strtotime(date('Y-m-01', clock()) . " -$i month"));
    $months[$m] = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][(int) substr($m, 5) - 1] . ' ' . substr($m, 0, 4);
}
$q = fn (array $x) => http_build_query(array_filter(['month' => $period, 'branch' => $branchId ?: null] + $x));
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Reports</p>
        <h1><?= $selfOnly ? 'Kinerja Saya' : 'Staff Performance' ?></h1>
        <p class="muted">Penjualan bersih per kasir/sales (transaksi dari Sales Order dikreditkan ke pembuat pesanan), target bulanan, dan komisi: <?= e(rtrim(rtrim(number_format($rates['base'], 2, ',', '.'), '0'), ',')) ?>% dari penjualan bersih<?= $rates['bonus'] ? ' + bonus ' . e(rtrim(rtrim(number_format($rates['bonus'], 2, ',', '.'), '0'), ',')) . '% bila target tercapai' : '' ?>.</p>
    </div>
    <form method="get" action="/app/reports/staff" class="title-actions">
        <label class="sr-only" for="st-month">Bulan</label>
        <select id="st-month" name="month" class="select-sm" data-autosubmit><?php foreach ($months as $m => $label): ?><option value="<?= $m ?>"<?= $m === $period ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <?php if (!$user['branch'] && count($stores) > 1): ?><label class="sr-only" for="st-branch">Cabang</label>
        <select id="st-branch" name="branch" class="select-sm" data-autosubmit><option value="">Semua cabang</option><?php foreach ($stores as $id => $b): ?><option value="<?= (int) $id ?>"<?= $branchId === (int) $id ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
        <?php if ($rows && !$selfOnly): ?><a class="btn btn-ghost btn-sm" href="/app/reports/staff?<?= e($q(['export' => 'csv'])) ?>"><?= icon('files') ?> CSV</a><?php endif; ?>
    </form>
</div>

<?php if (!$rows): ?>
<section class="panel empty"><span class="empty-ico"><?= icon('users') ?></span><h2>Belum ada data</h2><p class="muted">Belum ada staf penjualan atau transaksi pada bulan ini.</p></section>
<?php else: ?>
<section class="stats" aria-label="Ringkasan">
    <div class="stat"><span class="ico-tile store"><?= icon('chart') ?></span><div><small>Penjualan bersih</small><strong><?= rp($sum('net')) ?></strong><em><?= Num::format((string) array_sum(array_column($rows, 'trx'))) ?> transaksi</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('check') ?></span><div><small>Capai target</small><strong><?= count(array_filter($rows, fn ($r) => $r['bonus'])) ?> / <?= count(array_filter($rows, fn ($r) => $r['target'] !== null)) ?></strong><em>staf dengan target</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('cash') ?></span><div><small>Total komisi</small><strong><?= rp($sum('commission')) ?></strong><em><?= e($period) ?></em></div></div>
</section>

<section class="panel">
<form method="post" action="/app/reports/staff?<?= e($q([])) ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="targets"><input type="hidden" name="month" value="<?= e($period) ?>">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Staf</th><th class="num">Transaksi</th><th class="num">Rata-rata</th><th class="num">Retur</th><th class="num">Penjualan bersih</th><th class="num">Target</th><th>Capaian</th><th class="num">Proyeksi</th><th class="num">Komisi</th></tr></thead>
        <tbody><?php foreach ($rows as $r): $w = $r['pct'] !== null ? min(100, $r['pct']) : 0; ?>
        <tr>
            <td><b><?= e($r['name']) ?></b><small class="block muted"><?= e($r['role']) ?><?= $r['branches'] ? ' · ' . e($r['branches']) : '' ?></small></td>
            <td class="num"><?= Num::format((string) $r['trx']) ?></td>
            <td class="num"><?= rp($r['avg']) ?></td>
            <td class="num"><?= (float) $r['returns'] ? '− ' . rp($r['returns']) : '—' ?></td>
            <td class="num"><b><?= rp($r['net']) ?></b></td>
            <td class="num"><?php if ($edit): ?><input aria-label="Target <?= e($r['name']) ?>" name="target[<?= (int) $r['user_id'] ?>]" value="<?= $r['target'] !== null ? (int) $r['target'] : '' ?>" inputmode="numeric" class="num-input" placeholder="—">
                <?php else: ?><?= $r['target'] !== null ? rp($r['target']) : '—' ?><?php endif; ?></td>
            <td style="min-width:120px"><?php if ($r['pct'] !== null): ?><div class="meter-bar<?= $r['bonus'] ? ' ok' : '' ?>" role="img" aria-label="Capaian <?= e((string) $r['pct']) ?>%"><span style="width:<?= $w ?>%"></span></div><small><?= e(str_replace('.', ',', (string) $r['pct'])) ?>%<?= $r['bonus'] ? ' · bonus' : '' ?></small><?php else: ?><small class="muted">tanpa target</small><?php endif; ?></td>
            <td class="num small"><?= rp($r['projected']) ?></td>
            <td class="num"><b><?= rp($r['commission']) ?></b></td>
        </tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php if ($edit): ?><div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan target <?= e($months[$period] ?? $period) ?></button></div><?php endif; ?>
</form>
</section>
<?php endif; ?>

<?php if ($edit): ?>
<section class="panel">
    <div class="panel-head"><h2>Aturan komisi</h2></div>
    <form method="post" action="/app/reports/staff?<?= e($q([])) ?>" class="field-row">
        <?= csrf_field() ?><input type="hidden" name="action" value="rates">
        <?= form_field('commission_pct', Staff::SETTINGS['commission_pct'], 'text', str_replace('.', ',', (string) $rates['base']), null, ['inputmode' => 'decimal']) ?>
        <?= form_field('commission_bonus_pct', Staff::SETTINGS['commission_bonus_pct'], 'text', str_replace('.', ',', (string) $rates['bonus']), null, ['inputmode' => 'decimal']) ?>
        <button class="btn btn-ghost" type="submit">Simpan aturan</button>
    </form>
</section>
<?php endif; ?>
