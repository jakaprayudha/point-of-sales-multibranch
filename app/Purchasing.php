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
    /** Label tampilan pembayaran hutang, termasuk potongan dari retur pembelian. */
    public const PAY_LABELS = self::PAY_METHODS + ['return' => 'Potongan retur barang'];

    public const RETURN_REASONS = [
        'damaged' => 'Rusak / cacat',
        'wrong_item' => 'Salah barang atau warna',
        'short_length' => 'Panjang tidak sesuai',
        'quality' => 'Kualitas di bawah standar',
        'excess' => 'Kelebihan kirim',
    ];
    public const SETTLEMENTS = ['payable' => 'Potong hutang supplier', 'refund' => 'Supplier mengembalikan uang', 'consignment' => 'Barang titipan dikembalikan (tanpa hutang/uang)'];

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
            if ($v['sell_mode'] === 'service') {
                throw new PosError("Baris $n ({$v['sku']}): jasa tidak dapat dibeli lewat PO.");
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
        // PO di atas batas kedua (Approval Settings) selalu butuh dua persetujuan HO, siapa pun pembuatnya.
        $needsApproval = ($user['scope'] !== 'company' && bccomp($total, self::approvalLimit($companyId), 2) > 0) || self::needsTwoApprovals($companyId, $total);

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
                b.code AS branch_code, b.name AS branch_name, b.address AS branch_address, u.name AS created_by_name, a.name AS approved_by_name, fa.name AS first_approved_by_name, pr.pr_no
            FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id JOIN branches b ON b.id = po.branch_id JOIN users u ON u.id = po.created_by
            LEFT JOIN users a ON a.id = po.approved_by LEFT JOIN users fa ON fa.id = po.first_approved_by LEFT JOIN purchase_requests pr ON pr.id = po.pr_id WHERE po.id = ? AND po.company_id = ?');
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

    /** Batas persetujuan dua tingkat (kosong = nonaktif). */
    public static function needsTwoApprovals(int $companyId, string $total): bool
    {
        $limit = Settings::get($companyId, 'po_second_approval_limit');
        return $limit !== '' && bccomp($total, $limit, 2) > 0;
    }

    /**
     * Setujui PO. Di atas batas dua tingkat: persetujuan pertama dicatat dan PO tetap menunggu sampai
     * Admin HO lain memberi persetujuan kedua. @return string 'first' | 'approved'
     */
    public static function approvePo(array $user, array $po): string
    {
        if ($user['scope'] !== 'company') {
            throw new PosError('PO di atas batas disetujui oleh kantor pusat.');
        }
        if ($po['status'] !== 'pending_approval') {
            throw new PosError('PO ini tidak menunggu persetujuan.');
        }
        if (self::needsTwoApprovals((int) $po['company_id'], $po['total'])) {
            if ($po['first_approved_by'] === null) {
                db()->prepare("UPDATE purchase_orders SET first_approved_by = ?, first_approved_at = ? WHERE id = ? AND status = 'pending_approval' AND first_approved_by IS NULL")
                    ->execute([$user['id'], now(), $po['id']]);
                return 'first';
            }
            if ((int) $po['first_approved_by'] === (int) $user['id']) {
                throw new PosError('Persetujuan kedua harus diberikan Admin HO yang berbeda.');
            }
        }
        db()->prepare("UPDATE purchase_orders SET status = 'approved', approved_by = ?, approved_at = ? WHERE id = ? AND status = 'pending_approval'")
            ->execute([$user['id'], now(), $po['id']]);
        return 'approved';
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
            $landed = Num::parse(str_replace('.', '', trim((string) ($d['landed_cost'] ?? '0'))) ?: '0', 2);
            if ($landed === null) {
                throw new PosError('Biaya tambahan (ongkir/bea) tidak valid.');
            }
            $landedMethod = bccomp($landed, '0', 2) > 0 ? (string) ($d['landed_method'] ?? 'transfer') : null;
            if ($landedMethod !== null && !isset(self::PAY_METHODS[$landedMethod])) {
                throw new PosError('Pilih cara bayar biaya tambahan.');
            }
            $alloc = [];   // [variant_id, good, line value, roll ids] untuk alokasi biaya tambahan
            foreach (array_values($lines) as $i => $l) {
                $n = $i + 1;
                $stmt = $pdo->prepare('SELECT v.id, v.sku, p.sell_mode, p.consignment_supplier_id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ?');
                $stmt->execute([(int) ($l['variant_id'] ?? 0), $companyId]);
                $v = $stmt->fetch();
                if (!$v) {
                    throw new PosError("Baris $n: barang tidak ditemukan.");
                }
                if ($v['sell_mode'] === 'service') {
                    throw new PosError("Baris $n ({$v['sku']}): jasa tidak dapat diterima sebagai stok.");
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
                $goodRolls = [];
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
                            $goodRolls[] = $rollId;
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
                // Barang titipan (konsinyasi) tidak menjadi hutang saat diterima; ditagih setelah laku.
                if (empty($v['consignment_supplier_id'])) {
                    $goodValue = bcadd($goodValue, $lineTotal, 2);
                }
                if (!Num::isZero($good)) {
                    $alloc[] = [(int) $v['id'], $good, $lineTotal, $goodRolls];
                }
                $insLine->execute([$grnId, $poLine ? $poLine['id'] : null, $v['id'], $good, $damaged, $rollCount, $batch, $cost, $lineTotal]);
                $totalRolls += $rollCount;
            }
            // PPN PO ikut ditagihkan secara proporsional.
            $payable = $goodValue;
            if ($po && bccomp($po['tax_pct'], '0', 2) > 0) {
                $payable = bcadd($payable, Num::round(bcdiv(bcmul($goodValue, $po['tax_pct'], 4), '100', 4), 0), 2);
            }
            $pdo->prepare('UPDATE goods_receipts SET total_cost = ?, landed_cost = ?, landed_method = ? WHERE id = ?')->execute([$payable, $landed, $landedMethod, $grnId]);
            // Biaya pendaratan dibagi ke barang baik sesuai nilai: harga roll naik dan HPP rata-rata bertambah.
            // Tidak menambah hutang supplier (dibayar ke ekspedisi/bea cukai).
            if (bccomp($landed, '0', 2) > 0) {
                if (bccomp($goodValue, '0', 2) <= 0) {
                    throw new PosError('Biaya tambahan memerlukan barang baik yang diterima.');
                }
                foreach ($alloc as [$vid, $good, $value, $rollIds]) {
                    $share = bcdiv(bcmul($landed, $value, 6), $goodValue, 6);
                    $perUnit = bcdiv($share, $good, 6);
                    if ($rollIds) {
                        $pdo->prepare('UPDATE rolls SET unit_cost = ROUND(unit_cost + ?, 2) WHERE id IN (' . implode(',', array_fill(0, count($rollIds), '?')) . ')')
                            ->execute(array_merge([$perUnit], $rollIds));
                    }
                    $onHand = Stock::companyOnHand($vid);
                    if (bccomp($onHand, '0', 3) > 0) {
                        $pdo->prepare('UPDATE product_variants SET cost_price = ROUND(COALESCE(cost_price, 0) + ? / ?, 2), last_cost = ROUND(last_cost + ?, 2) WHERE id = ?')
                            ->execute([$share, $onHand, $perUnit, $vid]);
                    }
                }
            }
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
        $stmt = db()->prepare('SELECT p.*, g.grn_no, po.po_no, cs.settlement_no FROM payables p LEFT JOIN goods_receipts g ON g.id = p.grn_id LEFT JOIN purchase_orders po ON po.id = p.po_id
            LEFT JOIN consignment_settlements cs ON cs.id = p.consignment_settlement_id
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

    // ------------------------------------------------------------------ Retur pembelian (PRD 8.5)

    /** Roll di gudang dari supplier ini yang bisa diretur (utuh, tidak direservasi/dalam transfer). */
    public static function returnableRolls(int $companyId, int $branchId, int $supplierId): array
    {
        $stmt = db()->prepare("SELECT r.id, r.roll_code, r.batch, r.remaining_length, r.status, r.unit_cost, r.received_at, r.grn_id, g.grn_no,
                v.id AS variant_id, v.sku, v.color_name, v.pattern, v.cost_price, p.name AS product_name
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id LEFT JOIN goods_receipts g ON g.id = r.grn_id
            WHERE r.company_id = ? AND r.branch_id = ? AND r.supplier_id = ? AND r.remaining_length > 0
              AND r.status IN ('available', 'partial', 'damaged', 'quarantine')
              AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id = r.id)
            ORDER BY r.status = 'damaged' DESC, r.status = 'quarantine' DESC, r.received_at DESC LIMIT 300");
        $stmt->execute([$companyId, $branchId, $supplierId]);
        return $stmt->fetchAll();
    }

    /**
     * Buat retur pembelian: roll keluar utuh (ledger purchase_return, status returned), pcs keluar dari saldo.
     * Penyelesaian 'payable' memotong hutang terbuka supplier (FIFO), 'refund' mencatat uang kembali.
     * $d: supplier_id, rolls [roll_id], pcs [variant_id => qty], reason, note, settlement, refund_method
     * @return array{id:int, return_no:string, total:string}
     */
    public static function createReturn(array $user, array $branch, array $d): array
    {
        $companyId = (int) $user['company_id'];
        $branchId = (int) $branch['id'];
        $uid = (int) $user['id'];
        $supplier = self::findSupplier($companyId, (int) ($d['supplier_id'] ?? 0)) ?? throw new PosError('Pilih supplier.');
        $reason = (string) ($d['reason'] ?? '');
        if (!isset(self::RETURN_REASONS[$reason])) {
            throw new PosError('Pilih alasan retur.');
        }
        $settlement = (string) ($d['settlement'] ?? '');
        if (!isset(self::SETTLEMENTS[$settlement])) {
            throw new PosError('Pilih penyelesaian retur.');
        }
        $refundMethod = $settlement === 'refund' ? (string) ($d['refund_method'] ?? '') : null;
        if ($settlement === 'refund' && !isset(self::PAY_METHODS[$refundMethod])) {
            throw new PosError('Pilih cara pengembalian uang.');
        }
        $rollIds = array_values(array_unique(array_map('intval', (array) ($d['rolls'] ?? []))));
        $pcs = array_filter((array) ($d['pcs'] ?? []), fn ($q) => trim((string) $q) !== '' && trim((string) $q) !== '0');
        if (!$rollIds && !$pcs) {
            throw new PosError('Pilih roll atau isi jumlah barang yang diretur.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $lines = [];
            $total = '0';
            $grnId = null;
            sort($rollIds);
            foreach ($rollIds as $rid) {
                $stmt = $pdo->prepare('SELECT r.*, v.cost_price FROM rolls r JOIN product_variants v ON v.id = r.variant_id WHERE r.id = ? AND r.company_id = ? FOR UPDATE');
                $stmt->execute([$rid, $companyId]);
                $r = $stmt->fetch();
                if (!$r || (int) $r['branch_id'] !== $branchId || (int) $r['supplier_id'] !== (int) $supplier['id']
                    || !in_array($r['status'], ['available', 'partial', 'damaged', 'quarantine'], true) || Num::isZero($r['remaining_length'])) {
                    throw new PosError('Roll ' . ($r['roll_code'] ?? "#$rid") . ' tidak dapat diretur ke supplier ini.');
                }
                if (bccomp(Pos::reservedOnRoll($rid), '0', 3) > 0) {
                    throw new PosError("Roll {$r['roll_code']} direservasi pesanan pelanggan.");
                }
                $cost = (string) ($r['unit_cost'] ?? $r['cost_price'] ?? '0');
                $value = Num::round(bcmul($r['remaining_length'], $cost, 4), 2);
                $lines[] = ['variant_id' => (int) $r['variant_id'], 'roll' => $r, 'qty' => $r['remaining_length'], 'cost' => $cost, 'total' => $value];
                $total = bcadd($total, $value, 2);
                $grnId ??= $r['grn_id'] ? (int) $r['grn_id'] : null;
            }
            foreach ($pcs as $vid => $raw) {
                $qty = Num::parse(trim((string) $raw), 0);
                if ($qty === null || Num::isZero($qty)) {
                    throw new PosError('Jumlah retur barang satuan harus bilangan bulat.');
                }
                $stmt = $pdo->prepare("SELECT v.id, v.sku, v.cost_price, v.last_cost, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ?");
                $stmt->execute([(int) $vid, $companyId]);
                $v = $stmt->fetch();
                if (!$v || $v['sell_mode'] !== 'unit') {
                    throw new PosError('Barang satuan tidak ditemukan.');
                }
                $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
                $stmt->execute([$branchId, $v['id']]);
                $free = bcsub((string) ($stmt->fetchColumn() ?: '0'), Pos::reservedUnit($branchId, (int) $v['id']), 3);
                if (bccomp($qty, $free, 3) > 0) {
                    throw new PosError("Stok {$v['sku']} di gudang hanya " . Num::format($free) . ' pcs.');
                }
                $cost = (string) ($v['last_cost'] ?? $v['cost_price'] ?? '0');
                $value = Num::round(bcmul($qty, $cost, 4), 2);
                $lines[] = ['variant_id' => (int) $v['id'], 'roll' => null, 'qty' => $qty, 'cost' => $cost, 'total' => $value];
                $total = bcadd($total, $value, 2);
            }
            // Barang titipan hanya dikembalikan dengan penyelesaian "konsinyasi", dan hanya ke supplier penitipnya.
            foreach ($lines as $ln) {
                $c = $pdo->prepare('SELECT p.consignment_supplier_id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ?');
                $c->execute([$ln['variant_id']]);
                $owner = $c->fetchColumn();
                if ($settlement === 'consignment' && (int) $owner !== (int) $supplier['id']) {
                    throw new PosError('Penyelesaian "barang titipan" hanya untuk produk titipan dari ' . $supplier['name'] . '.');
                }
                if ($settlement !== 'consignment' && $owner) {
                    throw new PosError('Barang titipan dikembalikan dengan penyelesaian "Barang titipan dikembalikan".');
                }
            }
            if ($settlement === 'payable') {
                $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount - paid_amount), 0) FROM payables WHERE company_id = ? AND supplier_id = ? AND status = 'open'");
                $stmt->execute([$companyId, $supplier['id']]);
                $open = (string) $stmt->fetchColumn();
                if (bccomp($total, $open, 2) > 0) {
                    throw new PosError('Nilai retur Rp ' . Num::format($total) . ' melebihi hutang terbuka ke supplier ini (Rp ' . Num::format($open) . '). Pilih "Supplier mengembalikan uang".');
                }
            }

            $no = Pos::nextNumber($companyId, 'PRT', $branch['code']);
            $now = now();
            $pdo->prepare('INSERT INTO purchase_returns (company_id, branch_id, supplier_id, grn_id, return_no, reason, note, settlement, refund_method, total, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $branchId, $supplier['id'], $grnId, $no, $reason, mb_substr(trim((string) ($d['note'] ?? '')), 0, 255) ?: null,
                    $settlement, $refundMethod, $total, $uid, $now]);
            $id = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO purchase_return_lines (return_id, variant_id, roll_id, qty, unit_cost, line_total) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($lines as $l) {
                $r = $l['roll'];
                $ins->execute([$id, $l['variant_id'], $r ? $r['id'] : null, $l['qty'], $l['cost'], $l['total']]);
                if ($r) {
                    $pdo->prepare("UPDATE rolls SET remaining_length = 0, status = 'returned', note = ?, updated_at = ? WHERE id = ?")->execute(["Diretur $no", $now, $r['id']]);
                    Stock::move($companyId, $branchId, $l['variant_id'], (int) $r['id'], 'purchase_return', '-' . $r['remaining_length'], 'm', 'purchase_return', $id, $uid, $no);
                    Stock::rollEvent((int) $r['id'], 'status', $r['status'], 'returned', "Retur ke {$supplier['name']} ($no)", $uid);
                } else {
                    Stock::changeUnit($companyId, $branchId, $l['variant_id'], '-' . $l['qty'], 'purchase_return', 'purchase_return', $id, $uid, $no);
                }
            }
            if ($settlement === 'payable' && bccomp($total, '0', 2) > 0) {
                $alloc = Finance::allocate('payables', 'supplier_id', $companyId, (int) $supplier['id'], $total, function (string $amount) use ($companyId, $supplier, $no, $uid, $now): int {
                    db()->prepare('INSERT INTO supplier_payments (company_id, supplier_id, payment_no, amount, method, reference, created_by, created_at) VALUES (?, ?, ?, ?, \'return\', ?, ?, ?)')
                        ->execute([$companyId, $supplier['id'], $no, $amount, 'Retur ' . $no, $uid, $now]);
                    return (int) db()->lastInsertId();
                }, 'payable_allocations', 'payment_id', 'payable_id');
                $pdo->prepare('UPDATE purchase_returns SET payment_id = ? WHERE id = ?')->execute([$alloc['id'], $id]);
            }
            $pdo->commit();
            return ['id' => $id, 'return_no' => $no, 'total' => $total];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function returns(int $companyId, ?array $branchIds): array
    {
        [$in, $ids] = Reports::in($branchIds ?? [0]);
        $stmt = db()->prepare('SELECT pr.*, s.name AS supplier_name, b.code AS branch_code, u.name AS created_by_name,
                (SELECT COUNT(*) FROM purchase_return_lines l WHERE l.return_id = pr.id) AS line_count
            FROM purchase_returns pr JOIN suppliers s ON s.id = pr.supplier_id JOIN branches b ON b.id = pr.branch_id JOIN users u ON u.id = pr.created_by
            WHERE pr.company_id = ?' . ($branchIds !== null ? " AND pr.branch_id IN ($in)" : '') . ' ORDER BY pr.id DESC LIMIT 200');
        $stmt->execute(array_merge([$companyId], $branchIds !== null ? $ids : []));
        return $stmt->fetchAll();
    }

    public static function findReturn(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT pr.*, s.name AS supplier_name, s.code AS supplier_code, s.address AS supplier_address, b.code AS branch_code, b.name AS branch_name,
                b.address AS branch_address, u.name AS created_by_name, g.grn_no, sp.payment_no
            FROM purchase_returns pr JOIN suppliers s ON s.id = pr.supplier_id JOIN branches b ON b.id = pr.branch_id JOIN users u ON u.id = pr.created_by
            LEFT JOIN goods_receipts g ON g.id = pr.grn_id LEFT JOIN supplier_payments sp ON sp.id = pr.payment_id WHERE pr.id = ? AND pr.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $r = $stmt->fetch();
        if (!$r || ($branchIds !== null && !in_array((int) $r['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.pattern, p.name AS product_name, p.sell_mode, ro.roll_code, ro.batch
            FROM purchase_return_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id LEFT JOIN rolls ro ON ro.id = l.roll_id
            WHERE l.return_id = ? ORDER BY l.id');
        $stmt->execute([$id]);
        $r['lines'] = $stmt->fetchAll();
        return $r;
    }
}
