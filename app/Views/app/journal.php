<?php
/**
 * @var array $user @var array $f @var string $mode @var array $spec @var array $bySource @var array $byAccount
 * @var array $unbalanced @var array $accounts @var array $errors @var bool $canManage
 */
$keep = array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to'], 'branch' => $f['branch'] ?: null, 'mode' => $mode]);
$url = fn (array $x) => '/app/finance/journal?' . http_build_query(array_merge($keep, $x));
$edit = $canManage && $user['scope'] === 'company';
$totalDr = (float) $spec['totals']['debit'];
$totalCr = (float) $spec['totals']['credit'];
$shown = array_slice($spec['rows'], 0, 400);
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Accounting Export</h1>
        <p class="muted">Jurnal umum otomatis dari penjualan, HPP, retur, uang muka, piutang, pembelian, hutang, penyesuaian persediaan, dan selisih kas. Ekspor ke XLSX/CSV lalu impor ke Accurate, Jurnal.id, Zahir, atau berikan ke akuntan.</p>
    </div>
    <div class="title-actions export-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e($url(['export' => 'xlsx'])) ?>"><?= icon('files') ?> XLSX</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($url(['export' => 'csv'])) ?>"><?= icon('files') ?> CSV</a>
    </div>
</div>

<section class="panel">
    <form method="get" action="/app/finance/journal" class="filters report-filters">
        <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
            <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
        <?php if (count($f['locations']) > 1): ?>
        <label><span>Lokasi</span><select name="branch" data-autosubmit><option value="">Semua</option>
            <?php foreach ($f['locations'] as $id => $b): ?><option value="<?= $id ?>"<?= $f['branch'] === $id ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></label>
        <?php endif; ?>
        <label><span>Format</span><select name="mode" data-autosubmit>
            <option value="summary"<?= $mode === 'summary' ? ' selected' : '' ?>>Ringkas per hari & lokasi</option>
            <option value="detail"<?= $mode === 'detail' ? ' selected' : '' ?>>Per dokumen</option></select></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count">Periode <?= e(format_date($f['from'])) ?> – <?= e(format_date($f['to'])) ?></span>
    </form>

    <div class="kpi-strip">
        <div><small>Total debit</small><b><?= rp($totalDr) ?></b></div>
        <div><small>Total kredit</small><b><?= rp($totalCr) ?></b></div>
        <div><small>Keseimbangan</small><b class="<?= abs($totalDr - $totalCr) < 1 && !$unbalanced ? 'pos' : 'neg' ?>"><?= abs($totalDr - $totalCr) < 1 && !$unbalanced ? 'Seimbang' : 'Tidak seimbang' ?></b><em><?= count($unbalanced) ?> jurnal tidak seimbang</em></div>
        <div><small>Baris jurnal</small><b><?= Num::format(count($spec['rows'])) ?></b><em><?= $mode === 'summary' ? 'ringkas' : 'per dokumen' ?></em></div>
    </div>

    <div class="dash-cols even">
        <div>
            <p class="form-section">Per sumber transaksi</p>
            <table class="table compact">
                <thead><tr><th>Sumber</th><th class="num">Dokumen</th><th class="num">Nilai</th></tr></thead>
                <tbody><?php foreach (Journal::SOURCES as $k => $label): if (empty($bySource[$k])) continue; ?>
                <tr><td><?= e($label) ?></td><td class="num"><?= Num::format($bySource[$k]['n']) ?></td><td class="num"><?= rp($bySource[$k]['amount']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table>
        </div>
        <div>
            <p class="form-section">Mutasi per akun</p>
            <table class="table compact">
                <thead><tr><th>Akun</th><th class="num">Debit</th><th class="num">Kredit</th></tr></thead>
                <tbody><?php foreach (Settings::ACCOUNTS as $k => $label): if (empty($byAccount[$k])) continue; ?>
                <tr><td><span class="mono small"><?= e($accounts[$k]) ?></span> <?= e($label) ?></td><td class="num"><?= rp($byAccount[$k][0]) ?></td><td class="num"><?= rp($byAccount[$k][1]) ?></td></tr>
                <?php endforeach; ?>
                <?php foreach ($byAccount as $k => $v): if (!str_starts_with((string) $k, 'raw:')) continue; [, $code, $name] = explode(':', $k, 3); ?>
                <tr><td><span class="mono small"><?= e($code) ?></span> <?= e($name) ?></td><td class="num"><?= rp($v[0]) ?></td><td class="num"><?= rp($v[1]) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table>
        </div>
    </div>
</section>

<section class="panel">
    <div class="panel-head"><h2>Jurnal</h2><?php if (count($spec['rows']) > count($shown)): ?><span class="muted small">Menampilkan <?= count($shown) ?> dari <?= Num::format(count($spec['rows'])) ?> baris; semua ada di file ekspor.</span><?php endif; ?></div>
    <?= report_table(['columns' => $spec['columns'], 'rows' => $shown, 'totals' => $spec['totals'], 'truncated' => 0]) ?>
    <p class="report-note"><?= icon('alert') ?><span>Penjualan void tidak dijurnal (void hanya selama shift berjalan). Penyesuaian persediaan dinilai dengan HPP rata-rata saat ini. Pembayaran piutang dan hutang dicatat di tingkat perusahaan (lokasi "HO").</span></p>
</section>

<section class="panel" id="akun">
    <div class="panel-head"><h2>Pemetaan kode akun</h2></div>
    <p class="muted small">Samakan dengan bagan akun (chart of accounts) di software akuntansi Anda agar file dapat langsung diimpor.</p>
    <form method="post" action="/app/finance/journal" novalidate>
        <fieldset class="plain"<?= $edit ? '' : ' disabled' ?>>
        <?= csrf_field() ?>
        <div class="target-grid">
            <?php foreach (Settings::ACCOUNTS as $k => $label): ?>
            <?= form_field($k, $label, 'text', (string) ($accounts[$k] ?? ''), $errors[$k] ?? null, ['required' => true, 'maxlength' => 20, 'class' => 'mono']) ?>
            <?php endforeach; ?>
        </div>
        </fieldset>
        <?php if ($edit): ?><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan pemetaan</button><?php endif; ?>
    </form>
</section>
