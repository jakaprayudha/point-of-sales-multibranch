<?php
/** @var array $checks @var array $backups @var array $log @var array $archives */
$groups = [];
foreach ($checks as $c) {
    $groups[$c['group']][] = $c;
}
$bad = count(array_filter($checks, fn ($c) => $c['ok'] === false));
$warn = count(array_filter($checks, fn ($c) => $c['ok'] === null));
$root = System::root();
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>System Health</h1>
        <p class="muted">Kesiapan server untuk produksi, backup database, dan tugas terjadwal. Backup berisi data semua perusahaan klien, jadi hanya Super Admin yang dapat membuat dan mengunduhnya.</p>
    </div>
    <form method="post" action="/app/platform/health" class="title-actions" data-confirm="Buat backup database sekarang?">
        <?= csrf_field() ?><input type="hidden" name="action" value="backup">
        <button class="btn btn-primary" type="submit"><?= icon('files') ?> Backup sekarang</button>
    </form>
</div>

<section class="stats" aria-label="Ringkasan">
    <div class="stat"><span class="ico-tile"><?= icon($bad ? 'alert' : 'check') ?></span><div><small>Masalah</small><strong><?= $bad ?></strong><em>harus diperbaiki sebelum produksi</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('clock') ?></span><div><small>Peringatan</small><strong><?= $warn ?></strong><em>disarankan diperbaiki</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('files') ?></span><div><small>Backup tersimpan</small><strong><?= count($backups) ?></strong><em><?= $backups ? 'terakhir ' . e(format_datetime($backups[0]['at'])) : 'belum ada' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>PHP</small><strong><?= e(PHP_VERSION) ?></strong><em><?= e(php_sapi_name()) ?></em></div></div>
</section>

<?php $mon = Monitor::checks(); ?>
<section class="panel" id="pemantauan">
    <div class="panel-head"><h2>Pemantauan</h2><span class="badge <?= Monitor::healthy($mon) ? 'ok' : 'warn' ?>"><?= Monitor::healthy($mon) ? 'Sehat' : 'Ada masalah' ?></span></div>
    <ul class="plain-list"><?php foreach ($mon as $mc): ?><li><span class="badge <?= $mc['ok'] ? 'ok' : 'warn' ?>"><?= $mc['ok'] ? 'OK' : '!' ?></span> <b><?= e($mc['label']) ?></b> · <?= e($mc['detail']) ?></li><?php endforeach; ?></ul>
    <p class="muted small"><?php if (config('monitor_token', '') !== ''): ?>Daftarkan <span class="mono"><?= e(rtrim((string) config('base_url'), '/')) ?>/health?token=…</span> (token dari config <span class="mono">monitor_token</span>) di UptimeRobot/Better Stack: HTTP 200 = sehat, 503 = ada masalah, tidak menjawab = server mati.<?php else: ?>Isi <span class="mono">'monitor_token' => '…'</span> di config.php untuk mengaktifkan <span class="mono">/health</span> bagi pemantau uptime luar.<?php endif; ?> Cron mengirim email ke Super Admin bila backup, uji pulih, atau backup offsite gagal.</p>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2>Pemeriksaan</h2></div>
        <?php foreach ($groups as $g => $list): ?>
        <p class="form-section"><?= e($g) ?></p>
        <ul class="health-list">
            <?php foreach ($list as $c): $cls = $c['ok'] === true ? 'ok' : ($c['ok'] === null ? 'warn' : 'bad'); ?>
            <li class="<?= $cls ?>"><span class="hl-dot" aria-hidden="true"></span>
                <div><b><?= e($c['label']) ?></b><small><?= e($c['value']) ?></small><?php if ($c['ok'] !== true && $c['hint']): ?><small class="hl-hint"><?= e($c['hint']) ?></small><?php endif; ?></div>
                <span class="sr-only"><?= $cls === 'ok' ? 'OK' : ($cls === 'warn' ? 'Peringatan' : 'Masalah') ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Backup database</h2></div>
        <?php if (!$backups): ?><p class="muted">Belum ada backup.</p><?php else: ?>
        <ul class="people">
            <?php foreach ($backups as $b): ?>
            <li><span class="ico-tile sm"><?= icon('files') ?></span><span><b class="mono small"><?= e($b['name']) ?></b><small><?= e(format_datetime($b['at'])) ?> · <?= number_format($b['bytes'] / 1048576, 2, ',', '.') ?> MB</small></span>
                <a class="btn btn-ghost btn-sm" href="/app/platform/health?download=<?= urlencode($b['name']) ?>">Unduh</a></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if (Offsite::configured()): ?>
        <form method="post" action="/app/platform/health" data-confirm="Kirim backup terbaru ke penyimpanan offsite?" style="margin-top:12px">
            <?= csrf_field() ?><input type="hidden" name="action" value="offsite">
            <button class="btn btn-ghost btn-sm" type="submit"<?= $backups ? '' : ' disabled' ?>><?= icon('swap') ?> Kirim backup terbaru ke offsite</button>
            <small class="block muted"><?= e(Offsite::describe()) ?></small>
        </form>
        <?php else: ?><p class="small muted">Salinan offsite belum diatur. Isi <code>backup.offsite</code> di config.php (Cloudflare R2, AWS S3, Backblaze B2, Wasabi, atau MinIO) agar backup harian juga tersimpan di luar server.</p><?php endif; ?>
        <form method="post" action="/app/platform/health" data-confirm="Pulihkan backup terbaru ke tabel sementara dan cocokkan isinya?" style="margin-top:8px">
            <?= csrf_field() ?><input type="hidden" name="action" value="restore_check">
            <button class="btn btn-ghost btn-sm" type="submit"<?= $backups ? '' : ' disabled' ?>><?= icon('check') ?> Uji pulihkan backup terbaru</button>
            <small class="block muted">Dijalankan otomatis oleh cron seminggu sekali; data asli tidak tersentuh.</small>
        </form>
        <p class="form-section">Cron Jobs (cPanel)</p>
        <p class="small muted">Jalankan setiap hari, misalnya pukul 02:00. Cron membatalkan pesanan tanpa uang muka yang kedaluwarsa, mengirim ringkasan notifikasi, memperbarui ringkasan stok, membersihkan data sementara, lalu membuat backup.</p>
        <pre class="code-block" tabindex="0"><code>0 2 * * * php <?= e($root) ?>/database/cron.php --quiet</code></pre>
        <p class="small muted">Pulihkan backup: <code>gunzip -c FILE.sql.gz | mysql -u USER -p NAMA_DB</code>, atau impor file .sql.gz lewat phpMyAdmin.</p>
    </section>
</div>

<section class="panel" id="log">
    <div class="panel-head"><h2>Log error PHP</h2>
        <div class="title-actions"><span class="muted small"><?= number_format($log['bytes'] / 1024, 0, ',', '.') ?> KB</span>
            <?php if ($log['bytes']): ?><a class="btn btn-ghost btn-sm" href="/app/platform/health?log=1"><?= icon('download') ?> Unduh</a>
            <form method="post" action="/app/platform/health" data-confirm="Putar log sekarang? File lama disimpan dengan tanggal."><?= csrf_field() ?><input type="hidden" name="action" value="rotate_log"><button class="btn btn-ghost btn-sm" type="submit">Putar log</button></form><?php endif; ?></div></div>
    <?php if (!$log['entries']): ?><p class="muted">Tidak ada error tercatat.</p><?php else: ?>
    <p class="form-section">Paling sering</p>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Jenis</th><th>Pesan</th><th class="num">Jumlah</th><th>Terakhir</th></tr></thead>
        <tbody><?php foreach ($log['groups'] as $g): ?><tr><td><span class="badge <?= str_contains(strtolower($g['level']), 'fatal') ? 'bad' : 'warn' ?>"><?= e($g['level']) ?></span></td>
            <td class="small mono"><?= e($g['message']) ?></td><td class="num"><?= (int) $g['count'] ?></td><td class="small nowrap"><?= e($g['last']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="form-section">Terbaru</p>
    <?php foreach (array_slice($log['entries'], 0, 20) as $en): ?>
    <details class="log-entry"><summary><span class="small muted"><?= e($en['at']) ?></span> <b><?= e($en['level']) ?></b> <span class="mono small"><?= e(mb_strimwidth($en['message'], 0, 180, '…')) ?></span></summary>
        <pre class="code-block" tabindex="0"><code><?= e($en['message'] . ($en['trace'] ? "\n" . implode("\n", array_slice($en['trace'], 0, 15)) : '')) ?></code></pre></details>
    <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head"><h2>Retensi &amp; arsip data</h2></div>
    <p class="small muted">Cron harian mengarsipkan audit log lebih tua dari <?= (int) config('retention.audit_days', 730) ?> hari ke file CSV terkompresi lalu menghapusnya dari database, serta menghapus notifikasi terbaca &gt; <?= (int) config('retention.notifications_days', 180) ?> hari, riwayat WhatsApp &gt; <?= (int) config('retention.whatsapp_days', 180) ?> hari, dan sesi login lama. Atur di <code>retention</code> config.php.</p>
    <?php if ($archives): ?><ul class="people"><?php foreach ($archives as $a): ?><li><span class="ico-tile sm"><?= icon('files') ?></span><span><b class="mono small"><?= e($a['name']) ?></b><small><?= e(format_datetime($a['at'])) ?> · <?= number_format($a['bytes'] / 1024, 0, ',', '.') ?> KB</small></span>
        <a class="btn btn-ghost btn-sm" href="/app/platform/health?archive=<?= urlencode($a['name']) ?>">Unduh</a></li><?php endforeach; ?></ul><?php else: ?><p class="muted small">Belum ada arsip.</p><?php endif; ?>
</section>

