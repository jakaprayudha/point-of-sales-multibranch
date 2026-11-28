<?php
/**
 * @var array $user @var array $module @var string $item @var array $tabs @var string $tab @var array $f @var array $spec
 * @var bool $isSnapshot @var array $cashiers @var array $targets @var string $targetMonth @var bool $canTarget @var string $period @var string $where
 */
$base = '/app/reports/' . $item;
// Parameter filter yang dibawa saat pindah tab dan saat ekspor.
$keep = array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to'], 'branch' => $f['branch'] ?: null,
    'region' => $f['region'] ?: null, 'category' => $f['category'] ?: null, 'cashier' => $f['cashier'] ?: null, 'q' => $f['q'] ?: null], fn ($v) => $v !== null && $v !== '');
$url = fn (array $extra) => $base . '?' . http_build_query(array_merge($keep, $tab ? ['tab' => $tab] : [], $extra));
$icons = ['sales' => 'chart', 'inventory' => 'layers', 'margin' => 'percent', 'branches' => 'branches'];
$desc = [
    'sales' => 'Penjualan bersih setelah diskon dan voucher, dari transaksi selesai. Pilih tab untuk melihat per cabang, kasir, produk, atau detail struk.',
    'inventory' => 'Posisi dan pergerakan persediaan. Tab bertanda periode memakai rentang tanggal; sisanya menunjukkan posisi saat ini.',
    'margin' => 'Gross profit dari HPP rata-rata bergerak yang tercatat saat transaksi, setelah dikurangi retur.',
    'branches' => 'Perbandingan cabang: penjualan, margin, capaian target, dan pertumbuhan dibanding periode sebelumnya.',
][$item];
$showCategory = in_array($item, ['inventory', 'margin'], true) || in_array($tab, ['product', 'category'], true);
$showCashier = $item === 'sales' && in_array($tab, ['summary', 'branch', 'cashier', 'product', 'category', 'payment', 'detail', 'shifts', 'customers'], true);
$showSearch = ($item === 'sales' && in_array($tab, ['product', 'detail'], true)) || ($item === 'inventory' && in_array($tab, ['onhand', 'valuation', 'rolls'], true));
$noLocations = !$f['locations'];
$chart = $spec['chart'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon($icons[$item]) ?></span>
    <div>
        <p class="eyebrow">Reports</p>
        <h1><?= e($module['label']) ?></h1>
        <p class="muted"><?= e($desc) ?></p>
    </div>
    <?php if (!$noLocations): ?>
    <div class="title-actions export-actions">
        <?php if (($module['slug'] ?? '') === 'branches'): ?><a class="btn btn-ghost btn-sm" href="/app/reports/digest"><?= icon('clock') ?> Ringkasan harian</a><?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="<?= e($url(['export' => 'xlsx'])) ?>"><?= icon('files') ?> XLSX</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($url(['export' => 'csv'])) ?>"><?= icon('files') ?> CSV</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($url(['export' => 'pdf'])) ?>" target="_blank" rel="noopener"><?= icon('receipt') ?> PDF</a>
    </div>
    <?php endif; ?>
</div>

<?php if ($tabs): ?>
<nav class="tabs report-tabs" aria-label="Jenis laporan">
    <?php foreach ($tabs as $k => $label): ?>
    <a href="<?= e($base . '?' . http_build_query(array_merge($keep, ['tab' => $k]))) ?>"<?= $k === $tab ? ' aria-current="page" class="active"' : '' ?>><?= e($label) ?><?php if ($item === 'inventory' && in_array($k, Reports::INVENTORY_PERIOD_TABS, true)): ?><small class="tab-hint">periode</small><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($noLocations): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('store') ?></span>
    <h2>Laporan ini untuk cabang</h2>
    <p class="muted">Lokasi yang sedang dipilih bukan cabang penjualan. Pilih cabang atau tampilan semua lokasi di topbar.</p>
</section>
<?php return; endif; ?>

<section class="panel">
    <form method="get" action="<?= e($base) ?>" class="filters report-filters">
        <?php if ($tab): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
        <?php if (!$isSnapshot): ?>
        <label><span>Periode</span><select name="range" data-range-select>
            <option value="">Pilih tanggal…</option>
            <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
        <?php endif; ?>
        <?php if (count($f['locations']) > 1): ?>
        <label><span>Lokasi</span><select name="branch" data-autosubmit><option value="">Semua (<?= count($f['locations']) ?>)</option>
            <?php foreach ($f['locations'] as $id => $b): ?><option value="<?= $id ?>"<?= $f['branch'] === $id ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <?php if (count($f['regions']) > 1 && !$f['branch']): ?>
        <label><span>Wilayah</span><select name="region" data-autosubmit><option value="">Semua</option>
            <?php foreach (array_keys($f['regions']) as $r): ?><option value="<?= e($r) ?>"<?= $f['region'] === $r ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <?php if ($showCategory): ?>
        <label><span>Kategori</span><select name="category" data-autosubmit><option value="">Semua</option>
            <?php foreach ($f['categories'] as $id => $name): ?><option value="<?= $id ?>"<?= $f['category'] === $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <?php if ($showCashier && $cashiers): ?>
        <label><span>Kasir</span><select name="cashier" data-autosubmit><option value="">Semua</option>
            <?php foreach ($cashiers as $id => $name): ?><option value="<?= (int) $id ?>"<?= $f['cashier'] === (int) $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <?php if ($showSearch): ?>
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= $tab === 'detail' ? 'No. struk atau pelanggan' : ($tab === 'rolls' ? 'Kode roll, batch, atau SKU' : 'SKU, produk, atau warna') ?>"></label>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count"><?= e($period) ?> · <?= e($where) ?></span>
    </form>

    <?php if ($item === 'branches' && $spec['rows']): ?>
    <?php $t = $spec['totals']; ?>
    <div class="kpi-strip">
        <div><small>Penjualan bersih</small><b><?= rp($t['net'] ?? 0) ?></b></div>
        <div><small>Gross profit</small><b><?= rp($t['gp'] ?? 0) ?></b><em><?= $t['margin'] !== null ? 'margin ' . number_format((float) $t['margin'], 1, ',', '.') . '%' : 'HPP belum tersedia' ?></em></div>
        <div><small>Capaian target</small><b><?= $t['achieve'] !== null ? number_format((float) $t['achieve'], 1, ',', '.') . '%' : '—' ?></b><em><?= $t['target'] ? 'dari ' . rp_short($t['target']) : 'Target belum diatur' ?></em></div>
        <div><small>Pertumbuhan</small><b class="<?= ($t['growth'] ?? 0) < 0 ? 'neg' : '' ?>"><?= $t['growth'] !== null ? ((float) $t['growth'] > 0 ? '+' : '') . number_format((float) $t['growth'], 1, ',', '.') . '%' : '—' ?></b><em>vs periode sebelumnya</em></div>
    </div>
    <?php endif; ?>

    <?php if ($chart && $spec['rows']): ?>
    <figure class="report-chart">
        <figcaption><?= e($chart['title']) ?></figcaption>
        <?php if (($chart['type'] ?? '') === 'columns'):
            $points = [];
            foreach ($spec['rows'] as $r) { $points[$r[$chart['label']]] = $r[$chart['value']]; } ?>
            <?= chart_columns($points, ['title' => $chart['title']]) ?>
        <?php else: ?>
            <?= chart_bars($chart['rows'] ?? $spec['rows'], $chart['label'], $chart['value'], ['top' => $chart['top'] ?? null, 'unit' => $chart['unit'] ?? 'rp', 'target' => $chart['target'] ?? null]) ?>
        <?php endif; ?>
    </figure>
    <?php endif; ?>

    <?php $arcB = Archive::boundary((int) $f['company']); if ($arcB !== '' && !$isSnapshot && $f['from'] < $arcB): ?>
    <p class="report-note"><?= icon('layers') ?><span>Transaksi sebelum <?= e(format_date($arcB)) ?> sudah diarsip dan tidak dihitung di laporan ini. Angka keuangannya tetap ada di Laporan Keuangan.</span></p>
    <?php endif; ?>
    <?= report_table($spec) ?>
    <?php if ($spec['note']): ?><p class="report-note"><?= icon('alert') ?><span><?= e($spec['note']) ?></span></p><?php endif; ?>
</section>

<?php if ($canTarget):
    $stores = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store'); ?>
<section class="panel" id="target">
    <div class="panel-head"><h2>Target penjualan bulanan</h2>
        <form method="get" action="/app/reports/branches#target" class="inline-form">
            <?php foreach ($keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
            <label class="sr-only" for="target-month">Bulan</label><input id="target-month" type="month" name="month" value="<?= e($targetMonth) ?>" data-autosubmit>
        </form>
    </div>
    <p class="muted small"><?php $bln = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']; ?>Target per cabang untuk <?= e($bln[(int) substr($targetMonth, 5, 2)] . ' ' . substr($targetMonth, 0, 4)) ?>. Kosongkan untuk menghapus. Target dipakai di Dashboard Cabang dan dibagi rata per hari untuk periode laporan.</p>
    <form method="post" action="/app/reports/branches?<?= e(http_build_query($keep)) ?>" class="target-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="targets"><input type="hidden" name="month" value="<?= e($targetMonth) ?>">
        <div class="target-grid">
            <?php foreach ($stores as $id => $b): ?>
            <label class="field"><span class="label"><?= e($b['name']) ?> <small class="mono muted"><?= e($b['code']) ?></small></span>
                <input name="target[<?= (int) $id ?>]" inputmode="numeric" maxlength="15" value="<?= isset($targets[$id]) ? e(Num::format($targets[$id])) : '' ?>" placeholder="Contoh: 150.000.000"></label>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan target</button>
    </form>
</section>
<?php endif; ?>
