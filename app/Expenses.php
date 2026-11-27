<?php
declare(strict_types=1);

/**
 * Biaya operasional per lokasi (PRD 11: expense recording sederhana).
 * Metode "drawer" = dibayar dari laci kasir: wajib shift berjalan dan mengurangi kas seharusnya saat tutup shift.
 * Pembatalan memakai alasan (tidak dihapus) agar jejak audit utuh.
 */
final class Expenses
{
    public const METHODS = ['drawer' => 'Kas laci kasir', 'cash' => 'Kas kecil / brankas', 'transfer' => 'Transfer bank', 'qris' => 'QRIS / e-wallet', 'debit' => 'Kartu debit'];

    public const DEFAULT_CATEGORIES = [
        ['Listrik, air & internet', '6101'], ['Sewa tempat', '6102'], ['Gaji & upah harian', '6103'], ['Transport & ongkir', '6104'],
        ['Perlengkapan toko', '6105'], ['Konsumsi', '6106'], ['Perbaikan & perawatan', '6107'], ['Lain-lain', '6199'],
    ];

    /** Kategori aktif; kategori bawaan dibuat otomatis untuk perusahaan yang belum punya. */
    public static function categories(int $companyId, bool $activeOnly = true): array
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM expense_categories WHERE company_id = ?');
        $stmt->execute([$companyId]);
        if ((int) $stmt->fetchColumn() === 0) {
            $ins = db()->prepare('INSERT IGNORE INTO expense_categories (company_id, name, account_code, created_at) VALUES (?, ?, ?, ?)');
            foreach (self::DEFAULT_CATEGORIES as [$name, $code]) {
                $ins->execute([$companyId, $name, $code, now()]);
            }
        }
        $stmt = db()->prepare('SELECT * FROM expense_categories WHERE company_id = ?' . ($activeOnly ? ' AND is_active = 1' : '') . ' ORDER BY name');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    /** @return array{id:int, expense_no:string} */
    public static function create(array $user, array $branch, array $d): array
    {
        $companyId = (int) $user['company_id'];
        $amount = Num::parse(str_replace('.', '', trim((string) ($d['amount'] ?? ''))), 0);
        if ($amount === null || Num::isZero($amount) || bccomp($amount, '1000000000', 0) > 0) {
            throw new PosError('Isi nominal biaya, misalnya 150000.');
        }
        $stmt = db()->prepare('SELECT id FROM expense_categories WHERE id = ? AND company_id = ? AND is_active = 1');
        $stmt->execute([(int) ($d['category_id'] ?? 0), $companyId]);
        $catId = (int) $stmt->fetchColumn() ?: throw new PosError('Pilih kategori biaya.');
        $method = (string) ($d['method'] ?? '');
        if (!isset(self::METHODS[$method])) {
            throw new PosError('Pilih cara bayar.');
        }
        $desc = trim((string) ($d['description'] ?? ''));
        if (mb_strlen($desc) < 3) {
            throw new PosError('Tulis keterangan biaya (minimal 3 karakter).');
        }
        $date = (string) ($d['expense_date'] ?? today());
        $dt = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date || $date > today() || $date < date('Y-m-d', clock() - 62 * 86400)) {
            throw new PosError('Tanggal biaya tidak valid (maksimal 2 bulan ke belakang, tidak boleh di masa depan).');
        }
        $shiftId = null;
        if ($method === 'drawer') {
            // Dari laci: harus shift kasir pengguna ini yang sedang berjalan, dan kas laci cukup.
            $shift = Pos::openShift($user, (int) $branch['id']) ?? throw new PosError('Kas laci hanya bisa dipakai saat shift kasir Anda berjalan.');
            if ($date !== today()) {
                throw new PosError('Biaya dari laci kasir dicatat pada hari yang sama.');
            }
            $expected = Pos::shiftSummary($shift)['expected_cash'];
            if (bccomp($amount, $expected, 2) > 0) {
                throw new PosError('Kas di laci hanya Rp ' . Num::format($expected) . '.');
            }
            $shiftId = (int) $shift['id'];
        }
        $no = Pos::nextNumber($companyId, 'EXP', $branch['code']);
        db()->prepare('INSERT INTO expenses (company_id, branch_id, category_id, expense_no, expense_date, amount, method, shift_id, description, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $branch['id'], $catId, $no, $date, $amount, $method, $shiftId, mb_substr($desc, 0, 255), $user['id'], now()]);
        return ['id' => (int) db()->lastInsertId(), 'expense_no' => $no];
    }

    public static function void(array $user, int $id, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
        }
        $stmt = db()->prepare('SELECT e.*, sh.status AS shift_status FROM expenses e LEFT JOIN cashier_shifts sh ON sh.id = e.shift_id WHERE e.id = ? AND e.company_id = ?');
        $stmt->execute([$id, $user['company_id']]);
        $e = $stmt->fetch();
        if (!$e || $e['voided_at']) {
            throw new PosError('Biaya tidak ditemukan atau sudah dibatalkan.');
        }
        if (!isset($user['branches'][(int) $e['branch_id']])) {
            throw new PosError('Biaya ini di lokasi yang tidak dapat Anda akses.');
        }
        if ($e['shift_id'] && $e['shift_status'] !== 'open') {
            throw new PosError('Shift kasir biaya ini sudah ditutup; catat koreksi sebagai biaya/pendapatan lain.');
        }
        db()->prepare('UPDATE expenses SET voided_at = ?, voided_by = ?, void_reason = ? WHERE id = ? AND voided_at IS NULL')->execute([now(), $user['id'], mb_substr($reason, 0, 255), $id]);
        return $e;
    }

    /** Daftar dan total per kategori untuk lokasi & periode. */
    public static function list(int $companyId, array $branchIds, string $from, string $to): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $stmt = db()->prepare("SELECT e.*, c.name AS category, b.code AS branch_code, u.name AS user_name FROM expenses e JOIN expense_categories c ON c.id = e.category_id
            JOIN branches b ON b.id = e.branch_id JOIN users u ON u.id = e.created_by
            WHERE e.company_id = ? AND e.branch_id IN ($in) AND e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC, e.id DESC LIMIT 500");
        $stmt->execute(array_merge([$companyId], $ids, [$from, $to]));
        $rows = $stmt->fetchAll();
        $byCat = [];
        $total = '0';
        foreach ($rows as $r) {
            if ($r['voided_at']) {
                continue;
            }
            $byCat[$r['category']] = bcadd($byCat[$r['category']] ?? '0', $r['amount'], 2);
            $total = bcadd($total, $r['amount'], 2);
        }
        arsort($byCat);
        return ['rows' => $rows, 'by_category' => $byCat, 'total' => $total];
    }

    /** Total biaya (tidak batal) per lokasi untuk periode: branch_id => nilai. */
    public static function totalsByBranch(int $companyId, array $branchIds, string $from, string $to): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $stmt = db()->prepare("SELECT branch_id, SUM(amount) FROM expenses WHERE company_id = ? AND branch_id IN ($in) AND expense_date BETWEEN ? AND ? AND voided_at IS NULL GROUP BY branch_id");
        $stmt->execute(array_merge([$companyId], $ids, [$from, $to]));
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
