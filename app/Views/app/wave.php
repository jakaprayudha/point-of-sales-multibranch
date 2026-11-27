<?php
/** @var array $user @var array $pickable @var ?array $wave @var array $ids @var bool $canManage */
$q = http_build_query(['t' => $ids]);
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/warehouse/picking">← Picking &amp; Packing</a></p>
        <h1>Wave Picking · <?= e($user['branch']['name']) ?></h1>
        <p class="muted">Gabungkan beberapa transfer yang sudah disetujui menjadi satu daftar ambil, diurutkan per rak. Roll dipilih FIFO (terlama dulu) dan tidak dipakai dua kali dalam satu wave.</p>
    </div>
</div>

<div class="split-layout">
    <form method="get" action="/app/warehouse/wave" class="panel">
        <div class="panel-head"><h2>Transfer siap picking</h2><span class="pill-count"><?= count($pickable) ?></span></div>
        <?php if (!$pickable): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Tidak ada transfer menunggu</h3><p class="muted">Transfer muncul di sini setelah disetujui.</p></div>
        <?php else: ?>
        <ul class="check-list">
            <?php foreach ($pickable as $t): ?>
            <li><label><input type="checkbox" name="t[]" value="<?= (int) $t['id'] ?>"<?= !$ids || in_array((int) $t['id'], $ids, true) ? ' checked' : '' ?>>
                <span><b class="mono"><?= e($t['transfer_no']) ?></b><small>ke <?= e($t['to_name']) ?> · <?= (int) $t['line_count'] ?> barang · <?= e(format_datetime($t['created_at'])) ?></small></span></label></li>
            <?php endforeach; ?>
        </ul>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('clipboard') ?> Susun daftar ambil</button>
        <?php endif; ?>
    </form>

    <section class="panel">
        <div class="panel-head"><h2>Daftar ambil</h2>
            <?php if ($wave && $wave['picks']): ?><a class="btn btn-ghost btn-sm" href="/app/warehouse/wave?<?= e($q) ?>&amp;print=1" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak</a><?php endif; ?></div>
        <?php if (!$wave): ?>
        <p class="muted">Pilih transfer lalu susun daftar ambil.</p>
        <?php elseif (!$wave['picks']): ?>
        <p class="muted">Tidak ada barang yang bisa diambil untuk transfer terpilih.</p>
        <?php else: ?>
        <?php if ($wave['short']): ?><div class="notice error"><?= icon('alert') ?><span>Stok kurang: <?= e(implode('; ', $wave['short'])) ?>. Transfer tetap dapat dikirim sebagian.</span></div><?php endif; ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Rak</th><th>Roll</th><th>Barang</th><th class="num">Ambil</th><th>Untuk</th></tr></thead>
            <tbody>
            <?php $lastBin = null; foreach ($wave['picks'] as $p): ?>
            <tr<?= $p['bin'] !== $lastBin ? ' class="bin-start"' : '' ?>>
                <td class="mono small"><b><?= $p['bin'] !== $lastBin ? e($p['bin']) : '' ?></b></td>
                <td class="mono small"><?= e($p['roll'] ?? '—') ?><?php if ($p['batch']): ?><small class="block muted"><?= e($p['batch']) ?></small><?php endif; ?></td>
                <td class="small"><?= e($p['item']) ?><small class="block mono muted"><?= e($p['sku']) ?></small></td>
                <td class="num"><?= e($p['qty']) ?></td>
                <td class="mono small"><?= e($p['transfer']) ?><small class="block muted"><?= e($p['to']) ?></small></td>
            </tr>
            <?php $lastBin = $p['bin']; endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($canManage): ?>
        <form method="post" action="/app/warehouse/wave" class="actions-row" data-confirm="Konfirmasi picking <?= count($wave['plan']) ?> transfer sesuai daftar ini? Roll ditandai dipilih untuk transfer.">
            <?= csrf_field() ?><?php foreach ($ids as $id): ?><input type="hidden" name="t[]" value="<?= (int) $id ?>"><?php endforeach; ?>
            <button class="btn btn-primary" type="submit"><?= icon('check') ?> Konfirmasi picking <?= count($wave['plan']) ?> transfer</button>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
