<?php /** @var array $order @var bool $inBranch @var ?array $shift */
$statusLabel = ['open' => ['Aktif · stok direservasi', 'info'], 'completed' => ['Selesai', 'ok'], 'cancelled' => ['Dibatalkan', 'off']];
[$sl, $st] = $statusLabel[$order['status']];
$hasDp = (float) $order['dp_amount'] > 0; ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/orders">← Sales Orders</a></p>
        <h1 class="mono-title"><?= e($order['order_no']) ?></h1>
        <p class="muted"><?= !empty($order['customer_id']) ? '<a href="/app/customers/list/' . (int) $order['customer_id'] . '">' . e($order['customer_name']) . '</a>' : e($order['customer_name']) ?><?= $order['customer_phone'] ? ' · ' . e($order['customer_phone']) : '' ?> · <?= e($order['branch_name']) ?> · dibuat <?= e(format_datetime($order['created_at'])) ?> oleh <?= e($order['created_by_name']) ?></p>
    </div>
    <?php if ($order['status'] === 'open' && $inBranch && Auth::can('sales.pos.manage')): ?>
    <div class="title-actions"><a class="btn btn-primary" href="/app/sales/pos?order=<?= (int) $order['id'] ?>"><?= icon('scan') ?> Proses di POS</a></div>
    <?php elseif ($order['status'] === 'completed' && $order['sale_id']): ?>
    <div class="title-actions"><a class="btn btn-ghost" href="/app/sales/history/<?= (int) $order['sale_id'] ?>"><?= icon('receipt') ?> <?= e($order['sale_no']) ?></a></div>
    <?php endif; ?>
</div>
<?php if ($order['status'] === 'cancelled'): ?>
<div class="notice error"><?= icon('alert') ?><span>Dibatalkan <?= e(format_datetime($order['closed_at'])) ?>. Alasan: <?= e($order['cancel_reason']) ?></span></div>
<?php endif; ?>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Barang</h2><span class="badge <?= $st ?>"><?= $sl ?></span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead>
                <tbody>
                <?php foreach ($order['lines'] as $l): $isPcs = $l['uom'] === 'pcs'; ?>
                <tr>
                    <td><b><?= e($l['description']) ?></b><small class="mono"><?= e($l['sku']) ?></small>
                        <?php if ($l['rolls']): ?><small><?= icon('roll', 'ico tiny') ?> Direservasi: <?= e($l['rolls']) ?> m</small><?php endif; ?></td>
                    <td class="num nowrap"><?= $isPcs ? Num::format($l['qty']) . ' pcs' : Num::length($l['qty']) . ' ' . $l['uom'] . ($l['uom'] === 'yd' ? '<small>' . Num::length($l['base_qty']) . ' m</small>' : '') ?></td>
                    <td class="num nowrap">Rp <?= Num::format($l['unit_price']) ?><small>/<?= $isPcs ? 'pcs' : 'm' ?></small></td>
                    <td class="num nowrap"><b>Rp <?= Num::format($l['line_total']) ?></b></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <div class="stack">
        <section class="panel">
            <div class="panel-head"><h2>Ringkasan</h2></div>
            <dl class="kv">
                <div><dt>Tanggal ambil</dt><dd><?= $order['due_date'] ? e(format_date($order['due_date'])) : '—' ?></dd></div>
                <?php if ($order['note']): ?><div><dt>Catatan</dt><dd><?= e($order['note']) ?></dd></div><?php endif; ?>
                <div class="kv-strong"><dt>Total</dt><dd>Rp <?= Num::format($order['subtotal']) ?></dd></div>
                <?php foreach ($order['payments'] as $p): ?>
                <div><dt><?= $p['kind'] === 'dp' ? 'Uang muka' : 'Uang muka dikembalikan' ?> · <?= e(Pos::PAYMENT_METHODS[$p['method']] ?? $p['method']) ?></dt><dd><?= $p['kind'] === 'dp' ? '' : '− ' ?>Rp <?= Num::format($p['amount']) ?></dd></div>
                <?php endforeach; ?>
                <?php if ($order['status'] === 'open'): ?><div><dt>Sisa dibayar saat ambil</dt><dd>Rp <?= Num::format(bcsub($order['subtotal'], $order['dp_amount'], 2)) ?></dd></div><?php endif; ?>
            </dl>
        </section>
        <?php if ($order['status'] === 'open' && $inBranch && Auth::can('sales.orders.manage')): ?>
        <section class="panel">
            <div class="panel-head"><h2>Siap diambil</h2><?php if ($order['ready_at']): ?><span class="badge ok">Sejak <?= e(format_datetime($order['ready_at'])) ?></span><?php endif; ?></div>
            <form method="post" action="/app/sales/orders/<?= (int) $order['id'] ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="ready">
                <button class="btn btn-ghost btn-block" type="submit"><?= icon('check') ?> <?= $order['ready_at'] ? 'Kabari lagi' : 'Tandai siap diambil' ?><?= Messaging::wants((int) $user['company_id'], 'order_ready') && $order['customer_phone'] ? ' + WhatsApp' : '' ?></button>
            </form>
        </section>
        <?php endif; ?>
        <?php if ($order['status'] === 'open'): ?>
        <section class="panel">
            <div class="panel-head"><h2>Batalkan pesanan</h2></div>
            <?php if (!Auth::can('sales.orders.manage')): ?>
            <p class="muted">Anda tidak memiliki izin membatalkan pesanan.</p>
            <?php elseif (!$inBranch): ?>
            <p class="muted">Masuk ke cabang pesanan ini untuk membatalkannya.</p>
            <?php else: ?>
            <form method="post" action="/app/sales/orders/<?= (int) $order['id'] ?>" novalidate data-validate data-confirm="Batalkan pesanan <?= e($order['order_no']) ?>? Reservasi stok akan dilepas.">
                <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
                <?= form_field('reason', 'Alasan', 'text', '', null, ['required' => true, 'minlength' => 5, 'maxlength' => 255, 'placeholder' => 'Contoh: pelanggan membatalkan']) ?>
                <?php if ($hasDp): ?>
                <?= form_select('refund_method', 'Uang muka Rp ' . Num::format($order['dp_amount']) . ' dikembalikan melalui', Pos::PAYMENT_METHODS, 'cash') ?>
                <?php if (!$shift): ?><p class="hint">Pengembalian uang muka memerlukan shift kasir terbuka. <a href="/app/finance/cash">Buka shift</a></p><?php endif; ?>
                <?php endif; ?>
                <button class="btn btn-ghost btn-block danger" type="submit"><?= icon('alert') ?> Batalkan Pesanan</button>
            </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </div>
</div>
