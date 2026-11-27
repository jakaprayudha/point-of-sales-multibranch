<?php
/** @var array $items @var bool $notifyEmail */
$icons = ['approval' => 'shield', 'decision' => 'check', 'transfer' => 'truck', 'stock' => 'roll', 'finance' => 'trend', 'order' => 'clipboard', 'offline' => 'clock'];
$unread = count(array_filter($items, fn ($i) => $i['read_at'] === null));
?>
<div class="narrow-page">
<div class="page-title">
    <span class="ico-tile lg"><?= icon('bell') ?></span>
    <div>
        <p class="eyebrow">Akun</p>
        <h1>Notifikasi</h1>
        <p class="muted">Dokumen yang menunggu tindakan Anda, keputusan persetujuan, transfer, dan peringatan harian (stok menipis, piutang lewat jatuh tempo).</p>
    </div>
    <?php if ($unread): ?>
    <form method="post" action="/app/notifications" class="title-actions"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
        <button class="btn btn-ghost btn-sm" type="submit">Tandai semua dibaca</button></form>
    <?php endif; ?>
</div>
<section class="panel">
    <?php if (!$items): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Belum ada notifikasi</h3></div>
    <?php else: ?>
    <ul class="notif-list">
        <?php foreach ($items as $i): ?>
        <li class="<?= $i['read_at'] ? '' : 'unread' ?>"><a href="/app/notifications/<?= (int) $i['id'] ?>">
            <span class="ico-tile sm"><?= icon($icons[$i['kind']] ?? 'alert') ?></span>
            <span><b><?= e($i['title']) ?></b><?php if ($i['body']): ?><small><?= e($i['body']) ?></small><?php endif; ?><small class="muted"><?= e(format_datetime($i['created_at'])) ?></small></span></a></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<section class="panel">
    <form method="post" action="/app/notifications" class="row-between">
        <?= csrf_field() ?><input type="hidden" name="action" value="email">
        <label class="check-row"><input type="checkbox" name="notify_email" value="1"<?= $notifyEmail ? ' checked' : '' ?>> Kirim ringkasan harian notifikasi yang belum dibaca ke email saya</label>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan</button>
    </form>
</section>
</div>
