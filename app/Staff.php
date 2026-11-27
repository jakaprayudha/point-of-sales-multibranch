<?php
declare(strict_types=1);

/**
 * Kinerja, target, dan komisi per kasir/sales per bulan.
 * Penjualan dikreditkan ke pembuat pesanan (sales) bila transaksi berasal dari Sales Order, selain itu ke kasir.
 * Komisi = penjualan bersih × komisi dasar %, ditambah bonus % bila target bulan itu tercapai.
 * Retur mengurangi penjualan bersih pada bulan retur dibuat.
 */
final class Staff
{
    public const SETTINGS = ['commission_pct' => 'Komisi dasar (% dari penjualan bersih)', 'commission_bonus_pct' => 'Bonus bila target tercapai (% tambahan)'];

    /** Hanya melihat dirinya sendiri: pengguna cabang yang bukan Admin Cabang (kasir, sales). */
    public static function selfOnly(array $user): bool
    {
        return $user['scope'] === 'branch' && !isset($user['roles']['branch_admin']);
    }

    public static function rates(int $companyId): array
    {
        return ['base' => (float) Settings::get($companyId, 'commission_pct'), 'bonus' => (float) Settings::get($companyId, 'commission_bonus_pct')];
    }

    public static function saveRates(int $companyId, array $in, int $userId): array
    {
        $vals = [];
        foreach (array_keys(self::SETTINGS) as $k) {
            $v = Num::parse(trim((string) ($in[$k] ?? '')), 2);
            if ($v === null || bccomp($v, '50', 2) > 0) {
                throw new PosError('Persentase komisi 0–50, misalnya 1 atau 0,5.');
            }
            $vals[$k] = rtrim(rtrim($v, '0'), '.') ?: '0';
        }
        return Settings::save($companyId, $vals, $userId);
    }

    /**
     * Baris kinerja per pengguna untuk bulan $period (YYYY-MM) di lokasi $branchIds.
     * @return list<array{user_id:int, name:string, role:string, branches:string, trx:int, gross:string, returns:string, net:string, target:?string, pct:?float, projected:string, commission:string, bonus:bool}>
     */
    public static function performance(int $companyId, array $branchIds, string $period, ?int $onlyUser = null): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $from = $period . '-01 00:00:00';
        $to = date('Y-m-01 00:00:00', strtotime($period . '-01 +1 month'));
        $who = 'COALESCE(o.created_by, s.cashier_id)';
        $userFilter = $onlyUser ? " AND $who = " . (int) $onlyUser : '';
        $stmt = db()->prepare("SELECT $who AS user_id, COUNT(*) AS trx, SUM(s.total) AS gross, GROUP_CONCAT(DISTINCT b.code ORDER BY b.code) AS branches
            FROM sales s JOIN branches b ON b.id = s.branch_id LEFT JOIN sales_orders o ON o.id = s.order_id
            WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? AND s.branch_id IN ($in)$userFilter GROUP BY $who");
        $stmt->execute(array_merge([$companyId, $from, $to], $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[(int) $r['user_id']] = ['trx' => (int) $r['trx'], 'gross' => (string) $r['gross'], 'returns' => '0', 'branches' => (string) $r['branches']];
        }
        $stmt = db()->prepare("SELECT $who AS user_id, SUM(rt.refund_amount) AS refunds FROM sales_returns rt JOIN sales s ON s.id = rt.sale_id LEFT JOIN sales_orders o ON o.id = s.order_id
            WHERE rt.company_id = ? AND rt.created_at >= ? AND rt.created_at < ? AND s.branch_id IN ($in)$userFilter GROUP BY $who");
        $stmt->execute(array_merge([$companyId, $from, $to], $ids));
        foreach ($stmt->fetchAll() as $r) {
            $rows[(int) $r['user_id']] ??= ['trx' => 0, 'gross' => '0', 'returns' => '0', 'branches' => ''];
            $rows[(int) $r['user_id']]['returns'] = (string) $r['refunds'];
        }
        // Staf penjualan di lokasi ini yang belum bertransaksi tetap tampil (agar target bisa diisi).
        $stmt = db()->prepare("SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id JOIN user_branches ub ON ub.user_id = u.id
            WHERE u.company_id = ? AND u.is_active = 1 AND r.code IN ('cashier', 'sales', 'branch_admin') AND ub.branch_id IN ($in)" . ($onlyUser ? ' AND u.id = ' . (int) $onlyUser : ''));
        $stmt->execute(array_merge([$companyId], $ids));
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            $rows[(int) $uid] ??= ['trx' => 0, 'gross' => '0', 'returns' => '0', 'branches' => ''];
        }
        if (!$rows) {
            return [];
        }
        [$uin, $uids] = Reports::in(array_keys($rows));
        $stmt = db()->prepare("SELECT u.id, u.name, (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role,
                (SELECT amount FROM staff_targets t WHERE t.user_id = u.id AND t.period = ?) AS target FROM users u WHERE u.company_id = ? AND u.id IN ($uin)");
        $stmt->execute(array_merge([$period, $companyId], $uids));
        $info = [];
        foreach ($stmt->fetchAll() as $u) {
            $info[(int) $u['id']] = $u;
        }
        $rates = self::rates($companyId);
        // Proyeksi akhir bulan dari laju harian sampai hari ini.
        $days = (int) date('t', strtotime($period . '-01'));
        $elapsed = $period === date('Y-m', clock()) ? max(1, (int) date('j', clock())) : $days;
        $out = [];
        foreach ($rows as $uid => $r) {
            if (!isset($info[$uid])) {
                continue;
            }
            $net = bcsub($r['gross'], $r['returns'], 2);
            $target = $info[$uid]['target'];
            $pct = $target !== null && (float) $target > 0 ? round(100 * (float) $net / (float) $target, 1) : null;
            $bonus = $pct !== null && $pct >= 100;
            $rate = $rates['base'] + ($bonus ? $rates['bonus'] : 0);
            $out[] = ['user_id' => $uid, 'name' => $info[$uid]['name'], 'role' => (string) $info[$uid]['role'], 'branches' => $r['branches'], 'trx' => $r['trx'],
                'gross' => $r['gross'], 'returns' => $r['returns'], 'net' => $net, 'avg' => $r['trx'] ? bcdiv($r['gross'], (string) $r['trx'], 0) : '0',
                'target' => $target, 'pct' => $pct, 'projected' => bcdiv(bcmul($net, (string) $days, 2), (string) $elapsed, 0),
                'commission' => Num::round(bcdiv(bcmul(bccomp($net, '0', 2) > 0 ? $net : '0', (string) $rate, 6), '100', 6), 0), 'bonus' => $bonus];
        }
        usort($out, fn ($a, $b) => bccomp($b['net'], $a['net'], 2) ?: strcmp($a['name'], $b['name']));
        return $out;
    }

    /** Simpan target bulanan per pengguna (kosong = hapus). Hanya pengguna perusahaan ini. @return int jumlah perubahan */
    public static function saveTargets(array $user, string $period, array $amounts): int
    {
        $companyId = (int) $user['company_id'];
        $n = 0;
        foreach ($amounts as $uid => $raw) {
            $uid = (int) $uid;
            $s = db()->prepare('SELECT 1 FROM users WHERE id = ? AND company_id = ?');
            $s->execute([$uid, $companyId]);
            if (!$s->fetchColumn()) {
                continue;
            }
            $raw = str_replace('.', '', trim((string) $raw));
            if ($raw === '') {
                $del = db()->prepare('DELETE FROM staff_targets WHERE user_id = ? AND period = ?');
                $del->execute([$uid, $period]);
                $n += $del->rowCount();
                continue;
            }
            if (!preg_match('/^\d{1,13}$/D', $raw)) {
                throw new PosError('Target harus berupa nominal rupiah, misalnya 50000000.');
            }
            db()->prepare('INSERT INTO staff_targets (company_id, user_id, period, amount, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE amount = VALUES(amount), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)')
                ->execute([$companyId, $uid, $period, $raw, $user['id'], now()]);
            $n++;
        }
        return $n;
    }
}
