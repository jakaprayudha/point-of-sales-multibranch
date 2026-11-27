<?php /** @var array $orders @var array $filter @var array $suppliers @var bool $canManage */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow">Purchasing</p>
        <h1>Purchase Orders</h1>
        <p class="muted">Pesanan pembelian ke supplier. PO di atas batas nilai perlu persetujuan kantor pusat; barang diterima melalui Warehouse › Receiving.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/orders/new"><?= icon('plus') ?> Buat PO</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/purchasing/orders" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nomor PO atau supplier"></label>
        <label><span>Supplier</span><select name="supplier" data-autosubmit><option value="">Semua</option>
            <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $filter['supplier'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option><option value="open"<?= $filter['status'] === 'open' ? ' selected' : '' ?>>Menunggu barang</option>
            <?php foreach (Purchasing::PO_STATUS as $s => [$label]): ?><option value="<?= $s ?>"<?= $filter['status'] === $s ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($orders) ?> PO</span>
    </form>
    <?php if (!$orders): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('receipt') ?></span><h3>Belum ada Purchase Order</h3></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>PO</th><th>Supplier</th><th>Kirim ke</th><th>Tanggal</th><th class="num">Total</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $po): ?>
        <tr>
            <td><a class="mono" href="/app/purchasing/orders/<?= (int) $po['id'] ?>"><?= e($po['po_no']) ?></a></td>
            <td><?= e($po['supplier_name']) ?></td>
            <td class="small"><?= e($po['branch_name']) ?></td>
            <td class="small"><?= e(format_date($po['order_date'])) ?><?= $po['expected_date'] ? '<small class="block muted">datang ' . e(format_date($po['expected_date'])) . '</small>' : '' ?></td>
            <td class="num"><?= rp($po['total']) ?></td>
            <td><?= status_badge(Purchasing::PO_STATUS, $po['status']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
