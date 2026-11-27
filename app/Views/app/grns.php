<?php /** @var array $grns @var string $q @var array $openPos @var bool $canManage @var array $user */
$atWarehouse = $user['branch'] && Company::kind($user['branch']['type']) === 'warehouse'; ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('package') ?></span>
    <div>
        <p class="eyebrow">Warehouse</p>
        <h1>Receiving</h1>
        <p class="muted">Penerimaan barang dari supplier dengan panjang aktual per roll. Setiap penerimaan menghasilkan Goods Receipt Note (GRN) dan menambah stok.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/warehouse/receiving/new"><?= icon('plus') ?> Terima Barang</a></div><?php endif; ?>
</div>

<?php if ($canManage && $atWarehouse && $openPos): ?>
<section class="panel">
    <div class="panel-head"><h2>PO menunggu barang di <?= e($user['branch']['name']) ?></h2><span class="pill-count"><?= count($openPos) ?></span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>PO</th><th>Supplier</th><th>Perkiraan datang</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($openPos as $po): ?>
        <tr><td><a class="mono" href="/app/purchasing/orders/<?= (int) $po['id'] ?>"><?= e($po['po_no']) ?></a></td><td><?= e($po['supplier_name']) ?></td>
            <td><?= e(format_date($po['expected_date'])) ?></td><td><?= status_badge(Purchasing::PO_STATUS, $po['status']) ?></td>
            <td class="right"><a class="btn btn-primary btn-sm" href="/app/warehouse/receiving/new?po=<?= (int) $po['id'] ?>">Terima</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php endif; ?>

<section class="panel">
    <form method="get" action="/app/warehouse/receiving" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nomor GRN, PO, supplier, atau surat jalan"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($grns) ?> GRN</span>
    </form>
    <?php if (!$grns): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('package') ?></span><h3>Belum ada penerimaan</h3><p class="muted">Terima barang dari PO yang sudah disetujui, atau tanpa PO.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>GRN</th><th>Tanggal</th><th>Lokasi</th><th>Supplier</th><th>PO</th><th class="num">Barang</th><th class="num">Nilai</th></tr></thead>
        <tbody>
        <?php foreach ($grns as $g): ?>
        <tr>
            <td><a class="mono" href="/app/warehouse/receiving/<?= (int) $g['id'] ?>"><?= e($g['grn_no']) ?></a><?= $g['supplier_ref'] ? '<small class="block muted">SJ ' . e($g['supplier_ref']) . '</small>' : '' ?></td>
            <td class="small"><?= e(format_datetime($g['created_at'])) ?><small class="block muted"><?= e($g['user_name']) ?></small></td>
            <td class="mono small"><?= e($g['branch_code']) ?></td>
            <td><?= e($g['supplier_name'] ?? '—') ?></td>
            <td class="mono small"><?= $g['po_no'] ? '<a href="/app/purchasing/orders/' . (int) $g['po_id'] . '">' . e($g['po_no']) . '</a>' : 'Tanpa PO' ?></td>
            <td class="num"><?= (int) $g['line_count'] ?> SKU<?= $g['roll_count'] ? ' · ' . (int) $g['roll_count'] . ' roll' : '' ?></td>
            <td class="num"><?= rp($g['total_cost']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
