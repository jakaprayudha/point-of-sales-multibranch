<?php /** @var array $board @var array $branch @var array $user */
$age = fn (?string $t) => $t ? (int) floor((time() - strtotime($t)) / 3600) : null; ?>
<header class="board-head"><b><?= e($branch['name']) ?></b><span>Antrean kerja · diperbarui <?= e(date('H.i', strtotime($board['at']))) ?> · otomatis tiap 30 detik</span></header>
<main class="board-grid">
    <section class="board-col"><h2>Picking &amp; kirim <em><?= count($board['pick']) ?></em></h2>
        <?php foreach ($board['pick'] as $t): ?><div class="board-card <?= $t['status'] === 'picked' ? 'ready' : '' ?>"><b><?= e($t['transfer_no']) ?></b><span>ke <?= e($t['dest']) ?> · <?= (int) $t['n_lines'] ?> barang</span>
            <small><?= $t['status'] === 'picked' ? 'SIAP DIKIRIM' : 'Perlu picking' ?> · <?= $age($t['created_at']) ?> jam</small></div><?php endforeach; ?>
        <?php if (!$board['pick']): ?><p class="board-empty">Tidak ada</p><?php endif; ?></section>
    <section class="board-col"><h2>Datang <em><?= count($board['incoming']) + count($board['po']) ?></em></h2>
        <?php foreach ($board['incoming'] as $t): ?><div class="board-card"><b><?= e($t['transfer_no']) ?></b><span>dari <?= e($t['origin']) ?></span><small>Dalam perjalanan · <?= $age($t['dispatched_at']) ?> jam</small></div><?php endforeach; ?>
        <?php foreach ($board['po'] as $p): ?><div class="board-card"><b><?= e($p['po_no']) ?></b><span><?= e($p['supplier']) ?></span><small><?= $p['status'] === 'partial' ? 'Diterima sebagian' : 'Menunggu barang' ?><?= $p['expected_date'] ? ' · ' . e(format_date($p['expected_date'])) : '' ?></small></div><?php endforeach; ?>
        <?php if (!$board['incoming'] && !$board['po']): ?><p class="board-empty">Tidak ada</p><?php endif; ?>
        <?php if ($board['putaway']): ?><div class="board-card warn"><b><?= (int) $board['putaway'] ?> roll</b><span>belum ditaruh di rak</span><small>Putaway</small></div><?php endif; ?></section>
    <section class="board-col"><h2>Pesanan pelanggan <em><?= count($board['orders']) ?></em></h2>
        <?php foreach ($board['orders'] as $o): $late = $o['due_date'] && $o['due_date'] < today() && !$o['ready_at']; ?><div class="board-card <?= $o['ready_at'] ? 'ready' : ($late ? 'warn' : '') ?>"><b><?= e($o['order_no']) ?></b><span><?= e($o['customer_name']) ?></span>
            <small><?= $o['ready_at'] ? 'SIAP DIAMBIL' : ($o['due_date'] ? 'Ambil ' . e(format_date($o['due_date'])) : 'Siapkan') ?></small></div><?php endforeach; ?>
        <?php if (!$board['orders']): ?><p class="board-empty">Tidak ada</p><?php endif; ?></section>
</main>
