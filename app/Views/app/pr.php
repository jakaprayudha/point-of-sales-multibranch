<?php /** @var array $pr @var bool $canManage @var array $user */
$action = '/app/purchasing/requests/' . (int) $pr['id']; ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/requests">← Purchase Request</a></p>
        <h1 class="mono"><?= e($pr['pr_no']) ?></h1>
        <p class="muted"><?= e($pr['branch_name']) ?> · diajukan <?= e(format_datetime($pr['created_at'])) ?> oleh <?= e($pr['requested_by_name']) ?> · <?= status_badge(Purchasing::PR_STATUS, $pr['status']) ?></p>
    </div>
    <?php if ($pr['status'] === 'approved' && Auth::can('purchasing.orders.manage')): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/orders/new?pr=<?= (int) $pr['id'] ?>"><?= icon('plus') ?> Buat PO dari PR</a></div><?php endif; ?>
</div>
<section class="info-grid">
    <div><small>Dibutuhkan sebelum</small><b><?= e(format_date($pr['needed_by'])) ?></b></div>
    <div><small>Catatan</small><b><?= e($pr['note'] ?: '—') ?></b></div>
    <div><small>Keputusan</small><b><?= $pr['decided_at'] ? e(format_datetime($pr['decided_at']) . ' · ' . $pr['decided_by_name']) : '—' ?></b></div>
    <div><small>Purchase Order</small><b><?= $pr['po_no'] ? '<a class="mono" href="/app/purchasing/orders/' . (int) $pr['po_id'] . '">' . e($pr['po_no']) . '</a>' : '—' ?></b></div>
</section>
<?php if ($pr['reject_reason']): ?><div class="notice error"><?= icon('alert') ?><span>Ditolak: <?= e($pr['reject_reason']) ?></span></div><?php endif; ?>
<section class="panel">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga beli terakhir</th></tr></thead>
        <tbody><?php foreach ($pr['lines'] as $l): ?><tr>
            <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $l['variant_id'], variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td><td class="num"><?= $l['last_cost'] ? rp($l['last_cost']) : '—' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php if ($pr['status'] === 'submitted' && $canManage): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Persetujuan</h2></div>
    <?php if ($user['scope'] === 'company'): ?>
    <div class="btn-row"><form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Setujui</button></form></div>
    <form method="post" action="<?= $action ?>" class="inline-form" novalidate data-validate>
        <?= csrf_field() ?><input type="hidden" name="action" value="reject">
        <label class="grow"><span>Alasan penolakan</span><input name="reason" required minlength="5" maxlength="200"></label>
        <button class="btn btn-ghost danger btn-sm" type="submit">Tolak</button>
    </form>
    <?php else: ?><p class="muted">Menunggu persetujuan kantor pusat.</p><?php endif; ?>
</section>
<?php endif; ?>
