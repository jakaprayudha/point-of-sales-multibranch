<?php
declare(strict_types=1);

/** Piutang pelanggan dan hutang supplier: ringkasan, umur, dan alokasi pembayaran ke dokumen terlama. */
final class Finance
{
    public const RECEIVE_METHODS = ['cash' => 'Tunai', 'transfer' => 'Transfer Bank', 'qris' => 'QRIS', 'debit' => 'Kartu Debit', 'giro' => 'Giro / Cek'];

    /**
     * Alokasikan pembayaran ke dokumen terbuka (jatuh tempo terawal dulu). Pembayaran tidak boleh melebihi total terbuka.
     * $createDoc membuat dokumen pembayaran dan mengembalikan ID-nya.
     * @return array{id:int, allocated:int, amount:string}
     */
    public static function allocate(string $table, string $partyCol, int $companyId, int $partyId, string $amount, callable $createDoc,
        string $allocTable, string $docCol, string $targetCol): array
    {
        $pdo = db();
        // Bisa dipanggil di dalam transaksi lain (misalnya retur pembelian): ikut transaksi itu.
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare("SELECT id, amount, paid_amount FROM $table WHERE company_id = ? AND $partyCol = ? AND status = 'open' ORDER BY due_date, id FOR UPDATE");
            $stmt->execute([$companyId, $partyId]);
            $open = $stmt->fetchAll();
            $outstanding = array_reduce($open, fn ($c, $r) => bcadd($c, bcsub($r['amount'], $r['paid_amount'], 2), 2), '0');
            if (bccomp($outstanding, '0', 2) <= 0) {
                throw new PosError('Tidak ada tagihan terbuka.');
            }
            if (bccomp($amount, $outstanding, 2) > 0) {
                throw new PosError('Pembayaran melebihi total terbuka Rp ' . Num::format($outstanding) . '.');
            }
            $docId = $createDoc($amount);
            $left = $amount;
            $n = 0;
            $ins = $pdo->prepare("INSERT INTO $allocTable ($docCol, $targetCol, amount) VALUES (?, ?, ?)");
            foreach ($open as $r) {
                if (bccomp($left, '0', 2) <= 0) {
                    break;
                }
                $due = bcsub($r['amount'], $r['paid_amount'], 2);
                $take = bccomp($left, $due, 2) < 0 ? $left : $due;
                $paid = bcadd($r['paid_amount'], $take, 2);
                $pdo->prepare("UPDATE $table SET paid_amount = ?, status = ? WHERE id = ?")
                    ->execute([$paid, bccomp($paid, $r['amount'], 2) >= 0 ? 'paid' : 'open', $r['id']]);
                $ins->execute([$docId, $r['id'], $take]);
                $left = bcsub($left, $take, 2);
                $n++;
            }
            if ($own) {
                $pdo->commit();
            }
            return ['id' => $docId, 'allocated' => $n, 'amount' => $amount];
        } catch (Throwable $ex) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /** Ringkasan piutang per pelanggan dengan umur: belum jatuh tempo, 1–30, 31–60, >60 hari. */
    public static function receivablesSummary(int $companyId, ?array $branchIds): array
    {
        $where = "r.company_id = ? AND r.status = 'open'";
        $params = [$companyId];
        if ($branchIds !== null) {
            $where .= ' AND r.branch_id IN (' . implode(',', array_fill(0, max(1, count($branchIds)), '?')) . ')';
            $params = array_merge($params, $branchIds ?: [0]);
        }
        $stmt = db()->prepare("SELECT c.id, c.code, c.name, c.phone, c.credit_limit, COUNT(r.id) AS docs,
                SUM(r.amount - r.paid_amount) AS outstanding,
                SUM(CASE WHEN r.due_date >= CURDATE() THEN r.amount - r.paid_amount ELSE 0 END) AS current_amt,
                SUM(CASE WHEN DATEDIFF(CURDATE(), r.due_date) BETWEEN 1 AND 30 THEN r.amount - r.paid_amount ELSE 0 END) AS d30,
                SUM(CASE WHEN DATEDIFF(CURDATE(), r.due_date) BETWEEN 31 AND 60 THEN r.amount - r.paid_amount ELSE 0 END) AS d60,
                SUM(CASE WHEN DATEDIFF(CURDATE(), r.due_date) > 60 THEN r.amount - r.paid_amount ELSE 0 END) AS d90,
                MIN(r.due_date) AS next_due
            FROM receivables r JOIN customers c ON c.id = r.customer_id WHERE $where GROUP BY c.id ORDER BY d90 DESC, d60 DESC, outstanding DESC");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function customerReceivables(int $companyId, int $customerId): array
    {
        $stmt = db()->prepare('SELECT r.*, s.sale_no, b.code AS branch_code FROM receivables r JOIN sales s ON s.id = r.sale_id JOIN branches b ON b.id = r.branch_id
            WHERE r.company_id = ? AND r.customer_id = ? ORDER BY r.status = \'open\' DESC, r.due_date, r.id');
        $stmt->execute([$companyId, $customerId]);
        $rows = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT cr.*, u.name AS user_name FROM customer_receipts cr JOIN users u ON u.id = cr.created_by WHERE cr.company_id = ? AND cr.customer_id = ? ORDER BY cr.id DESC');
        $stmt->execute([$companyId, $customerId]);
        return ['receivables' => $rows, 'receipts' => $stmt->fetchAll()];
    }

    public static function receiveFromCustomer(array $user, int $customerId, string $amountRaw, string $method, string $reference): array
    {
        $companyId = (int) $user['company_id'];
        $amount = Num::parse(str_replace('.', '', $amountRaw), 2);
        if ($amount === null || Num::isZero($amount)) {
            throw new PosError('Isi jumlah pembayaran.');
        }
        if (!isset(self::RECEIVE_METHODS[$method])) {
            throw new PosError('Pilih metode pembayaran.');
        }
        return self::allocate('receivables', 'customer_id', $companyId, $customerId, $amount, function (string $amount) use ($user, $companyId, $customerId, $method, $reference): int {
            $code = $user['branch']['code'] ?? 'HO';
            $no = Pos::nextNumber($companyId, 'RCV', $code);
            db()->prepare('INSERT INTO customer_receipts (company_id, customer_id, receipt_no, amount, method, reference, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $customerId, $no, $amount, $method, mb_substr(trim($reference), 0, 60) ?: null, $user['id'], now()]);
            return (int) db()->lastInsertId();
        }, 'receivable_allocations', 'receipt_id', 'receivable_id');
    }
}
