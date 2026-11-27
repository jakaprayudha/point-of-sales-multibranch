<?php
declare(strict_types=1);

/**
 * Sesi login per perangkat: dicatat saat login, diperbarui saat aktif, bisa dicabut (keluarkan perangkat lain).
 * Pembatasan IP untuk pengguna kantor pusat (security_ip_allowlist: IP atau CIDR IPv4, dipisah koma/baris).
 * IP disimpan tersamar (203.0.113.x) hanya untuk tampilan.
 */
final class Sessions
{
    private const IDLE = 28800;

    public static function mask(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.x', $ip);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return implode(':', array_slice(explode(':', $ip), 0, 4)) . ':…';
        }
        return '—';
    }

    /** Ringkas user agent: "Chrome · macOS". */
    public static function device(?string $ua): string
    {
        $ua = (string) $ua;
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Safari/') => 'Safari', default => 'Peramban',
        };
        $o = match (true) {
            str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS', str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => 'perangkat lain',
        };
        return "$b · $o";
    }

    public static function start(int $userId): void
    {
        $sid = bin2hex(random_bytes(16));
        $_SESSION['sid'] = $sid;
        db()->prepare('INSERT INTO user_sessions (user_id, token_hash, ip_masked, user_agent, created_at, last_seen_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, hash('sha256', $sid), self::mask((string) ($_SERVER['REMOTE_ADDR'] ?? '')), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160) ?: null, now(), now()]);
    }

    /** Sesi masih berlaku? Memperbarui last_seen paling sering 1 menit sekali. Sesi lama tanpa sid dibuatkan catatan. */
    public static function touch(int $userId): bool
    {
        $sid = $_SESSION['sid'] ?? null;
        if (!is_string($sid)) {
            self::start($userId);
            return true;
        }
        $stmt = db()->prepare('SELECT id, user_id, revoked_at, last_seen_at FROM user_sessions WHERE token_hash = ?');
        $stmt->execute([hash('sha256', $sid)]);
        $s = $stmt->fetch();
        if (!$s || (int) $s['user_id'] !== $userId || $s['revoked_at'] !== null) {
            return false;
        }
        if (time() - strtotime($s['last_seen_at']) > 60) {
            db()->prepare('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?')->execute([now(), $s['id']]);
        }
        return true;
    }

    public static function end(): void
    {
        if (is_string($_SESSION['sid'] ?? null)) {
            db()->prepare('UPDATE user_sessions SET revoked_at = ? WHERE token_hash = ? AND revoked_at IS NULL')->execute([now(), hash('sha256', $_SESSION['sid'])]);
        }
    }

    public static function active(int $userId): array
    {
        $stmt = db()->prepare('SELECT * FROM user_sessions WHERE user_id = ? AND revoked_at IS NULL AND last_seen_at >= ? ORDER BY last_seen_at DESC LIMIT 20');
        $stmt->execute([$userId, date('Y-m-d H:i:s', time() - self::IDLE)]);
        $cur = is_string($_SESSION['sid'] ?? null) ? hash('sha256', $_SESSION['sid']) : '';
        return array_map(fn ($s) => $s + ['current' => hash_equals($s['token_hash'], $cur), 'device' => self::device($s['user_agent'])], $stmt->fetchAll());
    }

    /** Cabut satu sesi (bukan sesi saat ini) atau semua sesi lain. @return int jumlah dicabut */
    public static function revoke(int $userId, ?int $sessionId): int
    {
        $cur = is_string($_SESSION['sid'] ?? null) ? hash('sha256', $_SESSION['sid']) : '';
        $sql = 'UPDATE user_sessions SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL AND token_hash <> ?' . ($sessionId ? ' AND id = ?' : '');
        $u = db()->prepare($sql);
        $u->execute(array_merge([now(), $userId, $cur], $sessionId ? [$sessionId] : []));
        return $u->rowCount();
    }

    // ------------------------------------------------------------------ Pembatasan IP kantor pusat

    public static function allowlist(int $companyId): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', Settings::get($companyId, 'security_ip_allowlist')) ?: [])));
    }

    public static function ipMatches(string $ip, string $rule): bool
    {
        if (!str_contains($rule, '/')) {
            return $ip === $rule;
        }
        [$net, $bits] = explode('/', $rule, 2);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || !ctype_digit($bits) || (int) $bits > 32) {
            return false;
        }
        $mask = (int) $bits === 0 ? 0 : (~0 << (32 - (int) $bits)) & 0xFFFFFFFF;
        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    /** Pengguna kantor pusat hanya dari IP yang diizinkan (bila daftar diisi). Super Admin dan pengguna cabang tidak dibatasi. */
    public static function ipAllowed(?int $companyId, string $scope, ?string $ip = null): bool
    {
        if ($companyId === null || $scope !== 'company') {
            return true;
        }
        $rules = self::allowlist($companyId);
        $ip ??= (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!$rules) {
            return true;
        }
        foreach ($rules as $r) {
            if (self::ipMatches($ip, $r)) {
                return true;
            }
        }
        return false;
    }

    public static function validateAllowlist(string $raw): ?string
    {
        foreach (array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: [])) as $r) {
            $ok = str_contains($r, '/') ? self::ipMatches(explode('/', $r)[0], $r) : (bool) filter_var($r, FILTER_VALIDATE_IP);
            if (!$ok) {
                return "Format tidak dikenal: $r (contoh 203.0.113.10 atau 203.0.113.0/24).";
            }
        }
        return null;
    }
}
