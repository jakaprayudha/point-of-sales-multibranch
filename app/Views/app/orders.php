<?php /** @var array $orders @var array $filter @var array $user */
$statusLabel = ['open' => ['Aktif', 'info'], 'completed' => ['Selesai', 'ok'], 'cancelled' => ['Dibatalkan', 'off']]; ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow">Sales<?= $user['branch'] ? ' · ' . e($user['branch']['name']) : ' · Semua cabang' ?></p>
        <h1>Sales Orders</h1>
        <p class="muted">Pesanan pelanggan yang belum diambil. Stok direservasi agar tidak terjual ke pelanggan lain. Selesaikan pesanan melalui POS.</p>
    </div>
    <?php if (Auth::can('sales.orders.manage') && $user['branch']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/sales/orders/new"><?= icon('plus') ?> Pesanan Baru</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/sales/orders" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="No. pesanan, nama, atau telepon"></label>
        <label><span>Status</span>
            <select name="status" data-autosubmit>
                <option value="">Semua</option>
                <?php foreach ($statusLabel as $k => [$l]): ?><option value="<?= $k ?>"<?= $filter['status'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($orders) ?> pesanan</span>
    </form>
    <?php if (!$orders): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('clipboard') ?></span><h3>Tidak ada pesanan</h3><p class="muted">Tidak ada pesanan yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>No. pesanan</th><th>Pelanggan</th><?= $user['branch'] ? '' : '<th>Cabang</th>' ?><th>Ambil</th><th>Status</th><th class="num">Total</th><th class="num">Uang muka</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): [$sl, $st] = $statusLabel[$o['status']];
                $late = $o['status'] === 'open' && $o['due_date'] && $o['due_date'] < date('Y-m-d'); ?>
            <tr>
                <td><a class="row-link mono" href="/app/sales/orders/<?= (int) $o['id'] ?>"><b><?= e($o['order_no']) ?></b></a><small><?= (int) $o['items'] ?> barang · <?= e(format_datetime($o['created_at'])) ?></small></td>
                <td><?= e($o['customer_name']) ?><small><?= e($o['customer_phone'] ?: '') ?></small></td>
                <?= $user['branch'] ? '' : '<td>' . e($o['branch_name']) . '</td>' ?>
                <td class="nowrap <?= $late ? 'warn-text' : '' ?>"><?= $o['due_date'] ? e(format_date($o['due_date'])) . ($late ? '<small>Lewat jadwal</small>' : '') : '—' ?></td>
                <td><span class="badge <?= $st ?>"><?= $sl ?></span></td>
                <td class="num">Rp <?= Num::format($o['subtotal']) ?></td>
                <td class="num">Rp <?= Num::format($o['dp_amount']) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
