<?php
declare(strict_types=1);

/**
 * PPh Final UMKM 0,5% (PP 55/2022) untuk pengusaha non-PKP dengan peredaran bruto ≤ Rp 4,8 miliar setahun.
 * Dasar: peredaran bruto bulanan (penjualan selesai dikurangi retur). Wajib pajak orang pribadi: Rp 500 juta pertama
 * dalam setahun tidak dikenai pajak. Disetor paling lambat tanggal 15 bulan berikutnya. Bukan nasihat pajak; cocokkan dengan konsultan.
 */
final class PphFinal
{
    public const LIMIT = '4800000000';
    public const OP_FREE = '500000000';
    public const TAXPAYERS = ['op' => 'Orang pribadi (Rp 500 juta pertama setahun bebas)', 'badan' => 'Badan (CV, PT, koperasi)'];

    public static function enabled(int $companyId): bool
    {
        return Settings::get($companyId, 'pph_enabled') === '1';
    }

    /** Omzet bruto per bulan dalam satu tahun. @return array<string,string> 'YYYY-MM' => nilai */
    public static function turnover(int $companyId, int $year): array
    {
        $from = "$year-01-01 00:00:00";
        $to = ($year + 1) . '-01-01 00:00:00';
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[sprintf('%d-%02d', $year, $m)] = '0';
        }
        $s = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, SUM(total) FROM sales WHERE company_id = ? AND status = 'completed' AND created_at >= ? AND created_at < ? GROUP BY m");
        $s->execute([$companyId, $from, $to]);
        foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $m => $v) {
            $out[$m] = bcadd($out[$m], (string) $v, 2);
        }
        $s = db()->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, SUM(refund_amount) FROM sales_returns WHERE company_id = ? AND created_at >= ? AND created_at < ? GROUP BY m");
        $s->execute([$companyId, $from, $to]);
        foreach ($s->fetchAll(PDO::FETCH_KEY_PAIR) as $m => $v) {
            $out[$m] = bcsub($out[$m], (string) $v, 2);
        }
        return $out;
    }

    /** Rekap tahun: per bulan omzet, kumulatif, dasar kena pajak, PPh, jatuh tempo, setoran. */
    public static function year(int $companyId, int $year): array
    {
        $rate = (string) Settings::get($companyId, 'pph_rate');
        $op = Settings::get($companyId, 'pph_taxpayer') === 'op';
        $s = db()->prepare('SELECT period, amount, paid_on, ntpn FROM pph_payments WHERE company_id = ? AND period LIKE ?');
        $s->execute([$companyId, "$year-%"]);
        $paid = [];
        foreach ($s->fetchAll() as $p) {
            $paid[$p['period']] = $p;
        }
        $cum = '0';
        $rows = [];
        $current = date('Y-m', clock());
        foreach (self::turnover($companyId, $year) as $m => $omzet) {
            $omzet = bccomp($omzet, '0', 2) > 0 ? $omzet : '0';
            $before = $cum;
            $cum = bcadd($cum, $omzet, 2);
            // Bagian bebas orang pribadi: sisa Rp 500 juta yang belum terpakai bulan-bulan sebelumnya.
            $free = $op ? max('0', bcsub(self::OP_FREE, $before, 2)) : '0';
            $free = bccomp($free, '0', 2) > 0 ? (bccomp($free, $omzet, 2) > 0 ? $omzet : $free) : '0';
            $base = bcsub($omzet, $free, 2);
            $tax = Num::round(bcdiv(bcmul($base, $rate, 6), '100', 6), 0);
            $due = date('Y-m-15', strtotime($m . '-01 +1 month'));
            $rows[$m] = ['month' => $m, 'omzet' => $omzet, 'cumulative' => $cum, 'free' => $free, 'base' => $base, 'tax' => $tax, 'due' => $due,
                'paid' => $paid[$m] ?? null, 'future' => $m > $current, 'running' => $m === $current,
                'late' => !isset($paid[$m]) && bccomp($tax, '0', 2) > 0 && $due < today()];
        }
        return ['year' => $year, 'rows' => $rows, 'cumulative' => $cum, 'limit_pct' => round(100 * (float) $cum / (float) self::LIMIT, 1), 'rate' => $rate, 'op' => $op];
    }

    public static function pay(array $user, string $period, string $amountRaw, string $date, string $ntpn): void
    {
        $companyId = (int) $user['company_id'];
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period) || $period >= date('Y-m', clock())) {
            throw new PosError('Pilih masa pajak yang sudah lewat.');
        }
        $amount = Num::parse(str_replace('.', '', trim($amountRaw)), 0);
        if ($amount === null) {
            throw new PosError('Isi nominal setoran.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $date > today()) {
            throw new PosError('Tanggal setor tidak valid.');
        }
        $ntpn = strtoupper(preg_replace('/\s+/', '', $ntpn));
        if ($ntpn !== '' && !preg_match('/^[0-9A-Z]{16}$/D', $ntpn)) {
            throw new PosError('NTPN 16 karakter huruf/angka.');
        }
        db()->prepare('INSERT INTO pph_payments (company_id, period, amount, paid_on, ntpn, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE amount = VALUES(amount), paid_on = VALUES(paid_on), ntpn = VALUES(ntpn), created_by = VALUES(created_by)')
            ->execute([$companyId, $period, $amount, $date, $ntpn ?: null, $user['id'], now()]);
    }

    /** Cron: pengingat setor (mulai tanggal 10) dan peringatan omzet mendekati batas 4,8 miliar. @return int notifikasi */
    public static function remind(int $companyId): int
    {
        if (!self::enabled($companyId)) {
            return 0;
        }
        $n = 0;
        $last = date('Y-m', strtotime(date('Y-m-01', clock()) . ' -1 month'));
        $y = self::year($companyId, (int) substr($last, 0, 4));
        $r = $y['rows'][$last];
        if ((int) date('j', clock()) >= 10 && !$r['paid'] && bccomp($r['tax'], '0', 2) > 0) {
            $n += Notifications::notify($companyId, Notifications::hoApprovers($companyId), 'tax', 'Setor PPh Final ' . $last . ': Rp ' . Num::format($r['tax']),
                'Jatuh tempo ' . format_date($r['due']) . '. Catat NTPN setelah setor.', '/app/finance/pph', "pph:$last");
        }
        $cur = self::year($companyId, (int) date('Y', clock()));
        if ($cur['limit_pct'] >= 90) {
            $n += Notifications::notify($companyId, Notifications::hoApprovers($companyId), 'tax', 'Omzet tahun ini ' . $cur['limit_pct'] . '% dari batas Rp 4,8 miliar',
                'Di atas batas, PPh Final 0,5% tidak berlaku lagi dan wajib PKP; konsultasikan dengan konsultan pajak.', '/app/finance/pph', 'pph-limit:' . date('Y', clock()) . ':' . ($cur['limit_pct'] >= 100 ? 'over' : '90'));
        }
        return $n;
    }
}
