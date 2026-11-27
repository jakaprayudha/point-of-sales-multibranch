<?php
/** @var array $checks @var array $backups */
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
        <p class="form-section">Cron Jobs (cPanel)</p>
        <p class="small muted">Jalankan setiap hari, misalnya pukul 02:00. Cron membatalkan pesanan tanpa uang muka yang kedaluwarsa, mengirim ringkasan notifikasi, memperbarui ringkasan stok, membersihkan data sementara, lalu membuat backup.</p>
        <pre class="code-block" tabindex="0"><code>0 2 * * * php <?= e($root) ?>/database/cron.php --quiet</code></pre>
        <p class="small muted">Pulihkan backup: <code>gunzip -c FILE.sql.gz | mysql -u USER -p NAMA_DB</code>, atau impor file .sql.gz lewat phpMyAdmin.</p>
    </section>
</div>
