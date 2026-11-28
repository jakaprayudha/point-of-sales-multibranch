<?php
declare(strict_types=1);

/**
 * Laporan kustom: pilih laporan dasar (penjualan, persediaan, margin, kinerja cabang + tab), kolom, filter
 * (periode relatif, lokasi, kategori, kata kunci), urutan, dan jumlah baris; simpan, lalu kirim otomatis
 * harian/mingguan/bulanan lewat email (tabel HTML) atau WhatsApp (ringkasan + tautan).
 * Laporan dijalankan dengan hak akses dan lokasi pemiliknya, jadi penerima hanya melihat apa yang boleh dilihat pemilik.
 */
final class CustomReports
{
    public const RANGES = ['today' => 'Hari ini', 'yesterday' => 'Kemarin', '7d' => '7 hari terakhir', 'mtd' => 'Bulan ini', 'last_month' => 'Bulan lalu', '30d' => '30 hari terakhir', '90d' => '90 hari terakhir', 'ytd' => 'Tahun ini'];
    public const SCHEDULES = ['none' => 'Tidak dikirim otomatis', 'daily' => 'Setiap hari', 'weekly' => 'Setiap minggu', 'monthly' => 'Setiap bulan (tanggal)'];

    /** Laporan dasar: "item:tab" => label. */
    public static function bases(): array
    {
        $out = [];
        foreach (['sales' => Reports::SALES_TABS, 'inventory' => Reports::INVENTORY_TABS, 'margin' => Reports::MARGIN_TABS] as $item => $tabs) {
            $label = Modules::find('reports', $item)['label'];
            foreach ($tabs as $tab => $t) {
                $out["$item:$tab"] = "$label · " . t($t);
            }
        }
        $out['branches:'] = Modules::find('reports', 'branches')['label'];
        return $out;
    }

    /** Laporan dasar yang boleh dipakai pengguna (permission reports.{item}.view). */
    public static function allowedBases(array $user): array
    {
        return array_filter(self::bases(), fn ($k) => self::canUse($user, explode(':', $k)[0]), ARRAY_FILTER_USE_KEY);
    }

    private static function canUse(array $user, string $item): bool
    {
        $p = $user['permissions'] ?? [];
        return isset($p['*']) || isset($p['reports.*']) || isset($p["reports.$item.view"]) || isset($p["reports.$item.manage"]);
    }

    /** Validasi definisi dari form. */
    public static function clean(array $user, array $in): array
    {
        $base = (string) ($in['base'] ?? '');
        if (!isset(self::allowedBases($user)[$base])) {
            throw new PosError('Pilih laporan dasar.');
        }
        $range = (string) ($in['range'] ?? 'mtd');
        if (!isset(self::RANGES[$range])) {
            throw new PosError('Pilih periode.');
        }
        $cols = array_values(array_filter(array_map('strval', (array) ($in['columns'] ?? []))));
        $limit = max(1, min(5000, (int) ($in['limit'] ?? 100)));
        return ['base' => $base, 'range' => $range, 'branch' => (int) ($in['branch'] ?? 0), 'category' => (int) ($in['category'] ?? 0),
            'q' => mb_substr(trim((string) ($in['q'] ?? '')), 0, 60), 'columns' => $cols, 'sort' => (string) ($in['sort'] ?? ''),
            'dir' => ($in['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc', 'limit' => $limit];
    }

    /** Jalankan definisi untuk pengguna (profil lengkap dengan branches & permissions). @return array{spec:array, f:array, title:string, all_columns:array} */
    public static function run(array $user, array $def): array
    {
        [$item, $tab] = array_pad(explode(':', $def['base'], 2), 2, '');
        if (!self::canUse($user, $item)) {
            throw new PosError('Pemilik laporan tidak lagi berhak melihat laporan dasar ini.');
        }
        $scope = array_map('intval', array_keys($user['branches']));
        $kind = in_array($item, ['sales', 'margin', 'branches'], true) ? 'store' : null;
        $get = ['range' => $def['range'], 'branch' => $def['branch'] ?: null, 'category' => $def['category'] ?: null, 'q' => $def['q'] ?: null];
        $f = Reports::filter(array_filter($get, fn ($v) => $v !== null), $user, $scope, $kind);
        $spec = match ($item) {
            'sales' => Reports::sales($tab, $f, Reports::EXPORT_LIMIT),
            'inventory' => Reports::inventory($tab, $f, Reports::EXPORT_LIMIT),
            'margin' => Reports::margin($tab, $f),
            default => Reports::branchPerformance($f),
        };
        $all = array_map(fn ($c) => [$c[0], $c[1]], $spec['columns']);
        $keys = array_column($spec['columns'], 0);
        $chosen = array_values(array_intersect($def['columns'] ?: $keys, $keys));
        if ($chosen) {
            $byKey = array_column($spec['columns'], null, 0);
            $spec['columns'] = array_map(fn ($k) => $byKey[$k], $chosen);
        }
        if ($def['sort'] !== '' && in_array($def['sort'], $keys, true)) {
            $s = $def['sort'];
            usort($spec['rows'], function ($a, $b) use ($s, $def) {
                $x = $a[$s] ?? null;
                $y = $b[$s] ?? null;
                $x = is_array($x) ? $x[0] : $x;
                $y = is_array($y) ? $y[0] : $y;
                $c = is_numeric($x) && is_numeric($y) ? ((float) $x <=> (float) $y) : strcmp((string) $x, (string) $y);
                return $def['dir'] === 'asc' ? $c : -$c;
            });
        }
        $spec['rows'] = array_slice($spec['rows'], 0, $def['limit']);
        $spec['chart'] = null;
        return ['spec' => $spec, 'f' => $f, 'title' => self::bases()[$def['base']] ?? $def['base'], 'all_columns' => $all];
    }

    // ------------------------------------------------------------------ Simpan & jadwal

    public static function list(int $companyId, int $userId, bool $all): array
    {
        $s = db()->prepare('SELECT r.*, u.name AS owner_name FROM saved_reports r JOIN users u ON u.id = r.user_id WHERE r.company_id = ?' . ($all ? '' : ' AND r.user_id = ?') . ' ORDER BY r.name');
        $s->execute($all ? [$companyId] : [$companyId, $userId]);
        return $s->fetchAll();
    }

    public static function find(int $companyId, int $id): ?array
    {
        $s = db()->prepare('SELECT * FROM saved_reports WHERE id = ? AND company_id = ?');
        $s->execute([$id, $companyId]);
        $r = $s->fetch();
        return $r ? $r + ['def' => json_decode($r['definition'], true)] : null;
    }

    public static function save(array $user, ?int $id, array $in): int
    {
        $def = self::clean($user, $in);
        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new PosError('Beri nama laporan.');
        }
        $schedule = (string) ($in['schedule'] ?? 'none');
        if (!isset(self::SCHEDULES[$schedule])) {
            throw new PosError('Pilih jadwal.');
        }
        $day = $schedule === 'weekly' ? max(1, min(7, (int) ($in['schedule_day'] ?? 1))) : ($schedule === 'monthly' ? max(1, min(28, (int) ($in['schedule_day'] ?? 1))) : null);
        $hour = max(0, min(23, (int) ($in['schedule_hour'] ?? 7)));
        $emails = array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) ($in['emails'] ?? '')))));
        foreach ($emails as $e) {
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw new PosError("Email $e tidak valid.");
            }
        }
        $phones = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', (string) ($in['phones'] ?? '')))));
        foreach ($phones as $p) {
            if (!Messaging::normalize($p)) {
                throw new PosError("Nomor WhatsApp $p tidak valid.");
            }
        }
        if ($schedule !== 'none' && !$emails && !$phones) {
            throw new PosError('Isi email atau nomor WhatsApp penerima untuk pengiriman otomatis.');
        }
        $vals = [$name, json_encode($def), $schedule, $day, $hour, implode(', ', $emails) ?: null, implode(', ', $phones) ?: null, now()];
        if ($id) {
            db()->prepare('UPDATE saved_reports SET name = ?, definition = ?, schedule = ?, schedule_day = ?, schedule_hour = ?, emails = ?, phones = ?, updated_at = ? WHERE id = ? AND company_id = ?')
                ->execute(array_merge($vals, [$id, $user['company_id']]));
            return $id;
        }
        db()->prepare('INSERT INTO saved_reports (name, definition, schedule, schedule_day, schedule_hour, emails, phones, updated_at, company_id, user_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($vals, [$user['company_id'], $user['id'], now()]));
        return (int) db()->lastInsertId();
    }

    /** Waktu jadwal terakhir yang sudah lewat (unix), atau null bila tidak terjadwal. */
    public static function lastSlot(array $r, int $now): ?int
    {
        $h = (int) $r['schedule_hour'];
        $today = strtotime(date('Y-m-d', $now) . sprintf(' %02d:00:00', $h));
        switch ($r['schedule']) {
            case 'daily':
                return $today <= $now ? $today : $today - 86400;
            case 'weekly':
                $back = ((int) date('N', $now) - (int) $r['schedule_day'] + 7) % 7;
                $slot = $today - $back * 86400;
                return $slot <= $now ? $slot : $slot - 7 * 86400;
            case 'monthly':
                $slot = strtotime(date('Y-m-', $now) . sprintf('%02d %02d:00:00', (int) $r['schedule_day'], $h));
                return $slot <= $now ? $slot : strtotime(date('Y-m-', strtotime('first day of last month', $now)) . sprintf('%02d %02d:00:00', (int) $r['schedule_day'], $h));
        }
        return null;
    }

    /** Kirim satu laporan sekarang. @return array{emails:int, phones:int} */
    public static function send(array $r): array
    {
        $owner = Auth::profile((int) $r['user_id']);
        if (!$owner || !$owner['is_active']) {
            throw new PosError('Pemilik laporan tidak aktif.');
        }
        $def = $r['def'] ?? json_decode($r['definition'], true);
        $res = self::run($owner, $def);
        $spec = $res['spec'];
        $period = 'Periode ' . format_date($res['f']['from']) . ' – ' . format_date($res['f']['to']);
        $url = rtrim((string) config('base_url'), '/') . '/app/reports/custom/' . (int) $r['id'];
        $cols = $spec['columns'];
        $cell = function (array $c, array $row): string {
            $v = $row[$c[0]] ?? '';
            $v = is_array($v) ? (string) $v[0] : $v;
            return match ($c[2]) {
                'money' => rp($v),
                'int' => Num::format((string) (int) $v),
                'm', 'qty' => Num::format((string) round((float) $v, 2)),
                'pct' => $v === null || $v === '' ? '—' : number_format((float) $v, 1, ',', '.') . '%',
                default => (string) $v,
            };
        };
        $html = '<h2 style="font:600 16px sans-serif">' . e($r['name']) . '</h2><p style="font:13px sans-serif;color:#555">' . e($res['title'] . ' · ' . $period) . '</p>'
            . '<table cellpadding="6" style="border-collapse:collapse;font:13px sans-serif"><tr>' . implode('', array_map(fn ($c) => '<th style="text-align:left;border-bottom:2px solid #0D5962">' . e($c[1]) . '</th>', $cols)) . '</tr>';
        foreach (array_slice($spec['rows'], 0, 50) as $row) {
            $html .= '<tr>' . implode('', array_map(fn ($c) => '<td style="border-bottom:1px solid #ddd">' . e($cell($c, $row)) . '</td>', $cols)) . '</tr>';
        }
        $html .= '</table>' . (count($spec['rows']) > 50 ? '<p style="font:13px sans-serif">… ' . (count($spec['rows']) - 50) . ' baris lainnya.</p>' : '')
            . '<p style="font:13px sans-serif"><a href="' . e($url) . '">Buka laporan lengkap</a></p>';
        $text = $r['name'] . "\n" . $period . "\n";
        foreach (array_slice($spec['rows'], 0, 10) as $i => $row) {
            $text .= ($i + 1) . '. ' . implode(' · ', array_map(fn ($c) => $cell($c, $row), array_slice($cols, 0, 3))) . "\n";
        }
        $text .= $url;
        $ne = $np = 0;
        foreach (array_filter(array_map('trim', explode(',', (string) $r['emails']))) as $e) {
            $ne += Mailer::send($e, '[Joinner POS] ' . $r['name'], $text, $html) ? 1 : 0;
        }
        foreach (array_filter(array_map('trim', explode(',', (string) $r['phones']))) as $p) {
            $np += Messaging::send((int) $r['company_id'], $p, $text, 'report') ? 1 : 0;
        }
        db()->prepare('UPDATE saved_reports SET last_sent_at = ?, last_error = NULL WHERE id = ?')->execute([now(), $r['id']]);
        return ['emails' => $ne, 'phones' => $np];
    }

    /** Cron: kirim laporan yang jadwalnya sudah lewat sejak pengiriman terakhir. */
    public static function sendDue(): int
    {
        try {
            $rows = db()->query("SELECT * FROM saved_reports WHERE schedule <> 'none'")->fetchAll();
        } catch (PDOException) {
            return 0;
        }
        $now = clock();
        $n = 0;
        foreach ($rows as $r) {
            $slot = self::lastSlot($r, $now);
            if ($slot === null || ($r['last_sent_at'] && strtotime($r['last_sent_at']) >= $slot) || strtotime($r['created_at']) > $slot) {
                continue;
            }
            try {
                self::send($r);
                $n++;
            } catch (Throwable $ex) {
                db()->prepare('UPDATE saved_reports SET last_sent_at = ?, last_error = ? WHERE id = ?')->execute([now(), mb_substr($ex->getMessage(), 0, 255), $r['id']]);
            }
        }
        return $n;
    }
}
