<?php
declare(strict_types=1);

/**
 * Laporan tutup harian per cabang (PRD 11: daily closing report): penjualan, metode bayar, retur, void,
 * uang muka, biaya, kas laci semua shift (seharusnya vs dihitung), dan stok yang perlu perhatian.
 * Admin Cabang mengirim laporan ke kantor pusat; HO melihat cabang yang belum tutup.
 */
final class Closing
{
    public static function build(int $companyId, int $branchId, string $date): array
    {
        $pdo = db();
        $one = function (string $sql, array $p) use ($pdo) {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return $s->fetch();
        };
        $all = function (string $sql, array $p) use ($pdo) {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        $from = $date . ' 00:00:00';
        $to = date('Y-m-d', strtotime($date) + 86400) . ' 00:00:00';
        $sales = $one("SELECT COUNT(*) AS trx, COALESCE(SUM(subtotal), 0) AS gross, COALESCE(SUM(discount_total + promo_total + voucher_amount), 0) AS discount, COALESCE(SUM(total), 0) AS net,
                COALESCE(SUM(change_amount), 0) AS change_total FROM sales WHERE company_id = ? AND branch_id = ? AND status = 'completed' AND created_at >= ? AND created_at < ?",
            [$companyId, $branchId, $from, $to]);
        $voids = $one("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS v FROM sales WHERE company_id = ? AND branch_id = ? AND status = 'void' AND created_at >= ? AND created_at < ?",
            [$companyId, $branchId, $from, $to]);
        $methods = [];
        foreach ($all("SELECT p.method, SUM(p.amount) AS amount FROM payments p JOIN sales s ON s.id = p.sale_id
            WHERE s.company_id = ? AND s.branch_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? GROUP BY p.method", [$companyId, $branchId, $from, $to]) as $m) {
            $methods[$m['method']] = $m['method'] === 'cash' ? bcsub($m['amount'], $sales['change_total'], 2) : $m['amount'];
        }
        $returns = $one("SELECT COUNT(*) AS n, COALESCE(SUM(refund_amount), 0) AS v FROM sales_returns WHERE company_id = ? AND branch_id = ? AND created_at >= ? AND created_at < ?",
            [$companyId, $branchId, $from, $to]);
        $dp = $one("SELECT COALESCE(SUM(CASE WHEN op.kind = 'dp' THEN op.amount END), 0) AS dp_in, COALESCE(SUM(CASE WHEN op.kind <> 'dp' THEN op.amount END), 0) AS dp_out
            FROM order_payments op JOIN sales_orders o ON o.id = op.order_id WHERE o.company_id = ? AND o.branch_id = ? AND op.created_at >= ? AND op.created_at < ?",
            [$companyId, $branchId, $from, $to]);
        $expenses = $all("SELECT e.expense_no, e.amount, e.method, e.description, c.name AS category FROM expenses e JOIN expense_categories c ON c.id = e.category_id
            WHERE e.company_id = ? AND e.branch_id = ? AND e.expense_date = ? AND e.voided_at IS NULL ORDER BY e.id", [$companyId, $branchId, $date]);
        $expTotal = array_reduce($expenses, fn ($c, $e) => bcadd($c, $e['amount'], 2), '0');
        $shifts = $all("SELECT sh.*, u.name AS cashier FROM cashier_shifts sh JOIN users u ON u.id = sh.user_id
            WHERE sh.company_id = ? AND sh.branch_id = ? AND sh.opened_at >= ? AND sh.opened_at < ? ORDER BY sh.opened_at", [$companyId, $branchId, $from, $to]);
        $cash = ['opening' => '0', 'expected' => '0', 'counted' => '0', 'difference' => '0', 'open' => 0];
        foreach ($shifts as &$sh) {
            $sum = Pos::shiftSummary($sh);
            $sh['expected'] = $sh['status'] === 'open' ? $sum['expected_cash'] : $sh['expected_cash'];
            $sh['trx'] = $sum['trx'];
            $sh['sales'] = $sum['sales'];
            $cash['opening'] = bcadd($cash['opening'], $sh['opening_cash'], 2);
            $cash['expected'] = bcadd($cash['expected'], (string) $sh['expected'], 2);
            if ($sh['status'] === 'open') {
                $cash['open']++;
            } else {
                $cash['counted'] = bcadd($cash['counted'], (string) $sh['closing_cash'], 2);
                $cash['difference'] = bcadd($cash['difference'], (string) $sh['difference'], 2);
            }
        }
        unset($sh);
        $stock = Stock::overview($companyId, [$branchId], [])['kpi'];
        $trf = $one("SELECT SUM(to_branch_id = ? AND DATE(received_at) = ?) AS received, SUM(from_branch_id = ? AND DATE(dispatched_at) = ?) AS sent,
                SUM(to_branch_id = ? AND status = 'dispatched') AS transit FROM transfers WHERE company_id = ?", [$branchId, $date, $branchId, $date, $branchId, $companyId]);
        $deposits = $all("SELECT deposit_no, amount, bank_account, status FROM cash_deposits WHERE company_id = ? AND branch_id = ? AND deposit_date = ? AND status <> 'void' ORDER BY id",
            [$companyId, $branchId, $date]);
        $closing = $one('SELECT c.*, u.name AS submitted_by_name FROM daily_closings c JOIN users u ON u.id = c.submitted_by WHERE c.branch_id = ? AND c.closing_date = ?', [$branchId, $date]);
        return [
            'date' => $date, 'sales' => $sales, 'voids' => $voids, 'methods' => $methods, 'returns' => $returns, 'dp' => $dp,
            'expenses' => $expenses, 'expense_total' => $expTotal, 'shifts' => $shifts, 'cash' => $cash, 'stock' => $stock,
            'transfers' => $trf, 'closing' => $closing ?: null, 'deposits' => $deposits, 'undeposited' => Deposits::undeposited($companyId, $branchId),
            'net_after' => bcsub(bcsub($sales['net'], $returns['v'], 2), $expTotal, 2),
        ];
    }

    /** Kirim laporan tutup harian (snapshot angka disimpan). Shift harus sudah ditutup semua. */
    public static function submit(array $user, array $branch, string $date, string $note): void
    {
        $r = self::build((int) $user['company_id'], (int) $branch['id'], $date);
        if ($r['closing']) {
            throw new PosError('Laporan tutup tanggal ini sudah dikirim.');
        }
        if ($r['cash']['open'] > 0) {
            throw new PosError('Masih ada ' . $r['cash']['open'] . ' shift kasir berjalan. Tutup semua shift sebelum mengirim laporan.');
        }
        if ($date > today()) {
            throw new PosError('Tanggal belum terjadi.');
        }
        $totals = ['trx' => (int) $r['sales']['trx'], 'net' => $r['sales']['net'], 'returns' => $r['returns']['v'], 'expenses' => $r['expense_total'],
            'cash_expected' => $r['cash']['expected'], 'cash_counted' => $r['cash']['counted'], 'cash_difference' => $r['cash']['difference'], 'methods' => $r['methods']];
        db()->prepare('INSERT INTO daily_closings (company_id, branch_id, closing_date, totals, note, submitted_by, submitted_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$user['company_id'], $branch['id'], $date, json_encode($totals), mb_substr(trim($note), 0, 255) ?: null, $user['id'], now()]);
    }

    /** Status tutup harian semua cabang untuk satu tanggal (tampilan HO). */
    public static function status(int $companyId, array $storeIds, string $date): array
    {
        [$in, $ids] = Reports::in($storeIds);
        $stmt = db()->prepare("SELECT b.id, b.code, b.name, c.totals, c.submitted_at, u.name AS submitted_by_name FROM branches b
            LEFT JOIN daily_closings c ON c.branch_id = b.id AND c.closing_date = ? LEFT JOIN users u ON u.id = c.submitted_by
            WHERE b.company_id = ? AND b.id IN ($in) ORDER BY b.name");
        $stmt->execute(array_merge([$date, $companyId], $ids));
        return $stmt->fetchAll();
    }
}
