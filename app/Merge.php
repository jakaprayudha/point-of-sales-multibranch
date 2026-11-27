<?php
declare(strict_types=1);

/**
 * Gabung data ganda: pelanggan (riwayat, piutang, poin, voucher pindah ke pelanggan tujuan) dan varian
 * (stok, roll, ledger, transaksi, harga pindah ke varian tujuan). Data sumber tidak dihapus, hanya dinonaktifkan,
 * sehingga jejak audit tetap ada. Semua dalam satu transaksi.
 */
final class Merge
{
    private const CUSTOMER_TABLES = ['sales', 'sales_orders', 'receivables', 'customer_receipts', 'loyalty_ledger', 'vouchers', 'receivable_reminders'];
    private const VARIANT_TABLES = ['sale_lines', 'rolls', 'inventory_movements', 'stock_reservations', 'sales_order_lines', 'purchase_order_lines', 'purchase_request_lines',
        'goods_receipt_lines', 'transfer_lines', 'stock_opname_lines', 'purchase_return_lines', 'price_list_items'];

    /** Dugaan pelanggan ganda: nomor telepon sama (angka saja) atau nama sama. */
    public static function customerDuplicates(int $companyId): array
    {
        $stmt = db()->prepare("SELECT id, code, name, phone, email, points_balance, (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id) AS trx,
                (SELECT COALESCE(SUM(amount - paid_amount), 0) FROM receivables r WHERE r.customer_id = c.id AND r.status = 'open') AS outstanding
            FROM customers c WHERE company_id = ? AND is_active = 1 ORDER BY id");
        $stmt->execute([$companyId]);
        $groups = [];
        foreach ($stmt->fetchAll() as $c) {
            $keys = ['n:' . preg_replace('/\s+/', ' ', mb_strtolower(trim($c['name'])))];
            $digits = preg_replace('/\D/', '', (string) $c['phone']);
            if (strlen($digits) >= 8) {
                $keys[] = 'p:' . substr($digits, -9);
            }
            foreach ($keys as $k) {
                $groups[$k][$c['id']] = $c;
            }
        }
        $out = [];
        $seen = [];
        foreach ($groups as $k => $rows) {
            if (count($rows) < 2) {
                continue;
            }
            $sig = implode(',', array_keys($rows));
            if (isset($seen[$sig])) {
                continue;
            }
            $seen[$sig] = true;
            $out[] = ['reason' => str_starts_with($k, 'p:') ? 'Telepon sama' : 'Nama sama', 'rows' => array_values($rows)];
        }
        return $out;
    }

    public static function customers(array $user, int $sourceId, int $targetId): array
    {
        $companyId = (int) $user['company_id'];
        if ($sourceId === $targetId) {
            throw new PosError('Pilih dua pelanggan yang berbeda.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM customers WHERE id IN (?, ?) AND company_id = ? FOR UPDATE');
            $stmt->execute([$sourceId, $targetId, $companyId]);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[(int) $r['id']] = $r;
            }
            [$src, $dst] = [$rows[$sourceId] ?? null, $rows[$targetId] ?? null];
            if (!$src || !$dst) {
                throw new PosError('Pelanggan tidak ditemukan.');
            }
            if (!$dst['is_active']) {
                throw new PosError('Pelanggan tujuan nonaktif.');
            }
            $moved = [];
            foreach (self::CUSTOMER_TABLES as $t) {
                $u = $pdo->prepare("UPDATE $t SET customer_id = ? WHERE customer_id = ?");
                $u->execute([$targetId, $sourceId]);
                $moved[$t] = $u->rowCount();
            }
            // Saldo poin mengikuti buku poin yang sudah pindah.
            $pdo->prepare('UPDATE customers SET points_balance = (SELECT COALESCE(SUM(points), 0) FROM loyalty_ledger WHERE customer_id = ?) WHERE id = ?')->execute([$targetId, $targetId]);
            // Kolom kosong di tujuan diisi dari sumber.
            $fill = [];
            foreach (['phone', 'email', 'address', 'tax_id', 'birth_date', 'group_id'] as $col) {
                if (($dst[$col] === null || $dst[$col] === '') && $src[$col] !== null && $src[$col] !== '') {
                    $fill[$col] = $src[$col];
                }
            }
            if ($fill) {
                $pdo->prepare('UPDATE customers SET ' . implode(', ', array_map(fn ($c) => "$c = ?", array_keys($fill))) . ', updated_at = ? WHERE id = ?')
                    ->execute(array_merge(array_values($fill), [now(), $targetId]));
            }
            $pdo->prepare("UPDATE customers SET is_active = 0, points_balance = 0, note = ?, updated_at = ? WHERE id = ?")
                ->execute([mb_substr("Digabung ke {$dst['code']} {$dst['name']}", 0, 255), now(), $sourceId]);
            $pdo->commit();
            return ['source' => $src, 'target' => $dst, 'moved' => $moved, 'filled' => array_keys($fill)];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Dugaan varian ganda: nama produk + warna + motif sama pada varian aktif berbeda. */
    public static function variantDuplicates(int $companyId): array
    {
        $stmt = db()->prepare("SELECT v.id, v.sku, v.barcode, v.color_name, v.pattern, v.price, p.name, p.code, p.sell_mode,
                (SELECT COALESCE(SUM(remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.status NOT IN ('empty', 'lost'))
                + (SELECT COALESCE(SUM(qty), 0) FROM inventory_balances b WHERE b.variant_id = v.id) AS stock
            FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.is_active = 1 ORDER BY v.id");
        $stmt->execute([$companyId]);
        $g = [];
        foreach ($stmt->fetchAll() as $v) {
            $k = implode('|', array_map(fn ($x) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $x))), [$v['name'], $v['color_name'], $v['pattern'], $v['sell_mode']]));
            $g[$k][] = $v;
        }
        return array_values(array_filter($g, fn ($rows) => count($rows) > 1));
    }

    public static function variants(array $user, int $sourceId, int $targetId): array
    {
        $companyId = (int) $user['company_id'];
        if ($sourceId === $targetId) {
            throw new PosError('Pilih dua varian yang berbeda.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT v.*, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id IN (?, ?) AND v.company_id = ? FOR UPDATE');
            $stmt->execute([$sourceId, $targetId, $companyId]);
            $rows = [];
            foreach ($stmt->fetchAll() as $r) {
                $rows[(int) $r['id']] = $r;
            }
            [$src, $dst] = [$rows[$sourceId] ?? null, $rows[$targetId] ?? null];
            if (!$src || !$dst) {
                throw new PosError('Varian tidak ditemukan.');
            }
            if ($src['sell_mode'] !== $dst['sell_mode']) {
                throw new PosError('Mode jual berbeda (kain per meter vs pcs): tidak dapat digabung.');
            }
            // HPP rata-rata tertimbang stok kedua varian.
            $srcOn = Stock::companyOnHand($sourceId);
            $dstOn = Stock::companyOnHand($targetId);
            $cost = $dst['cost_price'];
            if ($src['cost_price'] !== null && bccomp(bcadd($srcOn, $dstOn, 3), '0', 3) > 0) {
                $cost = $dst['cost_price'] === null ? $src['cost_price'] : Num::round(bcdiv(bcadd(bcmul($srcOn, (string) $src['cost_price'], 6), bcmul($dstOn, (string) $dst['cost_price'], 6), 6), bcadd($srcOn, $dstOn, 3), 6), 2);
            }
            // Saldo pcs per lokasi dijumlahkan.
            $bal = $pdo->prepare('SELECT branch_id, company_id, qty FROM inventory_balances WHERE variant_id = ? FOR UPDATE');
            $bal->execute([$sourceId]);
            foreach ($bal->fetchAll() as $b) {
                $pdo->prepare('INSERT INTO inventory_balances (company_id, branch_id, variant_id, qty, updated_at) VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty), updated_at = VALUES(updated_at)')->execute([$b['company_id'], $b['branch_id'], $targetId, $b['qty'], now()]);
            }
            $pdo->prepare('DELETE FROM inventory_balances WHERE variant_id = ?')->execute([$sourceId]);
            // Aturan stok min/maks: yang sudah ada di tujuan dipertahankan.
            $pdo->prepare('DELETE s FROM stock_rules s JOIN stock_rules t ON t.branch_id = s.branch_id AND t.variant_id = ? WHERE s.variant_id = ?')->execute([$targetId, $sourceId]);
            $pdo->prepare('UPDATE stock_rules SET variant_id = ? WHERE variant_id = ?')->execute([$targetId, $sourceId]);
            $moved = [];
            foreach (self::VARIANT_TABLES as $t) {
                $u = $pdo->prepare("UPDATE $t SET variant_id = ? WHERE variant_id = ?");
                $u->execute([$targetId, $sourceId]);
                $moved[$t] = $u->rowCount();
            }
            $pdo->prepare('UPDATE product_variants SET cost_price = ?, updated_at = ? WHERE id = ?')->execute([$cost, now(), $targetId]);
            $pdo->prepare('UPDATE product_variants SET is_active = 0, cost_price = NULL, updated_at = ? WHERE id = ?')->execute([now(), $sourceId]);
            $pdo->commit();
            return ['source' => $src, 'target' => $dst, 'moved' => $moved, 'cost' => $cost];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }
}
