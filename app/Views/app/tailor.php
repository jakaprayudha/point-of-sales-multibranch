<?php /** @var array $t @var bool $canManage */ $next = Tailor::NEXT[$t['status']] ?? []; ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('clipboard') ?></span>
    <div><p class="eyebrow">Order jahit · <?= e($t['branch_code']) ?></p><h1 class="mono"><?= e($t['order_no']) ?></h1>
        <p class="muted"><span translate="no"><?= e($t['customer_name']) ?></span> · <?= e($t['item']) ?> · <?= (int) $t['pieces'] ?> pcs · <b><?= e(Tailor::STATUS[$t['status']]) ?></b></p></div>
    <div class="title-actions"><a class="btn btn-ghost btn-sm" href="/app/sales/tailoring/<?= (int) $t['id'] ?>/print" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak tiket</a></div>
</div>
<div class="dash-cols even">
    <section class="panel">
        <div class="panel-head"><h2>Detail</h2></div>
        <dl class="info-list">
            <div><dt>HP</dt><dd><?= e((string) ($t['customer_phone'] ?: '—')) ?></dd></div>
            <div><dt>Kain</dt><dd><?= e(Tailor::MATERIALS[$t['material']]) ?><?= $t['material_note'] ? ' · ' . e($t['material_note']) : '' ?></dd></div>
            <div><dt>Ongkos jahit</dt><dd><?= rp($t['service_fee']) ?></dd></div>
            <div><dt>Penjahit</dt><dd><?= e((string) ($t['tailor'] ?: '—')) ?></dd></div>
            <div><dt>Tanggal jadi</dt><dd class="<?= $t['due_date'] && $t['due_date'] < today() && !in_array($t['status'], ['ready', 'delivered', 'cancelled'], true) ? 'warn-text' : '' ?>"><?= e(format_date($t['due_date'])) ?></dd></div>
            <?php if ($t['note']): ?><div><dt>Catatan</dt><dd><?= e($t['note']) ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($t['measurements']): ?><h3>Ukuran</h3><p class="pre-wrap" translate="no"><?= nl2br(e($t['measurements'])) ?></p><?php endif; ?>
        <h3>Struk terkait</h3>
        <?php if (!$t['sales']): ?><p class="muted small">Belum ada struk. Tagih kain/ongkos di POS lalu tautkan nomornya.</p><?php else: ?>
        <ul class="plain-list"><?php foreach ($t['sales'] as $s): ?><li><a class="mono" href="/app/sales/history/<?= (int) $s['id'] ?>"><?= e($s['sale_no']) ?></a> · <?= rp($s['total']) ?> · <?= e(format_date($s['created_at'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($canManage && !in_array($t['status'], ['cancelled'], true)): ?>
        <form method="post" action="/app/sales/tailoring/<?= (int) $t['id'] ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="link">
            <input name="sale_no" class="input-sm" maxlength="40" placeholder="No. struk" aria-label="No. struk"><button class="btn btn-ghost btn-sm" type="submit">Tautkan</button></form>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Riwayat</h2></div>
        <ol class="activity"><?php foreach ($t['events'] as $ev): ?>
            <li><span class="dot"></span><div><b><?= e(Tailor::STATUS[$ev['status']] ?? $ev['status']) ?></b><small><?= e((string) ($ev['user_name'] ?? 'Sistem')) ?> · <?= e(format_datetime($ev['created_at'])) ?><?= $ev['note'] ? ' · ' . e($ev['note']) : '' ?></small></div></li>
        <?php endforeach; ?></ol>
        <?php if ($canManage && $next): ?>
        <form method="post" action="/app/sales/tailoring/<?= (int) $t['id'] ?>" class="stack-form"><?= csrf_field() ?><input type="hidden" name="action" value="advance">
            <?php if (in_array('cutting', $next, true) || in_array('sewing', $next, true)): ?><?= form_field('tailor', 'Penjahit (bila berganti)', 'text', '', null, ['maxlength' => 80, 'placeholder' => (string) $t['tailor']]) ?><?php endif; ?>
            <?= form_field('note', 'Catatan', 'text', '', null, ['maxlength' => 255]) ?>
            <div class="btn-row"><?php foreach ($next as $to): ?>
                <button class="btn <?= $to === 'cancelled' ? 'btn-ghost danger' : 'btn-primary' ?> btn-sm" name="to" value="<?= $to ?>" type="submit"><?= $to === 'sewing' && $t['status'] === 'ready' ? 'Perbaikan (kembali dijahit)' : e(Tailor::STATUS[$to]) ?></button>
            <?php endforeach; ?></div>
        </form>
        <?php endif; ?>
    </section>
</div>
