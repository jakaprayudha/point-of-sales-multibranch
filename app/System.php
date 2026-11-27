<?php
declare(strict_types=1);

/**
 * Kesiapan deploy dan operasional server: cek kesehatan, backup database (PHP murni, tanpa mysqldump),
 * dan tugas harian (cron). Dipakai halaman Administration › System Health dan skrip database/cron.php.
 */
final class System
{
    public const EXTENSIONS = ['pdo_mysql' => 'Database MySQL', 'bcmath' => 'Hitungan desimal (panjang & uang)', 'mbstring' => 'Teks UTF-8',
        'json' => 'JSON', 'openssl' => 'Enkripsi & SMTP SSL', 'zip' => 'Ekspor XLSX', 'zlib' => 'Backup terkompresi', 'gd' => 'Foto produk', 'fileinfo' => 'Validasi unggahan'];

    public static function root(): string
    {
        return dirname(__DIR__);
    }

    public static function backupDir(): string
    {
        $dir = (string) (config('backup.dir', '') ?: self::root() . '/storage/backups');
        return rtrim($dir, '/');
    }

    // ================================================================== Kesehatan
    /** @return list<array{group:string, label:string, ok:bool|null, value:string, hint:string}> null = peringatan */
    public static function health(): array
    {
        $c = [];
        $add = function (string $group, string $label, ?bool $ok, string $value, string $hint = '') use (&$c): void {
            $c[] = compact('group', 'label', 'ok', 'value', 'hint');
        };
        $add('Server', 'Versi PHP', version_compare(PHP_VERSION, '8.1', '>='), PHP_VERSION, 'Minimal PHP 8.1.');
        foreach (self::EXTENSIONS as $ext => $why) {
            $add('Server', "Ekstensi $ext", extension_loaded($ext) ? true : (in_array($ext, ['gd', 'zip', 'zlib', 'fileinfo'], true) ? null : false),
                extension_loaded($ext) ? 'aktif' : 'tidak ada', $why);
        }
        $add('Server', 'Batas memori', (int) ini_get('memory_limit') === -1 || self::bytes((string) ini_get('memory_limit')) >= 128 * 1024 * 1024 ? true : null,
            (string) ini_get('memory_limit'), 'Disarankan minimal 128M untuk laporan besar.');
        $add('Server', 'Zona waktu', date_default_timezone_get() === 'Asia/Jakarta', date_default_timezone_get() . ' · ' . date('Y-m-d H:i'), '');
        try {
            $ver = (string) db()->query('SELECT VERSION()')->fetchColumn();
            $add('Database', 'Versi MySQL/MariaDB', true, $ver, '');
            $files = array_map('basename', glob(self::root() . '/database/migrations/*.sql') ?: []);
            $done = db()->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
            $pending = array_values(array_diff($files, $done));
            $add('Database', 'Migrasi', !$pending, $pending ? count($pending) . ' belum dijalankan: ' . implode(', ', $pending) : 'terbaru (' . end($files) . ')',
                'Jalankan php database/migrate.php setelah upload versi baru.');
            $size = (float) db()->query('SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            $add('Database', 'Ukuran database', true, number_format($size / 1048576, 1, ',', '.') . ' MB', '');
        } catch (Throwable $ex) {
            $add('Database', 'Koneksi database', false, $ex->getMessage(), 'Periksa config/config.php.');
        }
        $add('Keamanan', 'HTTPS', is_https() ? true : (PHP_SAPI === 'cli-server' || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost'], true) || str_starts_with((string) ($_SERVER['HTTP_HOST'] ?? ''), 'localhost:') ? null : false),
            is_https() ? 'aktif' : 'tidak aktif', 'Wajib di hosting: login, kamera scan, dan POS offline butuh HTTPS. Aktifkan SSL lalu redirect di public_html/.htaccess.');
        $add('Keamanan', 'Mode debug', !config('debug'), config('debug') ? 'AKTIF' : 'mati', 'Matikan debug di produksi agar pesan error tidak tampil ke pengguna.');
        $add('Keamanan', 'display_errors', !filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN), (string) ini_get('display_errors') ?: 'off', '');
        $key = (string) config('app_key', '');
        $add('Keamanan', 'app_key', strlen($key) >= 32 && $key !== 'GANTI-DENGAN-STRING-ACAK', strlen($key) >= 32 ? 'terisi (' . strlen($key) . ' karakter)' : 'terlalu pendek', 'String acak minimal 32 karakter di config.php.');
        $add('Keamanan', 'Kode setup', config('setup_key', '') === '' || (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0, 'pendaftaran Super Admin ' . ((int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0 ? 'tertutup' : 'terbuka'), '');
        $add('Keamanan', 'config.php di luar web', !str_starts_with(realpath(self::root() . '/config') ?: '', realpath($_SERVER['DOCUMENT_ROOT'] ?? '/nonexistent') ?: '/nonexistent'), 'folder config/ di luar document root', 'Document root harus public_html.');
        foreach (['storage/sessions' => 'Sesi login', 'storage/logs' => 'Log', 'storage/uploads' => 'Foto produk'] as $dir => $why) {
            $p = self::root() . '/' . $dir;
            $add('Folder', $dir, is_dir($p) && is_writable($p), is_dir($p) ? (is_writable($p) ? 'dapat ditulis' : 'tidak dapat ditulis') : 'tidak ada', $why);
        }
        $bdir = self::backupDir();
        $add('Folder', 'Backup', is_dir($bdir) ? is_writable($bdir) : null, is_dir($bdir) ? $bdir : 'belum ada (dibuat saat backup pertama)', '');
        $free = @disk_free_space(self::root());
        $add('Folder', 'Ruang disk tersisa', $free === false ? null : $free > 500 * 1048576, $free === false ? 'tidak diketahui' : number_format($free / 1073741824, 1, ',', '.') . ' GB', 'Sisakan minimal 500 MB untuk backup dan log.');
        $mail = (string) config('mail.driver', 'log');
        $add('Email', 'Pengiriman email', $mail === 'log' ? null : true, $mail, 'Atur SMTP agar reset password dan notifikasi terkirim.');
        $add('Backup', 'Salinan offsite (S3/R2)', Offsite::configured() ? true : null, Offsite::describe(),
            'Atur backup.offsite di config.php agar backup juga tersimpan di luar server (mis. Cloudflare R2 atau AWS S3).');
        foreach (self::runs() as $r) {
            $age = (time() - strtotime($r['last_run_at'])) / 3600;
            $add('Terjadwal', ['backup' => 'Backup database', 'offsite' => 'Backup offsite'][$r['task']] ?? 'Cron harian', $r['status'] === 'ok' && $age < 30 ? true : ($r['status'] === 'ok' ? null : false),
                format_datetime($r['last_run_at']) . ' · ' . $r['status'] . ($r['message'] ? ' · ' . mb_strimwidth($r['message'], 0, 140, '…') : ''), $age >= 30 ? 'Lebih dari 30 jam yang lalu: periksa cron hosting.' : '');
        }
        if (!self::runs()) {
            $add('Terjadwal', 'Cron harian', null, 'belum pernah berjalan', 'Tambahkan di cPanel › Cron Jobs: php ' . self::root() . '/database/cron.php (setiap hari, misalnya 02:00).');
        }
        return $c;
    }

    private static function bytes(string $v): int
    {
        $n = (int) $v;
        return match (strtolower(substr(trim($v), -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
    }

    public static function runs(): array
    {
        try {
            return db()->query('SELECT * FROM system_runs ORDER BY task')->fetchAll();
        } catch (Throwable) {
            return [];
        }
    }

    public static function record(string $task, string $status, string $message, float $start): void
    {
        db()->prepare('INSERT INTO system_runs (task, last_run_at, status, message, duration_ms) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at), status = VALUES(status), message = VALUES(message), duration_ms = VALUES(duration_ms)')
            ->execute([$task, date('Y-m-d H:i:s'), $status, mb_substr($message, 0, 500), (int) round((microtime(true) - $start) * 1000)]);
    }

    /** Kirim backup ke penyimpanan offsite dan catat hasilnya (task "offsite"). */
    public static function offsite(string $file): array
    {
        $start = microtime(true);
        try {
            $r = Offsite::push($file);
            self::record('offsite', 'ok', $r['key'] . ' · ' . number_format($r['bytes'] / 1048576, 1) . ' MB' . ($r['encrypted'] ? ' · terenkripsi' : '') . ($r['pruned'] ? " · {$r['pruned']} salinan lama dihapus" : ''), $start);
            return $r;
        } catch (Throwable $ex) {
            self::record('offsite', 'error', $ex->getMessage(), $start);
            throw $ex;
        }
    }

    // ================================================================== Backup
    /**
     * Dump seluruh database ke file .sql.gz (PHP murni: tidak membutuhkan exec/mysqldump di shared hosting).
     * File lama di luar jumlah simpan dihapus. @return array{file:string, bytes:int, tables:int, rows:int}
     */
    public static function backup(int $keep = 14): array
    {
        $dir = self::backupDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new RuntimeException("Folder backup $dir tidak dapat dibuat.");
        }
        $dbName = (string) db()->query('SELECT DATABASE()')->fetchColumn();
        $file = $dir . '/' . $dbName . '-' . date('Ymd-His') . '.sql.gz';
        $gz = gzopen($file . '.part', 'wb6');
        if (!$gz) {
            throw new RuntimeException('File backup tidak dapat ditulis.');
        }
        $pdo = db();
        gzwrite($gz, "-- Backup Joinner POS · $dbName · " . date('c') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        $rows = 0;
        foreach ($tables as $t) {
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
            gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n$create;\n");
            $cols = null;
            // Baca bertahap agar memori tetap kecil pada tabel besar.
            $stmt = $pdo->query("SELECT * FROM `$t`", PDO::FETCH_ASSOC);
            $batch = [];
            foreach ($stmt as $r) {
                $cols ??= '`' . implode('`, `', array_keys($r)) . '`';
                $batch[] = '(' . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $r)) . ')';
                $rows++;
                if (count($batch) >= 200) {
                    gzwrite($gz, "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            gzwrite($gz, "\n");
        }
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        gzclose($gz);
        rename($file . '.part', $file);
        @chmod($file, 0640);
        $all = glob($dir . '/' . $dbName . '-*.sql.gz') ?: [];
        rsort($all);
        foreach (array_slice($all, max(1, $keep)) as $old) {
            @unlink($old);
        }
        return ['file' => $file, 'bytes' => (int) filesize($file), 'tables' => count($tables), 'rows' => $rows];
    }

    /** Daftar file backup terbaru. */
    public static function backups(): array
    {
        $files = glob(self::backupDir() . '/*.sql.gz') ?: [];
        rsort($files);
        return array_map(fn ($f) => ['name' => basename($f), 'bytes' => (int) filesize($f), 'at' => date('Y-m-d H:i:s', (int) filemtime($f))], array_slice($files, 0, 30));
    }

    // ================================================================== Tugas harian
    /**
     * Pesanan tanpa uang muka yang lewat tanggal ambil + N hari dibatalkan otomatis agar reservasi stok dilepas.
     * Pesanan dengan uang muka tidak dibatalkan (uang harus dikembalikan kasir), hanya dihitung untuk notifikasi.
     * @return array{cancelled:int, overdue_dp:int}
     */
    public static function expireOrders(): array
    {
        $out = ['cancelled' => 0, 'overdue_dp' => 0];
        foreach (db()->query('SELECT id FROM companies WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            $days = Settings::int((int) $cid, 'order_expiry_days');
            if ($days <= 0) {
                continue;
            }
            $limit = date('Y-m-d', clock() - $days * 86400);
            $stmt = db()->prepare("SELECT o.*, (SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
                    WHERE u.company_id = o.company_id AND r.code = 'ho_admin' AND u.is_active = 1 ORDER BY u.id LIMIT 1) AS ho_id
                FROM sales_orders o WHERE o.company_id = ? AND o.status = 'open' AND COALESCE(o.due_date, DATE(o.created_at)) < ?");
            $stmt->execute([$cid, $limit]);
            foreach ($stmt->fetchAll() as $o) {
                if (bccomp((string) $o['dp_amount'], '0', 2) > 0) {
                    $out['overdue_dp']++;
                    continue;
                }
                $ho = $o['ho_id'] ? Auth::profile((int) $o['ho_id']) : null;
                if (!$ho) {
                    continue;
                }
                try {
                    Sales::cancelOrder($ho, Company::findBranch((int) $cid, (int) $o['branch_id']), null, (int) $o['id'],
                        "Otomatis: lewat $days hari dari tanggal ambil tanpa uang muka", 'cash');
                    Audit::log('sales.order_cancelled', (int) $cid, null, 'order', (string) $o['id'], ['order_no' => $o['order_no'], 'auto' => true]);
                    $out['cancelled']++;
                } catch (PosError) {
                }
            }
        }
        return $out;
    }

    /** Bersihkan data sementara: token reset kedaluwarsa, catatan percobaan login, sesi lama, dan log besar. */
    public static function cleanup(): array
    {
        $pdo = db();
        $n = ['resets' => 0, 'attempts' => 0, 'sessions' => 0];
        $n['resets'] = $pdo->exec("DELETE FROM password_resets WHERE expires_at < '" . date('Y-m-d H:i:s', time() - 86400) . "'") ?: 0;
        $n['attempts'] = $pdo->exec("DELETE FROM auth_attempts WHERE created_at < '" . date('Y-m-d H:i:s', time() - 7 * 86400) . "'") ?: 0;
        foreach (glob(self::root() . '/storage/sessions/sess_*') ?: [] as $f) {
            if (filemtime($f) < time() - 2 * 86400 && @unlink($f)) {
                $n['sessions']++;
            }
        }
        Cache::prune();
        // Log di atas 10 MB diputar agar disk tidak penuh.
        foreach (glob(self::root() . '/storage/logs/*.log') ?: [] as $log) {
            if (filesize($log) > 10 * 1048576) {
                @rename($log, $log . '.' . date('Ymd'));
            }
        }
        return $n;
    }
}
