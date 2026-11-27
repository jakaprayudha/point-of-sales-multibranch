<?php
declare(strict_types=1);

/**
 * Purchasing (Fase 4) dan Goods Receiving (Fase 3): supplier, Purchase Request, Purchase Order, GRN, dan hutang supplier.
 */
final class Purchasing
{
    public const PR_STATUS = [
        'submitted' => ['Menunggu persetujuan', 'warn'],
        'approved' => ['Disetujui', 'info'],
        'rejected' => ['Ditolak', 'off'],
        'ordered' => ['Sudah dibuat PO', 'ok'],
    ];

    public const PO_STATUS = [
        'pending_approval' => ['Menunggu persetujuan', 'warn'],
        'approved' => ['Disetujui · menunggu barang', 'info'],
        'partial' => ['Diterima sebagian', 'info'],
        'received' => ['Diterima lengkap', 'ok'],
        'cancelled' => ['Dibatalkan', 'off'],
    ];

    public const PAY_METHODS = ['transfer' => 'Transfer Bank', 'cash' => 'Tunai', 'giro' => 'Giro / Cek'];

    /** Batas nilai PO tanpa persetujuan kantor pusat (bisa diubah di System Settings). */
    public static function approvalLimit(int $companyId): string
    {
        return Settings::get($companyId, 'po_approval_limit') ?: '10000000';
    }

    // ------------------------------------------------------------------ Supplier

    public static function suppliers(int $companyId, string $q = '', string $status = ''): array
    {
        $where = 's.company_id = ?';
        $params = [$companyId];
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (s.name LIKE ? OR s.code LIKE ? OR s.contact_name LIKE ? OR s.phone LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['active', 'inactive'], true)) {
            $where .= ' AND s.is_active = ?';
            $params[] = $status === 'active' ? 1 : 0;
        }
        $stmt = db()->prepare("SELECT s.*,
                (SELECT COALESCE(SUM(amount - paid_amount), 0) FROM payables p WHERE p.supplier_id = s.id AND p.status = 'open') AS outstanding,
                (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.id) AS po_count
            FROM suppliers s WHERE $where ORDER BY s.is_active DESC, s.name");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findSupplier(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM suppliers WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        return $stmt->fetch() ?: null;
    }

    public static function validateSupplier(int $companyId, array $d, ?int $exceptId): array
    {
        $e = [];
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,29}$/D', $d['code'])) {
            $e['code'] = 'Kode 2–30 karakter: huruf besar, angka, atau tanda hubung.';
        } else {
            $s = db()->prepare('SELECT 1 FROM suppliers WHERE company_id = ? AND code = ? AND id <> ?');
            $s->execute([$companyId, $d['code'], $exceptId ?? 0]);
            if ($s->fetchColumn()) {
                $e['code'] = 'Kode supplier sudah dipakai.';
            }
        }
        if ($d['name'] === '' || mb_strlen($d['name']) > 160) {
            $e['name'] = 'Nama supplier wajib diisi, maksimal 160 karakter.';
        }
        if ($d['phone'] !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $d['phone'])) {
            $e['phone'] = 'Nomor telepon tidak valid.';
        }
        if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            $e['email'] = 'Email tidak valid.';
        }
        if (!preg_match('/^\d{1,3}$/D', $d['payment_terms'])) {
            $e['payment_terms'] = 'Isi 0–999 hari.';
        }
        foreach (['contact_name' => 120, 'address' => 255, 'bank_name' => 60, 'bank_account' => 40, 'bank_holder' => 120, 'note' => 255] as $k => $max) {
            if (mb_strlen($d[$k]) > $max) {
                $e[$k] = "Maksimal $max karakter.";
            }
        }
        return $e;
    }

    public static function saveSupplier(int $companyId, ?int $id, array $d): int
    {
        $cols = ['code', 'name', 'contact_name', 'phone', 'email', 'address', 'payment_terms', 'bank_name', 'bank_account', 'bank_holder', 'note'];
        $vals = array_map(fn ($c) => $d[$c] === '' && $c !== 'name' && $c !== 'code' ? null : $d[$c], $cols);
        $vals[6] = (int) $d['payment_terms'];
        if ($id === null) {
            db()->prepare('INSERT INTO suppliers (company_id, ' . implode(', ', $cols) . ', is_active, created_at, updated_at) VALUES (?, ' . implode(', ', array_fill(0, count($cols), '?')) . ', 1, ?, ?)')
                ->execute(array_merge([$companyId], $vals, [now(), now()]));
            return (int) db()->lastInsertId();
        }
        db()->prepare('UPDATE suppliers SET ' . implode(' = ?, ', $cols) . ' = ?, updated_at = ? WHERE id = ? AND company_id = ?')
            ->execute(array_merge($vals, [now(), $id, $companyId]));
        return $id;
    }

    // ------------------------------------------------------------------ Purchase Request

    public static function createPr(array $user, array $branch, array $lines, string $neededBy, string $note): int
    {
        $companyId = (int) $user['company_id'];
        $clean = Transfer::cleanLines($companyId, $lines);
        if ($neededBy !== '' && !DateTime::createFromFormat('!Y-m-d', $neededBy)) {
            throw new PosError('Tanggal dibutuhkan tidak valid.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $no = Pos::nextNumber($companyId, 'PR', $branch['code']);
            $pdo->prepare("INSERT INTO purchase_requests (company_id, branch_id, pr_no, status, needed_by, note, requested_by, created_at) VALUES (?, ?, ?, 'submitted', ?, ?, ?, ?)")
                ->execute([$companyId, $branch['id'], $no, $neededBy ?: null, mb_substr(trim($note), 0, 255) ?: null, $user['id'], now()]);
            $id = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO purchase_request_lines (pr_id, variant_id, qty) VALUES (?, ?, ?)');
            foreach ($clean as [$variantId, $qty]) {
                $ins->execute([$id, $variantId, $qty]);
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function prs(int $companyId, ?array $branchIds, string $status): array
    {
        $where = 'r.company_id = ?';
        $params = [$companyId];
        if ($branchIds !== null) {
            $where .= ' AND r.branch_id IN (' . implode(',', array_fill(0, max(1, count($branchIds)), '?')) . ')';
            $params = array_merge($params, $branchIds ?: [0]);
        }
        if (isset(self::PR_STATUS[$status])) {
            $where .= ' AND r.status = ?';
            $params[] = $status;
        }
        $stmt = db()->prepare("SELECT r.*, b.code AS branch_code, b.name AS branch_name, u.name AS requested_by_name, po.po_no,
                (SELECT COUNT(*) FROM purchase_request_lines l WHERE l.pr_id = r.id) AS line_count
            FROM purchase_requests r JOIN branches b ON b.id = r.branch_id JOIN users u ON u.id = r.requested_by LEFT JOIN purchase_orders po ON po.id = r.po_id
            WHERE $where ORDER BY r.id DESC LIMIT 300");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findPr(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT r.*, b.code AS branch_code, b.name AS branch_name, u.name AS requested_by_name, d.name AS decided_by_name, po.po_no
            FROM purchase_requests r JOIN branches b ON b.id = r.branch_id JOIN users u ON u.id = r.requested_by
            LEFT JOIN users d ON d.id = r.decided_by LEFT JOIN purchase_orders po ON po.id = r.po_id WHERE r.id = ? AND r.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $r = $stmt->fetch();
        if (!$r || ($branchIds !== null && !in_array((int) $r['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.color_hex, v.last_cost, v.cost_price, p.name AS product_name, p.sell_mode
            FROM purchase_request_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.pr_id = ? ORDER BY l.id');
        $stmt->execute([$id]);
        $r['lines'] = $stmt->fetchAll();
        return $r;
    }

    public static function decidePr(array $user, array $pr, bool $approve, string $reason): void
    {
        if ($user['scope'] !== 'company') {
            throw new PosError('Purchase Request disetujui oleh kantor pusat.');
        }
        if ($pr['status'] !== 'submitted') {
            throw new PosError('PR ini sudah diputuskan.');
        }
        if (!$approve && mb_strlen(trim($reason)) < 5) {
            throw new PosError('Tulis alasan penolakan (minimal 5 karakter).');
        }
        db()->prepare("UPDATE purchase_requests SET status = ?, decided_by = ?, decided_at = ?, reject_reason = ? WHERE id = ? AND status = 'submitted'")
            ->execute([$approve ? 'approved' : 'rejected', $user['id'], now(), $approve ? null : mb_substr(trim($reason), 0, 255), $pr['id']]);
    }

    // ------------------------------------------------------------------ Purchase Order

    /**
     * Buat PO. $d: supplier_id, branch_id, pr_id, expected_date, payment_terms, tax_pct, note, lines [{variant_id, qty, unit_cost, discount_pct}].
     * PO di atas batas nilai memerlukan persetujuan kantor pusat, kecuali dibuat oleh kantor pusat.
     */
    public static function createPo(array $user, array $d): array
    {
        $companyId = (int) $user['company_id'];
        $supplier = self::findSupplier($companyId, (int) ($d['supplier_id'] ?? 0));
        if (!$supplier || !$supplier['is_active']) {
            throw new PosError('Pilih supplier yang aktif.');
        }
        $branch = Company::findBranch($companyId, (int) ($d['branch_id'] ?? 0));
        if (!$branch || !$branch['is_active'] || !isset($user['branches'][(int) $branch['id']])) {
            throw new PosError('Pilih lokasi penerimaan yang dapat Anda akses.');
        }
        $expected = trim((string) ($d['expected_date'] ?? ''));
        if ($expected !== '' && !DateTime::createFromFormat('!Y-m-d', $expected)) {
            throw new PosError('Tanggal perkiraan datang tidak valid.');
        }
        $terms = (string) ($d['payment_terms'] ?? $supplier['payment_terms']);
        if (!preg_match('/^\d{1,3}$/D', $terms)) {
            throw new PosError('Termin pembayaran 0–999 hari.');
        }
        $tax = Num::parse((string) ($d['tax_pct'] ?? '0'), 2);
        if ($tax === null || bccomp($tax, '100', 2) > 0) {
            throw new PosError('PPN 0–100%.');
        }
        $pr = null;
        if ((int) ($d['pr_id'] ?? 0) > 0) {
            $pr = self::findPr($companyId, (int) $d['pr_id'], null);
            if (!$pr || $pr['status'] !== 'approved') {
                throw new PosError('PR harus berstatus disetujui untuk dibuatkan PO.');
            }
        }
        $lines = $d['lines'] ?? [];
        if (!is_array($lines) || !$lines || count($lines) > 100) {
            throw new PosError('Tambahkan minimal satu barang.');
        }
        $clean = [];
        $subtotal = '0';
        $gross = '0';
        foreach (array_values($lines) as $i => $l) {
            $n = $i + 1;
            $stmt = db()->prepare('SELECT v.id, v.sku, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1');
            $stmt->execute([(int) ($l['variant_id'] ?? 0), $companyId]);
            $v = $stmt->fetch();
            if (!$v) {
                throw new PosError("Baris $n: barang tidak ditemukan.");
            }
            $qty = Num::parse((string) ($l['qty'] ?? ''), $v['sell_mode'] === 'length' ? 3 : 0);
            $cost = Num::parse(str_replace('.', '', (string) ($l['unit_cost'] ?? '')), 2);
            $disc = Num::parse((string) ($l['discount_pct'] ?? '0') ?: '0', 2);
            if ($qty === null || Num::isZero($qty)) {
                throw new PosError("Baris $n ({$v['sku']}): jumlah tidak valid.");
            }
            if ($cost === null || Num::isZero($cost)) {
                throw new PosError("Baris $n ({$v['sku']}): harga beli wajib diisi.");
            }
            if ($disc === null || bccomp($disc, '100', 2) >= 0) {
                throw new PosError("Baris $n ({$v['sku']}): diskon 0–99%.");
            }
            $lineGross = bcmul($qty, $cost, 6);
            $total = Num::round(bcdiv(bcmul($lineGross, bcsub('100', $disc, 2), 6), '100', 6), 0);
            $clean[] = [(int) $v['id'], $qty, $cost, $disc, $total];
            $subtotal = bcadd($subtotal, $total, 2);
            $gross = bcadd($gross, Num::round($lineGross, 0), 2);
        }
        $taxAmount = Num::round(bcdiv(bcmul($subtotal, $tax, 4), '100', 4), 0);
        $total = bcadd($subtotal, $taxAmount, 2);
        $needsApproval = $user['scope'] !== 'company' && bccomp($total, self::approvalLimit($companyId), 2) > 0;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $no = Pos::nextNumber($companyId, 'PO', $branch['code']);
            $now = now();
            $pdo->prepare('INSERT INTO purchase_orders (company_id, po_no, supplier_id, branch_id, pr_id, status, order_date, expected_date, payment_terms,
                    subtotal, discount_total, tax_pct, tax_amount, total, note, created_by, created_at, approved_by, approved_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $no, $supplier['id'], $branch['id'], $pr ? $pr['id'] : null, $needsApproval ? 'pending_approval' : 'approved',
                    today(), $expected ?: null, (int) $terms, $subtotal, bcsub($gross, $subtotal, 2), $tax, $taxAmount, $total,
                    mb_substr(trim((string) ($d['note'] ?? '')), 0, 255) ?: null, $user['id'], $now,
                    $needsApproval ? null : $user['id'], $needsApproval ? null : $now]);
            $poId = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO purchase_order_lines (po_id, variant_id, qty, unit_cost, discount_pct, line_total) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($clean as [$vid, $qty, $cost, $disc, $lt]) {
                $ins->execute([$poId, $vid, $qty, $cost, $disc, $lt]);
            }
            if ($pr) {
                $pdo->prepare("UPDATE purchase_requests SET status = 'ordered', po_id = ? WHERE id = ?")->execute([$poId, $pr['id']]);
            }
            $pdo->commit();
            return ['po_id' => $poId, 'po_no' => $no, 'needs_approval' => $needsApproval, 'total' => $total];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function pos(int $companyId, ?array $branchIds, array $f): array
    {
        $where = 'po.company_id = ?';
        $params = [$companyId];
        if ($branchIds !== null) {
            $where .= ' AND po.branch_id IN (' . implode(',', array_fill(0, max(1, count($branchIds)), '?')) . ')';
            $params = array_merge($params, $branchIds ?: [0]);
        }
        if (isset(self::PO_STATUS[$f['status'] ?? ''])) {
            $where .= ' AND po.status = ?';
            $params[] = $f['status'];
        } elseif (($f['status'] ?? '') === 'open') {
            $where .= " AND po.status IN ('approved', 'partial')";
        }
        if ((int) ($f['supplier'] ?? 0) > 0) {
            $where .= ' AND po.supplier_id = ?';
            $params[] = (int) $f['supplier'];
        }
        if (($f['q'] ?? '') !== '') {
            $where .= ' AND (po.po_no LIKE ? OR s.name LIKE ?)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $stmt = db()->prepare("SELECT po.*, s.name AS supplier_name, s.code AS supplier_code, b.code AS branch_code, b.name AS branch_name
            FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id JOIN branches b ON b.id = po.branch_id
            WHERE $where ORDER BY po.id DESC LIMIT 300");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findPo(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT po.*, s.name AS supplier_name, s.code AS supplier_code, s.address AS supplier_address, s.phone AS supplier_phone,
                b.code AS branch_code, b.name AS branch_name, b.address AS branch_address, u.name AS created_by_name, a.name AS approved_by_name, pr.pr_no
            FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id JOIN branches b ON b.id = po.branch_id JOIN users u ON u.id = po.created_by
            LEFT JOIN users a ON a.id = po.approved_by LEFT JOIN purchase_requests pr ON pr.id = po.pr_id WHERE po.id = ? AND po.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $po = $stmt->fetch();
        if (!$po || ($branchIds !== null && !in_array((int) $po['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.sell_mode
            FROM purchase_order_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.po_id = ? ORDER BY l.id');
        $stmt->execute([$id]);
        $po['lines'] = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT g.id, g.grn_no, g.created_at, g.total_cost, u.name AS user_name FROM goods_receipts g JOIN users u ON u.id = g.created_by WHERE g.po_id = ? ORDER BY g.id');
        $stmt->execute([$id]);
        $po['receipts'] = $stmt->fetchAll();
        return $po;
    }

    public static function approvePo(array $user, array $po): void
    {
        if ($user['scope'] !== 'company') {
            throw new PosError('PO di atas batas disetujui oleh kantor pusat.');
        }
        if ($po['status'] !== 'pending_approval') {
            throw new PosError('PO ini tidak menunggu persetujuan.');
        }
        db()->prepare("UPDATE purchase_orders SET status = 'approved', approved_by = ?, approved_at = ? WHERE id = ? AND status = 'pending_approval'")
            ->execute([$user['id'], now(), $po['id']]);
    }

    public static function cancelPo(array $user, array $po, string $reason): void
    {
        if (!in_array($po['status'], ['pending_approval', 'approved'], true) || $po['receipts']) {
            throw new PosError('PO yang sudah menerima barang tidak dapat dibatalkan.');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
        }
        db()->prepare("UPDATE purchase_orders SET status = 'cancelled', cancelled_by = ?, cancelled_at = ?, cancel_reason = ? WHERE id = ?")
            ->execute([$user['id'], now(), mb_substr(trim($reason), 0, 255), $po['id']]);
    }

    // ------------------------------------------------------------------ Goods Receipt (GRN)

    /**
     * Posting penerimaan barang di lokasi $branch.
     * $d: po_id, supplier_id (tanpa PO), supplier_ref, note,
     *     lines [{variant_id, po_line_id, unit_cost, batch, rolls: [{length, damaged}], qty, damaged_qty}].
     * Kain: setiap roll dibuat dengan panjang aktual (roll rusak berstatus "damaged"). Satuan: pcs baik menambah stok; pcs rusak ditolak.
     * Hutang supplier dibuat dari nilai barang baik.
     */
    public static function receive(array $user, array $branch, array $d): array
    {
        $companyId = (int) $user['company_id'];
        $branchId = (int) $branch['id'];
        $uid = (int) $user['id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $po = null;
            $poLines = [];
            if ((int) ($d['po_id'] ?? 0) > 0) {
                $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = ? AND company_id = ? FOR UPDATE');
                $stmt->execute([(int) $d['po_id'], $companyId]);
                $po = $stmt->fetch();
                if (!$po || !in_array($po['status'], ['approved', 'partial'], true)) {
                    throw new PosError('PO tidak ditemukan atau belum disetujui.');
                }
                if ((int) $po['branch_id'] !== $branchId) {
                    throw new PosError('PO ini dikirim ke lokasi lain.');
                }
                $stmt = $pdo->prepare('SELECT * FROM purchase_order_lines WHERE po_id = ? FOR UPDATE');
                $stmt->execute([$po['id']]);
                foreach ($stmt->fetchAll() as $pl) {
                    $poLines[(int) $pl['id']] = $pl;
                }
                $supplierId = (int) $po['supplier_id'];
            } else {
                $supplierId = (int) ($d['supplier_id'] ?? 0);
                if ($supplierId > 0 && !self::findSupplier($companyId, $supplierId)) {
                    throw new PosError('Supplier tidak ditemukan.');
                }
            }
            $lines = $d['lines'] ?? [];
            if (!is_array($lines) || !$lines || count($lines) > 100) {
                throw new PosError('Tambahkan minimal satu barang yang diterima.');
            }
            $no = Pos::nextNumber($companyId, 'GRN', $branch['code']);
            $pdo->prepare('INSERT INTO goods_receipts (company_id, branch_id, grn_no, po_id, supplier_id, supplier_ref, note, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $branchId, $no, $po ? $po['id'] : null, $supplierId ?: null,
                    mb_substr(trim((string) ($d['supplier_ref'] ?? '')), 0, 60) ?: null, mb_substr(trim((string) ($d['note'] ?? '')), 0, 255) ?: null, $uid, now()]);
            $grnId = (int) $pdo->lastInsertId();
            $insLine = $pdo->prepare('INSERT INTO goods_receipt_lines (grn_id, po_line_id, variant_id, qty, damaged_qty, roll_count, batch, unit_cost, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $goodValue = '0';
            $totalRolls = 0;
            foreach (array_values($lines) as $i => $l) {
                $n = $i + 1;
                $stmt = $pdo->prepare('SELECT v.id, v.sku, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ?');
                $stmt->execute([(int) ($l['variant_id'] ?? 0), $companyId]);
                $v = $stmt->fetch();
                if (!$v) {
                    throw new PosError("Baris $n: barang tidak ditemukan.");
                }
                $poLine = null;
                if ($po) {
                    $poLine = $poLines[(int) ($l['po_line_id'] ?? 0)] ?? null;
                    if (!$poLine || (int) $poLine['variant_id'] !== (int) $v['id']) {
                        throw new PosError("Baris $n ({$v['sku']}): barang tidak ada di PO.");
                    }
                }
                $cost = $poLine
                    ? Num::round(bcdiv(bcmul($poLine['unit_cost'], bcsub('100', $poLine['discount_pct'], 2), 6), '100', 6), 2)
                    : Num::parse(str_replace('.', '', (string) ($l['unit_cost'] ?? '0')) ?: '0', 2);
                if ($cost === null) {
                    throw new PosError("Baris $n ({$v['sku']}): harga beli tidak valid.");
                }
                $batch = mb_substr(trim((string) ($l['batch'] ?? '')), 0, 40) ?: null;
                $good = '0';
                $damaged = '0';
                $rollCount = 0;
                if ($v['sell_mode'] === 'length') {
                    $rolls = is_array($l['rolls'] ?? null) ? $l['rolls'] : [];
                    if (!$rolls || count($rolls) > 200) {
                        throw new PosError("Baris $n ({$v['sku']}): isi panjang aktual setiap roll.");
                    }
                    foreach ($rolls as $k => $r) {
                        $len = Num::parse((string) ($r['length'] ?? ''), 3);
                        if ($len === null || Num::isZero($len) || bccomp($len, '9999', 3) > 0) {
                            throw new PosError("Baris $n ({$v['sku']}): panjang roll ke-" . ($k + 1) . ' tidak valid.');
                        }
                        $isDamaged = !empty($r['damaged']);
                        $code = Stock::nextRollCode($companyId, $branch['code']);
                        $pdo->prepare('INSERT INTO rolls (company_id, variant_id, branch_id, roll_code, batch, supplier_id, grn_id, unit_cost, initial_length, remaining_length,
                                status, note, received_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                            ->execute([$companyId, $v['id'], $branchId, $code, $batch, $supplierId ?: null, $grnId, $cost, $len, $len,
                                $isDamaged ? 'damaged' : 'available', $isDamaged ? "Rusak saat diterima ($no)" : null, now(), now(), now()]);
                        $rollId = (int) $pdo->lastInsertId();
                        Stock::move($companyId, $branchId, (int) $v['id'], $rollId, 'purchase_receipt', $len, 'm', 'grn', $grnId, $uid, $no);
                        Stock::rollEvent($rollId, 'received', null, $isDamaged ? 'damaged' : 'available', $no, $uid);
                        if ($isDamaged) {
                            $damaged = bcadd($damaged, $len, 3);
                        } else {
                            $good = bcadd($good, $len, 3);
                        }
                        $rollCount++;
                    }
                } else {
                    $good = Num::parse((string) ($l['qty'] ?? '0') ?: '0', 0);
                    $damaged = Num::parse((string) ($l['damaged_qty'] ?? '0') ?: '0', 0);
                    if ($good === null || $damaged === null || (Num::isZero($good) && Num::isZero($damaged))) {
                        throw new PosError("Baris $n ({$v['sku']}): jumlah diterima tidak valid.");
                    }
                    if (!Num::isZero($good)) {
                        // Harga pokok dihitung sebelum stok bertambah.
                        Stock::updateAverageCost((int) $v['id'], $good, $cost);
                        Stock::changeUnit($companyId, $branchId, (int) $v['id'], $good, 'purchase_receipt', 'grn', $grnId, $uid, $no);
                    }
                }
                if ($v['sell_mode'] === 'length' && !Num::isZero($good)) {
                    // Roll sudah masuk; rata-rata dihitung dari stok sebelum penerimaan ini.
                    $onHandBefore = bcsub(Stock::companyOnHand((int) $v['id']), bcadd($good, $damaged, 3), 3);
                    self::averageFrom((int) $v['id'], $onHandBefore, $good, $cost);
                }
                if ($poLine) {
                    $remaining = bcsub($poLine['qty'], $poLine['received_qty'], 3);
                    if (bccomp($good, $remaining, 3) > 0) {
                        $tol = $v['sell_mode'] === 'length' ? bcmul($poLine['qty'], '0.05', 3) : '0';
                        if (bccomp($good, bcadd($remaining, $tol, 3), 3) > 0) {
                            throw new PosError("Baris $n ({$v['sku']}): diterima " . ($v['sell_mode'] === 'length' ? Num::length($good) . ' m' : Num::format($good) . ' pcs')
                                . ', melebihi sisa PO ' . ($v['sell_mode'] === 'length' ? Num::length($remaining) . ' m (toleransi 5%).' : Num::format($remaining) . ' pcs.'));
                        }
                    }
                    $pdo->prepare('UPDATE purchase_order_lines SET received_qty = received_qty + ? WHERE id = ?')->execute([$good, $poLine['id']]);
                    $poLines[(int) $poLine['id']]['received_qty'] = bcadd($poLine['received_qty'], $good, 3);
                }
                $lineTotal = Num::round(bcmul($good, $cost, 6), 0);
                $goodValue = bcadd($goodValue, $lineTotal, 2);
                $insLine->execute([$grnId, $poLine ? $poLine['id'] : null, $v['id'], $good, $damaged, $rollCount, $batch, $cost, $lineTotal]);
                $totalRolls += $rollCount;
            }
            // PPN PO ikut ditagihkan secara proporsional.
            $payable = $goodValue;
            if ($po && bccomp($po['tax_pct'], '0', 2) > 0) {
                $payable = bcadd($payable, Num::round(bcdiv(bcmul($goodValue, $po['tax_pct'], 4), '100', 4), 0), 2);
            }
            $pdo->prepare('UPDATE goods_receipts SET total_cost = ? WHERE id = ?')->execute([$payable, $grnId]);
            if ($po) {
                $complete = array_reduce($poLines, fn ($c, $pl) => $c && bccomp($pl['received_qty'], $pl['qty'], 3) >= 0, true);
                $pdo->prepare('UPDATE purchase_orders SET status = ? WHERE id = ?')->execute([$complete ? 'received' : 'partial', $po['id']]);
            }
            if ($supplierId > 0 && bccomp($payable, '0', 2) > 0) {
                $terms = $po ? (int) $po['payment_terms'] : (int) (self::findSupplier($companyId, $supplierId)['payment_terms'] ?? 0);
                $pdo->prepare("INSERT INTO payables (company_id, supplier_id, grn_id, po_id, amount, due_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'open', ?)")
                    ->execute([$companyId, $supplierId, $grnId, $po ? $po['id'] : null, $payable, date('Y-m-d', clock() + (int) $terms * 86400), now()]);
            }
            $pdo->commit();
            return ['grn_id' => $grnId, 'grn_no' => $no, 'rolls' => $totalRolls, 'value' => $payable];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Rata-rata bergerak dengan stok sebelum penerimaan yang diketahui. */
    private static function averageFrom(int $variantId, string $before, string $qty, string $cost): void
    {
        $stmt = db()->prepare('SELECT cost_price FROM product_variants WHERE id = ? FOR UPDATE');
        $stmt->execute([$variantId]);
        $avg = $stmt->fetchColumn();
        if ($avg === null || $avg === false || bccomp($before, '0', 3) <= 0) {
            $new = $cost;
        } else {
            $new = Num::round(bcdiv(bcadd(bcmul($before, (string) $avg, 6), bcmul($qty, $cost, 6), 6), bcadd($before, $qty, 3), 6), 2);
        }
        db()->prepare('UPDATE product_variants SET cost_price = ?, last_cost = ? WHERE id = ?')->execute([$new, $cost, $variantId]);
    }

    public static function grns(int $companyId, ?array $branchIds, string $q): array
    {
        $where = 'g.company_id = ?';
        $params = [$companyId];
        if ($branchIds !== null) {
            $where .= ' AND g.branch_id IN (' . implode(',', array_fill(0, max(1, count($branchIds)), '?')) . ')';
            $params = array_merge($params, $branchIds ?: [0]);
        }
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (g.grn_no LIKE ? OR po.po_no LIKE ? OR s.name LIKE ? OR g.supplier_ref LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $stmt = db()->prepare("SELECT g.*, po.po_no, s.name AS supplier_name, b.code AS branch_code, u.name AS user_name,
                (SELECT COALESCE(SUM(roll_count), 0) FROM goods_receipt_lines l WHERE l.grn_id = g.id) AS roll_count,
                (SELECT COUNT(*) FROM goods_receipt_lines l WHERE l.grn_id = g.id) AS line_count
            FROM goods_receipts g LEFT JOIN purchase_orders po ON po.id = g.po_id LEFT JOIN suppliers s ON s.id = g.supplier_id
            JOIN branches b ON b.id = g.branch_id JOIN users u ON u.id = g.created_by WHERE $where ORDER BY g.id DESC LIMIT 300");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findGrn(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT g.*, po.po_no, s.name AS supplier_name, b.code AS branch_code, b.name AS branch_name, u.name AS user_name
            FROM goods_receipts g LEFT JOIN purchase_orders po ON po.id = g.po_id LEFT JOIN suppliers s ON s.id = g.supplier_id
            JOIN branches b ON b.id = g.branch_id JOIN users u ON u.id = g.created_by WHERE g.id = ? AND g.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $g = $stmt->fetch();
        if (!$g || ($branchIds !== null && !in_array((int) $g['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.sell_mode
            FROM goods_receipt_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.grn_id = ? ORDER BY l.id');
        $stmt->execute([$id]);
        $g['lines'] = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT id, variant_id, roll_code, initial_length, remaining_length, status, bin_location, batch FROM rolls WHERE grn_id = ? ORDER BY id');
        $stmt->execute([$id]);
        $g['rolls'] = $stmt->fetchAll();
        return $g;
    }

    // ------------------------------------------------------------------ Hutang supplier

    public static function payablesSummary(int $companyId): array
    {
        $stmt = db()->prepare("SELECT s.id, s.code, s.name, s.payment_terms, COUNT(p.id) AS docs,
                SUM(p.amount - p.paid_amount) AS outstanding,
                SUM(CASE WHEN p.due_date < CURDATE() THEN p.amount - p.paid_amount ELSE 0 END) AS overdue,
                MIN(p.due_date) AS next_due
            FROM payables p JOIN suppliers s ON s.id = p.supplier_id WHERE p.company_id = ? AND p.status = 'open'
            GROUP BY s.id ORDER BY overdue DESC, outstanding DESC");
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function supplierPayables(int $companyId, int $supplierId): array
    {
        $stmt = db()->prepare('SELECT p.*, g.grn_no, po.po_no FROM payables p JOIN goods_receipts g ON g.id = p.grn_id LEFT JOIN purchase_orders po ON po.id = p.po_id
            WHERE p.company_id = ? AND p.supplier_id = ? ORDER BY p.status = \'open\' DESC, p.due_date, p.id');
        $stmt->execute([$companyId, $supplierId]);
        $rows = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT sp.*, u.name AS user_name FROM supplier_payments sp JOIN users u ON u.id = sp.created_by WHERE sp.company_id = ? AND sp.supplier_id = ? ORDER BY sp.id DESC');
        $stmt->execute([$companyId, $supplierId]);
        return ['payables' => $rows, 'payments' => $stmt->fetchAll()];
    }

    /** Bayar hutang supplier; dialokasikan ke hutang dengan jatuh tempo paling awal. */
    public static function paySupplier(array $user, int $supplierId, string $amountRaw, string $method, string $reference): array
    {
        $companyId = (int) $user['company_id'];
        $amount = Num::parse(str_replace('.', '', $amountRaw), 2);
        if ($amount === null || Num::isZero($amount)) {
            throw new PosError('Isi jumlah pembayaran.');
        }
        if (!isset(self::PAY_METHODS[$method])) {
            throw new PosError('Pilih metode pembayaran.');
        }
        return Finance::allocate('payables', 'supplier_id', $companyId, $supplierId, $amount, function (string $amount) use ($user, $companyId, $supplierId, $method, $reference): int {
            $no = Pos::nextNumber($companyId, 'PAY', 'HO');
            db()->prepare('INSERT INTO supplier_payments (company_id, supplier_id, payment_no, amount, method, reference, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $supplierId, $no, $amount, $method, mb_substr(trim($reference), 0, 60) ?: null, $user['id'], now()]);
            return (int) db()->lastInsertId();
        }, 'payable_allocations', 'payment_id', 'payable_id');
    }
}
