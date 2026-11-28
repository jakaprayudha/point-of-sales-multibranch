<?php
declare(strict_types=1);

/**
 * Deteksi pola mencurigakan per kasir dibanding kasir lain di cabang yang sama:
 * tingkat void, diskon manual, refund retur tunai, dan kekurangan kas shift. Kasir ditandai bila sebuah indikator ≥ 2× median cabang dan melewati ambang minimum.
 * Ini alat bantu pemeriksaan, bukan bukti; selalu cek detail transaksinya.
 */
final class Risk
{
    public const METRICS = [
        'void_rate' => ['Void', '% transaksi di-void', 2.0],
        'discount_rate' => ['Diskon manual', '% dari subtotal', 3.0],
        'cash_refund_rate' => ['Refund tunai', '% dari penjualan', 2.0],
        'short_count' => ['Kas kurang', 'shift dengan selisih minus', 2.0],
        'short_value' => ['Nilai kas kurang', 'Rp', 50000.0],
    ];

    private static function median(array $xs): float
    {
        $xs = array_values(array_filter($xs, fn ($x) => $x !== null));
        if (!$xs) {
            return 0.0;
        }
        sort($xs);
        $n = count($xs);
        return $n % 2 ? (float) $xs[intdiv($n, 2)] : ((float) $xs[$n / 2 - 1] + (float) $xs[$n / 2]) / 2;
    }

    /** @return list<array> baris per kasir dengan indikator, median cabang, dan tanda risiko */
    public static function cashiers(int $companyId, array $branchIds, string $from, string $to): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $b = [$from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00'];
        $stmt = db()->prepare("SELECT s.cashier_id AS uid, s.branch_id, COUNT(*) AS trx, SUM(s.status = 'void') AS voids, SUM(CASE WHEN s.status = 'void' THEN s.total ELSE 0 END) AS void_value,
                SUM(CASE WHEN s.status = 'completed' THEN s.subtotal ELSE 0 END) AS subtotal, SUM(CASE WHEN s.status = 'completed' THEN s.discount_total ELSE 0 END) AS discount,
                SUM(CASE WHEN s.status = 'completed' THEN s.total ELSE 0 END) AS sales
            FROM sales s WHERE s.company_id = ? AND s.branch_id IN ($in) AND s.created_at >= ? AND s.created_at < ? GROUP BY s.cashier_id, s.branch_id");
        $stmt->execute(array_merge([$companyId], $ids, $b));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[$r['uid'] . ':' . $r['branch_id']] = $r + ['refund_cash' => 0, 'refunds' => 0, 'short_count' => 0, 'short_value' => 0, 'shifts' => 0];
        }
        $stmt = db()->prepare("SELECT r.created_by AS uid, r.branch_id, COUNT(*) AS n, SUM(r.refund_amount) AS v FROM sales_returns r
            WHERE r.company_id = ? AND r.branch_id IN ($in) AND r.refund_method = 'cash' AND r.created_at >= ? AND r.created_at < ? GROUP BY r.created_by, r.branch_id");
        $stmt->execute(array_merge([$companyId], $ids, $b));
        foreach ($stmt->fetchAll() as $r) {
            $k = $r['uid'] . ':' . $r['branch_id'];
            $rows[$k] ??= ['uid' => $r['uid'], 'branch_id' => $r['branch_id'], 'trx' => 0, 'voids' => 0, 'void_value' => 0, 'subtotal' => 0, 'discount' => 0, 'sales' => 0, 'short_count' => 0, 'short_value' => 0, 'shifts' => 0];
            $rows[$k]['refunds'] = (int) $r['n'];
            $rows[$k]['refund_cash'] = (float) $r['v'];
        }
        $stmt = db()->prepare("SELECT sh.user_id AS uid, sh.branch_id, COUNT(*) AS n, SUM(sh.difference < 0) AS short_n, -SUM(CASE WHEN sh.difference < 0 THEN sh.difference ELSE 0 END) AS short_v
            FROM cashier_shifts sh WHERE sh.company_id = ? AND sh.branch_id IN ($in) AND sh.status = 'closed' AND sh.closed_at >= ? AND sh.closed_at < ? GROUP BY sh.user_id, sh.branch_id");
        $stmt->execute(array_merge([$companyId], $ids, $b));
        foreach ($stmt->fetchAll() as $r) {
            $k = $r['uid'] . ':' . $r['branch_id'];
            if (!isset($rows[$k])) {
                continue;
            }
            $rows[$k]['shifts'] = (int) $r['n'];
            $rows[$k]['short_count'] = (int) $r['short_n'];
            $rows[$k]['short_value'] = (float) $r['short_v'];
        }
        if (!$rows) {
            return [];
        }
        [$uin, $uids] = Reports::in(array_unique(array_map(fn ($r) => (int) $r['uid'], $rows)));
        $names = db()->prepare("SELECT id, name FROM users WHERE id IN ($uin)");
        $names->execute($uids);
        $names = $names->fetchAll(PDO::FETCH_KEY_PAIR);
        $branches = db()->prepare("SELECT id, code FROM branches WHERE id IN ($in)");
        $branches->execute($ids);
        $branches = $branches->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($rows as &$r) {
            $r['name'] = $names[$r['uid']] ?? '?';
            $r['branch'] = $branches[$r['branch_id']] ?? '';
            $r['void_rate'] = $r['trx'] ? round(100 * $r['voids'] / $r['trx'], 2) : 0.0;
            $r['discount_rate'] = (float) $r['subtotal'] > 0 ? round(100 * (float) $r['discount'] / (float) $r['subtotal'], 2) : 0.0;
            $r['cash_refund_rate'] = (float) $r['sales'] > 0 ? round(100 * $r['refund_cash'] / (float) $r['sales'], 2) : 0.0;
        }
        unset($r);
        // Median per cabang, lalu tandai yang ≥ 2× median dan di atas ambang minimum (sampel minimal 20 transaksi).
        $byBranch = [];
        foreach ($rows as $r) {
            $byBranch[$r['branch_id']][] = $r;
        }
        $out = [];
        foreach ($rows as $r) {
            $peers = $byBranch[$r['branch_id']];
            $flags = [];
            foreach (self::METRICS as $m => [$label, , $floor]) {
                $med = self::median(array_column($peers, $m));
                $r['median'][$m] = $med;
                if ($r['trx'] >= 20 && (float) $r[$m] >= max($floor, 2 * $med) && count($peers) >= 2) {
                    $flags[] = $m;
                }
            }
            $r['flags'] = $flags;
            $r['level'] = count($flags) >= 2 ? 'high' : (count($flags) === 1 ? 'watch' : 'ok');
            $out[] = $r;
        }
        usort($out, fn ($a, $b) => [count($b['flags']), $b['void_rate']] <=> [count($a['flags']), $a['void_rate']]);
        return $out;
    }

    /** Cron: beri tahu HO kasir berisiko tinggi (7 hari terakhir), sekali per kasir per minggu. @return int notifikasi */
    public static function alert(int $companyId, int $days = 7): int
    {
        $stmt = db()->prepare("SELECT id FROM branches WHERE company_id = ? AND type = 'branch' AND is_active = 1");
        $stmt->execute([$companyId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$ids) {
            return 0;
        }
        $n = 0;
        $week = date('o-W', clock());
        foreach (self::cashiers($companyId, $ids, date('Y-m-d', clock() - $days * 86400), date('Y-m-d', clock() - 86400)) as $r) {
            if ($r['level'] !== 'high') {
                continue;
            }
            $what = implode(', ', array_map(fn ($m) => self::METRICS[$m][0], $r['flags']));
            $n += Notifications::notify($companyId, Notifications::hoApprovers($companyId), 'risk', "Pola tidak wajar: {$r['name']} ({$r['branch']})", "$what jauh di atas rekan satu cabang ($days hari terakhir).",
                '/app/reports/risk', "risk:{$r['uid']}:{$r['branch_id']}:$week");
        }
        return $n;
    }

    /** Rincian untuk pemeriksaan: transaksi void, diskon manual terbesar, refund tunai, dan shift kurang. */
    public static function detail(int $companyId, int $userId, int $branchId, string $from, string $to): array
    {
        $b = [$from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00'];
        $q = function (string $sql, array $p): array {
            $s = db()->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        return [
            'voids' => $q("SELECT id, sale_no, created_at, voided_at, total, void_reason FROM sales WHERE company_id = ? AND cashier_id = ? AND branch_id = ? AND status = 'void' AND created_at >= ? AND created_at < ? ORDER BY created_at DESC LIMIT 50",
                array_merge([$companyId, $userId, $branchId], $b)),
            'discounts' => $q("SELECT id, sale_no, created_at, subtotal, discount_total FROM sales WHERE company_id = ? AND cashier_id = ? AND branch_id = ? AND status = 'completed' AND discount_total > 0 AND created_at >= ? AND created_at < ? ORDER BY discount_total DESC LIMIT 30",
                array_merge([$companyId, $userId, $branchId], $b)),
            'refunds' => $q("SELECT r.return_no, r.created_at, r.refund_amount, r.reason, s.sale_no, s.id AS sale_id FROM sales_returns r JOIN sales s ON s.id = r.sale_id WHERE r.company_id = ? AND r.created_by = ? AND r.branch_id = ? AND r.refund_method = 'cash' AND r.created_at >= ? AND r.created_at < ? ORDER BY r.created_at DESC LIMIT 30",
                array_merge([$companyId, $userId, $branchId], $b)),
            'shifts' => $q("SELECT opened_at, closed_at, expected_cash, closing_cash, difference FROM cashier_shifts WHERE company_id = ? AND user_id = ? AND branch_id = ? AND status = 'closed' AND difference < 0 AND closed_at >= ? AND closed_at < ? ORDER BY difference LIMIT 30",
                array_merge([$companyId, $userId, $branchId], $b)),
        ];
    }
}

