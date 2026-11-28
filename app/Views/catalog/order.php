<?php /** @var array $meta @var array $o @var ?array $intent */
$paid = bccomp($o['dp_amount'], $o['subtotal'], 2) >= 0;
$waitingPay = $o['status'] === 'open' && $intent && !$paid; ?>
<h1>Pesanan <span class="mono"><?= e($o['order_no']) ?></span></h1>
<?php if ($o['status'] === 'cancelled'): ?>
<div class="notice error"><?= icon('alert') ?><span>Pesanan dibatalkan<?= $o['cancel_reason'] ? ': ' . e($o['cancel_reason']) : '' ?>. Silakan pesan ulang bila masih membutuhkan.</span></div>
<?php elseif ($o['status'] === 'completed'): ?>
<div class="notice success"><?= icon('check') ?><span>Pesanan sudah diambil. Terima kasih!</span></div>
<?php elseif ($waitingPay): ?>
<section class="panel collect-pay">
    <h2>Bayar dengan QRIS</h2>
    <div id="collect-qr" data-qr="<?= e((string) $intent['qr_string']) ?>"><code class="mono small"><?= e((string) $intent['qr_string']) ?></code></div>
    <p class="big"><?= rp($intent['amount']) ?></p>
    <p class="muted small">Bayar sebelum <?= e(format_datetime($o['pay_by'])) ?>. Halaman ini diperbarui otomatis setelah pembayaran diterima.</p>
    <?php if ($intent['provider'] === 'fake' && !config('production', false)): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="simulate" value="1"><button class="btn btn-ghost btn-sm" type="submit">Simulasikan lunas (mode uji)</button></form>
    <?php endif; ?>
</section>
<?php elseif ($o['ready_at']): ?>
<div class="notice success"><?= icon('check') ?><span>Siap diambil di <?= e($o['branch_name']) ?><?= $o['branch_address'] ? ' (' . e($o['branch_address']) . ')' : '' ?>. Tunjukkan nomor pesanan ini ke kasir.</span></div>
<?php else: ?>
<div class="notice info"><?= icon('clock') ?><span><?= $paid ? 'Pembayaran diterima. ' : '' ?>Pesanan sedang disiapkan di <?= e($o['branch_name']) ?>. Kami kabari lewat WhatsApp saat siap diambil.</span></div>
<?php endif; ?>
<div class="table-wrap catalog-table"><table class="table">
    <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Subtotal</th></tr></thead>
    <tbody><?php foreach ($o['lines'] as $l): ?><tr><td><?= e($l['description']) ?></td><td class="num"><?= e(Num::format((string) $l['qty'])) ?> <?= e($l['uom']) ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr><?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="2">Total</td><td class="num"><b><?= rp($o['subtotal']) ?></b></td></tr>
        <?php if ($paid): ?><tr><td colspan="2">Sudah dibayar</td><td class="num"><?= rp($o['dp_amount']) ?></td></tr><?php endif; ?></tfoot>
</table></div>
<p class="muted small">Simpan tautan halaman ini untuk melihat status pesanan.</p>
<script src="<?= e(asset('js/qr.js')) ?>" defer></script>
<script src="<?= e(asset('js/collect.js')) ?>" defer></script>
