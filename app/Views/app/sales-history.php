<?php /** @var array $sales @var array $filter @var array $totals @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow">Sales<?= $user['branch'] ? ' · ' . e($user['branch']['name']) : ' · Semua cabang' ?></p>
        <h1>Riwayat Penjualan</h1>
        <p class="muted">Transaksi yang sudah selesai. Harga dan nama barang tersimpan sesuai saat transaksi.</p>
    </div>
    <?php if (Auth::can('sales.pos.manage') && $user['branch']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/sales/pos"><?= icon('scan') ?> Buka POS</a></div><?php endif; ?>
</div>

<section class="stats two">
    <div class="stat"><span class="ico-tile store"><?= icon('receipt') ?></span><div><small>Transaksi</small><strong><?= $totals['count'] ?></strong><em><?= $totals['void'] ? $totals['void'] . ' void tidak dihitung' : 'Sesuai filter' ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('chart') ?></span><div><small>Total penjualan</small><strong>Rp <?= Num::format($totals['amount']) ?></strong><em>Sesuai filter</em></div></div>
</section>

<section class="panel">
    <form method="get" action="/app/sales/history" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="No. transaksi atau pelanggan"></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($filter['from']) ?>"></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($filter['to']) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
    </form>
    <?php if (!empty($archived)): ?>
    <div class="note-box"><?= icon('layers') ?><span>Ditemukan <?= count($archived) ?> transaksi di arsip (sebelum <?= e(format_date($archiveBefore)) ?>):
        <?php foreach ($archived as $i => $a): ?><?= $i ? ', ' : ' ' ?><a href="/app/sales/history/<?= (int) $a['id'] ?>?arsip=1" class="mono"><?= e($a['sale_no']) ?></a><?php endforeach; ?></span></div>
    <?php elseif (!empty($archiveBefore) && $filter['q'] === ''): ?>
    <p class="muted small">Transaksi sebelum <?= e(format_date($archiveBefore)) ?> sudah diarsip; ketik nomor struk atau nama pelanggan untuk mencarinya.</p>
    <?php endif; ?>
    <?php if (!$sales): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('receipt') ?></span><h3>Belum ada transaksi</h3><p class="muted">Tidak ada penjualan pada periode ini.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>No. transaksi</th><th>Waktu</th><?= $user['branch'] ? '' : '<th>Cabang</th>' ?><th>Kasir</th><th>Pelanggan</th><th>Pembayaran</th><th class="num">Total</th></tr></thead>
            <tbody>
            <?php foreach ($sales as $s): ?>
            <tr>
                <td><a class="row-link mono" href="/app/sales/history/<?= (int) $s['id'] ?>"><b><?= e($s['sale_no']) ?></b></a><small><?= (int) $s['items'] ?> barang</small></td>
                <td class="nowrap"><?= e(format_datetime($s['created_at'])) ?></td>
                <?= $user['branch'] ? '' : '<td>' . e($s['branch_name']) . '</td>' ?>
                <td><?= e($s['cashier_name']) ?></td>
                <td><?= e($s['customer_name'] ?: 'Walk-in') ?></td>
                <td><?= e(implode(', ', array_map(fn ($m) => Pos::PAYMENT_LABELS[$m] ?? $m, explode(',', (string) $s['methods'])))) ?></td>
                <td class="num"><?php if ($s['status'] === 'void'): ?><s class="muted">Rp <?= Num::format($s['total']) ?></s><small><span class="badge off">Void</span></small><?php else: ?><b>Rp <?= Num::format($s['total']) ?></b><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
