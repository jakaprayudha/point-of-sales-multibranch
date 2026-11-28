<?php
declare(strict_types=1);

/**
 * Layar pelanggan di kasir: menampilkan keranjang, total, QRIS, dan kembalian ke pelanggan.
 * Monitor kedua di PC yang sama menerima data lewat BroadcastChannel (tetap jalan offline); tablet terpisah
 * membuka /layar/{token} yang membaca keadaan terakhir dari server (relay, berlaku 12 jam).
 * Token rahasia per sesi kasir; isi layar hanya data transaksi yang sedang berjalan.
 */
final class CustomerDisplay
{
    public const TTL = 12 * 3600;

    public static function token(): string
    {
        if (empty($_SESSION['display_token']) || !preg_match('/^[A-Za-z0-9_-]{32}$/D', (string) $_SESSION['display_token'])) {
            $_SESSION['display_token'] = substr(rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '='), 0, 32);
        }
        return $_SESSION['display_token'];
    }

    private static function file(string $token): string
    {
        $dir = dirname(__DIR__) . '/storage/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/display-' . hash('sha256', $token) . '.json';
    }

    /** Bersihkan dan simpan keadaan layar dari POS. */
    public static function save(string $token, array $user, array $in): void
    {
        $str = fn ($v, int $n) => mb_substr((string) $v, 0, $n);
        $int = fn ($v) => (int) round((float) $v);
        $lines = [];
        foreach (array_slice(is_array($in['lines'] ?? null) ? $in['lines'] : [], 0, 60) as $l) {
            $lines[] = ['label' => $str($l['label'] ?? '', 120), 'text' => $str($l['text'] ?? '', 120), 'total' => $int($l['total'] ?? 0)];
        }
        $state = [
            'phase' => in_array($in['phase'] ?? '', ['idle', 'cart', 'qris', 'done'], true) ? $in['phase'] : 'cart',
            'lines' => $lines, 'subtotal' => $int($in['subtotal'] ?? 0), 'discount' => $int($in['discount'] ?? 0), 'total' => $int($in['total'] ?? 0),
            'paid' => $int($in['paid'] ?? 0), 'change' => $int($in['change'] ?? 0), 'customer' => $str($in['customer'] ?? '', 120),
            'qr' => $str($in['qr'] ?? '', 1000), 'amount' => $int($in['amount'] ?? 0), 'seq' => $int($in['seq'] ?? 0),
            'store' => $str($user['branch']['name'] ?? '', 120), 'at' => time(),
        ];
        file_put_contents(self::file($token), json_encode($state, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public static function load(string $token): ?array
    {
        $f = self::file($token);
        if (!is_file($f) || filemtime($f) < time() - self::TTL) {
            return null;
        }
        $d = json_decode((string) file_get_contents($f), true);
        return is_array($d) ? $d : null;
    }
}
