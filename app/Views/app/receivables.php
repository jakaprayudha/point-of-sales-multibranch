<?php /** @var array $rows @var array $user @var array $cfg */
$sum = fn (string $k) => array_reduce($rows, fn ($c, $r) => bcadd($c, (string) $r[$k], 2), '0'); ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('trend') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Receivables</h1>
        <p class="muted">Piutang pelanggan dari penjualan tempo, dikelompokkan berdasarkan umur jatuh tempo. Terima pembayaran dari halaman pelanggan.</p>
    </div>
</div>
<section class="stats" aria-label="Ringkasan piutang">
    <div class="stat"><span class="ico-tile"><?= icon('trend') ?></span><div><small>Total piutang</small><strong><?= rp($sum('outstanding')) ?></strong><em><?= count($rows) ?> pelanggan</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('clock') ?></span><div><small>Belum jatuh tempo</small><strong><?= rp($sum('current_amt')) ?></strong><em>lancar</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Lewat 1–60 hari</small><strong><?= rp(bcadd($sum('d30'), $sum('d60'), 2)) ?></strong><em>perlu ditagih</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Lewat &gt; 60 hari</small><strong><?= rp($sum('d90')) ?></strong><em>berisiko</em></div></div>
</section>
<section class="panel">
    <?php if (!$rows): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Tidak ada piutang terbuka</h3><p class="muted">Piutang muncul dari pembayaran "Tempo" di POS untuk pelanggan dengan limit kredit.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Pelanggan</th><th class="num">Belum jatuh tempo</th><th class="num">1–30 hari</th><th class="num">31–60 hari</th><th class="num">&gt; 60 hari</th><th class="num">Total</th><th>Jatuh tempo terdekat</th><th><span class="sr-only">Tagih</span></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><a href="/app/customers/list/<?= (int) $r['id'] ?>#piutang"><b><?= e($r['name']) ?></b></a><small class="block muted"><span class="mono"><?= e($r['code']) ?></span> · limit <?= rp($r['credit_limit']) ?></small></td>
            <td class="num"><?= (float) $r['current_amt'] ? rp($r['current_amt']) : '—' ?></td>
            <td class="num"><?= (float) $r['d30'] ? '<span class="warn-text">' . rp($r['d30']) . '</span>' : '—' ?></td>
            <td class="num"><?= (float) $r['d60'] ? '<span class="warn-text">' . rp($r['d60']) . '</span>' : '—' ?></td>
            <td class="num"><?= (float) $r['d90'] ? '<b class="neg">' . rp($r['d90']) . '</b>' : '—' ?></td>
            <td class="num"><b><?= rp($r['outstanding']) ?></b></td>
            <td class="small"><?= e(format_date($r['next_due'])) ?></td>
            <td class="nowrap"><a class="btn btn-ghost btn-sm" href="/app/customers/list/<?= (int) $r['id'] ?>/statement" target="_blank" rel="noopener">Rekening koran</a>
                <?php if ($r['phone']): ?><a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="https://wa.me/<?= e(Receipt::waNumber((string) $r['phone'])) ?>?text=<?= rawurlencode('Yth. ' . $r['name'] . ', tagihan Anda Rp ' . Num::format($r['outstanding']) . '. Rincian: ' . Statements::publicUrl((int) $r['id'])) ?>">WhatsApp</a><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($user['scope'] === 'company' && Auth::can('finance.receivables.manage')): ?>
<section class="panel">
    <div class="panel-head"><h2>Pengingat otomatis</h2></div>
    <form method="post" action="/app/finance/receivables" class="field-row">
        <?= csrf_field() ?>
        <label class="check"><input type="checkbox" name="ar_reminder_enabled" value="1"<?= $cfg['ar_reminder_enabled'] === '1' ? ' checked' : '' ?>> <span>Kirim pengingat tagihan otomatis (email; WhatsApp bila gateway diatur)</span></label>
        <?= form_field('ar_reminder_days_before', 'Hari sebelum jatuh tempo', 'text', $cfg['ar_reminder_days_before'], null, ['inputmode' => 'numeric', 'maxlength' => 2]) ?>
        <button class="btn btn-ghost" type="submit">Simpan</button>
    </form>
    <p class="small muted">Dikirim cron harian: H-<?= (int) $cfg['ar_reminder_days_before'] ?>, hari jatuh tempo, lalu lewat 7, 14, dan 30 hari. Setiap tahap hanya sekali per tagihan.</p>
</section>
<?php endif; ?>
