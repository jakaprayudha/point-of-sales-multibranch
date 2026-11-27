<?php
declare(strict_types=1);

/*
 * Backup database sekarang ke storage/backups (atau config backup.dir) sebagai .sql.gz.
 * Pemakaian: php database/backup.php [--keep=14]
 * Pulihkan: gunzip -c FILE.sql.gz | mysql -u USER -p NAMA_DB   (atau impor lewat phpMyAdmin)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
set_time_limit(0);
$keep = (int) (getopt('', ['keep:'])['keep'] ?? config('backup.keep', 14));
$start = microtime(true);
try {
    $b = System::backup($keep);
    System::record('backup', 'ok', basename($b['file']) . ' · ' . number_format($b['bytes'] / 1048576, 1) . " MB · {$b['tables']} tabel · {$b['rows']} baris", $start);
    echo "Backup: {$b['file']} (" . number_format($b['bytes'] / 1048576, 2) . " MB, {$b['tables']} tabel, {$b['rows']} baris)\n";
} catch (Throwable $ex) {
    System::record('backup', 'error', $ex->getMessage(), $start);
    fwrite(STDERR, 'Backup gagal: ' . $ex->getMessage() . "\n");
    exit(1);
}
