<?php /** @var array $returns @var array $filter @var array $user */
$total = array_reduce($returns, fn ($c, $r) => bcadd($c, $r['refund_amount'], 2), '0'); ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Sales<?= $user['branch'] ? ' · ' . e($user['branch']['name']) : ' · Semua cabang' ?></p>
        <h1>Retur Penjualan</h1>
        <p class="muted">Retur penuh atau sebagian yang merujuk transaksi asal. Barang kondisi baik kembali ke roll atau stok asalnya.</p>
    </div>
    <?php if (Auth::can('sales.returns.manage') && $user['branch']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/sales/returns/new"><?= icon('plus') ?> Retur Baru</a></div><?php endif; ?>
</div>

<section class="stats two">
    <div class="stat"><span class="ico-tile warehouse"><?= icon('swap') ?></span><div><small>Retur</small><strong><?= count($returns) ?></strong><em>Sesuai filter</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('cash') ?></span><div><small>Total pengembalian dana</small><strong>Rp <?= Num::format($total) ?></strong><em>Sesuai filter</em></div></div>
</section>

<section class="panel">
    <form method="get" action="/app/sales/returns" class="filters">
        <label><span>Dari</span><input type="date" name="from" value="<?= e($filter['from']) ?>"></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($filter['to']) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
    </form>
    <?php if (!$returns): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('swap') ?></span><h3>Belum ada retur</h3><p class="muted">Retur dibuat dari halaman detail transaksi atau tombol Retur Baru.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>No. retur</th><th>Transaksi asal</th><?= $user['branch'] ? '' : '<th>Cabang</th>' ?><th>Alasan</th><th>Kondisi</th><th>Refund</th><th class="num">Nominal</th></tr></thead>
            <tbody>
            <?php foreach ($returns as $r): ?>
            <tr>
                <td><a class="row-link mono" href="/app/sales/returns/<?= (int) $r['id'] ?>"><b><?= e($r['return_no']) ?></b></a><small><?= e(format_datetime($r['created_at'])) ?> · <?= e($r['created_by_name']) ?></small></td>
                <td><a class="mono" href="/app/sales/history/<?= (int) $r['sale_id'] ?>"><?= e($r['sale_no']) ?></a><small><?= e($r['customer_name'] ?: 'Walk-in') ?></small></td>
                <?= $user['branch'] ? '' : '<td>' . e($r['branch_name']) . '</td>' ?>
                <td><?= e(Sales::RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></td>
                <td><span class="badge <?= $r['item_condition'] === 'good' ? 'ok' : 'warn' ?>"><?= $r['item_condition'] === 'good' ? 'Masuk stok' : 'Rusak' ?></span></td>
                <td><?= e(Pos::PAYMENT_METHODS[$r['refund_method']] ?? $r['refund_method']) ?></td>
                <td class="num"><b>Rp <?= Num::format($r['refund_amount']) ?></b></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
