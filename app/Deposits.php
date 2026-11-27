<?php
declare(strict_types=1);

/**
 * Pecahan uang saat tutup shift dan setoran kas toko ke bank.
 * Kas belum disetor per cabang = Σ (kas dihitung − saldo awal) shift yang sudah ditutup
 *   − biaya dibayar dari kas kecil/brankas − setoran bank (yang tidak dibatalkan).
 * Setoran dicatat cabang (status menunggu), diverifikasi kantor pusat dengan mutasi rekening.
 */
final class Deposits
{
    /** Pecahan rupiah yang umum di laci kasir. */
    public const DENOMS = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 200, 100];
    public const STATUS = ['pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'void' => 'Dibatalkan'];

    /**
     * Baca jumlah lembar/keping per pecahan dari form. @return array{0: ?array, 1: string} [pecahan => jumlah | null bila kosong, total]
     */
    public static function parseDenoms(array $in): array
    {
        $out = [];
        $total = 0;
        foreach (self::DENOMS as $d) {
            $v = trim((string) ($in[$d] ?? ''));
            if ($v === '' || $v === '0') {
                continue;
            }
            if (!preg_match('/^\d{1,5}$/D', $v)) {
                throw new PosError('Jumlah lembar/keping harus bilangan bulat.');
            }
            $out[$d] = (int) $v;
            $total += $d * (int) $v;
        }
        return [$out ?: null, (string) $total];
    }

    /** Kas belum disetor per cabang (sejak pencatatan dimulai). */
    public static function undeposited(int $companyId, int $branchId): string
    {
        $q = function (string $sql) use ($companyId, $branchId): string {
            $s = db()->prepare($sql);
            $s->execute([$companyId, $branchId]);
            return (string) $s->fetchColumn();
        };
        $shifts = $q("SELECT COALESCE(SUM(closing_cash - opening_cash), 0) FROM cashier_shifts WHERE company_id = ? AND branch_id = ? AND status = 'closed'");
        $petty = $q("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE company_id = ? AND branch_id = ? AND method = 'cash' AND voided_at IS NULL");
        $dep = $q("SELECT COALESCE(SUM(amount), 0) FROM cash_deposits WHERE company_id = ? AND branch_id = ? AND status <> 'void'");
        return bcsub(bcsub($shifts, $petty, 2), $dep, 2);
    }

    public static function create(array $user, array $branch, array $d): array
    {
        $amount = Num::parse(str_replace('.', '', trim((string) ($d['amount'] ?? ''))), 0);
        if ($amount === null || Num::isZero($amount)) {
            throw new PosError('Isi nominal setoran.');
        }
        $account = trim((string) ($d['bank_account'] ?? ''));
        if (mb_strlen($account) < 3 || mb_strlen($account) > 80) {
            throw new PosError('Isi rekening tujuan, misalnya "BCA 1234567890".');
        }
        $date = (string) ($d['deposit_date'] ?? today());
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || $date > today() || $date < date('Y-m-d', clock() - 31 * 86400)) {
            throw new PosError('Tanggal setoran tidak valid (maksimal 31 hari ke belakang).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Kunci cabang agar dua setoran bersamaan tidak melebihi kas yang ada.
            $pdo->prepare('SELECT id FROM branches WHERE id = ? FOR UPDATE')->execute([$branch['id']]);
            $left = self::undeposited((int) $user['company_id'], (int) $branch['id']);
            if (bccomp($amount, $left, 2) > 0) {
                throw new PosError('Melebihi kas belum disetor (Rp ' . Num::format($left) . ').');
            }
            $no = Pos::nextNumber((int) $user['company_id'], 'DEP', $branch['code']);
            $pdo->prepare('INSERT INTO cash_deposits (company_id, branch_id, deposit_no, deposit_date, amount, bank_account, reference, note, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['company_id'], $branch['id'], $no, $date, $amount, $account, mb_substr(trim((string) ($d['reference'] ?? '')), 0, 60) ?: null,
                    mb_substr(trim((string) ($d['note'] ?? '')), 0, 255) ?: null, $user['id'], now()]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            return ['id' => $id, 'deposit_no' => $no, 'amount' => $amount];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Verifikasi (cocok dengan mutasi bank) atau batal. */
    public static function decide(array $user, int $id, string $action, string $note): array
    {
        $stmt = db()->prepare('SELECT * FROM cash_deposits WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $user['company_id']]);
        $d = $stmt->fetch();
        if (!$d || !isset($user['branches'][(int) $d['branch_id']])) {
            throw new PosError('Setoran tidak ditemukan.');
        }
        if ($d['status'] !== 'pending') {
            throw new PosError('Setoran ini sudah ' . mb_strtolower(self::STATUS[$d['status']]) . '.');
        }
        if ($action === 'verify') {
            if ($user['scope'] !== 'company') {
                throw new PosError('Verifikasi setoran dilakukan kantor pusat.');
            }
            $status = 'verified';
        } elseif ($action === 'void') {
            if (mb_strlen(trim($note)) < 5) {
                throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
            }
            $status = 'void';
        } else {
            throw new PosError('Aksi tidak dikenal.');
        }
        db()->prepare('UPDATE cash_deposits SET status = ?, verified_by = ?, verified_at = ?, verify_note = ? WHERE id = ? AND status = \'pending\'')
            ->execute([$status, $user['id'], now(), mb_substr(trim($note), 0, 255) ?: null, $id]);
        return $d + ['new_status' => $status];
    }

    public static function list(int $companyId, array $branchIds, string $from, string $to, string $status = ''): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $p = array_merge([$companyId], $ids, [$from, $to]);
        $w = '';
        if (isset(self::STATUS[$status])) {
            $w = ' AND d.status = ?';
            $p[] = $status;
        }
        $stmt = db()->prepare("SELECT d.*, b.code AS branch_code, b.name AS branch_name, u.name AS user_name, v.name AS verifier FROM cash_deposits d
            JOIN branches b ON b.id = d.branch_id JOIN users u ON u.id = d.created_by LEFT JOIN users v ON v.id = d.verified_by
            WHERE d.company_id = ? AND d.branch_id IN ($in) AND d.deposit_date BETWEEN ? AND ?$w ORDER BY d.deposit_date DESC, d.id DESC LIMIT 300");
        $stmt->execute($p);
        return $stmt->fetchAll();
    }
}
