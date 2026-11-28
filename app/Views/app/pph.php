<?php /** @var array $user @var array $cfg @var array $y @var bool $edit @var int $year */
$on = $cfg['pph_enabled'] === '1';
$mon = fn (string $m) => ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][(int) substr($m, 5) - 1];
$taxTotal = array_reduce($y['rows'], fn ($c, $r) => bcadd($c, $r['future'] ? '0' : $r['tax'], 2), '0'); ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>PPh Final UMKM</h1>
        <p class="muted">PPh Final <?= e(str_replace('.', ',', $y['rate'])) ?>% dari omzet bruto bulanan (PP 55/2022) untuk pengusaha non-PKP dengan omzet ≤ Rp 4,8 miliar setahun. Disetor paling lambat tanggal 15 bulan berikutnya. Cocokkan dengan konsultan pajak Anda.</p>
    </div>
    <form method="get" action="/app/finance/pph" class="title-actions"><label class="sr-only" for="py">Tahun</label>
        <select id="py" name="year" class="select-sm" data-autosubmit><?php for ($i = (int) date('Y', clock()); $i >= (int) date('Y', clock()) - 4; $i--): ?><option<?= $i === $year ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></form>
</div>
<?php if ($cfg['vat_pkp'] === '1'): ?><div class="notice info"><?= icon('alert') ?><span>Perusahaan ditandai PKP. PPh Final UMKM umumnya untuk pengusaha non-PKP; periksa kembali status pajak Anda.</span></div><?php endif; ?>
<section class="stats" aria-label="Ringkasan">
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>Omzet <?= $year ?></small><strong><?= rp($y['cumulative']) ?></strong><em><?= e(str_replace('.', ',', (string) $y['limit_pct'])) ?>% dari batas Rp 4,8 miliar</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('files') ?></span><div><small>PPh Final terutang</small><strong><?= rp($taxTotal) ?></strong><em><?= $y['op'] ? 'orang pribadi' : 'badan' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Belum disetor (lewat tempo)</small><strong><?= count(array_filter($y['rows'], fn ($r) => $r['late'])) ?> bulan</strong><em>jatuh tempo tanggal 15</em></div></div>
</section>
<div class="split-layout">
    <section class="panel">
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Masa</th><th class="num">Omzet bruto</th><?php if ($y['op']): ?><th class="num">Bebas</th><?php endif; ?><th class="num">PPh Final</th><th>Jatuh tempo</th><th>Setoran</th></tr></thead>
            <tbody><?php foreach ($y['rows'] as $r): if ($r['future']) continue; ?>
            <tr><td><?= $mon($r['month']) ?><?= $r['running'] ? ' <small class="muted">(berjalan)</small>' : '' ?></td><td class="num"><?= rp($r['omzet']) ?></td>
                <?php if ($y['op']): ?><td class="num"><?= (float) $r['free'] ? rp($r['free']) : '—' ?></td><?php endif; ?>
                <td class="num"><b><?= rp($r['tax']) ?></b></td><td class="small"><?= e(format_date($r['due'])) ?></td>
                <td><?php if ($r['paid']): ?><span class="badge ok">Disetor <?= rp($r['paid']['amount']) ?></span><small class="block mono muted"><?= e(format_date($r['paid']['paid_on'])) ?><?= $r['paid']['ntpn'] ? ' · ' . e($r['paid']['ntpn']) : '' ?></small>
                    <?php elseif ($r['running']): ?><span class="muted small">masih berjalan</span><?php elseif ((float) $r['tax'] <= 0): ?><span class="muted small">nihil</span>
                    <?php else: ?><span class="badge <?= $r['late'] ? 'bad' : 'warn' ?>"><?= $r['late'] ? 'Lewat tempo' : 'Belum disetor' ?></span><?php endif; ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <?php if ($edit): ?>
    <section class="panel">
        <div class="panel-head"><h2>Catat setoran</h2></div>
        <form method="post" action="/app/finance/pph?year=<?= $year ?>" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="pay">
            <?= form_select('period', 'Masa pajak', array_combine(array_keys(array_filter($y['rows'], fn ($r) => !$r['future'] && !$r['running'])), array_map(fn ($m) => $mon($m) . ' ' . substr($m, 0, 4), array_keys(array_filter($y['rows'], fn ($r) => !$r['future'] && !$r['running'])))), '') ?>
            <?= form_field('amount', 'Nominal disetor (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric']) ?>
            <?= form_field('paid_on', 'Tanggal setor', 'date', today(), null, ['required' => true, 'max' => today()]) ?>
            <?= form_field('ntpn', 'NTPN', 'text', '', null, ['maxlength' => 20, 'class' => 'mono upper']) ?>
            <button class="btn btn-primary" type="submit">Simpan setoran</button>
        </form>
        <p class="form-section">Pengaturan</p>
        <form method="post" action="/app/finance/pph?year=<?= $year ?>" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="settings">
            <label class="check"><input type="checkbox" name="pph_enabled" value="1"<?= $on ? ' checked' : '' ?>> <span>Aktifkan pengingat PPh Final</span></label>
            <?= form_select('pph_taxpayer', 'Jenis wajib pajak', PphFinal::TAXPAYERS, $cfg['pph_taxpayer']) ?>
            <?= form_field('pph_rate', 'Tarif (%)', 'text', str_replace('.', ',', $cfg['pph_rate']), null, ['inputmode' => 'decimal']) ?>
            <button class="btn btn-ghost" type="submit">Simpan pengaturan</button>
        </form>
    </section>
    <?php endif; ?>
</div>
