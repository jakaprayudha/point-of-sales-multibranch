<?php /** @var array $rows */
$total = array_reduce($rows, fn ($c, $r) => bcadd($c, (string) $r['outstanding'], 2), '0');
$overdue = array_reduce($rows, fn ($c, $r) => bcadd($c, (string) $r['overdue'], 2), '0'); ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Payables</h1>
        <p class="muted">Hutang supplier dari penerimaan barang (GRN) sesuai termin PO. Catat pembayaran dari halaman supplier.</p>
    </div>
</div>
<section class="stats two" aria-label="Ringkasan hutang">
    <div class="stat"><span class="ico-tile"><?= icon('receipt') ?></span><div><small>Total hutang</small><strong><?= rp($total) ?></strong><em><?= count($rows) ?> supplier</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Lewat jatuh tempo</small><strong><?= rp($overdue) ?></strong><em>segera dibayar</em></div></div>
</section>
<section class="panel">
    <?php if (!$rows): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Tidak ada hutang terbuka</h3></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Supplier</th><th class="num">Tagihan</th><th class="num">Lewat jatuh tempo</th><th class="num">Total terbuka</th><th>Jatuh tempo terdekat</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><a href="/app/purchasing/suppliers/<?= (int) $r['id'] ?>#hutang"><b><?= e($r['name']) ?></b></a><small class="block mono muted"><?= e($r['code']) ?></small></td>
            <td class="num"><?= (int) $r['docs'] ?></td>
            <td class="num"><?= (float) $r['overdue'] ? '<b class="neg">' . rp($r['overdue']) . '</b>' : '—' ?></td>
            <td class="num"><b><?= rp($r['outstanding']) ?></b></td>
            <td class="small"><?= e(format_date($r['next_due'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
