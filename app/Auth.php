<?php
declare(strict_types=1);

final class Auth
{
    /** Sesi berakhir setelah 8 jam tanpa aktivitas (satu shift kerja). */
    private const IDLE_SECONDS = 28800;

    private static ?array $user = null;
    private static bool $loaded = false;

    /** Pengguna yang sedang login, beserta daftar kode peran dan permission. */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        $id = $_SESSION['uid'] ?? null;
        if ($id === null) {
            return null;
        }
        if (time() - (int) ($_SESSION['last_activity'] ?? 0) > self::IDLE_SECONDS) {
            self::logout();
            flash('info', 'Sesi Anda berakhir karena tidak ada aktivitas. Silakan login kembali.');
            return null;
        }

        $stmt = db()->prepare('SELECT u.id, u.company_id, u.name, u.username, u.email, u.is_active, u.must_change_password,
                u.session_version, c.name AS company_name, c.is_active AS company_active
            FROM users u LEFT JOIN companies c ON c.id = u.company_id WHERE u.id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        // Password diganti, akun atau perusahaan dinonaktifkan: sesi lama tidak berlaku lagi.
        if (!$user || !$user['is_active'] || ($user['company_id'] !== null && !$user['company_active'])
            || (int) $user['session_version'] !== (int) ($_SESSION['ver'] ?? 0)) {
            self::logout();
            return null;
        }

        $user = self::withAccess($user);
        // Sesi dicabut dari perangkat lain, atau IP tidak diizinkan untuk pengguna kantor pusat.
        if (!Sessions::touch((int) $user['id'])) {
            self::logout();
            flash('info', 'Sesi ini telah diakhiri dari perangkat lain. Silakan login kembali.');
            return null;
        }
        if (!Sessions::ipAllowed($user['company_id'] !== null ? (int) $user['company_id'] : null, $user['scope'])) {
            self::logout();
            flash('error', 'Akun kantor pusat hanya dapat dipakai dari jaringan yang diizinkan perusahaan.');
            return null;
        }
        if ($user['scope'] === 'branch' && !$user['branches']) {
            self::logout();
            flash('error', 'Cabang Anda sedang nonaktif. Hubungi Admin HO.');
            return null;
        }

        // Cabang aktif: pilihan di sesi bila masih diizinkan. Pengguna cabang selalu berada di salah satu cabangnya.
        $current = (int) ($_SESSION['branch_id'] ?? 0);
        if (!isset($user['branches'][$current])) {
            $current = $user['scope'] === 'branch' ? (int) array_key_first($user['branches']) : 0;
            $_SESSION['branch_id'] = $current ?: null;
        }
        $user['branch'] = $current ? $user['branches'][$current] : null;

        $_SESSION['last_activity'] = time();
        return self::$user = $user;
    }

    /**
     * Profil pengguna tanpa sesi (untuk skrip CLI seperti generator data demo):
     * peran, permission, batas diskon, cakupan, daftar lokasi, dan lokasi aktif.
     */
    public static function profile(int $userId, ?int $branchId = null): ?array
    {
        $stmt = db()->prepare('SELECT u.id, u.company_id, u.name, u.username, u.email, u.is_active, u.must_change_password,
                u.session_version, c.name AS company_name, c.is_active AS company_active
            FROM users u LEFT JOIN companies c ON c.id = u.company_id WHERE u.id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }
        $user = self::withAccess($user);
        $user['branch'] = $branchId !== null && isset($user['branches'][$branchId]) ? $user['branches'][$branchId] : null;
        return $user;
    }

    /** Tambahkan peran, permission, batas diskon, cakupan, dan lokasi yang boleh diakses. */
    private static function withAccess(array $user): array
    {
        $id = (int) $user['id'];
        $stmt = db()->prepare('SELECT r.code, r.name, r.scope, r.discount_limit, rp.permission FROM user_roles ur
            JOIN roles r ON r.id = ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id = r.id
            WHERE ur.user_id = ?');
        $stmt->execute([$id]);
        $user['roles'] = [];
        $user['permissions'] = [];
        $user['discount_limit'] = 0.0;
        $scopes = [];
        foreach ($stmt->fetchAll() as $row) {
            $user['roles'][$row['code']] = $row['name'];
            $user['discount_limit'] = max($user['discount_limit'], (float) $row['discount_limit']);
            $scopes[$row['scope']] = true;
            if ($row['permission'] !== null) {
                $user['permissions'][$row['permission']] = true;
            }
        }
        // Cakupan terluas yang dimiliki: platform > company > branch.
        $user['scope'] = isset($scopes['platform']) ? 'platform' : (isset($scopes['company']) ? 'company' : 'branch');

        // Cabang yang boleh diakses: seluruh cabang aktif perusahaan, atau hanya cabang yang ditugaskan.
        $user['branches'] = [];
        if ($user['company_id'] !== null) {
            if ($user['scope'] === 'branch') {
                $stmt = db()->prepare('SELECT b.id, b.code, b.name, b.type FROM user_branches ub
                    JOIN branches b ON b.id = ub.branch_id
                    WHERE ub.user_id = ? AND b.company_id = ? AND b.is_active = 1 ORDER BY b.name');
                $stmt->execute([$id, $user['company_id']]);
            } else {
                $stmt = db()->prepare('SELECT id, code, name, type FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY name');
                $stmt->execute([$user['company_id']]);
            }
            foreach ($stmt->fetchAll() as $b) {
                $user['branches'][(int) $b['id']] = $b;
            }
        }
        return $user;
    }

    /** Pindah cabang aktif. 0 berarti semua cabang (hanya untuk cakupan perusahaan). */
    public static function switchBranch(int $branchId): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        if ($branchId === 0 ? $user['scope'] === 'branch' : !isset($user['branches'][$branchId])) {
            return false;
        }
        $_SESSION['branch_id'] = $branchId ?: null;
        self::$loaded = false;
        return true;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** Super Admin adalah akun vendor/platform dengan akses penuh. */
    public static function isSuperAdmin(): bool
    {
        return isset(self::user()['roles']['super_admin']);
    }

    /** Izin membuka menu, termasuk kesesuaian jenis lokasi yang sedang dipilih. */
    public static function can(string $permission): bool
    {
        return self::hasPermission($permission) && self::locationAllows($permission);
    }

    /** Peran pengguna memiliki permission ini (tanpa memeriksa jenis lokasi). */
    public static function hasPermission(string $permission): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        if (isset($user['permissions']['*'])) {
            return true;
        }
        // Izin modul (sales.*) mencakup semua item di dalamnya. Izin kelola (.manage) mencakup lihat (.view).
        $module = strtok($permission, '.');
        if (isset($user['permissions'][$permission]) || isset($user['permissions']["$module.*"])) {
            return true;
        }
        return str_ends_with($permission, '.view') && isset($user['permissions'][substr($permission, 0, -5) . '.manage']);
    }

    /**
     * Saat sebuah lokasi dipilih, menu cabang (penjualan) hanya ada di cabang dan menu gudang
     * (pembelian & stok) hanya ada di gudang. Tampilan semua cabang (kantor pusat) tidak dibatasi.
     */
    public static function locationAllows(string $permission): bool
    {
        $user = self::user();
        $parts = explode('.', $permission);
        if ($user === null || $user['branch'] === null || !isset($parts[1])) {
            return true;
        }
        $where = Modules::location($parts[0], $parts[1]);
        return !in_array($where, ['store', 'warehouse'], true) || $where === Company::kind($user['branch']['type']);
    }

    /** @return array|null data pengguna bila username/email dan password cocok */
    public static function attempt(string $login, string $password): ?array
    {
        $login = mb_strtolower(trim($login));
        $column = str_contains($login, '@') ? 'u.email' : 'u.username';
        $stmt = db()->prepare("SELECT u.id, u.company_id, u.password_hash, u.is_active, u.session_version, c.is_active AS company_active
            FROM users u LEFT JOIN companies c ON c.id = u.company_id WHERE $column = ?");
        $stmt->execute([$login]);
        $user = $stmt->fetch();

        if (!$user) {
            // Tetap jalankan verifikasi agar waktu respons tidak membocorkan email yang terdaftar.
            password_verify($password, '$2y$12$cSjMHzeN7tdVSiwt9gUWy.XvCy53l4QOinSV587u4uvVnWlridQWe');
            return null;
        }
        if (!password_verify($password, $user['password_hash']) || !$user['is_active']
            || ($user['company_id'] !== null && !$user['company_active'])) {
            return null;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        return $user;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $intended = $_SESSION['intended'] ?? null;
        $_SESSION = [
            'uid' => (int) $user['id'],
            'ver' => (int) $user['session_version'],
            'last_activity' => time(),
        ];
        if ($intended !== null) {
            $_SESSION['intended'] = $intended;
        }
        db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([now(), $user['id']]);
        Sessions::start((int) $user['id']);
        self::$loaded = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        Sessions::end();
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
        self::$loaded = true;
    }

    /** @return string|null pesan error */
    public static function usernameError(string $username): ?string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,49}$/D', $username)) {
            return 'Username 3–50 karakter: huruf kecil, angka, titik, garis bawah, atau tanda hubung.';
        }
        return null;
    }

    /** Validasi password baru. @return string|null pesan error */
    public static function passwordError(string $password, string $confirm, string $email = ''): ?string
    {
        if (mb_strlen($password) < 10) {
            return 'Password minimal 10 karakter.';
        }
        if (strlen($password) > 72) {
            return 'Password maksimal 72 karakter.';
        }
        if ($email !== '' && mb_strtolower($password) === mb_strtolower($email)) {
            return 'Password tidak boleh sama dengan email.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Password harus berisi huruf dan angka.';
        }
        if ($password !== $confirm) {
            return 'Konfirmasi password tidak sama.';
        }
        return null;
    }
}

/** Link reset password: dipakai oleh halaman lupa password dan oleh Super Admin. */
final class PasswordReset
{
    /** Buat token baru (token lama dihapus) dan kirim link ke email pengguna. */
    public static function send(array $user): bool
    {
        $token = bin2hex(random_bytes(32));
        db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
        db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), now()]);

        $link = url('/app/reset-password?token=' . $token);
        return Mailer::send(
            $user['email'],
            'Reset password Joinner POS',
            "Halo {$user['name']},\n\nKami menerima permintaan untuk mereset password akun Joinner POS Anda.\n\nBuka link berikut untuk membuat password baru (berlaku 60 menit):\n$link\n\nJika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.\n\nJoinner POS",
            self::html($user['name'], $link)
        );
    }

    private static function html(string $name, string $link): string
    {
        $name = e($name);
        $link = e($link);
        return <<<HTML
<!doctype html><html lang="id"><body style="margin:0;background:#F7F8F6;font-family:Arial,Helvetica,sans-serif;color:#0F2433">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#FFFFFF;border:1px solid #DCE3E5;border-radius:12px">
<tr><td style="padding:24px 32px;background:#0F2433;border-radius:12px 12px 0 0;color:#FFFFFF;font-size:20px;font-weight:bold">Joinner <span style="color:#EADFC9">POS</span></td></tr>
<tr><td style="padding:32px">
<p style="margin:0 0 16px;font-size:16px">Halo {$name},</p>
<p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#4B5B6E">Kami menerima permintaan untuk mereset password akun Joinner POS Anda. Klik tombol di bawah untuk membuat password baru. Link berlaku selama 60 menit.</p>
<p style="margin:0 0 24px"><a href="{$link}" style="display:inline-block;padding:12px 24px;background:#0D5962;color:#FFFFFF;text-decoration:none;border-radius:8px;font-weight:bold">Buat Password Baru</a></p>
<p style="margin:0 0 8px;font-size:13px;color:#4B5B6E">Jika tombol tidak berfungsi, salin link ini ke browser:</p>
<p style="margin:0 0 24px;font-size:13px;word-break:break-all"><a href="{$link}" style="color:#0D5962">{$link}</a></p>
<p style="margin:0;font-size:13px;color:#4B5B6E">Jika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.</p>
</td></tr></table></td></tr></table></body></html>
HTML;
    }
}

/** Pembatas percobaan untuk login, lupa password, dan register. */
final class RateLimit
{
    public static function tooMany(string $kind, string $key, int $max, int $windowSeconds): bool
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM auth_attempts WHERE kind = ? AND key_hash = ? AND created_at >= ?');
        $stmt->execute([$kind, self::hash($key), date('Y-m-d H:i:s', time() - $windowSeconds)]);
        return (int) $stmt->fetchColumn() >= $max;
    }

    public static function hit(string $kind, string $key): void
    {
        db()->prepare('INSERT INTO auth_attempts (kind, key_hash, created_at) VALUES (?, ?, ?)')
            ->execute([$kind, self::hash($key), now()]);
        // Bersihkan catatan lama sesekali agar tabel tidak terus membesar.
        if (random_int(1, 50) === 1) {
            db()->prepare('DELETE FROM auth_attempts WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);
        }
    }

    public static function clear(string $kind, string $key): void
    {
        db()->prepare('DELETE FROM auth_attempts WHERE kind = ? AND key_hash = ?')->execute([$kind, self::hash($key)]);
    }

    private static function hash(string $key): string
    {
        return hash_hmac('sha256', $key, (string) config('app_key'));
    }
}

final class Audit
{
    /** Kategori yang boleh dilihat vendor (bukan aktivitas bisnis). */
    public const CATEGORIES = [
        'auth' => 'Akun & login',
        'platform' => 'Platform vendor',
        'company' => 'Admin perusahaan',
    ];

    public const LABELS = [
        'auth.login' => 'Login',
        'auth.logout' => 'Logout',
        'auth.register_super_admin' => 'Daftar Super Admin',
        'auth.password_reset_requested' => 'Minta reset password',
        'auth.password_reset' => 'Reset password',
        'auth.password_changed' => 'Ganti password',
        'auth.2fa_enabled' => 'Login 2 langkah diaktifkan',
        'auth.2fa_disabled' => 'Login 2 langkah dinonaktifkan',
        'auth.2fa_recovery_regenerated' => 'Kode cadangan 2FA dibuat ulang',
        'platform.super_admin_created_cli' => 'Super Admin dibuat (server)',
        'platform.company_created' => 'Perusahaan dibuat',
        'platform.company_activated' => 'Perusahaan diaktifkan',
        'platform.company_deactivated' => 'Perusahaan dinonaktifkan',
        'platform.ho_admin_created' => 'Admin HO dibuat',
        'platform.user_activated' => 'Akun diaktifkan',
        'platform.user_deactivated' => 'Akun dinonaktifkan',
        'platform.password_reset_sent' => 'Link reset dikirim',
        'company.branch_created' => 'Cabang dibuka',
        'company.branch_activated' => 'Cabang diaktifkan',
        'company.branch_deactivated' => 'Cabang dinonaktifkan',
        'company.branch_admin_created' => 'Admin Cabang dibuat',
        'company.warehouse_admin_created' => 'Admin Gudang dibuat',
        'company.demo_data_seeded' => 'Data demo dibuat',
        'company.user_activated' => 'Akun diaktifkan',
        'company.user_deactivated' => 'Akun dinonaktifkan',
        'company.password_reset_sent' => 'Link reset dikirim',
        'company.user_created' => 'Pengguna dibuat',
        'company.user_updated' => 'Pengguna diubah',
        'company.user_password_set' => 'Password sementara diatur',
        'company.role_created' => 'Peran dibuat',
        'company.role_updated' => 'Peran diubah',
        'company.role_deleted' => 'Peran dihapus',
        'company.settings_updated' => 'Pengaturan sistem diubah',
        'company.archive_run' => 'Transaksi lama diarsip',
        'finance.bank_imported' => 'Mutasi bank diimpor',
        'catalog.price_requested' => 'Perubahan harga diajukan',
        'company.portal_enabled' => 'Portal pelanggan diaktifkan',
        'customers.portal_invited' => 'Akses portal pelanggan dibuat',
        'customers.portal_disabled' => 'Akses portal pelanggan dinonaktifkan',
        'portal.login' => 'Pelanggan login portal',
        'portal.activated' => 'Pelanggan mengaktifkan portal',
        'catalog.price_approved' => 'Perubahan harga disetujui',
        'catalog.price_rejected' => 'Perubahan harga ditolak',
        'finance.bank_match' => 'Mutasi bank dicocokkan',
        'finance.bank_ignore' => 'Mutasi bank ditandai',
        'finance.bank_unmatch' => 'Pencocokan mutasi dibatalkan',
        'inventory.adjustment' => 'Koreksi stok',
        'inventory.roll_quarantine' => 'Roll dikarantina',
        'inventory.roll_damaged' => 'Roll ditandai rusak',
        'inventory.roll_release' => 'Roll dilepas',
        'inventory.roll_adjust' => 'Panjang roll dikoreksi',
        'inventory.roll_write_off' => 'Roll di-write-off',
        'inventory.roll_bin' => 'Roll dipindah lokasi simpan',
        'inventory.opname_created' => 'Opname dibuat',
        'inventory.opname_submitted' => 'Opname diajukan',
        'inventory.opname_posted' => 'Opname diposting',
        'inventory.opname_cancelled' => 'Opname dibatalkan',
        'warehouse.grn_posted' => 'Penerimaan barang (GRN)',
        'transfers.created' => 'Transfer dibuat',
        'transfers.approve' => 'Transfer disetujui',
        'transfers.reject' => 'Transfer ditolak',
        'transfers.pick' => 'Transfer di-picking',
        'transfers.dispatch' => 'Transfer dikirim',
        'transfers.receive' => 'Transfer diterima',
        'transfers.close' => 'Selisih transfer disetujui',
        'transfers.cancel' => 'Transfer dibatalkan',
        'purchasing.supplier_created' => 'Supplier dibuat',
        'purchasing.supplier_updated' => 'Supplier diubah',
        'purchasing.pr_created' => 'PR dibuat',
        'purchasing.pr_approved' => 'PR disetujui',
        'purchasing.pr_rejected' => 'PR ditolak',
        'purchasing.po_created' => 'PO dibuat',
        'purchasing.po_approve' => 'PO disetujui',
        'purchasing.po_cancel' => 'PO dibatalkan',
        'customers.created' => 'Pelanggan dibuat',
        'customers.updated' => 'Pelanggan diubah',
        'customers.group_saved' => 'Kelompok pelanggan disimpan',
        'finance.receivable_paid' => 'Pembayaran piutang diterima',
        'finance.supplier_paid' => 'Hutang supplier dibayar',
        'pricing.list_created' => 'Price list dibuat',
        'pricing.list_updated' => 'Price list diubah',
        'pricing.list_toggled' => 'Status price list diubah',
        'pricing.voucher_created' => 'Voucher dibuat',
        'products.created' => 'Produk dibuat',
        'products.updated' => 'Produk diubah',
        'products.price_changed' => 'Harga jual diubah',
        'products.category_created' => 'Kategori dibuat',
        'products.category_updated' => 'Kategori diubah',
        'sales.void' => 'Transaksi di-void',
        'sales.void_requested' => 'Void diajukan ke HO',
        'sales.void_rejected' => 'Permintaan void ditolak',
        'sales.return' => 'Retur penjualan',
        'sales.order_created' => 'Sales order dibuat',
        'sales.order_cancelled' => 'Sales order dibatalkan',
        'sales.order_paid' => 'Pesanan dibayar (QRIS online)',
        'sales.tailor_created' => 'Order jahit dibuat',
        'staff.clock_in' => 'Absen masuk',
        'auth.passkey_added' => 'Passkey ditambahkan',
        'reports.custom_saved' => 'Laporan kustom disimpan',
        'reports.custom_sent' => 'Laporan kustom dikirim',
        'reports.custom_deleted' => 'Laporan kustom dihapus',
        'auth.passkey_removed' => 'Passkey dihapus',
        'staff.clock_out' => 'Absen pulang',
        'staff.attendance_corrected' => 'Absensi dikoreksi',
        'sales.tailor_status' => 'Status order jahit diubah',
        'company.marketplace_added' => 'Toko marketplace dihubungkan',
        'company.marketplace_removed' => 'Koneksi marketplace dihapus',
        'company.approvals_updated' => 'Approval Settings diubah',
        'company.targets_updated' => 'Target penjualan diubah',
        'company.demo_transactions_seeded' => 'Transaksi demo dibuat',
        'reports.exported' => 'Laporan diekspor',
        'sales.offline_synced' => 'Transaksi offline tersinkron',
        'sales.offline_conflict' => 'Konflik transaksi offline',
        'sales.offline_resolved' => 'Konflik offline diselesaikan',
        'sales.orders_imported' => 'Pesanan marketplace diimpor',
        'purchasing.return_created' => 'Retur pembelian dibuat',
        'sales.receipt_emailed' => 'Struk dikirim via email',
        'finance.expense_created' => 'Biaya dicatat',
        'finance.expense_voided' => 'Biaya dibatalkan',
        'platform.backup_offsite' => 'Backup dikirim ke offsite', 'customers.points_adjusted' => 'Poin pelanggan disesuaikan', 'customers.loyalty_updated' => 'Pengaturan loyalitas diubah', 'pricing.promo_saved' => 'Promo otomatis disimpan', 'pricing.promo_toggled' => 'Status promo diubah', 'reports.staff_targets_updated' => 'Target staf diubah', 'reports.commission_updated' => 'Aturan komisi diubah', 'finance.deposit_created' => 'Setoran bank dicatat', 'finance.deposit_verified' => 'Setoran bank diverifikasi', 'finance.deposit_voided' => 'Setoran bank dibatalkan', 'inventory.remnant_settings' => 'Pengaturan kain sisa diubah', 'finance.statement_sent' => 'Rekening koran dikirim', 'finance.reminder_settings' => 'Pengaturan pengingat piutang diubah', 'admin.whatsapp_updated' => 'Pengaturan WhatsApp diubah', 'sales.order_ready' => 'Pesanan ditandai siap diambil', 'customers.merged' => 'Pelanggan digabung', 'products.variants_merged' => 'Varian digabung', 'finance.tax_settings' => 'Pengaturan PPN diubah', 'finance.tax_invoices_created' => 'Faktur pajak dibuat', 'finance.tax_exported' => 'Faktur pajak diekspor', 'finance.tax_nsfp' => 'NSFP faktur dicatat', 'purchasing.auto_pr_settings' => 'Pengaturan PR otomatis diubah', 'purchasing.consignment_settled' => 'Tagihan konsinyasi dibuat', 'auth.sessions_revoked' => 'Sesi perangkat lain diakhiri', 'company.ip_allowlist_updated' => 'Pembatasan IP kantor pusat diubah', 'auth.login_ip_blocked' => 'Login diblokir (IP tidak diizinkan)', 'platform.log_rotated' => 'Log error diputar', 'reports.digest_settings' => 'Pengaturan ringkasan harian diubah', 'admin.catalog_updated' => 'Pengaturan katalog publik diubah', 'platform.restore_checked' => 'Uji pulih backup', 'sales.exchange_cashed' => 'Kredit tukar dicairkan', 'customers.credit_topup' => 'Saldo pelanggan diisi', 'customers.price_set' => 'Harga khusus pelanggan disimpan', 'customers.price_removed' => 'Harga khusus pelanggan dihapus', 'finance.pph_settings' => 'Pengaturan PPh final diubah', 'finance.pph_paid' => 'Setoran PPh final dicatat', 'admin.data_imported' => 'Data diimpor', 'finance.closing_submitted' => 'Laporan tutup harian dikirim',
        'platform.backup_created' => 'Backup database dibuat',
        'platform.backup_downloaded' => 'Backup database diunduh',
        'warehouse.bins_updated' => 'Lokasi rak diubah',
        'company.accounts_updated' => 'Pemetaan akun diubah',
        'company.api_key_created' => 'Kunci API dibuat',
        'company.api_key_revoked' => 'Kunci API dicabut',
    ];

    /** Kategori Audit Trail perusahaan (awalan action => label). */
    public const COMPANY_CATEGORIES = [
        'auth' => 'Login & akun',
        'company' => 'Administrasi',
        'sales' => 'Penjualan',
        'products' => 'Produk & harga',
        'inventory' => 'Inventory',
        'warehouse' => 'Warehouse',
        'transfers' => 'Transfer',
        'purchasing' => 'Purchasing',
        'customers' => 'Pelanggan',
        'finance' => 'Keuangan',
        'pricing' => 'Pricing',
        'reports' => 'Laporan',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    public static function log(string $action, int|string|null $companyId = null, ?int $userId = null, ?string $entityType = null, ?string $entityId = null, array $meta = []): void
    {
        $companyId = $companyId === null ? null : (int) $companyId;
        try {
            db()->prepare('INSERT INTO audit_logs (company_id, user_id, action, entity_type, entity_id, ip_hash, user_agent, meta, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $companyId, $userId, $action, $entityType, $entityId, ip_hash(),
                    mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                    $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null, now(),
                ]);
        } catch (PDOException $ex) {
            error_log('Audit log gagal: ' . $ex->getMessage());
        }
        // Notifikasi untuk pihak yang perlu bertindak; kegagalan tidak boleh menggagalkan aksi utama.
        try {
            if (class_exists('Notifications', false)) {
                Notifications::fromAudit($action, $companyId, $userId, $entityType, $entityId, $meta);
            }
        } catch (Throwable $ex) {
            error_log('Notifikasi gagal: ' . $ex->getMessage());
        }
    }
}
