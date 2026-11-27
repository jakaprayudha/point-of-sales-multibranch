<?php
declare(strict_types=1);

/**
 * Laba rugi dan neraca sederhana dari jurnal otomatis (Journal::entries).
 * Penggolongan akun dari digit pertama kode akun: 1 aset, 2 kewajiban, 3 ekuitas, 4 pendapatan, 5 HPP/biaya pokok, 6+ beban.
 * Saldo awal sebelum memakai aplikasi tidak tercatat; selisihnya ditampilkan sebagai "ekuitas awal" agar neraca seimbang.
 */
final class Financials
{
    public const CLASSES = ['1' => 'Aset', '2' => 'Kewajiban', '3' => 'Ekuitas', '4' => 'Pendapatan', '5' => 'Harga pokok', '6' => 'Beban operasional'];

    /** Pemetaan kunci akun jurnal → [kode, nama]. */
    private static function resolver(int $companyId): Closure
    {
        $cfg = Settings::all($companyId);
        return function (string $acct) use ($cfg): array {
            if (str_starts_with($acct, 'raw:')) {
                [, $code, $name] = explode(':', $acct, 3);
                return [$code, $name];
            }
            return [(string) ($cfg[$acct] ?? $acct), Settings::ACCOUNTS[$acct] ?? $acct];
        };
    }

    private static function cls(string $code): string
    {
        $d = substr(preg_replace('/\D/', '', $code), 0, 1);
        return $d === '' ? '6' : ($d >= '6' ? '6' : $d);
    }

    /**
     * Laba rugi per bulan untuk periode. @return array{months:list<string>, rows:array, totals:array}
     * rows: kode => [name, class, per bulan nilai (positif = menambah laba untuk 4, menambah biaya untuk 5/6)]
     */
    public static function profitLoss(int $companyId, array $branchIds, string $from, string $to): array
    {
        $resolve = self::resolver($companyId);
        $months = [];
        for ($m = substr($from, 0, 7); $m <= substr($to, 0, 7); $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
            $months[] = $m;
        }
        $rows = [];
        foreach (Journal::entries($companyId, $branchIds, $from, $to) as $e) {
            $mon = substr($e['date'], 0, 7);
            foreach ($e['lines'] as [$acct, $dr, $cr]) {
                [$code, $name] = $resolve($acct);
                $c = self::cls($code);
                if (!in_array($c, ['4', '5', '6'], true)) {
                    continue;
                }
                $v = $c === '4' ? $cr - $dr : $dr - $cr;
                $rows[$code] ??= ['name' => $name, 'class' => $c, 'm' => array_fill_keys($months, 0.0)];
                $rows[$code]['m'][$mon] = ($rows[$code]['m'][$mon] ?? 0.0) + $v;
            }
        }
        ksort($rows, SORT_STRING);
        $tot = [];
        foreach (['4', '5', '6'] as $c) {
            foreach ($months as $m) {
                $tot[$c][$m] = round(array_sum(array_map(fn ($r) => $r['class'] === $c ? $r['m'][$m] : 0.0, $rows)), 2);
            }
        }
        foreach ($months as $m) {
            $tot['gross'][$m] = round($tot['4'][$m] - $tot['5'][$m], 2);
            $tot['net'][$m] = round($tot['gross'][$m] - $tot['6'][$m], 2);
        }
        return ['months' => $months, 'rows' => $rows, 'totals' => $tot];
    }

    /** Neraca per tanggal: saldo kumulatif semua jurnal sampai $asOf. */
    public static function balanceSheet(int $companyId, array $branchIds, string $asOf): array
    {
        $resolve = self::resolver($companyId);
        $bal = [];
        $earnings = 0.0;
        // Seluruh riwayat sampai tanggal neraca.
        foreach (Journal::entries($companyId, $branchIds, '2000-01-01', $asOf) as $e) {
            foreach ($e['lines'] as [$acct, $dr, $cr]) {
                [$code, $name] = $resolve($acct);
                $c = self::cls($code);
                if (in_array($c, ['4', '5', '6'], true)) {
                    $earnings += $c === '4' ? $cr - $dr : -($dr - $cr);
                    continue;
                }
                $bal[$code] ??= ['name' => $name, 'class' => $c, 'v' => 0.0];
                $bal[$code]['v'] += $c === '1' ? $dr - $cr : $cr - $dr;
            }
        }
        ksort($bal, SORT_STRING);
        $sum = fn (string $c) => round(array_sum(array_map(fn ($r) => $r['class'] === $c ? $r['v'] : 0.0, $bal)), 2);
        $assets = $sum('1');
        $liab = $sum('2');
        $equity = $sum('3');
        $earnings = round($earnings, 2);
        $opening = round($assets - $liab - $equity - $earnings, 2);
        return ['as_of' => $asOf, 'rows' => $bal, 'assets' => $assets, 'liabilities' => $liab, 'equity' => $equity, 'earnings' => $earnings, 'opening' => $opening];
    }
}
