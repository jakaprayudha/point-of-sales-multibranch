<?php
declare(strict_types=1);

/**
 * Arsip transaksi lama dari CLI (untuk data besar, tanpa batas waktu request web).
 *   php database/archive.php --company=KODE [--before=YYYY-MM] [--dry-run]
 */
require dirname(__DIR__) . '/app/bootstrap.php';

$opt = getopt('', ['company:', 'before::', 'dry-run']);
$code = (string) ($opt['company'] ?? '');
$s = db()->prepare('SELECT id FROM companies WHERE code = ?');
$s->execute([$code]);
$companyId = (int) $s->fetchColumn();
if (!$companyId) {
    fwrite(STDERR, "Perusahaan '$code' tidak ditemukan. Pakai --company=KODE.\n");
    exit(2);
}
$before = isset($opt['before']) && $opt['before'] !== false ? substr((string) $opt['before'], 0, 7) . '-01' : Archive::latestCutoff();
$p = Archive::preview($companyId, min($before, Archive::latestCutoff()));
printf("Sebelum %s: %d penjualan, %d bisa diarsip.\n", $before, $p['total'], $p['eligible']);
if (isset($opt['dry-run'])) {
    exit(0);
}
$admin = (int) db()->query("SELECT id FROM users WHERE company_id IS NULL ORDER BY id LIMIT 1")->fetchColumn();
$t = microtime(true);
try {
    $r = Archive::run($companyId, $before, $admin);
} catch (InvalidArgumentException $ex) {
    fwrite(STDERR, $ex->getMessage() . "\n");
    exit(1);
}
printf("Diarsip: %d penjualan dari %d bulan dalam %.1f detik.\n", $r['sales'], $r['months'], microtime(true) - $t);
