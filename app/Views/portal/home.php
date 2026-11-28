<?php /** @var array $me @var array $credit @var array $orders @var array $open @var string $base */
$openRows = array_filter($open['receivables'], fn ($r) => $r['status'] === 'open'); ?>
<h1>Halo, <span translate="no"><?= e($me['name']) ?></span></h1>
<section class="stats" aria-label="Kredit">
    <div class="stat"><div><small>Tagihan terbuka</small><strong><?= rp($credit['open']) ?></strong><em><?= $credit['overdue'] > 0 ? 'Lewat jatuh tempo ' . rp($credit['overdue']) : 'Tidak ada yang lewat jatuh tempo' ?></em></div></div>
    <div class="stat"><div><small>Pesanan berjalan</small><strong><?= rp($credit['orders']) ?></strong><em>belum diambil</em></div></div>
    <div class="stat"><div><small>Sisa limit kredit</small><strong><?= $credit['remaining'] === null ? 'Tanpa limit' : rp(max(0, $credit['remaining'])) ?></strong><em><?= $credit['limit'] > 0 ? 'dari ' . rp($credit['limit']) : 'hubungi toko untuk pembayaran tempo' ?></em></div></div>
</section>
<div class="dash-cols even">
    <section class="panel">
        <div class="panel-head"><h2>Pesanan terakhir</h2><a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/katalog">Pesan lagi</a></div>
        <?php if (!$orders): ?><p class="muted">Belum ada pesanan.</p><?php else: ?>
        <table class="table compact"><tbody><?php foreach ($orders as $o): ?>
            <tr><td class="mono small"><?= e($o['order_no']) ?></td><td><?= e(format_date($o['created_at'])) ?></td><td><?= e(Portal::STATUS[$o['status']] ?? $o['status']) ?><?= $o['status'] === 'open' && $o['ready_at'] ? ' · siap diambil' : '' ?></td><td class="num"><?= rp($o['subtotal']) ?></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Tagihan terbuka</h2><a class="btn btn-ghost btn-sm" href="<?= e($base) ?>/tagihan">Rekening koran</a></div>
        <?php if (!$openRows): ?><p class="muted">Tidak ada tagihan terbuka.</p><?php else: ?>
        <table class="table compact"><tbody><?php foreach ($openRows as $r): ?>
            <tr><td class="mono small"><?= e($r['sale_no']) ?></td><td>Jatuh tempo <?= e(format_date($r['due_date'])) ?></td><td class="num <?= $r['due_date'] < today() ? 'neg' : '' ?>"><?= rp((float) $r['amount'] - (float) $r['paid_amount']) ?></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>
    </section>
</div>
