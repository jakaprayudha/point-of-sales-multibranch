<?php
declare(strict_types=1);

/*
 * Isi transaksi demo N hari terakhir untuk satu perusahaan: penjualan POS (tunai, non-tunai, tempo,
 * voucher, diskon), void, retur, shift kasir, PO & GRN, transfer gudang → cabang, opname, piutang,
 * hutang supplier, dan target cabang. Semua memakai fungsi aplikasi sehingga stok dan ledger konsisten.
 *
 * Pemakaian:
 *   php database/seed-transactions.php --company=KODE_PERUSAHAAN [--days=90] [--seed=2026] [--at=HH:MM] [--force]
 *   --at: buat data sampai jam itu hari ini (uji memakai 08:30 agar hasil tidak tergantung jam dijalankan)
 *
 * Perusahaan perlu minimal satu cabang, satu gudang, dan satu Admin HO aktif. Bila katalog kosong,
 * data demo produk dibuat dulu. Kasir, supervisor cabang, dan admin gudang demo dibuat bila belum ada.
 * Jangan jalankan di perusahaan berisi data sungguhan: transaksi demo tidak bisa dipisahkan setelahnya.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
ini_set('memory_limit', '512M');
set_time_limit(0);

$opt = getopt('', ['company:', 'days::', 'seed::', 'at::', 'force']);
if (isset($opt['at']) && preg_match('/^\d{1,2}:\d{2}$/D', (string) $opt['at'])) {
    DemoTransactions::$now = strtotime(date('Y-m-d') . ' ' . $opt['at'] . ':00');
}
$code = strtoupper((string) ($opt['company'] ?? ''));
$days = (int) ($opt['days'] ?? 90);
$stmt = db()->prepare('SELECT id, name FROM companies WHERE code = ?');
$stmt->execute([$code]);
$company = $stmt->fetch();
if (!$company) {
    fwrite(STDERR, "Perusahaan dengan kode '$code' tidak ditemukan. Contoh: php database/seed-transactions.php --company=KAIN-NUSA\n");
    exit(1);
}
if (DemoTransactions::alreadySeeded((int) $company['id']) && !isset($opt['force'])) {
    fwrite(STDERR, "Transaksi demo sudah pernah dibuat untuk {$company['name']}. Tambahkan --force untuk menambah lagi.\n");
    exit(1);
}

$t0 = microtime(true);
echo "Membuat transaksi demo $days hari untuk {$company['name']}...\n";
try {
    $gen = new DemoTransactions((int) $company['id'], $days, fn (string $m) => print($m . "\n"), (int) ($opt['seed'] ?? 2026));
    $stats = $gen->run();
} catch (Throwable $ex) {
    clock_set(null);
    fwrite(STDERR, 'Gagal: ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ")\n");
    exit(1);
}
printf("\nSelesai dalam %.1f detik.\n", microtime(true) - $t0);
printf("  %d penjualan, %d void, %d retur\n  %d PO, %d GRN, %d transfer, %d opname\n  %d pembayaran piutang, %d pembayaran supplier\n",
    $stats['sales'], $stats['voids'], $stats['returns'], $stats['pos'], $stats['grns'], $stats['transfers'], $stats['opnames'], $stats['receipts'], $stats['payments']);
if ($gen->created) {
    echo "\nAkun demo baru (wajib ganti password saat login pertama):\n";
    foreach ($gen->created as [$username, $password, $name]) {
        printf("  %-32s %-18s %s\n", $username, $password, $name);
    }
}
