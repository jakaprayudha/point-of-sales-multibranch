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
            $add('Terjadwal', ['backup' => 'Backup database', 'offsite' => 'Backup offsite', 'restore' => 'Uji pulih backup'][$r['task']] ?? 'Cron harian', $r['status'] === 'ok' && $age < 30 ? true : ($r['status'] === 'ok' ? null : false),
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
        // Tabel sementara uji pulih (zz_rc_) tidak ikut di-backup.
        $tables = array_values(array_filter($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN), fn ($t) => !str_starts_with($t, 'zz_rc_')));
        $rows = 0;
        $counts = [];
        foreach ($tables as $t) {
            $counts[$t] = 0;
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
                $counts[$t]++;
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
        gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n-- rows: " . json_encode($counts) . "\n");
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

    // ================================================================== Log & retensi data

    public static function logFile(): string
    {
        return (string) (ini_get('error_log') ?: self::root() . '/storage/logs/php-error.log');
    }

    /**
     * Entri terakhir log error PHP (terbaru di atas) dan ringkasan per jenis pesan.
     * Baris lanjutan (stack trace) digabung ke entri sebelumnya. @return array{entries:list<array>, groups:list<array>, bytes:int}
     */
    public static function logTail(int $max = 100): array
    {
        $file = self::logFile();
        if (!is_file($file)) {
            return ['entries' => [], 'groups' => [], 'bytes' => 0];
        }
        $size = (int) filesize($file);
        $fh = fopen($file, 'rb');
        fseek($fh, max(0, $size - 512 * 1024));
        $chunk = (string) stream_get_contents($fh);
        fclose($fh);
        $entries = [];
        foreach (preg_split('/\r?\n/', $chunk) as $line) {
            if (preg_match('/^\[([^\]]+)\] (PHP [A-Za-z ]+?|[A-Za-z]+):\s+(.*)$/', $line, $m)) {
                $entries[] = ['at' => $m[1], 'level' => trim(str_replace('PHP ', '', $m[2])), 'message' => $m[3], 'trace' => []];
            } elseif ($entries && trim($line) !== '') {
                $entries[count($entries) - 1]['trace'][] = $line;
            }
        }
        $groups = [];
        foreach ($entries as $e) {
            // Kelompokkan berdasarkan pesan tanpa angka/ID agar pola yang sama terhitung bersama.
            $k = $e['level'] . '|' . preg_replace('/\d+/', '#', mb_substr($e['message'], 0, 160));
            $groups[$k] ??= ['level' => $e['level'], 'message' => mb_substr($e['message'], 0, 200), 'count' => 0, 'last' => $e['at']];
            $groups[$k]['count']++;
            $groups[$k]['last'] = $e['at'];
        }
        usort($groups, fn ($a, $b) => $b['count'] <=> $a['count']);
        return ['entries' => array_slice(array_reverse($entries), 0, $max), 'groups' => array_slice($groups, 0, 15), 'bytes' => $size];
    }

    /** Putar log: file sekarang diganti nama dengan tanggal, log baru dimulai kosong. */
    public static function rotateLog(): ?string
    {
        $file = self::logFile();
        if (!is_file($file) || filesize($file) === 0) {
            return null;
        }
        $to = $file . '.' . date('Ymd-His');
        return rename($file, $to) ? basename($to) : null;
    }

    public static function archiveDir(): string
    {
        return self::backupDir() . '/archive';
    }

    /**
     * Retensi data (cron harian): audit log lebih tua dari retention.audit_days diarsipkan ke CSV.gz lalu dihapus;
     * notifikasi yang sudah dibaca, riwayat WhatsApp, sesi login, dan percobaan pengingat lama dihapus.
     * @return array<string,int> jumlah baris per jenis
     */
    public static function retention(): array
    {
        $days = fn (string $k, int $def) => max(30, (int) config("retention.$k", $def));
        $cut = fn (int $d) => date('Y-m-d H:i:s', clock() - $d * 86400);
        $pdo = db();
        $out = ['audit' => 0, 'notifications' => 0, 'whatsapp' => 0, 'sessions' => 0];
        $auditCut = $cut($days('audit_days', 730));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs WHERE created_at < ?');
        $stmt->execute([$auditCut]);
        if ((int) $stmt->fetchColumn() > 0) {
            $dir = self::archiveDir();
            if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
                throw new RuntimeException("Folder arsip $dir tidak dapat dibuat.");
            }
            $file = $dir . '/audit-sebelum-' . substr($auditCut, 0, 10) . '-' . date('His') . '.csv.gz';
            $gz = gzopen($file, 'wb6');
            gzwrite($gz, "id,company_id,user_id,action,entity_type,entity_id,meta,created_at\n");
            $lastId = 0;
            do {
                $s = $pdo->prepare('SELECT id, company_id, user_id, action, entity_type, entity_id, meta, created_at FROM audit_logs WHERE created_at < ? AND id > ? ORDER BY id LIMIT 2000');
                $s->execute([$auditCut, $lastId]);
                $rows = $s->fetchAll(PDO::FETCH_NUM);
                foreach ($rows as $r) {
                    $fh = fopen('php://temp', 'w+');
                    fputcsv($fh, $r, ',', '"', '');
                    rewind($fh);
                    gzwrite($gz, (string) stream_get_contents($fh));
                    fclose($fh);
                    $lastId = (int) $r[0];
                }
                if ($rows) {
                    $ids = array_column($rows, 0);
                    $pdo->prepare('DELETE FROM audit_logs WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute($ids);
                    $out['audit'] += count($ids);
                }
            } while (count($rows) === 2000);
            gzclose($gz);
            @chmod($file, 0640);
        }
        $out['notifications'] = $pdo->exec("DELETE FROM notifications WHERE read_at IS NOT NULL AND created_at < '" . $cut($days('notifications_days', 180)) . "'") ?: 0;
        $out['whatsapp'] = $pdo->exec("DELETE FROM whatsapp_messages WHERE status IN ('sent', 'failed') AND created_at < '" . $cut($days('whatsapp_days', 180)) . "'") ?: 0;
        $out['sessions'] = $pdo->exec("DELETE FROM user_sessions WHERE (revoked_at IS NOT NULL OR last_seen_at < '" . $cut(30) . "') AND created_at < '" . $cut($days('sessions_days', 90)) . "'") ?: 0;
        return $out;
    }

    public static function archives(): array
    {
        $out = [];
        foreach (glob(self::archiveDir() . '/*.csv.gz') ?: [] as $f) {
            $out[] = ['name' => basename($f), 'bytes' => (int) filesize($f), 'at' => date('Y-m-d H:i:s', (int) filemtime($f))];
        }
        usort($out, fn ($a, $b) => strcmp($b['name'], $a['name']));
        return $out;
    }

    // ================================================================== Uji pulih backup

    /**
     * Pulihkan file backup ke tabel sementara zz_rc_* di database ini (tanpa constraint), cocokkan jumlah baris
     * setiap tabel dengan catatan di file, lalu hapus tabel sementara. Tidak menyentuh data asli.
     * @return array{ok:bool, tables:int, rows:int, mismatch:list<string>, file:string}
     */
    public static function verifyBackup(?string $file = null): array
    {
        $file ??= ($b = self::backups()[0] ?? null) ? self::backupDir() . '/' . $b['name'] : null;
        if (!$file || !is_file($file)) {
            throw new RuntimeException('Belum ada file backup untuk diuji.');
        }
        $pdo = db();
        $gz = gzopen($file, 'rb') ?: throw new RuntimeException('File backup tidak dapat dibuka.');
        $made = [];
        $expected = null;
        $buf = '';
        $rename = fn (string $sql) => preg_replace('/^(DROP TABLE IF EXISTS|CREATE TABLE|INSERT INTO) `([^`]+)`/', '$1 `zz_rc_$2`', $sql);
        try {
            while (($line = gzgets($gz)) !== false) {
                if (str_starts_with($line, '-- rows: ')) {
                    $expected = json_decode(substr($line, 9), true);
                    continue;
                }
                if ($buf === '' && (str_starts_with($line, '--') || trim($line) === '')) {
                    continue;
                }
                $buf .= $line;
                if (!str_ends_with(rtrim($line, "\r\n"), ';')) {
                    continue;
                }
                $sql = trim($buf);
                $buf = '';
                if (str_starts_with($sql, 'SET ')) {
                    continue;
                }
                if (preg_match('/^CREATE TABLE `([^`]+)`/', $sql, $m)) {
                    $made[] = 'zz_rc_' . $m[1];
                    // Nama constraint unik per database: foreign key tidak dibuat di salinan uji.
                    $lines = array_values(array_filter(explode("\n", $sql), fn ($l) => !preg_match('/^\s*CONSTRAINT `/', $l)));
                    foreach ($lines as $i => $l) {
                        if (isset($lines[$i + 1]) && str_starts_with(ltrim($lines[$i + 1]), ')')) {
                            $lines[$i] = rtrim($l, ',');
                        }
                    }
                    $sql = implode("\n", $lines);
                }
                $pdo->exec($rename($sql));
            }
            gzclose($gz);
            if (!is_array($expected)) {
                throw new RuntimeException('File backup tidak memuat catatan jumlah baris (backup lama); buat backup baru lalu uji lagi.');
            }
            $mismatch = [];
            $total = 0;
            foreach ($expected as $t => $n) {
                $got = in_array("zz_rc_$t", $made, true) ? (int) $pdo->query("SELECT COUNT(*) FROM `zz_rc_$t`")->fetchColumn() : -1;
                $total += max(0, $got);
                if ($got !== (int) $n) {
                    $mismatch[] = "$t: $got dari $n";
                }
            }
            return ['ok' => !$mismatch, 'tables' => count($expected), 'rows' => $total, 'mismatch' => $mismatch, 'file' => basename($file)];
        } finally {
            foreach ($made as $t) {
                $pdo->exec("DROP TABLE IF EXISTS `$t`");
            }
        }
    }

    /** Cron: uji pulih backup terbaru seminggu sekali (atau dipaksa). */
    public static function weeklyRestoreCheck(bool $force = false): ?array
    {
        if (!$force) {
            foreach (self::runs() as $r) {
                if ($r['task'] === 'restore' && strtotime($r['last_run_at']) > time() - 6 * 86400) {
                    return null;
                }
            }
        }
        $start = microtime(true);
        try {
            $r = self::verifyBackup();
            self::record('restore', $r['ok'] ? 'ok' : 'error', $r['file'] . ' · ' . $r['tables'] . ' tabel · ' . number_format($r['rows'], 0, ',', '.') . ' baris'
                . ($r['ok'] ? ' cocok' : ' · TIDAK COCOK: ' . implode('; ', array_slice($r['mismatch'], 0, 5))), $start);
            return $r;
        } catch (Throwable $ex) {
            self::record('restore', 'error', $ex->getMessage(), $start);
            throw $ex;
        }
    }
}

