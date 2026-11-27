<?php /** @var array $sale */ $cfg = Settings::all((int) $sale['company_id']); ?>
<div class="paper">
    <div class="center">
        <h1><?= e($sale['company_name']) ?></h1>
        <p><?= e($sale['branch_name']) ?></p>
        <?php if ($cfg['tax_id'] !== ''): ?><p class="muted">NPWP <?= e($cfg['tax_id']) ?></p><?php endif; ?>
        <?php if ($sale['branch_address']): ?><p class="muted"><?= e($sale['branch_address']) ?></p><?php endif; ?>
        <?php if ($sale['branch_phone']): ?><p class="muted">Telp <?= e($sale['branch_phone']) ?></p><?php endif; ?>
    </div>
    <hr>
    <div class="row"><span><?= e($sale['sale_no']) ?></span></div>
    <div class="row"><span><?= e(date('d/m/Y H:i', strtotime($sale['created_at']))) ?></span><span>Kasir: <?= e($sale['cashier_name']) ?></span></div>
    <?php if ($sale['customer_name']): ?><div class="row"><span>Pelanggan: <?= e($sale['customer_name']) ?></span></div><?php endif; ?>
    <hr>
    <?php foreach ($sale['lines'] as $l): ?>
    <div class="item">
        <p><?= e($l['description']) ?></p>
        <div class="row">
            <span><?= $l['uom'] === 'pcs' ? Num::format($l['qty']) . ' pcs' : Num::length($l['qty']) . ' ' . $l['uom'] ?> x <?= Num::format($l['unit_price']) ?><?= $l['uom'] === 'pcs' ? '' : '/m' ?></span>
            <span><?= Num::format($l['line_total']) ?></span>
        </div>
        <?php if ($l['uom'] === 'yd'): ?><p class="muted">= <?= Num::length($l['base_qty']) ?> m</p><?php endif; ?>
        <?php foreach ($l['rolls'] ?? [] as $r): ?><p class="muted">  <?= e($r['roll_code']) ?> <?= Num::length($r['length']) ?> m</p><?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <hr>
    <div class="row"><span>Subtotal</span><span><?= Num::format($sale['subtotal']) ?></span></div>
    <?php foreach ($sale['promotions'] ?? [] as $pr): ?><div class="row"><span>Promo <?= e($pr['name']) ?></span><span>-<?= Num::format($pr['amount']) ?></span></div><?php endforeach; ?>
    <?php if ((float) $sale['discount_total']): ?><div class="row"><span>Diskon</span><span>-<?= Num::format($sale['discount_total']) ?></span></div><?php endif; ?>
    <?php if ((float) ($sale['voucher_amount'] ?? 0)): ?><div class="row"><span>Voucher <?= e($sale['voucher_code']) ?></span><span>-<?= Num::format($sale['voucher_amount']) ?></span></div><?php endif; ?>
    <div class="row total"><span>TOTAL</span><span><?= Num::format($sale['total']) ?></span></div>
    <hr>
    <?php foreach ($sale['payments'] as $p): ?>
    <div class="row"><span><?= e(Pos::PAYMENT_LABELS[$p['method']] ?? $p['method']) ?></span><span><?= Num::format($p['amount']) ?></span></div>
    <?php endforeach; ?>
    <div class="row"><span>Kembali</span><span><?= Num::format($sale['change_amount']) ?></span></div>
    <?php if (!empty($sale['loyalty'])): $lo = $sale['loyalty']; ?>
    <hr>
    <?php if ($lo['redeemed']): ?><div class="row"><span>Poin ditukar</span><span>-<?= Num::format((string) $lo['redeemed']) ?></span></div><?php endif; ?>
    <div class="row"><span>Poin didapat</span><span>+<?= Num::format((string) $lo['earned']) ?></span></div>
    <div class="row"><span>Saldo poin</span><span><?= Num::format((string) $lo['balance']) ?></span></div>
    <?php endif; ?>
    <hr>
    <?php if ($cfg['receipt_footer'] !== ''): ?><p class="center"><?= e($cfg['receipt_footer']) ?></p><?php endif; ?>
    <p class="center muted">Kain yang sudah dipotong mengikuti kebijakan retur toko.</p>
</div>
<?php if (empty($public)): ?>
<div class="actions">
    <button type="button" data-print>Cetak</button>
    <button type="button" id="bt-print" data-url="/app/sales/receipt/<?= (int) $sale['id'] ?>/escpos">Printer Bluetooth</button>
    <a href="/app/sales/history/<?= (int) $sale['id'] ?>">Detail</a>
</div>
<p class="bt-msg" id="bt-msg" role="status"></p>
<?php endif; ?>
