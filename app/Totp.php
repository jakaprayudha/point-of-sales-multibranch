<?php
declare(strict_types=1);

/**
 * Login 2 langkah dengan TOTP (RFC 6238: HMAC-SHA1, 30 detik, 6 digit), kompatibel dengan
 * Google Authenticator, Microsoft Authenticator, Authy, dan sejenisnya.
 * Secret disimpan terenkripsi (AES-256-GCM, kunci turunan app_key); kode cadangan disimpan sebagai hash.
 */
final class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    private static function decode(string $b32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(rtrim($b32, '='))) as $c) {
            $i = strpos(self::B32, $c);
            if ($i === false) {
                return '';
            }
            $bits .= str_pad(decbin($i), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    public static function code(string $secret, ?int $time = null): string
    {
        $counter = intdiv($time ?? time(), 30);
        $hash = hash_hmac('sha1', pack('N2', 0, $counter), self::decode($secret), true);
        $o = ord($hash[19]) & 0x0F;
        $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Kode cocok dalam jendela ±1 langkah (toleransi jam ponsel ±30 detik). */
    public static function verify(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/D', $code)) {
            return false;
        }
        foreach ([-1, 0, 1] as $w) {
            if (hash_equals(self::code($secret, time() + $w * 30), $code)) {
                return true;
            }
        }
        return false;
    }

    public static function uri(string $secret, string $account, string $issuer = 'Joinner POS'): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&digits=6&period=30';
    }

    private static function key(): string
    {
        return hash('sha256', 'totp|' . (string) config('app_key'), true);
    }

    public static function encrypt(string $secret): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt($secret, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(?string $stored): ?string
    {
        if (!$stored) {
            return null;
        }
        $raw = base64_decode($stored, true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }
        $pt = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $pt === false ? null : $pt;
    }

    /** 8 kode cadangan sekali pakai: [teks untuk ditampilkan, hash untuk disimpan]. */
    public static function recoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = strtolower(bin2hex(random_bytes(3)) . '-' . bin2hex(random_bytes(3)));
        }
        return [$plain, array_map(fn ($c) => password_hash($c, PASSWORD_DEFAULT), $plain)];
    }

    /** Pakai kode cadangan (dihapus setelah dipakai). */
    public static function useRecovery(int $userId, string $code): bool
    {
        $stmt = db()->prepare('SELECT totp_recovery FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $hashes = json_decode((string) $stmt->fetchColumn(), true) ?: [];
        $code = strtolower(trim($code));
        foreach ($hashes as $i => $h) {
            if (password_verify($code, $h)) {
                unset($hashes[$i]);
                db()->prepare('UPDATE users SET totp_recovery = ? WHERE id = ?')->execute([json_encode(array_values($hashes)), $userId]);
                return true;
            }
        }
        return false;
    }

    /** Kode cocok untuk pengguna (TOTP atau kode cadangan). */
    public static function check(int $userId, string $code): bool
    {
        $stmt = db()->prepare('SELECT totp_secret FROM users WHERE id = ? AND totp_enabled_at IS NOT NULL');
        $stmt->execute([$userId]);
        $secret = self::decrypt((string) $stmt->fetchColumn());
        if ($secret && self::verify($secret, $code)) {
            return true;
        }
        return str_contains($code, '-') && self::useRecovery($userId, $code);
    }

    public static function enabled(int $userId): bool
    {
        $stmt = db()->prepare('SELECT totp_enabled_at IS NOT NULL FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        return (bool) $stmt->fetchColumn();
    }
}
