<?php
/** @var array $sale @var array $user */
$isVoid = $sale['status'] === 'void';
$voidBlocker = Sales::voidBlocker($sale);
$returnBlocker = Sales::returnBlocker($user, $sale);
$inBranch = $user['branch'] && (int) $user['branch']['id'] === (int) $sale['branch_id'];
$hasReturnable = array_filter($sale['lines'], fn ($l) => bccomp($l['base_qty'], $l['returned'], 3) > 0);
$cust = !empty($sale['customer_id']) ? Customers::find((int) $sale['company_id'], (int) $sale['customer_id']) : null;
$shareUrl = Receipt::publicUrl((int) $sale['id']);
$waText = "Terima kasih telah berbelanja di {$sale['company_name']} ({$sale['branch_name']}).\nStruk {$sale['sale_no']} · Total Rp " . Num::format($sale['total']) . "\nLihat struk: $shareUrl";
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/history">← Riwayat Penjualan</a></p>
        <h1 class="mono-title"><?= e($sale['sale_no']) ?></h1>
        <p class="muted"><?= e(format_datetime($sale['created_at'])) ?> · <?= e($sale['branch_name']) ?> · Kasir <?= e($sale['cashier_name']) ?> · <?= !empty($sale['customer_id']) ? '<a href="/app/customers/list/' . (int) $sale['customer_id'] . '">' . e($sale['customer_name']) . '</a>' : e($sale['customer_name'] ?: 'Walk-in customer') ?>
            <?php if ($sale['order_no']): ?> · Pesanan <a href="/app/sales/orders/<?= (int) $sale['order_id'] ?>" class="mono"><?= e($sale['order_no']) ?></a><?php endif; ?></p>
    </div>
    <div class="title-actions">
        <?php if (!$isVoid && $inBranch && !$returnBlocker && $hasReturnable && Auth::can('sales.returns.manage')): ?>
        <a class="btn btn-ghost" href="/app/sales/returns/new?sale=<?= (int) $sale['id'] ?>"><?= icon('swap') ?> Retur</a>
        <?php endif; ?>
        <a class="btn btn-primary" href="/app/sales/receipt/<?= (int) $sale['id'] ?>?print=1" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak Struk</a>
    </div>
</div>

<?php if ($isVoid): ?>
<div class="notice error" role="status"><?= icon('alert') ?><span><b>Transaksi dibatalkan (void)</b> oleh <?= e($sale['voided_by_name']) ?> pada <?= e(format_datetime($sale['voided_at'])) ?>. Alasan: <?= e($sale['void_reason']) ?>. Stok sudah dikembalikan.</span></div>
<?php endif; ?>

<div class="split-layout">
    <div class="stack">
        <section class="panel">
            <div class="panel-head"><h2>Barang</h2><span class="badge <?= $isVoid ? 'off' : 'ok' ?>"><?= $isVoid ? 'Void' : 'Selesai' ?></span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th></tr></thead>
                    <tbody>
                    <?php foreach ($sale['lines'] as $l): $isPcs = $l['uom'] === 'pcs'; ?>
                    <tr>
                        <td><b><?= e($l['description']) ?></b><small class="mono"><?= e($l['sku']) ?></small>
                            <?php foreach ($l['rolls'] ?? [] as $r): ?><small><?= icon('roll', 'ico tiny') ?> <span class="mono"><?= e($r['roll_code']) ?></span> · <?= Num::length($r['length']) ?> m</small><?php endforeach; ?>
                            <?php if ((float) $l['returned'] > 0): ?><small class="warn-text">Diretur <?= $isPcs ? Num::format($l['returned']) . ' pcs' : Num::length($l['returned']) . ' m' ?></small><?php endif; ?></td>
                        <td class="num nowrap"><?= $isPcs ? Num::format($l['qty']) . ' pcs' : Num::length($l['qty']) . ' ' . $l['uom'] . ($l['uom'] === 'yd' ? '<small>' . Num::length($l['base_qty']) . ' m</small>' : '') ?></td>
                        <td class="num nowrap">Rp <?= Num::format($l['unit_price']) ?><small>/<?= $isPcs ? 'pcs' : 'm' ?></small></td>
                        <td class="num nowrap"><b>Rp <?= Num::format($l['line_total']) ?></b></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if ($sale['returns']): ?>
        <section class="panel">
            <div class="panel-head"><h2>Retur</h2><span class="pill-count"><?= count($sale['returns']) ?> retur</span></div>
            <ul class="people">
                <?php foreach ($sale['returns'] as $r): ?>
                <li><span class="ico-tile sm warehouse"><?= icon('swap') ?></span>
                    <span><a class="row-link mono" href="/app/sales/returns/<?= (int) $r['id'] ?>"><b><?= e($r['return_no']) ?></b></a><small><?= e(format_datetime($r['created_at'])) ?> · <?= e(Sales::CONDITIONS[$r['item_condition']] ?? '') ?></small></span>
                    <b>− Rp <?= Num::format($r['refund_amount']) ?></b></li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>
    </div>

    <div class="stack">
        <section class="panel">
            <div class="panel-head"><h2>Pembayaran</h2></div>
            <dl class="kv">
                <div><dt>Subtotal</dt><dd>Rp <?= Num::format($sale['subtotal']) ?></dd></div>
                <?php foreach ($sale['promotions'] ?? [] as $pr): ?><div><dt>Promo <?= e($pr['name']) ?></dt><dd>− Rp <?= Num::format($pr['amount']) ?></dd></div><?php endforeach; ?>
                <div><dt>Diskon</dt><dd><?= (float) $sale['discount_total'] ? '− Rp ' . Num::format($sale['discount_total']) : 'Rp 0' ?></dd></div>
                <?php if ((float) ($sale['voucher_amount'] ?? 0)): ?><div><dt>Voucher <span class="mono"><?= e($sale['voucher_code']) ?></span></dt><dd>− Rp <?= Num::format($sale['voucher_amount']) ?></dd></div><?php endif; ?>
                <div class="kv-strong"><dt>Total</dt><dd>Rp <?= Num::format($sale['total']) ?></dd></div>
                <?php foreach ($sale['payments'] as $p): ?>
                <div><dt><?= e(Pos::PAYMENT_LABELS[$p['method']] ?? $p['method']) ?><?= $p['reference'] ? ' <small class="mono">' . e($p['reference']) . '</small>' : '' ?></dt><dd>Rp <?= Num::format($p['amount']) ?></dd></div>
                <?php endforeach; ?>
                <div><dt>Kembalian</dt><dd>Rp <?= Num::format($sale['change_amount']) ?></dd></div>
            </dl>
        </section>

        <?php if (!$isVoid): ?>
        <section class="panel">
            <div class="panel-head"><h2>Kirim struk</h2></div>
            <p class="muted small">Pelanggan menerima ringkasan dan tautan struk yang dapat dibuka tanpa login.</p>
            <div class="share-row">
                <label class="sr-only" for="wa-phone">Nomor WhatsApp</label>
                <input id="wa-phone" inputmode="tel" placeholder="08…" value="<?= e((string) ($cust['phone'] ?? '')) ?>">
                <a class="btn btn-ghost btn-sm" id="wa-send" target="_blank" rel="noopener" data-text="<?= e($waText) ?>"
                   href="https://wa.me/<?= e(Receipt::waNumber((string) ($cust['phone'] ?? ''))) ?>?text=<?= rawurlencode($waText) ?>">WhatsApp</a>
            </div>
            <form method="post" action="/app/sales/history/<?= (int) $sale['id'] ?>" class="share-row" novalidate>
                <?= csrf_field() ?><input type="hidden" name="action" value="email_receipt">
                <label class="sr-only" for="rc-email">Email pelanggan</label>
                <input id="rc-email" name="email" type="email" placeholder="email@pelanggan.com" value="<?= e((string) ($cust['email'] ?? '')) ?>" required>
                <button class="btn btn-ghost btn-sm" type="submit">Email</button>
            </form>
            <p class="small"><a href="<?= e($shareUrl) ?>" target="_blank" rel="noopener">Tautan struk publik</a></p>
        </section>
        <?php endif; ?>

        <?php if (!$isVoid && Auth::can('sales.history.manage')): ?>
        <section class="panel">
            <div class="panel-head"><h2>Void transaksi</h2></div>
            <?php if ($sale['void_requested_at']): ?>
            <div class="notice info"><?= icon('clock') ?><span><b>Menunggu persetujuan kantor pusat.</b> Diajukan <?= e(format_datetime($sale['void_requested_at'])) ?> · Alasan: <?= e($sale['void_request_reason']) ?></span></div>
            <?php if ($user['scope'] === 'company'): ?>
            <?php if ($voidBlocker): ?><p class="muted small"><?= e($voidBlocker) ?></p><?php endif; ?>
            <form method="post" action="/app/sales/history/<?= (int) $sale['id'] ?>" class="btn-row">
                <?= csrf_field() ?>
                <button class="btn btn-ghost danger" name="action" value="void_approve" type="submit" data-confirm="Setujui void <?= e($sale['sale_no']) ?>? Stok dikembalikan dan transaksi dibatalkan."<?= $voidBlocker ? ' disabled' : '' ?>><?= icon('check') ?> Setujui void</button>
                <button class="btn btn-ghost" name="action" value="void_reject" type="submit"><?= icon('alert') ?> Tolak</button>
            </form>
            <?php endif; ?>
            <?php elseif ($voidBlocker): ?>
            <p class="muted"><?= e($voidBlocker) ?></p>
            <?php elseif (!$inBranch): ?>
            <p class="muted">Masuk ke cabang transaksi ini untuk membatalkannya.</p>
            <?php else: ?>
            <p class="muted small">Untuk salah input selama shift masih berjalan. Seluruh barang kembali ke stok dan uang dikembalikan ke pelanggan.</p>
            <form method="post" action="/app/sales/history/<?= (int) $sale['id'] ?>" novalidate data-validate data-confirm="Batalkan transaksi <?= e($sale['sale_no']) ?>? Tindakan ini tidak dapat diurungkan.">
                <?= csrf_field() ?><input type="hidden" name="action" value="void">
                <?= form_field('reason', 'Alasan void', 'text', '', null, ['required' => true, 'minlength' => 5, 'maxlength' => 255, 'placeholder' => 'Contoh: salah pilih warna']) ?>
                <?php $needsOk = Sales::voidNeedsApproval($user, $sale); ?>
                <?php if ($needsOk): ?><p class="note-box"><?= icon('shield') ?><span>Nilai transaksi di atas batas void cabang. Permintaan akan diajukan ke kantor pusat.</span></p><?php endif; ?>
                <button class="btn btn-ghost btn-block danger" type="submit"><?= icon('alert') ?> <?= $needsOk ? 'Ajukan Void' : 'Void Transaksi' ?></button>
            </form>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </div>
</div>
