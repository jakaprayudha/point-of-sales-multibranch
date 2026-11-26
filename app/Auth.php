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

        $stmt = db()->prepare('SELECT u.id, u.company_id, u.name, u.email, u.is_active, u.session_version, c.name AS company_name
            FROM users u JOIN companies c ON c.id = u.company_id WHERE u.id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch();

        // Password diganti atau akun dinonaktifkan: sesi lama tidak berlaku lagi.
        if (!$user || !$user['is_active'] || (int) $user['session_version'] !== (int) ($_SESSION['ver'] ?? 0)) {
            self::logout();
            return null;
        }

        $stmt = db()->prepare('SELECT r.code, r.name, rp.permission FROM user_roles ur
            JOIN roles r ON r.id = ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id = r.id
            WHERE ur.user_id = ?');
        $stmt->execute([$id]);
        $user['roles'] = [];
        $user['permissions'] = [];
        foreach ($stmt->fetchAll() as $row) {
            $user['roles'][$row['code']] = $row['name'];
            if ($row['permission'] !== null) {
                $user['permissions'][$row['permission']] = true;
            }
        }

        $_SESSION['last_activity'] = time();
        return self::$user = $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        if (isset($user['permissions']['*'])) {
            return true;
        }
        // Izin modul (sales.*) mencakup semua item di dalamnya.
        $module = strtok($permission, '.');
        return isset($user['permissions'][$permission]) || isset($user['permissions']["$module.*"]);
    }

    /** @return array|null data pengguna bila email dan password cocok */
    public static function attempt(string $email, string $password): ?array
    {
        $stmt = db()->prepare('SELECT id, company_id, password_hash, is_active, session_version FROM users WHERE email = ?');
        $stmt->execute([mb_strtolower($email)]);
        $user = $stmt->fetch();

        if (!$user) {
            // Tetap jalankan verifikasi agar waktu respons tidak membocorkan email yang terdaftar.
            password_verify($password, '$2y$12$cSjMHzeN7tdVSiwt9gUWy.XvCy53l4QOinSV587u4uvVnWlridQWe');
            return null;
        }
        if (!password_verify($password, $user['password_hash']) || !$user['is_active']) {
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
        self::$loaded = false;
        self::$user = null;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
        self::$loaded = true;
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
    public static function log(string $action, ?int $companyId = null, ?int $userId = null, ?string $entityType = null, ?string $entityId = null, array $meta = []): void
    {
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
    }
}
