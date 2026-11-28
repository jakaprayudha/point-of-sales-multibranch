<?php
declare(strict_types=1);

/**
 * Barang titipan (konsinyasi). Produk dengan consignment_supplier_id adalah milik supplier:
 * - penerimaan (GRN) tidak menambah hutang supplier;
 * - HPP penjualannya dicatat sebagai Hutang konsinyasi (bukan pengurang persediaan milik sendiri);
 * - tagihan konsinyasi per supplier = nilai pokok barang titipan yang terjual − yang diretur pelanggan,
 *   menjadi hutang supplier biasa (dibayar lewat Finance › Payables).
 */
final class Consignment
{
    /** Penjualan & retur barang titipan supplier yang belum ditagihkan sampai $to. */
    public static function pending(int $companyId, int $supplierId, string $to): array
    {
        $end = date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00';
        $stmt = db()->prepare("SELECT l.id, s.sale_no, s.created_at, l.description, l.base_qty, l.unit_cost, ROUND(l.base_qty * COALESCE(l.unit_cost, 0), 2) AS value
            FROM sale_lines l JOIN sales s ON s.id = l.sale_id JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
            WHERE s.company_id = ? AND s.status = 'completed' AND p.consignment_supplier_id = ? AND l.consignment_settlement_id IS NULL AND s.created_at < ?
            ORDER BY s.created_at, l.id");
        $stmt->execute([$companyId, $supplierId, $end]);
        $sold = $stmt->fetchAll();
        $stmt = db()->prepare("SELECT rl.id, r.return_no, r.created_at, l.description, rl.base_qty, l.unit_cost, ROUND(rl.base_qty * COALESCE(l.unit_cost, 0), 2) AS value
            FROM sales_return_lines rl JOIN sales_returns r ON r.id = rl.return_id JOIN sale_lines l ON l.id = rl.sale_line_id JOIN product_variants v ON v.id = l.variant_id
            JOIN products p ON p.id = v.product_id WHERE r.company_id = ? AND p.consignment_supplier_id = ? AND rl.consignment_settlement_id IS NULL AND r.created_at < ?
            ORDER BY r.created_at, rl.id");
        $stmt->execute([$companyId, $supplierId, $end]);
        $ret = $stmt->fetchAll();
        $sv = array_reduce($sold, fn ($c, $r) => bcadd($c, (string) $r['value'], 2), '0');
        $rv = array_reduce($ret, fn ($c, $r) => bcadd($c, (string) $r['value'], 2), '0');
        return ['sold' => $sold, 'returns' => $ret, 'sold_value' => $sv, 'return_value' => $rv, 'amount' => bcsub($sv, $rv, 2)];
    }

    /** Ringkasan per supplier titipan. */
    public static function suppliers(int $companyId): array
    {
        $stmt = db()->prepare("SELECT s.id, s.code, s.name, s.payment_terms, (SELECT COUNT(*) FROM products p WHERE p.consignment_supplier_id = s.id) AS products,
                (SELECT MAX(period_to) FROM consignment_settlements cs WHERE cs.supplier_id = s.id) AS last_to
            FROM suppliers s WHERE s.company_id = ? AND EXISTS (SELECT 1 FROM products p WHERE p.consignment_supplier_id = s.id) ORDER BY s.name");
        $stmt->execute([$companyId]);
        return array_map(fn ($s) => $s + ['pending' => self::pending($companyId, (int) $s['id'], today())['amount']], $stmt->fetchAll());
    }

    public static function settle(array $user, int $supplierId, string $to): array
    {
        $companyId = (int) $user['company_id'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to) || $to > today()) {
            throw new PosError('Tanggal akhir periode tidak valid.');
        }
        $sup = Purchasing::findSupplier($companyId, $supplierId) ?? throw new PosError('Supplier tidak ditemukan.');
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM suppliers WHERE id = ? FOR UPDATE')->execute([$supplierId]);
            $p = self::pending($companyId, $supplierId, $to);
            if (!$p['sold'] && !$p['returns']) {
                throw new PosError('Tidak ada penjualan barang titipan yang belum ditagihkan.');
            }
            if (bccomp($p['amount'], '0', 2) <= 0) {
                throw new PosError('Nilai retur melebihi penjualan; tunggu penjualan berikutnya sebelum membuat tagihan.');
            }
            $no = Pos::nextNumber($companyId, 'CSG', 'HO');
            $pdo->prepare('INSERT INTO consignment_settlements (company_id, supplier_id, settlement_no, period_to, sold_value, return_value, amount, line_count, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $supplierId, $no, $to, $p['sold_value'], $p['return_value'], $p['amount'], count($p['sold']) + count($p['returns']), $user['id'], now()]);
            $id = (int) $pdo->lastInsertId();
            foreach (array_chunk(array_column($p['sold'], 'id'), 500) as $ids) {
                $pdo->prepare('UPDATE sale_lines SET consignment_settlement_id = ? WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute(array_merge([$id], $ids));
            }
            foreach (array_chunk(array_column($p['returns'], 'id'), 500) as $ids) {
                $pdo->prepare('UPDATE sales_return_lines SET consignment_settlement_id = ? WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute(array_merge([$id], $ids));
            }
            $pdo->prepare("INSERT INTO payables (company_id, supplier_id, grn_id, po_id, consignment_settlement_id, amount, due_date, status, created_at) VALUES (?, ?, NULL, NULL, ?, ?, ?, 'open', ?)")
                ->execute([$companyId, $supplierId, $id, $p['amount'], date('Y-m-d', clock() + (int) $sup['payment_terms'] * 86400), now()]);
            $pdo->commit();
            return ['id' => $id, 'no' => $no, 'amount' => $p['amount'], 'supplier' => $sup];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function settlements(int $companyId): array
    {
        $stmt = db()->prepare('SELECT cs.*, s.name AS supplier_name, p.status AS payable_status, p.paid_amount FROM consignment_settlements cs JOIN suppliers s ON s.id = cs.supplier_id
            LEFT JOIN payables p ON p.consignment_settlement_id = cs.id WHERE cs.company_id = ? ORDER BY cs.id DESC LIMIT 50');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    /** Umur stok titipan per supplier: kain per roll (sejak diterima), pcs per lokasi (sejak penerimaan terakhir). */
    public static function aging(int $companyId): array
    {
        $today = strtotime(today());
        $out = [];
        $s = db()->prepare("SELECT s.name AS supplier, b.code AS branch, v.sku, p.name, v.color_name, r.roll_code AS ref, r.remaining_length AS qty, COALESCE(r.unit_cost, v.cost_price, 0) AS cost, r.received_at AS since, 'm' AS uom
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN suppliers s ON s.id = p.consignment_supplier_id JOIN branches b ON b.id = r.branch_id
            WHERE r.company_id = ? AND r.remaining_length > 0 AND r.status IN ('available', 'partial', 'damaged', 'quarantine')
            UNION ALL
            SELECT s.name, b.code, v.sku, p.name, v.color_name, NULL, ib.qty, COALESCE(v.last_cost, v.cost_price, 0),
                (SELECT MAX(m.created_at) FROM inventory_movements m WHERE m.variant_id = v.id AND m.branch_id = ib.branch_id AND m.qty > 0), 'pcs'
            FROM inventory_balances ib JOIN product_variants v ON v.id = ib.variant_id JOIN products p ON p.id = v.product_id JOIN suppliers s ON s.id = p.consignment_supplier_id JOIN branches b ON b.id = ib.branch_id
            WHERE ib.company_id = ? AND ib.qty > 0 ORDER BY since");
        $s->execute([$companyId, $companyId]);
        foreach ($s->fetchAll() as $r) {
            $days = $r['since'] ? (int) floor(($today - strtotime(substr($r['since'], 0, 10))) / 86400) : null;
            $bucket = $days === null ? '>90' : ($days <= 30 ? '0-30' : ($days <= 60 ? '31-60' : ($days <= 90 ? '61-90' : '>90')));
            $value = Num::round(bcmul((string) $r['qty'], (string) $r['cost'], 4), 0);
            $out['rows'][] = $r + ['days' => $days, 'bucket' => $bucket, 'value' => $value];
            $out['buckets'][$r['supplier']][$bucket] = bcadd($out['buckets'][$r['supplier']][$bucket] ?? '0', $value, 0);
        }
        return $out + ['rows' => [], 'buckets' => []];
    }
}

