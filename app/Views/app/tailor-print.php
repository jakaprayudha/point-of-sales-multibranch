<?php /** @var array $t */ ?>
<div class="sheet">
    <div class="doc-head"><div><h1>ORDER JAHIT</h1><p class="mono"><?= e($t['order_no']) ?></p></div><div><p><b><?= e($t['branch_name']) ?></b></p><p class="muted">Dibuat <?= e(format_datetime($t['created_at'])) ?></p></div></div>
    <div class="meta">
        <p><b>Pelanggan</b><?= e($t['customer_name']) ?> · <?= e((string) $t['customer_phone']) ?></p>
        <p><b>Tanggal jadi</b><?= e(format_date($t['due_date'])) ?></p>
        <p><b>Jahitan</b><?= e($t['item']) ?> · <?= (int) $t['pieces'] ?> pcs</p>
        <p><b>Penjahit</b><?= e((string) ($t['tailor'] ?: '—')) ?></p>
        <p><b>Kain</b><?= e(Tailor::MATERIALS[$t['material']]) ?><?= $t['material_note'] ? ' · ' . e($t['material_note']) : '' ?></p>
        <p><b>Ongkos jahit</b><?= rp($t['service_fee']) ?></p>
    </div>
    <h3>Ukuran</h3>
    <p style="white-space: pre-wrap; font-size: 14px"><?= e((string) $t['measurements']) ?></p>
    <?php if ($t['note']): ?><p><b>Catatan:</b> <?= e($t['note']) ?></p><?php endif; ?>
    <p class="muted" style="margin-top: 30px">Tunjukkan tiket ini saat mengambil jahitan.</p>
</div>
