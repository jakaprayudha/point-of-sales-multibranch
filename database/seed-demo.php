<?php
declare(strict_types=1);

/*
 * Isi data demo (produk, varian, roll, stok) untuk satu perusahaan yang katalognya masih kosong.
 * Pemakaian: php database/seed-demo.php --company=KODE_PERUSAHAAN
 * Sama dengan tombol "Isi Data Demo" di Products > Product Catalog (Admin HO).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

$code = strtoupper((string) (getopt('', ['company:'])['company'] ?? ''));
$stmt = db()->prepare('SELECT id, name FROM companies WHERE code = ?');
$stmt->execute([$code]);
$company = $stmt->fetch();
if (!$company) {
    fwrite(STDERR, "Perusahaan dengan kode '$code' tidak ditemukan.\n");
    exit(1);
}
try {
    $count = Demo::seed((int) $company['id'], null);
} catch (RuntimeException $ex) {
    fwrite(STDERR, $ex->getMessage() . "\n");
    exit(1);
}
Audit::log('company.demo_data_seeded', (int) $company['id'], null, null, null, $count);
echo "Data demo untuk {$company['name']}: {$count['products']} produk, {$count['variants']} varian, {$count['rolls']} roll di {$count['locations']} lokasi.\n";
