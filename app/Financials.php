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

    /** Tabel sumber jurnal => [kolom tanggal, ekspresi nilai, filter tambahan] untuk sidik jari bulanan. */
    private const FINGERPRINT = [
        'sales' => ['created_at', "SUM(total * (status = 'completed'))", ''],
        'sales_returns' => ['created_at', 'SUM(refund_amount)', ''],
        'customer_receipts' => ['created_at', 'SUM(amount)', ''],
        'goods_receipts' => ['created_at', 'SUM(total_cost + COALESCE(landed_cost, 0))', ''],
        'purchase_returns' => ['created_at', 'SUM(total)', ''],
        'supplier_payments' => ['created_at', 'SUM(amount)', ''],
        'expenses' => ['expense_date', 'SUM(amount * (voided_at IS NULL))', ''],
        'consignment_settlements' => ['created_at', 'SUM(amount)', ''],
        'customer_credit_ledger' => ['created_at', 'SUM(amount)', ''],
        'pph_payments' => ['paid_on', 'SUM(amount)', ''],
        'cash_deposits' => ['deposit_date', "SUM(amount * (status <> 'void'))", ''],
        'cashier_shifts' => ['closed_at', 'SUM(difference)', ''],
        'transfers' => ['received_at', 'COUNT(*)', ''],
        'inventory_movements' => ['created_at', 'SUM(qty)', "AND type IN ('adjustment', 'opname_adjustment', 'write_off')"],
        'bank_lines' => ['txn_date', "SUM(fee + CRC32(CONCAT(status, COALESCE(category, ''))))", ''],
    ];

    /**
     * Total jurnal per bulan: [bulan => [kunci akun => [debit, kredit]]].
     * Bulan yang sudah lewat dan tercakup penuh diambil dari snapshot (journal_month_cache) selama sidik jari datanya
     * sama, sehingga neraca bertahun-tahun tidak menghitung ulang jutaan dokumen. Bulan berjalan dan bulan parsial selalu live.
     */
    public static function monthTotals(int $companyId, array $branchIds, string $from, string $to): array
    {
        sort($branchIds);
        $scope = md5(implode(',', $branchIds));
        $current = date('Y-m', clock());
        $fp = self::fingerprints($companyId, $from, $to);
        $cache = [];
        try {
            $s = db()->prepare('SELECT period, fingerprint, totals FROM journal_month_cache WHERE company_id = ? AND scope_hash = ? AND period BETWEEN ? AND ?');
            $s->execute([$companyId, $scope, substr($from, 0, 7), substr($to, 0, 7)]);
            foreach ($s->fetchAll() as $r) {
                $cache[$r['period']] = $r;
            }
        } catch (PDOException) {
            $cache = null; // tabel belum ada (migrasi belum dijalankan): hitung live
        }
        $out = [];
        for ($m = substr($from, 0, 7); $m <= substr($to, 0, 7); $m = date('Y-m', strtotime($m . '-01 +1 month'))) {
            $mFrom = max($from, $m . '-01');
            $mTo = min($to, date('Y-m-t', strtotime($m . '-01')));
            $full = $mFrom === $m . '-01' && $mTo === date('Y-m-t', strtotime($m . '-01')) && $m < $current;
            if (!isset($fp[$m])) {
                continue; // tidak ada dokumen sama sekali di bulan ini
            }
            if ($full && $cache !== null && isset($cache[$m]) && $cache[$m]['fingerprint'] === $fp[$m]) {
                $out[$m] = json_decode($cache[$m]['totals'], true);
                continue;
            }
            $tot = [];
            foreach (Journal::entries($companyId, $branchIds, $mFrom, $mTo) as $e) {
                foreach ($e['lines'] as [$acct, $dr, $cr]) {
                    $tot[$acct][0] = ($tot[$acct][0] ?? 0) + $dr;
                    $tot[$acct][1] = ($tot[$acct][1] ?? 0) + $cr;
                }
            }
            $out[$m] = $tot;
            if ($full && $cache !== null) {
                db()->prepare('INSERT INTO journal_month_cache (company_id, scope_hash, period, fingerprint, totals, computed_at) VALUES (?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE fingerprint = VALUES(fingerprint), totals = VALUES(totals), computed_at = VALUES(computed_at)')
                    ->execute([$companyId, $scope, $m, $fp[$m], json_encode($tot), now()]);
            }
        }
        return $out;
    }

    /** Sidik jari per bulan dari semua tabel sumber jurnal + pengaturan PPN; bulan tanpa data tidak muncul. */
    private static function fingerprints(int $companyId, string $from, string $to): array
    {
        $parts = [];
        $end = date('Y-m-d', strtotime($to) + 86400);
        foreach (self::FINGERPRINT as $t => [$col, $val, $extra]) {
            $s = db()->prepare("SELECT DATE_FORMAT($col, '%Y-%m') AS m, COUNT(*), $val, MAX(id) FROM $t
                WHERE company_id = ? AND $col >= ? AND $col < ? $extra GROUP BY m");
            $s->execute([$companyId, $from, $end]);
            foreach ($s->fetchAll(PDO::FETCH_NUM) as [$m, $n, $v, $id]) {
                $parts[$m][] = "$t:$n:$v:$id";
            }
        }
        $s = db()->prepare("SELECT DATE_FORMAT(op.created_at, '%Y-%m') AS m, COUNT(*), SUM(op.amount), MAX(op.id) FROM order_payments op JOIN sales_orders o ON o.id = op.order_id
            WHERE o.company_id = ? AND op.created_at >= ? AND op.created_at < ? GROUP BY m");
        $s->execute([$companyId, $from, $end]);
        foreach ($s->fetchAll(PDO::FETCH_NUM) as [$m, $n, $v, $id]) {
            $parts[$m][] = "op:$n:$v:$id";
        }
        try {
            $s = db()->prepare('SELECT period, COUNT(*), SUM(debit - credit), MAX(id) FROM journal_archive WHERE company_id = ? AND period BETWEEN ? AND ? GROUP BY period');
            $s->execute([$companyId, substr($from, 0, 7), substr($to, 0, 7)]);
            foreach ($s->fetchAll(PDO::FETCH_NUM) as [$m, $n, $v, $id]) {
                $parts[$m][] = "arc:$n:$v:$id";
            }
        } catch (PDOException) {
        }
        $cfg = Settings::all($companyId);
        $vat = implode('|', array_map(fn ($k) => $cfg[$k] ?? '', ['vat_pkp', 'vat_rate', 'vat_dpp_other', 'vat_price_includes']));
        return array_map(fn ($p) => md5($vat . '#' . implode(';', $p)), $parts);
    }

    /** Tanggal dokumen paling awal perusahaan (awal riwayat neraca). */
    private static function firstDate(int $companyId): string
    {
        $min = '9999-12-31';
        foreach (self::FINGERPRINT as $t => [$col, , $extra]) {
            $s = db()->prepare("SELECT MIN($col) FROM $t WHERE company_id = ? $extra");
            $s->execute([$companyId]);
            $v = $s->fetchColumn();
            if ($v && substr((string) $v, 0, 10) < $min) {
                $min = substr((string) $v, 0, 10);
            }
        }
        try {
            $s = db()->prepare('SELECT MIN(period) FROM journal_archive WHERE company_id = ?');
            $s->execute([$companyId]);
            $v = $s->fetchColumn();
            if ($v && $v . '-01' < $min) {
                $min = $v . '-01';
            }
        } catch (PDOException) {
        }
        return $min === '9999-12-31' ? date('Y-m-01', clock()) : substr($min, 0, 7) . '-01';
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
        foreach (self::monthTotals($companyId, $branchIds, $from, $to) as $mon => $accts) {
            foreach ($accts as $acct => [$dr, $cr]) {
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
        // Seluruh riwayat sampai tanggal neraca (bulan lampau dari snapshot).
        foreach (self::monthTotals($companyId, $branchIds, self::firstDate($companyId), $asOf) as $accts) {
            foreach ($accts as $acct => [$dr, $cr]) {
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
