<?php
/** @var array $user @var array $f @var array $cfg @var bool $pkp @var ?array $summary @var array $eligible @var array $invoices @var bool $edit */
$q = http_build_query(array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to']]));
$npwp = Tax::tin($cfg['tax_id']);
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>PPN &amp; Faktur Pajak</h1>
        <p class="muted">Untuk perusahaan PKP: PPN keluaran per periode, draf faktur untuk pembeli ber-NPWP, dan ekspor XML impor Coretax. Setelah diunggah di Coretax, catat nomor faktur (NSFP) di sini.</p>
    </div>
    <span class="badge <?= $pkp ? 'ok' : 'off' ?>"><?= $pkp ? 'PKP' : 'Bukan PKP' ?></span>
</div>

<?php if ($pkp): ?>
<form method="get" action="/app/finance/tax" class="filters panel">
    <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
        <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
    <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
    <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
    <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
</form>
<section class="stats" aria-label="Ringkasan PPN">
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>PPN keluaran</small><strong><?= rp(bcadd($summary['npwp']['ppn'], $summary['retail']['ppn'], 2)) ?></strong><em>DPP <?= rp(bcadd($summary['npwp']['dpp'], $summary['retail']['dpp'], 2)) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('users') ?></span><div><small>Pembeli ber-NPWP</small><strong><?= rp($summary['npwp']['ppn']) ?></strong><em><?= (int) $summary['npwp']['n'] ?> transaksi · faktur per transaksi</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('cash') ?></span><div><small>Eceran (digunggung)</small><strong><?= rp($summary['retail']['ppn']) ?></strong><em><?= (int) $summary['retail']['n'] ?> transaksi</em></div></div>
</section>
<?php if (!$npwp): ?><div class="notice error"><?= icon('alert') ?><span>NPWP perusahaan (16 digit) belum diisi di System Settings. Faktur tidak dapat dibuat.</span></div><?php endif; ?>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Penjualan ke pembeli ber-NPWP</h2></div>
        <?php if (!$eligible): ?><p class="muted">Tidak ada penjualan ke pelanggan ber-NPWP pada periode ini. Isi NPWP di data pelanggan.</p><?php else: ?>
        <form method="post" action="/app/finance/tax?<?= e($q) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <div class="table-wrap"><table class="table compact">
                <thead><tr><th><input type="checkbox" data-check-all aria-label="Pilih semua"></th><th>Transaksi</th><th>Pembeli</th><th class="num">Total</th><th>Faktur</th></tr></thead>
                <tbody><?php foreach ($eligible as $s): ?>
                <tr><td><?php if (!$s['tax_id_row']): ?><input type="checkbox" name="sale[]" value="<?= (int) $s['id'] ?>" aria-label="Pilih <?= e($s['sale_no']) ?>"><?php endif; ?></td>
                    <td class="mono small"><?= e($s['sale_no']) ?><small class="block"><?= e(format_date(substr($s['created_at'], 0, 10))) ?></small></td>
                    <td class="small"><?= e($s['name']) ?><small class="block mono muted"><?= e(Tax::tin($s['tax_id'])) ?></small></td>
                    <td class="num"><?= rp($s['total']) ?></td>
                    <td><?= $s['tax_id_row'] ? '<span class="badge ' . ($s['status'] === 'uploaded' ? 'ok' : 'info') . '">' . e(Tax::STATUS[$s['status']]) . '</span>' : '<span class="muted small">belum</span>' ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if ($edit && $npwp): ?><button class="btn btn-primary btn-sm" type="submit" style="margin-top:10px">Buat draf faktur</button><?php endif; ?>
        </form>
        <?php endif; ?>

        <p class="form-section">Faktur pajak</p>
        <?php if (!$invoices): ?><p class="muted">Belum ada faktur pada periode ini.</p><?php else: ?>
        <form method="post" action="/app/finance/tax?<?= e($q) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="export">
            <div class="table-wrap"><table class="table compact">
                <thead><tr><th><input type="checkbox" data-check-all aria-label="Pilih semua faktur"></th><th>Transaksi</th><th>Pembeli</th><th class="num">DPP</th><th class="num">PPN</th><th>Status</th></tr></thead>
                <tbody><?php foreach ($invoices as $t): ?>
                <tr><td><?php if ($t['status'] !== 'void'): ?><input type="checkbox" name="inv[]" value="<?= (int) $t['id'] ?>" aria-label="Pilih faktur <?= e($t['sale_no']) ?>"><?php endif; ?></td>
                    <td class="mono small"><a href="/app/finance/tax/<?= (int) $t['id'] ?>" target="_blank" rel="noopener"><?= e($t['sale_no']) ?></a><small class="block"><?= e(format_date($t['invoice_date'])) ?></small></td>
                    <td class="small"><?= e($t['buyer_name']) ?><small class="block mono muted"><?= e($t['buyer_tin']) ?></small></td>
                    <td class="num"><?= rp($t['dpp']) ?></td><td class="num"><?= rp($t['ppn']) ?></td>
                    <td><span class="badge <?= $t['status'] === 'uploaded' ? 'ok' : ($t['status'] === 'exported' ? 'info' : 'warn') ?>"><?= e(Tax::STATUS[$t['status']]) ?></span><?= $t['nsfp'] ? '<small class="block mono">' . e($t['nsfp']) . '</small>' : '' ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if ($edit): ?><button class="btn btn-ghost btn-sm" type="submit" style="margin-top:10px"><?= icon('download') ?> Ekspor XML Coretax</button><?php endif; ?>
        </form>
        <?php if ($edit): ?>
        <form method="post" action="/app/finance/tax?<?= e($q) ?>" class="field-row" style="margin-top:12px">
            <?= csrf_field() ?><input type="hidden" name="action" value="nsfp">
            <?= form_select('id', 'Faktur', array_column(array_filter($invoices, fn ($t) => in_array($t['status'], ['draft', 'exported'], true)), 'sale_no', 'id'), '') ?>
            <?= form_field('nsfp', 'Nomor faktur dari Coretax', 'text', '', null, ['maxlength' => 30, 'class' => 'mono']) ?>
            <button class="btn btn-ghost btn-sm" type="submit">Catat NSFP</button>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </section>
<?php else: ?>
<div class="split-layout">
    <section class="panel"><p class="muted">Perusahaan belum ditandai PKP. Bila sudah dikukuhkan sebagai Pengusaha Kena Pajak, aktifkan di pengaturan; PPN keluaran akan dipisah di jurnal dan faktur pajak dapat dibuat.</p></section>
<?php endif; ?>
    <?php if ($edit): ?>
    <section class="panel">
        <div class="panel-head"><h2>Pengaturan PPN</h2></div>
        <form method="post" action="/app/finance/tax" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="settings">
            <label class="check"><input type="checkbox" name="vat_pkp" value="1"<?= $cfg['vat_pkp'] === '1' ? ' checked' : '' ?>> <span>Perusahaan adalah PKP</span></label>
            <?= form_field('vat_rate', 'Tarif PPN (%)', 'text', $cfg['vat_rate'], null, ['inputmode' => 'decimal']) ?>
            <label class="check"><input type="checkbox" name="vat_dpp_other" value="1"<?= $cfg['vat_dpp_other'] === '1' ? ' checked' : '' ?>> <span>DPP nilai lain 11/12 (barang non-mewah, efektif 11%)</span></label>
            <label class="check"><input type="checkbox" name="vat_price_includes" value="1"<?= $cfg['vat_price_includes'] === '1' ? ' checked' : '' ?>> <span>Harga jual sudah termasuk PPN</span></label>
            <div class="field-row">
                <?= form_field('vat_unit_m', 'Kode satuan Coretax: meter', 'text', $cfg['vat_unit_m'], null, ['class' => 'mono']) ?>
                <?= form_field('vat_unit_pcs', 'Kode satuan Coretax: pcs', 'text', $cfg['vat_unit_pcs'], null, ['class' => 'mono']) ?>
            </div>
            <p class="hint">Cocokkan kode satuan dengan daftar referensi satuan di Coretax. Uji unggah satu file XML sebelum dipakai rutin.</p>
            <button class="btn btn-primary" type="submit">Simpan</button>
        </form>
    </section>
    <?php endif; ?>
</div>
