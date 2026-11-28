<?php /** @var array $orders @var string $base */ ?>
<h1>Pesanan</h1>
<?php if (!$orders): ?><section class="panel empty"><p class="muted">Belum ada pesanan.</p></section><?php else: ?>
<section class="panel"><div class="table-wrap"><table class="table">
    <thead><tr><th>No.</th><th>Tanggal</th><th>Cabang</th><th>Status</th><th class="num">Nilai</th></tr></thead>
    <tbody><?php foreach ($orders as $o): ?>
    <tr><td class="mono small"><?= e($o['order_no']) ?></td><td><?= e(format_date($o['created_at'])) ?><?= $o['due_date'] ? '<small class="block muted">ambil ' . e(format_date($o['due_date'])) . '</small>' : '' ?></td>
        <td><?= e($o['branch_name']) ?></td>
        <td><span class="badge <?= $o['status'] === 'open' ? ($o['ready_at'] ? 'ok' : 'warn') : ($o['status'] === 'completed' ? 'ok' : 'muted') ?>"><?= e($o['status'] === 'open' ? ($o['ready_at'] ? 'Siap diambil' : 'Disiapkan') : (Portal::STATUS[$o['status']] ?? $o['status'])) ?></span><?= $o['sale_no'] ? '<small class="block mono muted">' . e($o['sale_no']) . '</small>' : '' ?></td>
        <td class="num"><?= rp($o['subtotal']) ?></td></tr>
    <?php endforeach; ?></tbody>
</table></div></section>
<?php endif; ?>
