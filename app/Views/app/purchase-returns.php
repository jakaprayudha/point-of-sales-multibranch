<?php /** @var array $returns @var bool $canManage @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Purchasing</p>
        <h1>Purchase Returns</h1>
        <p class="muted">Retur barang ke supplier: roll rusak, salah kirim, atau kelebihan. Barang keluar dari stok gudang, lalu nilainya memotong hutang ke supplier atau dikembalikan dalam bentuk uang.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/returns/new"><?= icon('plus') ?> Retur Baru</a></div><?php endif; ?>
</div>
<section class="panel">
    <?php if (!$returns): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('swap') ?></span><h3>Belum ada retur pembelian</h3><p class="muted">Roll yang rusak saat diterima (status Rusak) siap diretur dari sini.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>No. retur</th><th>Tanggal</th><th>Supplier</th><th>Gudang</th><th>Alasan</th><th class="num">Baris</th><th class="num">Nilai</th><th>Penyelesaian</th></tr></thead>
        <tbody><?php foreach ($returns as $r): ?>
        <tr><td class="mono small"><a href="/app/purchasing/returns/<?= (int) $r['id'] ?>"><?= e($r['return_no']) ?></a></td><td class="small nowrap"><?= e(format_datetime($r['created_at'])) ?></td>
            <td><?= e($r['supplier_name']) ?></td><td class="mono small"><?= e($r['branch_code']) ?></td><td class="small"><?= e(Purchasing::RETURN_REASONS[$r['reason']] ?? $r['reason']) ?></td>
            <td class="num"><?= (int) $r['line_count'] ?></td><td class="num"><?= rp($r['total']) ?></td>
            <td><span class="badge <?= $r['settlement'] === 'payable' ? 'info' : 'ok' ?>"><?= e(Purchasing::SETTLEMENTS[$r['settlement']]) ?></span></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
