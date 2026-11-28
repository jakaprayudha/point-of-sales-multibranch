<?php /** @var bool $canManage @var string $latest @var string $before @var array $preview @var string $boundary @var int $archivedCount */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('layers') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Arsip Transaksi</h1>
        <p class="muted">Penjualan lebih dari <?= Archive::MIN_MONTHS ?> bulan dipindah ke tabel arsip agar layar kasir, laporan, dan backup tetap cepat. Laporan keuangan dan neraca tidak berubah: bulan yang diarsip tercatat sebagai jurnal ringkasan per lokasi.</p>
    </div>
</div>
<section class="stats" aria-label="Ringkasan arsip">
    <div class="stat"><span class="ico-tile"><?= icon('layers') ?></span><div><small>Sudah di arsip</small><strong><?= e(Num::format((string) $archivedCount)) ?></strong><em><?= $boundary ? 'sebelum ' . e(format_date($boundary)) : 'belum pernah diarsip' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('receipt') ?></span><div><small>Penjualan sebelum <?= e(format_date(min($before, $latest))) ?></small><strong><?= e(Num::format((string) $preview['total'])) ?></strong><em><?= $preview['first'] ? 'sejak ' . e(format_date(substr($preview['first'], 0, 10))) : 'tidak ada' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('check') ?></span><div><small>Bisa diarsip</small><strong><?= e(Num::format((string) $preview['eligible'])) ?></strong><em><?= e(Num::format((string) ($preview['total'] - $preview['eligible']))) ?> tetap (masih ada urusan terbuka)</em></div></div>
</section>
<section class="panel">
    <div class="panel-head"><h2>Jalankan arsip</h2></div>
    <p class="muted small">Tidak diarsip: penjualan dengan piutang, faktur pajak, pesanan pelanggan, tukar barang, barang titipan yang belum ditagih, atau retur setelah bulan transaksinya. Transaksi arsip tetap bisa dicari di Riwayat Penjualan (nomor struk atau nama pelanggan). Jalankan backup lebih dulu.</p>
    <?php if ($canManage): ?>
    <form method="post" action="/app/admin/archive" class="filters">
        <?= csrf_field() ?><input type="hidden" name="action" value="run">
        <label><span>Arsipkan transaksi sebelum</span><input type="month" name="before" value="<?= e(substr(min($before, $latest), 0, 7)) ?>" max="<?= e(substr($latest, 0, 7)) ?>"></label>
        <label><span>Ketik ARSIP</span><input name="confirm" autocomplete="off" class="upper" maxlength="5" required></label>
        <button class="btn btn-primary btn-sm" type="submit" <?= $preview['eligible'] ? '' : 'disabled' ?>><?= icon('layers') ?> Arsipkan</button>
    </form>
    <?php else: ?><p class="muted">Anda hanya dapat melihat ringkasan arsip.</p><?php endif; ?>
</section>
