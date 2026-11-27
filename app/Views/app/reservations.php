<?php /** @var array $rows @var array $user */
$today = date('Y-m-d'); ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clock') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Stock Reservation</h1>
        <p class="muted">Stok yang dipegang untuk pesanan pelanggan dan roll yang sudah dipilih untuk transfer · <?= $user['branch'] ? e($user['branch']['name']) : 'semua lokasi' ?>.
            Reservasi pesanan dilepas saat pesanan diselesaikan di POS atau dibatalkan; reservasi transfer dilepas saat dikirim atau dibatalkan.</p>
    </div>
</div>
<section class="panel">
    <?php if (!$rows): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('clock') ?></span><h3>Tidak ada reservasi</h3><p class="muted">Semua stok tersedia untuk dijual.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Dokumen</th><th>Untuk</th><th>Lokasi</th><th>Barang</th><th>Roll</th><th class="num">Jumlah</th><th>Berlaku</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $expired = $r['due_date'] && $r['due_date'] < $today; ?>
            <tr>
                <td><a class="mono" href="<?= $r['source'] === 'order' ? '/app/sales/orders/' : '/app/transfers/requests/' ?><?= (int) $r['doc_id'] ?>"><?= e($r['doc_no']) ?></a>
                    <small class="block muted"><?= $r['source'] === 'order' ? 'Pesanan' : 'Transfer' ?></small></td>
                <td><?= e($r['party']) ?></td>
                <td class="mono small"><?= e($r['branch_code']) ?></td>
                <td><?= e(variant_label($r)) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
                <td class="mono small"><?= e($r['roll_code'] ?? '—') ?></td>
                <td class="num"><?= qty_text($r['qty'], $r['sell_mode']) ?></td>
                <td class="small"><?= $r['due_date'] ? ($expired ? '<span class="badge warn">Lewat ' . e(format_date($r['due_date'])) . '</span>' : 'sampai ' . e(format_date($r['due_date']))) : '<span class="muted">sampai dikirim</span>' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
