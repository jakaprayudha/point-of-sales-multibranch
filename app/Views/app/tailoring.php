<?php /** @var array $user @var bool $canManage @var array $rows @var string $status @var string $q @var array $counts */
$badge = ['received' => 'muted', 'cutting' => 'warn', 'sewing' => 'warn', 'finishing' => 'warn', 'ready' => 'ok', 'delivered' => 'muted', 'cancelled' => 'off']; ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow">Sales</p>
        <h1>Order Jahit</h1>
        <p class="muted">Jahitan dan konveksi ringan: ukuran, asal kain, penjahit, dan tanggal jadi. Kain dan ongkos jahit ditagih di POS (ongkos sebagai produk jasa), lalu struknya ditautkan ke order.</p>
    </div>
    <?php if ($canManage && $user['branch']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/sales/tailoring/new"><?= icon('plus') ?> Order Jahit</a></div><?php endif; ?>
</div>
<section class="stats" aria-label="Order berjalan">
    <?php foreach (['received', 'cutting', 'sewing', 'ready'] as $s): $c = $counts[$s] ?? null; ?>
    <div class="stat"><div><small><?= e(Tailor::STATUS[$s]) ?></small><strong><?= (int) ($c['n'] ?? 0) ?></strong><em><?= (int) ($c['late'] ?? 0) ? (int) $c['late'] . ' lewat tanggal jadi' : '&nbsp;' ?></em></div></div>
    <?php endforeach; ?>
</section>
<section class="panel">
    <form method="get" action="/app/sales/tailoring" class="filters">
        <label><span>Status</span><select name="status" data-autosubmit><option value="open"<?= $status === 'open' ? ' selected' : '' ?>>Belum selesai</option><option value="all"<?= $status === 'all' ? ' selected' : '' ?>>Semua</option>
            <?php foreach (Tailor::STATUS as $k => $l): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="No. order, nama, atau HP"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count"><?= count($rows) ?> order</span>
    </form>
    <?php if (!$rows): ?><div class="empty compact"><span class="empty-ico"><?= icon('clipboard') ?></span><h3>Belum ada order jahit</h3></div><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>No.</th><th>Pelanggan</th><th>Jahitan</th><th>Penjahit</th><th>Tanggal jadi</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($rows as $r): $late = $r['due_date'] && $r['due_date'] < today() && !in_array($r['status'], ['ready', 'delivered', 'cancelled'], true); ?>
        <tr><td class="mono small"><a href="/app/sales/tailoring/<?= (int) $r['id'] ?>"><?= e($r['order_no']) ?></a></td>
            <td translate="no"><?= e($r['customer_name']) ?><small class="block muted"><?= e((string) $r['customer_phone']) ?></small></td>
            <td><?= e($r['item']) ?> · <?= (int) $r['pieces'] ?> pcs<small class="block muted"><?= e(Tailor::MATERIALS[$r['material']]) ?></small></td>
            <td><?= e((string) ($r['tailor'] ?: '—')) ?></td>
            <td class="<?= $late ? 'warn-text' : '' ?>"><?= e(format_date($r['due_date'])) ?></td>
            <td><span class="badge <?= $badge[$r['status']] ?>"><?= e(Tailor::STATUS[$r['status']]) ?></span></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
