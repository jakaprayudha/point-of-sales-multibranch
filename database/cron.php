<?php
declare(strict_types=1);

/*
 * Tugas harian. Jadwalkan di cPanel › Cron Jobs, misalnya setiap hari pukul 02:00:
 *   php /home/USER/joinner/database/cron.php
 * Tugas: batalkan pesanan tanpa uang muka yang lewat batas ambil, kirim ringkasan notifikasi,
 * hitung ringkasan stok harian, bersihkan data sementara, dan backup database (--no-backup untuk melewati).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
set_time_limit(0);
ini_set('memory_limit', '512M');
$opt = getopt('', ['no-backup', 'quiet']);
$say = fn (string $m) => isset($opt['quiet']) ? null : print(date('H:i:s') . " $m\n");

$start = microtime(true);
$notes = [];
try {
    $r = System::expireOrders();
    $notes[] = "pesanan dibatalkan {$r['cancelled']}, lewat jatuh tempo ber-DP {$r['overdue_dp']}";
    if (class_exists('Notifications')) {
        $n = Notifications::daily();
        $notes[] = "notifikasi $n";
    }
    // Loyalitas: poin kedaluwarsa dan voucher ulang tahun per perusahaan aktif.
    $exp = 0;
    $bday = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $exp += Loyalty::expire((int) $cid);
        $bday += Loyalty::birthdays((int) $cid);
    }
    $notes[] = "poin kedaluwarsa $exp, voucher ulang tahun $bday";
    $rem = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $rem += Statements::remind((int) $cid);
    }
    $notes[] = "pengingat piutang $rem";
    $apr = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $apr += Forecast::autoRequests((int) $cid);
    }
    $notes[] = "PR otomatis $apr";
    $dg = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $dg += Digest::send((int) $cid);
    }
    $notes[] = "ringkasan pemilik $dg";
    $rk = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $rk += Risk::alert((int) $cid);
    }
    $notes[] = "peringatan risiko kasir $rk";
    $pp = 0;
    foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        $pp += PphFinal::remind((int) $cid);
    }
    $notes[] = "pengingat PPh final $pp";
    $rb = 0;
    if ((int) date('N', clock()) === 1) { // Senin: saran penyeimbangan stok (sekali per minggu, dedupe per minggu)
        foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $rb += Rebalance::notify((int) $cid);
        }
    }
    $notes[] = "saran penyeimbangan stok $rb";
    $notes[] = 'click & collect diproses ' . Collect::sweep();
    $notes[] = 'marketplace tersinkron ' . Marketplace::syncAll();
    $notes[] = 'peringatan pemantauan ' . Monitor::alert();
    $notes[] = 'laporan terjadwal ' . CustomReports::sendDue();
    $notes[] = 'WhatsApp terkirim ' . Messaging::flush(500);
    if (class_exists('Snapshots')) {
        $s = Snapshots::rebuild();
        $notes[] = "ringkasan stok $s baris";
    }
    $ret = System::retention();
    $notes[] = "retensi: audit {$ret['audit']}, notifikasi {$ret['notifications']}, WhatsApp {$ret['whatsapp']}, sesi {$ret['sessions']}";
    $c = System::cleanup();
    $notes[] = "dibersihkan: {$c['resets']} token, {$c['attempts']} percobaan login, {$c['sessions']} sesi";
    System::record('cron', 'ok', implode('; ', $notes), $start);
    $say('Cron: ' . implode('; ', $notes));
} catch (Throwable $ex) {
    System::record('cron', 'error', $ex->getMessage(), $start);
    fwrite(STDERR, 'Cron gagal: ' . $ex->getMessage() . "\n");
    exit(1);
}

if (!isset($opt['no-backup']) && config('backup.enabled', true)) {
    $start = microtime(true);
    try {
        $b = System::backup((int) config('backup.keep', 14));
        System::record('backup', 'ok', basename($b['file']) . ' · ' . number_format($b['bytes'] / 1048576, 1) . " MB · {$b['tables']} tabel · {$b['rows']} baris", $start);
        $say('Backup: ' . basename($b['file']));
        if ($rc = System::weeklyRestoreCheck()) {
            $say('Uji pulih: ' . ($rc['ok'] ? 'cocok' : 'TIDAK COCOK'));
        }
        if (Offsite::configured()) {
            $o = System::offsite($b['file']);
            $say('Offsite: ' . $o['key']);
        }
    } catch (Throwable $ex) {
        System::record('backup', 'error', $ex->getMessage(), $start);
        fwrite(STDERR, 'Backup gagal: ' . $ex->getMessage() . "\n");
        exit(1);
    }
}
