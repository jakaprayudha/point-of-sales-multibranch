<?php
declare(strict_types=1);

/*
 * Backup database sekarang ke storage/backups (atau config backup.dir) sebagai .sql.gz.
 * Pemakaian: php database/backup.php [--keep=14] [--no-offsite]
 * Bila backup.offsite diatur, file juga dikirim ke penyimpanan S3-compatible (R2/S3/B2/Wasabi/MinIO).
 * Pulihkan: gunzip -c FILE.sql.gz | mysql -u USER -p NAMA_DB   (atau impor lewat phpMyAdmin)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
set_time_limit(0);
$opt = getopt('', ['keep:', 'no-offsite', 'decrypt:', 'out:']);
// Pemulihan backup offsite terenkripsi: php database/backup.php --decrypt=FILE.sql.gz.enc [--out=FILE.sql.gz]
if (isset($opt['decrypt'])) {
    $out = (string) ($opt['out'] ?? preg_replace('/\.enc$/', '', (string) $opt['decrypt']));
    try {
        Offsite::decryptFile((string) $opt['decrypt'], $out, (string) config('backup.offsite.encrypt_key', ''));
        echo "Didekripsi: $out\n";
        exit(0);
    } catch (Throwable $ex) {
        fwrite(STDERR, $ex->getMessage() . "\n");
        exit(1);
    }
}
$keep = (int) ($opt['keep'] ?? config('backup.keep', 14));
$start = microtime(true);
try {
    $b = System::backup($keep);
    System::record('backup', 'ok', basename($b['file']) . ' · ' . number_format($b['bytes'] / 1048576, 1) . " MB · {$b['tables']} tabel · {$b['rows']} baris", $start);
    echo "Backup: {$b['file']} (" . number_format($b['bytes'] / 1048576, 2) . " MB, {$b['tables']} tabel, {$b['rows']} baris)\n";
    if (Offsite::configured() && !isset($opt['no-offsite'])) {
        $o = System::offsite($b['file']);
        echo "Offsite: {$o['key']}" . ($o['encrypted'] ? ' (terenkripsi)' : '') . "\n";
    }
} catch (Throwable $ex) {
    System::record('backup', 'error', $ex->getMessage(), $start);
    fwrite(STDERR, 'Backup gagal: ' . $ex->getMessage() . "\n");
    exit(1);
}
