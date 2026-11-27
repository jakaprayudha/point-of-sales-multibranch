<?php
/** @var array $user @var string $date @var ?array $branch @var ?array $report @var array $branchStatus @var bool $canManage */
$r = $report;
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Daily Closing<?= $branch ? ' · ' . e($branch['name']) : '' ?></h1>
        <p class="muted">Laporan tutup harian: penjualan, pembayaran, retur, void, biaya, dan kas laci semua shift. Kirim ke kantor pusat setelah semua shift ditutup.</p>
    </div>
    <form method="get" action="/app/finance/closing" class="title-actions">
        <?php if ($branch && !$user['branch']): ?><input type="hidden" name="branch" value="<?= (int) $branch['id'] ?>"><?php endif; ?>
        <label class="sr-only" for="cl-date">Tanggal</label><input id="cl-date" type="date" name="date" value="<?= e($date) ?>" max="<?= e(today()) ?>" data-autosubmit class="input-sm">
        <?php if ($r): ?><a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="/app/finance/closing?<?= e(http_build_query(['date' => $date, 'branch' => $branch['id'], 'print' => 1])) ?>"><?= icon('receipt') ?> Cetak</a><?php endif; ?>
    </form>
</div>

<?php if ($branchStatus): ?>
<section class="panel">
    <div class="panel-head"><h2>Status cabang · <?= e(format_date($date)) ?></h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Cabang</th><th>Status</th><th class="num">Penjualan</th><th class="num">Biaya</th><th class="num">Selisih kas</th><th></th></tr></thead>
        <tbody><?php foreach ($branchStatus as $s): $t = $s['totals'] ? json_decode($s['totals'], true) : null; ?>
        <tr><td><b><?= e($s['name']) ?></b><small class="mono block"><?= e($s['code']) ?></small></td>
            <td><?= $t ? '<span class="badge ok">Terkirim</span><small class="block muted">' . e(format_datetime($s['submitted_at'])) . ' · ' . e($s['submitted_by_name']) . '</small>' : '<span class="badge warn">Belum tutup</span>' ?></td>
            <td class="num"><?= $t ? rp($t['net']) : '—' ?></td><td class="num"><?= $t ? rp($t['expenses']) : '—' ?></td>
            <td class="num <?= $t && (float) $t['cash_difference'] < 0 ? 'neg' : '' ?>"><?= $t ? rp($t['cash_difference']) : '—' ?></td>
            <td><a class="btn btn-ghost btn-sm" href="/app/finance/closing?date=<?= e($date) ?>&amp;branch=<?= (int) $s['id'] ?>">Lihat</a></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

<?php if ($r): ?>
<section class="stats" aria-label="Ringkasan tutup harian">
    <div class="stat"><span class="ico-tile store"><?= icon('chart') ?></span><div><small>Penjualan bersih</small><strong><?= rp($r['sales']['net']) ?></strong><em><?= (int) $r['sales']['trx'] ?> transaksi · diskon <?= rp_short($r['sales']['discount']) ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('swap') ?></span><div><small>Retur & void</small><strong><?= rp($r['returns']['v']) ?></strong><em><?= (int) $r['returns']['n'] ?> retur · <?= (int) $r['voids']['n'] ?> void</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('cash') ?></span><div><small>Biaya</small><strong><?= rp($r['expense_total']) ?></strong><em><?= count($r['expenses']) ?> catatan</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('check') ?></span><div><small>Selisih kas</small><strong class="<?= (float) $r['cash']['difference'] < 0 ? 'neg' : '' ?>"><?= rp($r['cash']['difference']) ?></strong><em><?= $r['cash']['open'] ? $r['cash']['open'] . ' shift masih berjalan' : 'semua shift ditutup' ?></em></div></div>
</section>

<div class="dash-cols even">
    <section class="panel">
        <div class="panel-head"><h2>Pembayaran</h2></div>
        <dl class="kv">
            <?php foreach ($r['methods'] as $m => $v): ?><div><dt><?= e(Pos::PAYMENT_LABELS[$m] ?? $m) ?></dt><dd><?= rp($v) ?></dd></div><?php endforeach; ?>
            <?php if ((float) $r['dp']['dp_in']): ?><div><dt>Uang muka pesanan diterima</dt><dd><?= rp($r['dp']['dp_in']) ?></dd></div><?php endif; ?>
            <?php if ((float) $r['dp']['dp_out']): ?><div><dt>Uang muka dikembalikan</dt><dd>− <?= rp($r['dp']['dp_out']) ?></dd></div><?php endif; ?>
            <div class="kv-strong"><dt>Bersih setelah retur & biaya</dt><dd><?= rp($r['net_after']) ?></dd></div>
        </dl>
        <?php if ($r['expenses']): ?>
        <p class="form-section">Biaya</p>
        <dl class="kv"><?php foreach ($r['expenses'] as $e): ?><div><dt><?= e($e['category']) ?> · <?= e($e['description']) ?><small> <?= e(Expenses::METHODS[$e['method']] ?? '') ?></small></dt><dd><?= rp($e['amount']) ?></dd></div><?php endforeach; ?></dl>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Kas laci per shift</h2></div>
        <?php if (!$r['shifts']): ?><p class="muted">Tidak ada shift pada tanggal ini.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kasir</th><th class="num">Saldo awal</th><th class="num">Seharusnya</th><th class="num">Dihitung</th><th class="num">Selisih</th></tr></thead>
            <tbody><?php foreach ($r['shifts'] as $s): ?>
            <tr><td><?= e($s['cashier']) ?><small class="block muted"><?= e(date('H.i', strtotime($s['opened_at']))) ?>–<?= $s['closed_at'] ? e(date('H.i', strtotime($s['closed_at']))) : 'berjalan' ?></small></td>
                <td class="num"><?= rp($s['opening_cash']) ?></td><td class="num"><?= rp($s['expected']) ?></td>
                <td class="num"><?= $s['status'] === 'open' ? '—' : rp($s['closing_cash']) ?></td>
                <td class="num <?= (float) $s['difference'] < 0 ? 'neg' : '' ?>"><?= $s['status'] === 'open' ? '<span class="badge info">Berjalan</span>' : rp($s['difference']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <p class="form-section">Setoran bank</p>
        <p class="small"><?php foreach ($r['deposits'] as $d): ?><?= e($d['deposit_no']) ?> · <?= rp($d['amount']) ?> ke <?= e($d['bank_account']) ?> (<?= e(Deposits::STATUS[$d['status']]) ?>)<br><?php endforeach; ?>
            Kas belum disetor sekarang: <b><?= rp($r['undeposited']) ?></b></p>
        <p class="form-section">Stok & transfer</p>
        <p class="small"><?= (int) $r['stock']['low'] ?> barang di bawah minimum · <?= (int) $r['stock']['out'] ?> habis · transfer diterima <?= (int) $r['transfers']['received'] ?>, dikirim <?= (int) $r['transfers']['sent'] ?>, dalam perjalanan <?= (int) $r['transfers']['transit'] ?></p>
        <?php if ($r['closing']): ?>
        <div class="notice success"><?= icon('check') ?><span>Laporan dikirim <?= e(format_datetime($r['closing']['submitted_at'])) ?> oleh <?= e($r['closing']['submitted_by_name']) ?><?= $r['closing']['note'] ? ' · ' . e($r['closing']['note']) : '' ?>.</span></div>
        <?php elseif ($canManage && $branch && isset($user['branches'][(int) $branch['id']])): ?>
        <form method="post" action="/app/finance/closing?<?= e(http_build_query(['date' => $date, 'branch' => $branch['id']])) ?>" class="stack-form" data-confirm="Kirim laporan tutup <?= e(format_date($date)) ?> ke kantor pusat? Angka akan dikunci.">
            <?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>">
            <?= form_field('note', 'Catatan untuk kantor pusat (opsional)', 'text', '', null, ['maxlength' => 255]) ?>
            <button class="btn btn-primary" type="submit"<?= $r['cash']['open'] ? ' disabled' : '' ?>><?= icon('check') ?> Kirim laporan tutup</button>
            <?php if ($r['cash']['open']): ?><p class="hint">Tutup semua shift kasir terlebih dahulu.</p><?php endif; ?>
        </form>
        <?php endif; ?>
    </section>
</div>
<?php elseif (!$branchStatus): ?>
<section class="panel empty"><span class="empty-ico"><?= icon('store') ?></span><h2>Pilih cabang</h2><p class="muted">Pilih cabang di topbar untuk melihat laporan tutup harian.</p></section>
<?php endif; ?>
