<?php /** @var array $rows @var array $user */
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
        <thead><tr><th>Pelanggan</th><th class="num">Belum jatuh tempo</th><th class="num">1–30 hari</th><th class="num">31–60 hari</th><th class="num">&gt; 60 hari</th><th class="num">Total</th><th>Jatuh tempo terdekat</th></tr></thead>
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
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
