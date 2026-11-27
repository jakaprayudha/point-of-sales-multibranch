<?php /** @var array $opnames @var bool $canManage @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Stock Opname</h1>
        <p class="muted">Hitung stok fisik, catat alasan selisih, ajukan, lalu kantor pusat menyetujui dan memposting penyesuaian ke ledger.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/inventory/opname/new"><?= icon('plus') ?> Opname Baru</a></div><?php endif; ?>
</div>
<section class="panel">
    <?php if (!$opnames): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Belum ada opname</h3><p class="muted">Mulai sesi opname untuk mencocokkan stok sistem dengan stok fisik.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Nomor</th><th>Lokasi</th><th>Jenis</th><th class="num">Baris</th><th class="num">Selisih</th><th>Dibuat</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($opnames as $o): ?>
            <tr>
                <td><a class="mono" href="/app/inventory/opname/<?= (int) $o['id'] ?>"><?= e($o['opname_no']) ?></a><?= $o['blind'] ? ' <span class="tag">blind</span>' : '' ?></td>
                <td><?= e($o['branch_name']) ?></td>
                <td class="small"><?= e(Stock::OPNAME_SCOPES[$o['scope']] ?? $o['scope']) ?></td>
                <td class="num"><?= (int) $o['line_count'] ?></td>
                <td class="num"><?= (int) $o['diff_count'] ?: '—' ?></td>
                <td class="small"><?= e(format_datetime($o['created_at'])) ?><small class="block muted"><?= e($o['created_by_name']) ?></small></td>
                <td><?= status_badge(Stock::OPNAME_STATUS, $o['status']) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
