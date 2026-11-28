<?php
declare(strict_types=1);

/**
 * Pemantauan: pemeriksaan ringan yang dipakai
 *  - endpoint /health?token=… (config "monitor_token") untuk pemantau uptime luar (UptimeRobot, Better Stack, cron-job.org):
 *    HTTP 200 bila sehat, 503 bila ada yang gagal. Pemantau luar inilah yang memberi tahu bila server atau cron mati.
 *  - cron: peringatan email + notifikasi ke Super Admin bila backup, uji pulih, backup offsite, atau cron itu sendiri
 *    gagal/terlambat (sekali per masalah per hari).
 */
final class Monitor
{
    /** @return list<array{key:string, ok:bool, label:string, detail:string}> */
    public static function checks(): array
    {
        $out = [];
        $add = function (string $key, bool $ok, string $label, string $detail) use (&$out): void {
            $out[] = compact('key', 'ok', 'label', 'detail');
        };
        try {
            db()->query('SELECT 1')->fetchColumn();
            $add('db', true, 'Database', 'terhubung');
        } catch (Throwable $ex) {
            $add('db', false, 'Database', 'tidak terhubung');
            return $out;
        }
        $runs = [];
        foreach (System::runs() as $r) {
            $runs[$r['task']] = $r;
        }
        $age = fn (string $task) => isset($runs[$task]) ? (clock() - strtotime($runs[$task]['last_run_at'])) / 3600 : null;
        $state = function (string $task, string $label, float $maxHours, bool $required) use ($runs, $age, $add): void {
            $h = $age($task);
            if ($h === null) {
                if ($required) {
                    $add($task, false, $label, 'belum pernah berjalan');
                }
                return;
            }
            $ok = $runs[$task]['status'] === 'ok' && $h <= $maxHours;
            $add($task, $ok, $label, ($runs[$task]['status'] === 'ok' ? 'terakhir ' : 'GAGAL ') . round($h, 1) . ' jam lalu' . ($runs[$task]['status'] === 'ok' ? '' : ': ' . mb_substr((string) $runs[$task]['message'], 0, 120)));
        };
        $state('cron', 'Cron', 2, true);
        $state('backup', 'Backup database', 26, true);
        $state('restore', 'Uji pulih backup', 8 * 24, false);
        if (Offsite::configured() || isset($runs['offsite'])) {
            $state('offsite', 'Backup offsite', 26, true);
        }
        $free = @disk_free_space(System::root() . '/storage');
        if ($free !== false) {
            $add('disk', $free > 1024 ** 3, 'Ruang disk', number_format($free / 1024 ** 3, 1) . ' GB bebas');
        }
        return $out;
    }

    public static function healthy(array $checks): bool
    {
        foreach ($checks as $c) {
            if (!$c['ok']) {
                return false;
            }
        }
        return true;
    }

    /** Dipanggil cron: kabari Super Admin untuk pemeriksaan yang gagal (selain cron itu sendiri yang sedang berjalan). */
    public static function alert(): int
    {
        $bad = array_filter(self::checks(), fn ($c) => !$c['ok'] && $c['key'] !== 'cron');
        if (!$bad) {
            return 0;
        }
        $admins = db()->query("SELECT DISTINCT u.id, u.email FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.company_id IS NULL AND u.is_active = 1 AND r.code = 'super_admin'")->fetchAll();
        $n = 0;
        $dir = System::root() . '/storage/cache';
        foreach ($bad as $c) {
            // Sekali per masalah per hari (penanda file; Super Admin tidak punya perusahaan untuk tabel notifikasi).
            $flag = $dir . '/monitor-' . $c['key'] . '-' . date('Ymd', clock()) . '.flag';
            if (is_file($flag)) {
                continue;
            }
            @touch($flag);
            foreach ($admins as $a) {
                Mailer::send((string) $a['email'], '[Joinner POS] ' . $c['label'] . ' bermasalah', $c['label'] . ': ' . $c['detail'] . "\n\nPeriksa System Health: " . rtrim((string) config('base_url'), '/') . '/app/platform/health');
                $n++;
            }
        }
        return $n;
    }
}
