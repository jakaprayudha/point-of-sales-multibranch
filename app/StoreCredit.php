<?php
declare(strict_types=1);

/**
 * Saldo pelanggan (store credit): isi ulang di kasir (tunai/non-tunai, masuk shift), dipakai sebagai metode bayar "Saldo",
 * refund retur ke saldo, dan dikembalikan saat void. customers.credit_balance selalu sama dengan jumlah customer_credit_ledger.
 * Jurnal: isi ulang Dr Kas/Bank Cr Saldo pelanggan; pemakaian Dr Saldo pelanggan; refund retur ke saldo Cr Saldo pelanggan.
 */
final class StoreCredit
{
    public const METHOD = 'saldo';
    public const KINDS = ['topup' => 'Isi ulang', 'spend' => 'Dipakai belanja', 'refund' => 'Refund retur', 'reverse' => 'Koreksi void', 'adjust' => 'Penyesuaian', 'withdraw' => 'Dicairkan'];

    private static function post(int $companyId, int $customerId, string $kind, string $amount, array $extra, int $userId): void
    {
        db()->prepare('INSERT INTO customer_credit_ledger (company_id, customer_id, branch_id, kind, amount, method, shift_id, sale_id, return_id, doc_no, note, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $customerId, $extra['branch_id'] ?? null, $kind, $amount, $extra['method'] ?? null, $extra['shift_id'] ?? null, $extra['sale_id'] ?? null,
                $extra['return_id'] ?? null, $extra['doc_no'] ?? null, isset($extra['note']) ? mb_substr((string) $extra['note'], 0, 255) : null, $userId, now()]);
        db()->prepare('UPDATE customers SET credit_balance = credit_balance + ? WHERE id = ? AND company_id = ?')->execute([$amount, $customerId, $companyId]);
    }

    private static function lockBalance(int $companyId, int $customerId): string
    {
        $stmt = db()->prepare('SELECT credit_balance FROM customers WHERE id = ? AND company_id = ? FOR UPDATE');
        $stmt->execute([$customerId, $companyId]);
        $b = $stmt->fetchColumn();
        if ($b === false) {
            throw new PosError('Pelanggan tidak ditemukan.');
        }
        return (string) $b;
    }

    /** Isi ulang saldo di kasir (shift berjalan). Tunai menambah kas laci. */
    public static function topup(array $user, array $shift, int $customerId, string $amountRaw, string $method, string $note): array
    {
        $amount = Num::parse(str_replace('.', '', trim($amountRaw)), 0);
        if ($amount === null || Num::isZero($amount) || bccomp($amount, '100000000', 0) > 0) {
            throw new PosError('Isi nominal isi ulang.');
        }
        if (!isset(Pos::PAYMENT_METHODS[$method])) {
            throw new PosError('Pilih metode pembayaran isi ulang.');
        }
        $companyId = (int) $user['company_id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            self::lockBalance($companyId, $customerId);
            $branch = Company::findBranch($companyId, (int) $shift['branch_id']);
            $no = Pos::nextNumber($companyId, 'TOP', $branch['code']);
            self::post($companyId, $customerId, 'topup', $amount, ['branch_id' => $shift['branch_id'], 'method' => $method, 'shift_id' => $shift['id'], 'doc_no' => $no, 'note' => $note ?: null], (int) $user['id']);
            $pdo->commit();
            return ['doc_no' => $no, 'amount' => $amount, 'balance' => self::balance($companyId, $customerId)];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function balance(int $companyId, int $customerId): string
    {
        $stmt = db()->prepare('SELECT credit_balance FROM customers WHERE id = ? AND company_id = ?');
        $stmt->execute([$customerId, $companyId]);
        return (string) ($stmt->fetchColumn() ?: '0');
    }

    /** Checkout: validasi pemakaian saldo (di dalam transaksi). */
    public static function check(int $companyId, int $customerId, string $amount): void
    {
        $bal = self::lockBalance($companyId, $customerId);
        if (bccomp($amount, $bal, 2) > 0) {
            throw new PosError('Saldo pelanggan hanya Rp ' . Num::format($bal) . '.');
        }
    }

    public static function spend(int $companyId, int $customerId, int $saleId, string $saleNo, string $amount, int $branchId, int $userId): void
    {
        self::post($companyId, $customerId, 'spend', '-' . $amount, ['branch_id' => $branchId, 'sale_id' => $saleId, 'doc_no' => $saleNo], $userId);
    }

    /** Void: pemakaian saldo pada transaksi itu dikembalikan. */
    public static function onVoid(int $companyId, array $sale, int $userId): void
    {
        $stmt = db()->prepare("SELECT customer_id, SUM(amount) AS net FROM customer_credit_ledger WHERE sale_id = ? AND company_id = ? AND kind IN ('spend', 'reverse') GROUP BY customer_id");
        $stmt->execute([$sale['id'], $companyId]);
        foreach ($stmt->fetchAll() as $r) {
            if (bccomp((string) $r['net'], '0', 2) !== 0) {
                self::post($companyId, (int) $r['customer_id'], 'reverse', bcmul((string) $r['net'], '-1', 2), ['branch_id' => $sale['branch_id'], 'sale_id' => $sale['id'], 'doc_no' => $sale['sale_no'], 'note' => 'Void'], $userId);
            }
        }
    }

    /** Retur dengan pengembalian ke saldo. */
    public static function onReturn(int $companyId, array $sale, int $returnId, string $returnNo, string $amount, int $userId): void
    {
        if (empty($sale['customer_id'])) {
            throw new PosError('Refund ke saldo hanya untuk pelanggan terdaftar.');
        }
        self::post($companyId, (int) $sale['customer_id'], 'refund', $amount, ['branch_id' => $sale['branch_id'], 'sale_id' => $sale['id'], 'return_id' => $returnId, 'doc_no' => $returnNo], $userId);
    }

    public static function ledger(int $companyId, int $customerId, int $limit = 30): array
    {
        $stmt = db()->prepare("SELECT l.*, u.name AS user_name FROM customer_credit_ledger l JOIN users u ON u.id = l.created_by WHERE l.company_id = ? AND l.customer_id = ? ORDER BY l.id DESC LIMIT $limit");
        $stmt->execute([$companyId, $customerId]);
        return $stmt->fetchAll();
    }

    /** Isi ulang per metode dalam satu shift (untuk kas laci). */
    public static function shiftTopups(int $shiftId): array
    {
        $stmt = db()->prepare("SELECT method, SUM(amount) FROM customer_credit_ledger WHERE shift_id = ? AND kind = 'topup' GROUP BY method");
        $stmt->execute([$shiftId]);
        return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
