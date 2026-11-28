<?php
/** @var array $transfers @var string $mode @var array $user @var array $module */
$status = $status ?? '';
$canManage = $canManage ?? false;
$intro = [
    'all' => 'Permintaan transfer stok antar-lokasi: disetujui lokasi asal, di-picking, dikirim (in-transit), lalu diterima lokasi tujuan.',
    'incoming' => 'Transfer yang menuju lokasi Anda.',
    'outgoing' => 'Transfer yang dikirim dari lokasi Anda.',
    'transit' => 'Barang yang sudah dikirim dan belum diterima. Stok tercatat dalam perjalanan, tidak di lokasi asal maupun tujuan.',
    'receiving' => 'Transfer yang sudah dikirim ke lokasi Anda dan menunggu diterima, serta selisih penerimaan yang menunggu persetujuan.',
    'picking' => 'Transfer yang sudah disetujui dan perlu di-picking: pilih roll (FIFO) dan jumlah kirim, lalu cetak packing list.',
    'dispatch' => 'Transfer yang siap dikirim dan yang sedang dalam perjalanan. Cetak surat jalan dan catat pengiriman.',
][$mode] ?? '';
$isRequests = $module['slug'] === 'requests';
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon($module['icon']) ?></span>
    <div>
        <p class="eyebrow"><?= e($module['groupLabel']) ?></p>
        <h1><?= e($module['label']) ?></h1>
        <p class="muted"><?= e($intro) ?></p>
    </div>
    <?php if ($isRequests && $canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/transfers/requests/new"><?= icon('plus') ?> Permintaan Transfer</a></div><?php endif; ?>
    <?php if ($mode === 'picking' && $user['branch'] && Company::kind($user['branch']['type']) === 'warehouse'): ?><div class="title-actions"><a class="btn btn-primary" href="/app/warehouse/wave"><?= icon('clipboard') ?> Wave Picking</a></div><?php endif; ?>
    <?php if ($user['branch']): ?><div class="title-actions"><a class="btn btn-ghost btn-sm" href="/app/board" target="_blank" rel="noopener"><?= icon('chart') ?> Layar antrean (TV)</a></div><?php endif; ?>
</div>
<?php if ($isRequests): ?>
<nav class="tabs" aria-label="Arah transfer">
    <?php foreach (['all' => 'Semua', 'incoming' => 'Masuk', 'outgoing' => 'Keluar'] as $k => $label): ?>
    <a href="/app/transfers/requests<?= $k === 'all' ? '' : '?dir=' . $k ?>"<?= $mode === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<section class="panel">
    <?php if ($isRequests): ?>
    <form method="get" action="/app/transfers/requests" class="filters">
        <?php if ($mode !== 'all'): ?><input type="hidden" name="dir" value="<?= e($mode) ?>"><?php endif; ?>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option>
            <?php foreach (Transfer::STATUS as $s => [$label]): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <span class="filters-count"><?= count($transfers) ?> transfer</span>
    </form>
    <?php endif; ?>
    <?php if (!$transfers): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('swap') ?></span><h3>Tidak ada transfer</h3><p class="muted">Belum ada transfer pada tahap ini.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Nomor</th><th>Dari → Ke</th><th class="num">Barang</th><th>Dibuat</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($transfers as $t): ?>
        <tr>
            <td><a class="mono" href="/app/transfers/requests/<?= (int) $t['id'] ?>"><?= e($t['transfer_no']) ?></a></td>
            <td><span class="mono small"><?= e($t['from_code']) ?></span> → <span class="mono small"><?= e($t['to_code']) ?></span><small class="block muted"><?= e($t['from_name']) ?> → <?= e($t['to_name']) ?></small></td>
            <td class="num"><?= (int) $t['line_count'] ?> SKU<?= $t['roll_count'] ? ' · ' . (int) $t['roll_count'] . ' roll' : '' ?></td>
            <td class="small"><?= e(format_datetime($t['created_at'])) ?><small class="block muted"><?= e($t['requested_by_name']) ?></small></td>
            <td><?= status_badge(Transfer::STATUS, $t['status']) ?><?= $t['dispatched_at'] && $t['status'] === 'dispatched' ? '<small class="block muted">dikirim ' . e(format_datetime($t['dispatched_at'])) . '</small>' : '' ?></td>
            <td class="right"><a class="btn btn-ghost btn-sm" href="/app/transfers/requests/<?= (int) $t['id'] ?>">Buka</a></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
