<?php /** @var array $po @var bool $canManage @var string $limit @var array $user */
$action = '/app/purchasing/orders/' . (int) $po['id'];
$receivable = in_array($po['status'], ['approved', 'partial'], true); ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/orders">← Purchase Orders</a></p>
        <h1 class="mono"><?= e($po['po_no']) ?></h1>
        <p class="muted"><?= e($po['supplier_name']) ?> → <?= e($po['branch_name']) ?> · <?= status_badge(Purchasing::PO_STATUS, $po['status']) ?></p>
    </div>
    <div class="title-actions">
        <a class="btn btn-ghost" href="<?= $action ?>/print" target="_blank"><?= icon('files') ?> Cetak PO</a>
        <?php if ($receivable && Auth::hasPermission('warehouse.receiving.manage') && isset($user['branches'][(int) $po['branch_id']])): ?>
        <form method="post" action="/app/branch/switch"><?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $po['branch_id'] ?>"><input type="hidden" name="back" value="/app/warehouse/receiving/new?po=<?= (int) $po['id'] ?>">
            <button class="btn btn-primary" type="submit"><?= icon('package') ?> Terima Barang</button></form>
        <?php endif; ?>
    </div>
</div>
<section class="info-grid">
    <div><small>Tanggal PO</small><b><?= e(format_date($po['order_date'])) ?></b></div>
    <div><small>Perkiraan datang</small><b><?= e(format_date($po['expected_date'])) ?></b></div>
    <div><small>Termin</small><b><?= (int) $po['payment_terms'] ?> hari</b></div>
    <div><small>Dibuat · disetujui</small><b><?= e($po['created_by_name']) ?><?= $po['approved_by_name'] ? ' · ' . e($po['approved_by_name']) : '' ?></b></div>
</section>
<?php if ($po['pr_no']): ?><div class="notice info"><?= icon('clipboard') ?><span>Dari <a class="mono" href="/app/purchasing/requests/<?= (int) $po['pr_id'] ?>"><?= e($po['pr_no']) ?></a></span></div><?php endif; ?>
<?php if ($po['cancel_reason']): ?><div class="notice error"><?= icon('alert') ?><span>Dibatalkan: <?= e($po['cancel_reason']) ?></span></div><?php endif; ?>
<section class="panel">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Dipesan</th><th class="num">Diterima</th><th class="num">Harga</th><th class="num">Disk.</th><th class="num">Subtotal</th></tr></thead>
        <tbody>
        <?php foreach ($po['lines'] as $l): $done = bccomp($l['received_qty'], $l['qty'], 3) >= 0; ?>
        <tr>
            <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $l['variant_id'], variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div></td>
            <td class="num"><?= qty_text($l['qty'], $l['sell_mode']) ?></td>
            <td class="num <?= $done ? 'pos' : '' ?>"><?= Num::isZero($l['received_qty']) ? '—' : qty_text($l['received_qty'], $l['sell_mode']) ?></td>
            <td class="num"><?= rp($l['unit_cost']) ?></td>
            <td class="num"><?= (float) $l['discount_pct'] ? str_replace('.', ',', rtrim(rtrim($l['discount_pct'], '0'), '.')) . '%' : '—' ?></td>
            <td class="num"><?= rp($l['line_total']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <table class="po-totals">
        <tr><td>Subtotal</td><td class="num"><?= rp($po['subtotal']) ?></td></tr>
        <?php if ((float) $po['discount_total']): ?><tr><td>Termasuk diskon</td><td class="num">− <?= rp($po['discount_total']) ?></td></tr><?php endif; ?>
        <tr><td>PPN <?= (float) $po['tax_pct'] ? str_replace('.', ',', rtrim(rtrim($po['tax_pct'], '0'), '.')) . '%' : '' ?></td><td class="num"><?= rp($po['tax_amount']) ?></td></tr>
        <tr class="total"><td>Total</td><td class="num"><?= rp($po['total']) ?></td></tr>
    </table>
</section>
<?php if ($po['receipts']): ?>
<section class="panel">
    <div class="panel-head"><h2>Penerimaan</h2></div>
    <ul class="doc-list"><?php foreach ($po['receipts'] as $g): ?><li><span><a class="mono" href="/app/warehouse/receiving/<?= (int) $g['id'] ?>"><?= e($g['grn_no']) ?></a><small><?= e(format_datetime($g['created_at'])) ?> · <?= e($g['user_name']) ?></small></span><b><?= rp($g['total_cost']) ?></b></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php if ($canManage && in_array($po['status'], ['pending_approval', 'approved'], true) && !$po['receipts']): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Tindakan</h2></div>
    <?php if ($po['status'] === 'pending_approval'): ?>
        <?php if ($user['scope'] === 'company'): ?>
        <?php $two = Purchasing::needsTwoApprovals((int) $po['company_id'], $po['total']); ?>
        <p class="muted">Total <?= rp($po['total']) ?> <?= $two ? 'memerlukan dua persetujuan Admin HO berbeda.' : 'melebihi batas ' . rp($limit) . '.' ?></p>
        <?php if ($two && $po['first_approved_by']): ?><p class="notice info"><?= icon('check') ?><span>Persetujuan 1/2 oleh <?= e((string) $po['first_approved_by_name']) ?> pada <?= e(format_datetime($po['first_approved_at'])) ?>.</span></p><?php endif; ?>
        <div class="btn-row"><form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Setujui PO</button></form></div>
        <?php else: ?><p class="muted">Menunggu persetujuan kantor pusat (di atas <?= rp($limit) ?>).</p><?php endif; ?>
    <?php endif; ?>
    <form method="post" action="<?= $action ?>" class="inline-form" novalidate data-validate data-confirm="Batalkan PO ini?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
        <label class="grow"><span>Alasan pembatalan</span><input name="reason" required minlength="5" maxlength="200"></label>
        <button class="btn btn-ghost danger btn-sm" type="submit">Batalkan PO</button>
    </form>
</section>
<?php endif; ?>
