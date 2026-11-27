<?php
declare(strict_types=1);

/**
 * Cache file sederhana (storage/cache) untuk hasil hitung yang berat dan boleh sedikit tertunda,
 * misalnya KPI Dashboard HO. Tidak membutuhkan Redis/Memcached di shared hosting.
 */
final class Cache
{
    private static function dir(): string
    {
        $d = dirname(__DIR__) . '/storage/cache';
        if (!is_dir($d)) {
            @mkdir($d, 0750, true);
        }
        return $d;
    }

    private static function file(string $key): string
    {
        // DSN ikut dalam kunci: instalasi/database lain (mis. database uji) tidak pernah berbagi cache.
        return self::dir() . '/' . hash('sha256', $key . '|' . (string) config('db.dsn') . '|' . (string) config('app_key')) . '.cache';
    }

    /** Ambil dari cache atau hitung. @return array{0:mixed, 1:int} [nilai, waktu dibuat] */
    public static function remember(string $key, int $ttl, callable $fn, bool $fresh = false): array
    {
        $f = self::file($key);
        if (!$fresh && is_file($f) && filemtime($f) > time() - $ttl) {
            $data = @unserialize((string) file_get_contents($f), ['allowed_classes' => false]);
            if (is_array($data) && array_key_exists('v', $data)) {
                return [$data['v'], (int) $data['t']];
            }
        }
        $value = $fn();
        $t = time();
        if (is_dir(self::dir()) && is_writable(self::dir())) {
            @file_put_contents($f . '.tmp', serialize(['v' => $value, 't' => $t]), LOCK_EX);
            @rename($f . '.tmp', $f);
        }
        return [$value, $t];
    }

    /** Hapus file cache kedaluwarsa (dipanggil cron). */
    public static function prune(int $maxAge = 86400): int
    {
        $n = 0;
        foreach (glob(self::dir() . '/*.cache') ?: [] as $f) {
            if (filemtime($f) < time() - $maxAge && @unlink($f)) {
                $n++;
            }
        }
        return $n;
    }
}
