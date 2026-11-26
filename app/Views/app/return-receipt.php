<?php /** @var array $ret */ $cfg = Settings::all((int) $ret['company_id']); ?>
<div class="paper">
    <div class="center">
        <h1><?= e($ret['company_name']) ?></h1>
        <p><?= e($ret['branch_name']) ?></p>
        <?php if ($cfg['tax_id'] !== ''): ?><p class="muted">NPWP <?= e($cfg['tax_id']) ?></p><?php endif; ?>
        <?php if ($ret['branch_address']): ?><p class="muted"><?= e($ret['branch_address']) ?></p><?php endif; ?>
        <p><b>BUKTI RETUR</b></p>
    </div>
    <hr>
    <div class="row"><span><?= e($ret['return_no']) ?></span></div>
    <div class="row"><span><?= e(date('d/m/Y H:i', strtotime($ret['created_at']))) ?></span><span><?= e($ret['created_by_name']) ?></span></div>
    <div class="row"><span>Transaksi: <?= e($ret['sale_no']) ?></span></div>
    <hr>
    <?php foreach ($ret['lines'] as $l): ?>
    <div class="item">
        <p><?= e($l['description']) ?></p>
        <div class="row"><span><?= $l['uom'] === 'pcs' ? Num::format($l['base_qty']) . ' pcs' : Num::length($l['base_qty']) . ' m' ?></span><span><?= Num::format($l['amount']) ?></span></div>
    </div>
    <?php endforeach; ?>
    <hr>
    <div class="row"><span>Alasan</span><span><?= e(Sales::RETURN_REASONS[$ret['reason']] ?? '') ?></span></div>
    <div class="row"><span>Kondisi</span><span><?= $ret['item_condition'] === 'good' ? 'Baik' : 'Rusak' ?></span></div>
    <div class="row total"><span>DIKEMBALIKAN</span><span><?= Num::format($ret['refund_amount']) ?></span></div>
    <div class="row"><span>Melalui</span><span><?= e(Pos::PAYMENT_METHODS[$ret['refund_method']] ?? '') ?></span></div>
    <hr>
    <p class="center muted">Tanda tangan pelanggan</p>
    <p class="center" style="margin-top:28px">(............................)</p>
</div>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="/app/sales/returns/<?= (int) $ret['id'] ?>">Detail</a></div>
