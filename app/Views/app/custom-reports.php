<?php /** @var array $user @var bool $canManage @var array $rows */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div><p class="eyebrow">Reports</p><h1>Laporan Kustom</h1>
        <p class="muted">Susun laporan dari kolom dan filter pilihan Anda, simpan, lalu kirim otomatis lewat email atau WhatsApp. Laporan dijalankan dengan hak akses pemiliknya.</p></div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/reports/custom/new"><?= icon('plus') ?> Laporan baru</a></div><?php endif; ?>
</div>
<section class="panel">
    <?php if (!$rows): ?><div class="empty compact"><span class="empty-ico"><?= icon('files') ?></span><h3>Belum ada laporan kustom</h3></div><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Nama</th><th>Laporan dasar</th><th>Jadwal</th><th>Terakhir dikirim</th><th>Pemilik</th></tr></thead>
        <tbody><?php foreach ($rows as $r): $d = json_decode($r['definition'], true); ?>
        <tr><td><a href="/app/reports/custom/<?= (int) $r['id'] ?>" translate="no"><?= e($r['name']) ?></a></td><td><?= e(CustomReports::bases()[$d['base']] ?? $d['base']) ?></td>
            <td><?= e(CustomReports::SCHEDULES[$r['schedule']]) ?><?= $r['schedule'] !== 'none' ? ' · ' . sprintf('%02d.00', (int) $r['schedule_hour']) : '' ?></td>
            <td><?= e(format_datetime($r['last_sent_at'])) ?><?php if ($r['last_error']): ?><small class="block warn-text"><?= e($r['last_error']) ?></small><?php endif; ?></td>
            <td translate="no"><?= e($r['owner_name']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div><?php endif; ?>
</section>
