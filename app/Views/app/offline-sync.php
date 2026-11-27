<?php
/** @var array $user @var array $branch @var array $conflicts @var array $synced @var bool $canManage */
$open = array_filter($conflicts, fn ($c) => $c['status'] === 'open');
$statusMap = ['open' => ['Menunggu rekonsiliasi', 'warn'], 'synced' => ['Diproses ulang', 'ok'], 'closed' => ['Ditutup', 'off']];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clock') ?></span>
    <div>
        <p class="eyebrow">Sales</p>
        <h1>Offline Sync · <?= e($branch['name']) ?></h1>
        <p class="muted">Saat internet putus, POS tetap bisa dipakai. Transaksi disimpan terenkripsi di perangkat kasir, lalu dikirim otomatis saat koneksi pulih. Transaksi yang gagal (misalnya roll sudah terjual di kasir lain) masuk antrean di bawah.</p>
    </div>
</div>

<section class="stats two" aria-label="Ringkasan sinkronisasi">
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Menunggu rekonsiliasi</small><strong><?= count($open) ?></strong><em>Selesaikan sebelum tutup buku harian</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('check') ?></span><div><small>Transaksi offline tersinkron</small><strong><?= count($synced) ?></strong><em>50 terakhir di cabang ini</em></div></div>
</section>

<section class="panel">
    <div class="panel-head"><h2>Antrean rekonsiliasi</h2></div>
    <?php if (!$conflicts): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Tidak ada konflik</h3><p class="muted">Semua transaksi offline berhasil disinkronkan.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>No. offline</th><th>Waktu di perangkat</th><th>Kasir</th><th class="num">Dibayar</th><th>Masalah</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($conflicts as $c): $p = json_decode($c['payload'], true) ?: []; ?>
        <tr>
            <td class="mono small"><?= e($c['offline_no']) ?><small class="block muted"><?= count($p['lines'] ?? []) ?> baris · <?= e(implode(', ', array_map(fn ($x) => Pos::PAYMENT_LABELS[$x['method'] ?? ''] ?? '?', $p['payments'] ?? []))) ?></small></td>
            <td class="small nowrap"><?= e(format_datetime($c['offline_at'])) ?></td>
            <td class="small"><?= e($c['user_name']) ?></td>
            <td class="num"><?= rp($c['total']) ?></td>
            <td class="small"><?= e($c['error']) ?><?php if ($c['resolution']): ?><small class="block muted"><?= e($c['resolution']) ?> · <?= e((string) $c['resolved_by_name']) ?></small><?php endif; ?></td>
            <td><?= status_badge($statusMap, $c['status']) ?><?php if ($c['sale_no']): ?><small class="block"><a class="mono" href="/app/sales/history/<?= (int) $c['sale_id'] ?>"><?= e($c['sale_no']) ?></a></small><?php endif; ?></td>
            <td>
                <?php if ($c['status'] === 'open' && $canManage): ?>
                <form method="post" action="/app/sales/sync" class="stack-form tight">
                    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-ghost btn-sm" name="action" value="retry" type="submit" title="Alokasikan ulang roll FIFO dan catat di shift Anda"><?= icon('swap') ?> Proses ulang</button>
                    <input name="note" maxlength="255" placeholder="Penyelesaian bila ditutup" aria-label="Catatan penyelesaian <?= e($c['offline_no']) ?>">
                    <button class="btn btn-ghost btn-sm danger" name="action" value="close" type="submit">Tutup</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="note-box"><?= icon('alert') ?><span><b>Proses ulang</b> mengambil kain dari roll lain yang masih tersedia (FIFO) dan mencatat transaksi di shift Anda, karena uangnya sudah diterima. Bila stok benar-benar tidak ada, <b>tutup</b> dengan catatan penyelesaian, misalnya uang dikembalikan atau barang diganti.</span></p>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h2>Transaksi offline tersinkron</h2></div>
    <?php if (!$synced): ?><p class="muted">Belum ada transaksi offline di cabang ini.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>No. offline</th><th>Waktu di perangkat</th><th>Tersinkron</th><th>Struk</th><th>Kasir</th><th class="num">Total</th></tr></thead>
        <tbody><?php foreach ($synced as $s): ?>
        <tr><td class="mono small"><?= e($s['offline_no']) ?></td><td class="small nowrap"><?= e(format_datetime($s['offline_at'])) ?></td><td class="small nowrap"><?= e(format_datetime($s['created_at'])) ?></td>
            <td class="mono small"><a href="/app/sales/history/<?= (int) $s['id'] ?>"><?= e($s['sale_no']) ?></a></td><td class="small"><?= e($s['cashier']) ?></td><td class="num"><?= rp($s['total']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
