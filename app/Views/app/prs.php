<?php /** @var array $prs @var string $status @var bool $canManage @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow">Purchasing</p>
        <h1>Purchase Request</h1>
        <p class="muted">Permintaan pembelian dari cabang atau gudang. Kantor pusat menyetujui, lalu bagian pembelian membuat PO ke supplier.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/requests/new"><?= icon('plus') ?> Buat PR</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/purchasing/requests" class="filters">
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option>
            <?php foreach (Purchasing::PR_STATUS as $s => [$label]): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <span class="filters-count"><?= count($prs) ?> PR</span>
    </form>
    <?php if (!$prs): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('clipboard') ?></span><h3>Belum ada Purchase Request</h3></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Nomor</th><th>Lokasi tujuan</th><th class="num">Barang</th><th>Dibutuhkan</th><th>Diajukan</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($prs as $r): ?>
        <tr>
            <td><a class="mono" href="/app/purchasing/requests/<?= (int) $r['id'] ?>"><?= e($r['pr_no']) ?></a></td>
            <td><?= e($r['branch_name']) ?></td>
            <td class="num"><?= (int) $r['line_count'] ?> SKU</td>
            <td><?= e(format_date($r['needed_by'])) ?></td>
            <td class="small"><?= e(format_datetime($r['created_at'])) ?><small class="block muted"><?= e($r['requested_by_name']) ?></small></td>
            <td><?= status_badge(Purchasing::PR_STATUS, $r['status']) ?><?= $r['po_no'] ? '<small class="block mono">' . e($r['po_no']) . '</small>' : '' ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
