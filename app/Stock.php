<?php
declare(strict_types=1);

/**
 * Inventory (Fase 3): posisi stok, ledger, roll, penyesuaian, stock opname, dan aturan stok minimum.
 * Satuan dasar: meter (3 desimal) untuk kain per roll, pcs untuk produk satuan.
 * Setiap perubahan stok menulis baris inventory_movements; koreksi selalu lewat baris baru, tidak pernah menghapus.
 */
final class Stock
{
    public const ROLL_STATUS = [
        'available' => ['Tersedia', 'ok'],
        'partial' => ['Terjual sebagian', 'ok'],
        'reserved' => ['Dipilih untuk transfer', 'info'],
        'in_transit' => ['Dalam perjalanan', 'info'],
        'damaged' => ['Rusak', 'warn'],
        'quarantine' => ['Karantina', 'warn'],
        'empty' => ['Habis', 'off'],
        'lost' => ['Hilang', 'off'],
        'returned' => ['Diretur ke supplier', 'off'],
    ];

    /** Status yang dihitung sebagai stok fisik di lokasi. */
    public const ON_HAND = ['available', 'partial', 'reserved', 'damaged', 'quarantine'];
    /** Status yang boleh dijual. */
    public const SELLABLE = ['available', 'partial'];

    public const MOVEMENT_TYPES = [
        'opening_balance' => 'Saldo awal',
        'purchase_receipt' => 'Penerimaan pembelian',
        'sales_issue' => 'Penjualan',
        'sales_void' => 'Void penjualan',
        'sales_return' => 'Retur penjualan',
        'transfer_out' => 'Transfer keluar',
        'transfer_in' => 'Transfer masuk',
        'adjustment' => 'Penyesuaian stok',
        'opname_adjustment' => 'Penyesuaian opname',
        'write_off' => 'Write-off / rusak',
        'purchase_return' => 'Retur pembelian',
        'roll_split' => 'Potong roll',
    ];

    public const OPNAME_SCOPES = ['full' => 'Full count (semua barang)', 'partial' => 'Partial (per kategori)', 'cycle' => 'Cycle count (barang terpilih)'];
    public const OPNAME_STATUS = [
        'counting' => ['Penghitungan', 'info'],
        'submitted' => ['Menunggu persetujuan', 'warn'],
        'posted' => ['Diposting', 'ok'],
        'cancelled' => ['Dibatalkan', 'off'],
    ];

    /** Hari tanpa penjualan sebelum stok dianggap tidak bergerak. */
    public const DEAD_DAYS = 60;

    // ------------------------------------------------------------------ Ledger dasar

    public static function move(int $companyId, int $branchId, int $variantId, ?int $rollId, string $type, string $qty, string $uom,
        ?string $refType, ?int $refId, ?int $userId, ?string $note = null): void
    {
        db()->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, roll_id, type, qty, uom, ref_type, ref_id, note, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $branchId, $variantId, $rollId, $type, $qty, $uom, $refType, $refId, $note !== null ? mb_substr($note, 0, 255) : null, $userId, now()]);
    }

    /** Tambah/kurangi stok satuan (pcs) dan catat ledger. $delta negatif untuk mengurangi; ditolak bila stok menjadi minus. */
    public static function changeUnit(int $companyId, int $branchId, int $variantId, string $delta, string $type, ?string $refType, ?int $refId, ?int $userId, ?string $note = null): void
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
        $stmt->execute([$branchId, $variantId]);
        $have = $stmt->fetchColumn();
        $new = bcadd($have === false ? '0' : (string) $have, $delta, 3);
        if (bccomp($new, '0', 3) < 0) {
            throw new PosError('Stok tidak cukup: tersedia ' . Num::format($have ?: '0') . ' pcs.');
        }
        if ($have === false) {
            $pdo->prepare('INSERT INTO inventory_balances (company_id, branch_id, variant_id, qty, updated_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$companyId, $branchId, $variantId, $new, now()]);
        } else {
            $pdo->prepare('UPDATE inventory_balances SET qty = ?, updated_at = ? WHERE branch_id = ? AND variant_id = ?')
                ->execute([$new, now(), $branchId, $variantId]);
        }
        self::move($companyId, $branchId, $variantId, null, $type, $delta, 'pcs', $refType, $refId, $userId, $note);
    }

    /** Kode roll baru: RL-{lokasi}-{yymm}{urut}. Berbeda format dari kode data demo sehingga tidak bentrok. */
    public static function nextRollCode(int $companyId, string $branchCode): string
    {
        $period = date('ym', clock());
        db()->prepare('INSERT INTO document_sequences (company_id, doc_type, scope_key, last_no) VALUES (?, \'ROLL\', ?, LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)')->execute([$companyId, "$branchCode/$period"]);
        return sprintf('RL-%s-%s%04d', $branchCode, $period, (int) db()->lastInsertId());
    }

    /** Stok fisik seluruh perusahaan untuk satu varian (dasar perhitungan harga pokok rata-rata). */
    public static function companyOnHand(int $variantId): string
    {
        $stmt = db()->prepare("SELECT
                (SELECT COALESCE(SUM(remaining_length), 0) FROM rolls WHERE variant_id = ? AND status NOT IN ('empty', 'lost'))
              + (SELECT COALESCE(SUM(qty), 0) FROM inventory_balances WHERE variant_id = ?)");
        $stmt->execute([$variantId, $variantId]);
        return (string) $stmt->fetchColumn();
    }

    /** Harga pokok rata-rata bergerak, dihitung sebelum stok baru ditambahkan. */
    public static function updateAverageCost(int $variantId, string $qty, string $unitCost): void
    {
        $stmt = db()->prepare('SELECT cost_price FROM product_variants WHERE id = ? FOR UPDATE');
        $stmt->execute([$variantId]);
        $avg = $stmt->fetchColumn();
        $onHand = self::companyOnHand($variantId);
        if ($avg === null || $avg === false || bccomp($onHand, '0', 3) <= 0) {
            $newAvg = $unitCost;
        } else {
            $value = bcadd(bcmul($onHand, (string) $avg, 6), bcmul($qty, $unitCost, 6), 6);
            $newAvg = Num::round(bcdiv($value, bcadd($onHand, $qty, 3), 6), 2);
        }
        db()->prepare('UPDATE product_variants SET cost_price = ?, last_cost = ? WHERE id = ?')->execute([$newAvg, $unitCost, $variantId]);
    }

    public static function rollEvent(int $rollId, string $event, int|string|null $from, int|string|null $to, ?string $note, ?int $userId): void
    {
        $from = $from === null ? null : (string) $from;
        $to = $to === null ? null : (string) $to;
        db()->prepare('INSERT INTO roll_events (roll_id, event, from_value, to_value, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$rollId, $event, $from, $to, $note !== null ? mb_substr($note, 0, 255) : null, $userId, now()]);
    }

    // ------------------------------------------------------------------ Posisi stok

    /** "?, ?, ?" untuk klausa IN. */
    private static function in(array $ids): string
    {
        return implode(',', array_fill(0, max(1, count($ids)), '?'));
    }

    /**
     * Posisi stok per varian untuk lokasi $branchIds (gabungan bila lebih dari satu).
     * $f: q, category, filter (low|out|dead|damaged).
     * @return array{rows: array, kpi: array}
     */
    public static function overview(int $companyId, array $branchIds, array $f): array
    {
        $in = self::in($branchIds);
        $ids = $branchIds ?: [0];
        $where = ['v.company_id = ?', 'v.is_active = 1', "p.sell_mode <> 'service'"];
        $params = [$companyId];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(v.sku LIKE ? OR v.barcode = ? OR p.name LIKE ? OR v.color_name LIKE ? OR p.code LIKE ?)';
            array_push($params, $like, $f['q'], $like, $like, $like);
        }
        if ((int) ($f['category'] ?? 0) > 0) {
            $where[] = '(p.category_id = ? OR p.category_id IN (SELECT id FROM product_categories WHERE parent_id = ?))';
            array_push($params, (int) $f['category'], (int) $f['category']);
        }
        $stmt = db()->prepare('SELECT v.id, v.sku, v.color_name, v.color_hex, v.pattern, v.price, v.cost_price, p.name AS product_name, p.sell_mode
            FROM product_variants v JOIN products p ON p.id = v.product_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.name, v.color_name');
        $stmt->execute($params);
        $variants = $stmt->fetchAll();

        $map = function (string $sql, array $p) {
            $s = db()->prepare($sql);
            $s->execute($p);
            $out = [];
            foreach ($s->fetchAll(PDO::FETCH_NUM) as [$k, $v]) {
                $out[(int) $k] = (string) $v;
            }
            return $out;
        };
        $rolls = db()->prepare("SELECT variant_id, status, COUNT(*) AS n, SUM(remaining_length) AS len FROM rolls
            WHERE company_id = ? AND branch_id IN ($in) AND status IN ('available','partial','reserved','damaged','quarantine') GROUP BY variant_id, status");
        $rolls->execute(array_merge([$companyId], $ids));
        $byRoll = [];
        foreach ($rolls->fetchAll() as $r) {
            $byRoll[(int) $r['variant_id']][$r['status']] = $r;
        }
        $units = $map("SELECT variant_id, SUM(qty) FROM inventory_balances WHERE company_id = ? AND branch_id IN ($in) GROUP BY variant_id", array_merge([$companyId], $ids));
        $orderRes = $map("SELECT variant_id, SUM(qty) FROM stock_reservations WHERE company_id = ? AND branch_id IN ($in) GROUP BY variant_id", array_merge([$companyId], $ids));
        // Pcs yang sudah dipilih untuk transfer tetapi belum dikirim.
        $pickedPcs = $map("SELECT tl.variant_id, SUM(tl.sent_qty) FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id
            JOIN product_variants v ON v.id = tl.variant_id JOIN products p ON p.id = v.product_id
            WHERE t.company_id = ? AND t.from_branch_id IN ($in) AND t.status = 'picked' AND p.sell_mode = 'unit' GROUP BY tl.variant_id", array_merge([$companyId], $ids));
        $transitLen = $map("SELECT r.variant_id, SUM(r.remaining_length) FROM rolls r JOIN transfers t ON t.id = r.transfer_id
            WHERE r.company_id = ? AND r.status = 'in_transit' AND t.to_branch_id IN ($in) GROUP BY r.variant_id", array_merge([$companyId], $ids));
        $transitPcs = $map("SELECT tl.variant_id, SUM(tl.sent_qty) FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id
            JOIN product_variants v ON v.id = tl.variant_id JOIN products p ON p.id = v.product_id
            WHERE t.company_id = ? AND t.to_branch_id IN ($in) AND t.status = 'dispatched' AND p.sell_mode = 'unit' GROUP BY tl.variant_id", array_merge([$companyId], $ids));
        $minQty = $map("SELECT variant_id, SUM(min_qty) FROM stock_rules WHERE company_id = ? AND branch_id IN ($in) GROUP BY variant_id", array_merge([$companyId], $ids));
        $target = $map("SELECT variant_id, SUM(target_qty) FROM stock_rules WHERE company_id = ? AND branch_id IN ($in) GROUP BY variant_id", array_merge([$companyId], $ids));
        // Per lokasi+varian dulu agar MySQL memakai loose index scan, lalu digabung per varian.
        $lastSale = $map("SELECT variant_id, MAX(t) FROM (SELECT branch_id, variant_id, MAX(created_at) AS t FROM inventory_movements
            WHERE branch_id IN ($in) AND type = 'sales_issue' GROUP BY branch_id, variant_id) x GROUP BY variant_id", $ids);
        // Mutasi pertama di suatu lokasi selalu barang masuk (stok tidak bisa minus).
        $firstIn = $map("SELECT variant_id, MIN(t) FROM (SELECT branch_id, variant_id, MIN(created_at) AS t FROM inventory_movements
            WHERE branch_id IN ($in) GROUP BY branch_id, variant_id) x GROUP BY variant_id", $ids);

        $deadBefore = date('Y-m-d H:i:s', clock() - self::DEAD_DAYS * 86400);
        $kpi = ['skus' => 0, 'rolls' => 0, 'length' => '0', 'pcs' => '0', 'reserved_len' => '0', 'transit_len' => '0', 'damaged_len' => '0',
            'low' => 0, 'out' => 0, 'dead' => 0, 'value' => '0'];
        $rows = [];
        foreach ($variants as $v) {
            $id = (int) $v['id'];
            $isLen = $v['sell_mode'] === 'length';
            $r = $byRoll[$id] ?? [];
            $sum = fn (array $st) => array_reduce($st, fn ($c, $s) => bcadd($c, (string) ($r[$s]['len'] ?? '0'), 3), '0');
            $cnt = fn (array $st) => array_reduce($st, fn ($c, $s) => $c + (int) ($r[$s]['n'] ?? 0), 0);
            if ($isLen) {
                $good = $sum(['available', 'partial', 'reserved']);
                $damaged = $sum(['damaged', 'quarantine']);
                $reserved = bcadd($sum(['reserved']), $orderRes[$id] ?? '0', 3);
                $transit = $transitLen[$id] ?? '0';
                $rollCount = $cnt(['available', 'partial', 'reserved', 'damaged', 'quarantine']);
            } else {
                $good = $units[$id] ?? '0';
                $damaged = '0';
                $reserved = bcadd($orderRes[$id] ?? '0', $pickedPcs[$id] ?? '0', 3);
                $transit = $transitPcs[$id] ?? '0';
                $rollCount = 0;
            }
            $available = bcsub($good, $reserved, 3);
            $min = $minQty[$id] ?? '0';
            $state = 'ok';
            if (bccomp($good, '0', 3) <= 0) {
                $state = 'out';
            } elseif (bccomp($min, '0', 3) > 0 && bccomp($available, $min, 3) < 0) {
                $state = 'low';
            }
            $last = $lastSale[$id] ?? null;
            $dead = bccomp($good, '0', 3) > 0 && ($last ?? ($firstIn[$id] ?? $deadBefore)) < $deadBefore;
            $row = $v + [
                'is_length' => $isLen, 'on_hand' => $good, 'damaged' => $damaged, 'reserved' => $reserved, 'transit' => $transit,
                'available' => $available, 'rolls' => $rollCount, 'min_qty' => $min, 'target_qty' => $target[$id] ?? '0',
                'state' => $state, 'dead' => $dead, 'last_sale' => $last,
                'suggest' => bccomp($target[$id] ?? '0', '0', 3) > 0 && bccomp($available, $target[$id], 3) < 0 ? bcsub($target[$id], bcadd($available, $transit, 3), 3) : '0',
            ];
            $has = bccomp($good, '0', 3) > 0 || bccomp($damaged, '0', 3) > 0 || bccomp($transit, '0', 3) > 0;
            if ($has) {
                $kpi['skus']++;
            }
            $kpi['rolls'] += $rollCount;
            if ($isLen) {
                $kpi['length'] = bcadd($kpi['length'], $good, 3);
                $kpi['reserved_len'] = bcadd($kpi['reserved_len'], $reserved, 3);
                $kpi['transit_len'] = bcadd($kpi['transit_len'], $transit, 3);
                $kpi['damaged_len'] = bcadd($kpi['damaged_len'], $damaged, 3);
            } else {
                $kpi['pcs'] = bcadd($kpi['pcs'], $good, 3);
            }
            $kpi['value'] = bcadd($kpi['value'], bcmul($good, (string) ($v['cost_price'] ?? '0'), 2), 2);
            if ($state !== 'ok') {
                $kpi[$state]++;
            }
            $kpi['dead'] += $dead ? 1 : 0;

            $filter = $f['filter'] ?? '';
            if ($filter === 'low' && $state !== 'low') continue;
            if ($filter === 'out' && $state !== 'out') continue;
            if ($filter === 'dead' && !$dead) continue;
            if ($filter === 'damaged' && bccomp($damaged, '0', 3) <= 0) continue;
            if ($filter === 'transit' && bccomp($transit, '0', 3) <= 0) continue;
            if ($filter === '' && !$has && ($f['q'] ?? '') === '') continue;
            $rows[] = $row;
        }
        return ['rows' => $rows, 'kpi' => $kpi];
    }

    /** Atur stok minimum dan target satu varian di satu lokasi. */
    public static function setRule(int $companyId, int $branchId, int $variantId, string $min, string $target): void
    {
        db()->prepare('INSERT INTO stock_rules (company_id, branch_id, variant_id, min_qty, target_qty, updated_at) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE min_qty = VALUES(min_qty), target_qty = VALUES(target_qty), updated_at = VALUES(updated_at)')
            ->execute([$companyId, $branchId, $variantId, $min, $target, now()]);
    }

    // ------------------------------------------------------------------ Ledger / kartu stok

    /** $f: variant (id), roll (kode), type, from, to (Y-m-d). Mengembalikan maksimal 500 baris, terbaru dulu. */
    public static function ledger(int $companyId, array $branchIds, array $f): array
    {
        $where = ['m.company_id = ?', 'm.branch_id IN (' . self::in($branchIds) . ')'];
        $params = array_merge([$companyId], $branchIds ?: [0]);
        if ((int) ($f['variant'] ?? 0) > 0) {
            $where[] = 'm.variant_id = ?';
            $params[] = (int) $f['variant'];
        }
        if (($f['roll'] ?? '') !== '') {
            $where[] = 'r.roll_code = ?';
            $params[] = $f['roll'];
        }
        if (isset(self::MOVEMENT_TYPES[$f['type'] ?? ''])) {
            $where[] = 'm.type = ?';
            $params[] = $f['type'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $f['from'] ?? '')) {
            $where[] = 'm.created_at >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $f['to'] ?? '')) {
            $where[] = 'm.created_at <= ?';
            $params[] = $f['to'] . ' 23:59:59';
        }
        $stmt = db()->prepare('SELECT m.*, v.sku, p.name AS product_name, v.color_name, b.code AS branch_code, r.roll_code, u.name AS user_name
            FROM inventory_movements m JOIN product_variants v ON v.id = m.variant_id JOIN products p ON p.id = v.product_id
            JOIN branches b ON b.id = m.branch_id LEFT JOIN rolls r ON r.id = m.roll_id LEFT JOIN users u ON u.id = m.created_by
            WHERE ' . implode(' AND ', $where) . ' ORDER BY m.id DESC LIMIT 500');
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        // Saldo berjalan untuk kartu stok satu varian (atau satu roll).
        if ((int) ($f['variant'] ?? 0) > 0 || ($f['roll'] ?? '') !== '') {
            $balance = '0';
            for ($i = count($rows) - 1; $i >= 0; $i--) {
                $balance = bcadd($balance, $rows[$i]['qty'], 3);
                $rows[$i]['balance'] = $balance;
            }
        }
        return $rows;
    }

    /** Tautan dokumen asal sebuah baris ledger. */
    public static function refLink(?string $type, ?int $id): ?string
    {
        if ($id === null) {
            return null;
        }
        return match ($type) {
            'sale' => "/app/sales/history/$id",
            'sales_return' => "/app/sales/returns/$id",
            'grn' => "/app/warehouse/receiving/$id",
            'transfer' => "/app/transfers/requests/$id",
            'opname' => "/app/inventory/opname/$id",
            'roll' => "/app/inventory/rolls/$id",
            'purchase_return' => "/app/purchasing/returns/$id",
            default => null,
        };
    }

    // ------------------------------------------------------------------ Roll

    /** $f: q (kode roll / SKU / produk / batch), status, bin (unassigned). */
    public static function rolls(int $companyId, array $branchIds, array $f): array
    {
        $where = ['r.company_id = ?', 'r.branch_id IN (' . self::in($branchIds) . ')'];
        $params = array_merge([$companyId], $branchIds ?: [0]);
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(r.roll_code LIKE ? OR v.sku LIKE ? OR p.name LIKE ? OR r.batch LIKE ? OR v.color_name LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $status = $f['status'] ?? 'active';
        if ($status === 'active') {
            $where[] = "r.status NOT IN ('empty', 'lost')";
        } elseif (isset(self::ROLL_STATUS[$status])) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if (($f['bin'] ?? '') === 'none') {
            $where[] = "(r.bin_location IS NULL OR r.bin_location = '') AND r.status NOT IN ('empty', 'lost', 'in_transit')";
        }
        $stmt = db()->prepare('SELECT r.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, b.code AS branch_code, s.name AS supplier_name,
                (SELECT COALESCE(SUM(sr.qty), 0) FROM stock_reservations sr WHERE sr.roll_id = r.id) AS order_reserved
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id
            JOIN branches b ON b.id = r.branch_id LEFT JOIN suppliers s ON s.id = r.supplier_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY r.received_at DESC, r.id DESC LIMIT 500');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function findRoll(int $companyId, int $rollId, bool $lock = false): ?array
    {
        $stmt = db()->prepare('SELECT r.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.id AS product_id, b.code AS branch_code, b.name AS branch_name,
                s.name AS supplier_name, g.grn_no
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN branches b ON b.id = r.branch_id
            LEFT JOIN suppliers s ON s.id = r.supplier_id LEFT JOIN goods_receipts g ON g.id = r.grn_id
            WHERE r.id = ? AND r.company_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$rollId, $companyId]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Aksi roll: quarantine, damaged, release (kembali dijual), adjust (koreksi panjang), write_off, bin (lokasi simpan).
     * @throws PosError
     */
    public static function rollAction(array $user, int $rollId, string $action, array $in): string
    {
        $companyId = (int) $user['company_id'];
        $uid = (int) $user['id'];
        $reason = trim((string) ($in['reason'] ?? ''));
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $roll = self::findRoll($companyId, $rollId, true);
            if (!$roll) {
                throw new PosError('Roll tidak ditemukan.');
            }
            if (!isset($user['branches'][(int) $roll['branch_id']])) {
                throw new PosError('Roll ini berada di lokasi yang tidak dapat Anda akses.');
            }
            $busy = in_array($roll['status'], ['reserved', 'in_transit'], true);
            $reserved = Pos::reservedOnRoll($rollId);
            $msg = '';
            switch ($action) {
                case 'quarantine':
                case 'damaged':
                    if ($busy || !in_array($roll['status'], ['available', 'partial', 'damaged', 'quarantine'], true)) {
                        throw new PosError('Status roll ini tidak dapat diubah.');
                    }
                    if (bccomp($reserved, '0', 3) > 0) {
                        throw new PosError('Roll direservasi pesanan pelanggan. Batalkan atau selesaikan pesanan terlebih dahulu.');
                    }
                    if (mb_strlen($reason) < 3) {
                        throw new PosError('Tulis alasan perubahan status.');
                    }
                    $pdo->prepare('UPDATE rolls SET status = ?, note = ?, updated_at = ? WHERE id = ?')->execute([$action, mb_substr($reason, 0, 255), now(), $rollId]);
                    self::rollEvent($rollId, 'status', $roll['status'], $action, $reason, $uid);
                    $msg = "Roll {$roll['roll_code']} ditandai " . mb_strtolower(self::ROLL_STATUS[$action][0]) . ' dan tidak dapat dijual.';
                    break;
                case 'release':
                    if (!in_array($roll['status'], ['damaged', 'quarantine'], true)) {
                        throw new PosError('Roll ini tidak sedang rusak atau dikarantina.');
                    }
                    $status = Pos::rollStatus($roll['remaining_length'], $roll['initial_length']);
                    $pdo->prepare('UPDATE rolls SET status = ?, note = NULL, updated_at = ? WHERE id = ?')->execute([$status, now(), $rollId]);
                    self::rollEvent($rollId, 'status', $roll['status'], $status, $reason ?: null, $uid);
                    $msg = "Roll {$roll['roll_code']} kembali dapat dijual.";
                    break;
                case 'adjust':
                    if ($busy || in_array($roll['status'], ['lost'], true)) {
                        throw new PosError('Panjang roll ini tidak dapat dikoreksi sekarang.');
                    }
                    $new = Num::parse((string) ($in['length'] ?? ''), 3);
                    if ($new === null) {
                        throw new PosError('Panjang baru tidak valid.');
                    }
                    if (mb_strlen($reason) < 3) {
                        throw new PosError('Tulis alasan koreksi.');
                    }
                    if (bccomp($new, $reserved, 3) < 0) {
                        throw new PosError('Panjang baru lebih kecil dari reservasi pesanan (' . Num::length($reserved) . ' m).');
                    }
                    $delta = bcsub($new, $roll['remaining_length'], 3);
                    if (Num::isZero($delta)) {
                        throw new PosError('Panjang sama dengan sistem.');
                    }
                    self::checkAdjustLimit($user, $delta, 'm');
                    $initial = bccomp($new, $roll['initial_length'], 3) > 0 ? $new : $roll['initial_length'];
                    $status = in_array($roll['status'], ['damaged', 'quarantine'], true) && !Num::isZero($new) ? $roll['status'] : Pos::rollStatus($new, $initial);
                    $pdo->prepare('UPDATE rolls SET remaining_length = ?, initial_length = ?, status = ?, updated_at = ? WHERE id = ?')
                        ->execute([$new, $initial, $status, now(), $rollId]);
                    self::move($companyId, (int) $roll['branch_id'], (int) $roll['variant_id'], $rollId, 'adjustment', $delta, 'm', 'roll', $rollId, $uid, $reason);
                    self::rollEvent($rollId, 'adjust', $roll['remaining_length'], $new, $reason, $uid);
                    $msg = "Panjang roll {$roll['roll_code']} dikoreksi menjadi " . Num::length($new) . ' m.';
                    break;
                case 'write_off':
                    if ($busy || Num::isZero($roll['remaining_length'])) {
                        throw new PosError('Roll ini tidak dapat di-write-off.');
                    }
                    if (bccomp($reserved, '0', 3) > 0) {
                        throw new PosError('Roll direservasi pesanan pelanggan.');
                    }
                    if (mb_strlen($reason) < 3) {
                        throw new PosError('Tulis alasan write-off.');
                    }
                    self::checkAdjustLimit($user, $roll['remaining_length'], 'm');
                    $pdo->prepare("UPDATE rolls SET remaining_length = 0, status = 'empty', note = ?, updated_at = ? WHERE id = ?")->execute([mb_substr($reason, 0, 255), now(), $rollId]);
                    self::move($companyId, (int) $roll['branch_id'], (int) $roll['variant_id'], $rollId, 'write_off', '-' . $roll['remaining_length'], 'm', 'roll', $rollId, $uid, $reason);
                    self::rollEvent($rollId, 'write_off', $roll['remaining_length'], '0', $reason, $uid);
                    $msg = "Roll {$roll['roll_code']} di-write-off (" . Num::length($roll['remaining_length']) . ' m).';
                    break;
                case 'bin':
                    $bin = strtoupper(trim((string) ($in['bin'] ?? '')));
                    if (!preg_match('/^[A-Z0-9][A-Z0-9.\/-]{0,39}$/D', $bin)) {
                        throw new PosError('Kode lokasi simpan 1–40 karakter: huruf, angka, titik, garis miring, atau tanda hubung. Contoh: A-01-03');
                    }
                    if (in_array($roll['status'], ['empty', 'lost', 'in_transit'], true)) {
                        throw new PosError('Roll ini tidak berada di lokasi.');
                    }
                    if ($bin === (string) $roll['bin_location']) {
                        throw new PosError("Roll {$roll['roll_code']} sudah berada di $bin.");
                    }
                    Warehouse::checkBin((int) $roll['branch_id'], $bin);
                    $pdo->prepare('UPDATE rolls SET bin_location = ?, updated_at = ? WHERE id = ?')->execute([$bin, now(), $rollId]);
                    self::rollEvent($rollId, 'putaway', $roll['bin_location'] ?: 'Area penerimaan', $bin, $reason ?: null, $uid);
                    $msg = "Roll {$roll['roll_code']} dipindahkan ke $bin.";
                    break;
                default:
                    throw new PosError('Aksi tidak dikenal.');
            }
            $pdo->commit();
            return $msg;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /**
     * Approval Settings: koreksi/write-off oleh pengguna lokasi di atas batas harus lewat stock opname,
     * yang posting-nya disetujui kantor pusat. Pengguna kantor pusat tidak dibatasi.
     */
    public static function checkAdjustLimit(array $user, string $delta, string $uom): void
    {
        if ($user['scope'] === 'company') {
            return;
        }
        $limit = Settings::get((int) $user['company_id'], $uom === 'm' ? 'adjust_limit_m' : 'adjust_limit_pcs');
        if ($limit === '') {
            return;
        }
        $abs = ltrim($delta, '-');
        if (bccomp($abs, $limit, 3) > 0) {
            $text = $uom === 'm' ? Num::length($limit) . ' m' : Num::format($limit) . ' pcs';
            throw new PosError("Koreksi melebihi batas $text tanpa persetujuan. Ajukan melalui Stock Opname agar disetujui kantor pusat.");
        }
    }

    /** Koreksi stok satuan (pcs) ke jumlah fisik. */
    public static function adjustUnit(array $user, int $branchId, int $variantId, string $newQty, string $reason): string
    {
        $companyId = (int) $user['company_id'];
        if (mb_strlen(trim($reason)) < 3) {
            throw new PosError('Tulis alasan koreksi.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT v.id, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ?");
            $stmt->execute([$variantId, $companyId]);
            $v = $stmt->fetch();
            if (!$v || $v['sell_mode'] !== 'unit') {
                throw new PosError('Koreksi jumlah hanya untuk barang satuan. Kain dikoreksi per roll.');
            }
            $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
            $stmt->execute([$branchId, $variantId]);
            $have = (string) ($stmt->fetchColumn() ?: '0');
            $delta = bcsub($newQty, $have, 3);
            if (Num::isZero($delta)) {
                throw new PosError('Jumlah sama dengan sistem.');
            }
            self::checkAdjustLimit($user, $delta, 'pcs');
            if (bccomp($newQty, Pos::reservedUnit($branchId, $variantId), 3) < 0) {
                throw new PosError('Jumlah baru lebih kecil dari reservasi pesanan.');
            }
            self::changeUnit($companyId, $branchId, $variantId, $delta, 'adjustment', 'adjustment', null, (int) $user['id'], trim($reason));
            $pdo->commit();
            return 'Stok dikoreksi dari ' . Num::format($have) . ' menjadi ' . Num::format($newQty) . ' pcs.';
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ------------------------------------------------------------------ Stock opname

    /** Buat sesi opname dengan snapshot stok sistem. $variantIds untuk cycle count. */
    public static function createOpname(array $user, array $branch, string $scope, int $categoryId, array $variantIds, bool $blind, string $note): int
    {
        $companyId = (int) $user['company_id'];
        $branchId = (int) $branch['id'];
        if (!isset(self::OPNAME_SCOPES[$scope])) {
            throw new PosError('Pilih jenis opname.');
        }
        $stmt = db()->prepare("SELECT COUNT(*) FROM stock_opnames WHERE branch_id = ? AND status IN ('counting', 'submitted')");
        $stmt->execute([$branchId]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new PosError('Masih ada opname yang belum selesai di lokasi ini. Selesaikan atau batalkan terlebih dahulu.');
        }
        $where = 'v.company_id = ? AND v.is_active = 1';
        $params = [$companyId];
        if ($scope === 'partial') {
            if ($categoryId <= 0) {
                throw new PosError('Pilih kategori untuk partial count.');
            }
            $where .= ' AND (p.category_id = ? OR p.category_id IN (SELECT id FROM product_categories WHERE parent_id = ?))';
            array_push($params, $categoryId, $categoryId);
        }
        if ($scope === 'cycle') {
            $variantIds = array_values(array_unique(array_filter(array_map('intval', $variantIds))));
            if (!$variantIds) {
                throw new PosError('Pilih barang untuk cycle count.');
            }
            $where .= ' AND v.id IN (' . self::in($variantIds) . ')';
            $params = array_merge($params, $variantIds);
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $no = Pos::nextNumber($companyId, 'OPN', $branch['code']);
            $pdo->prepare('INSERT INTO stock_opnames (company_id, branch_id, opname_no, scope, category_id, blind, status, note, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, \'counting\', ?, ?, ?)')
                ->execute([$companyId, $branchId, $no, $scope, $scope === 'partial' ? $categoryId : null, $blind ? 1 : 0, $note ?: null, $user['id'], now()]);
            $id = (int) $pdo->lastInsertId();
            // Kain: satu baris per roll di lokasi. Satuan: satu baris per varian.
            $pdo->prepare("INSERT INTO stock_opname_lines (opname_id, variant_id, roll_id, system_qty)
                SELECT ?, r.variant_id, r.id, r.remaining_length FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id
                WHERE $where AND p.sell_mode = 'length' AND r.branch_id = ? AND r.status IN ('available', 'partial', 'damaged', 'quarantine') ORDER BY p.name, v.color_name, r.roll_code")
                ->execute(array_merge([$id], $params, [$branchId]));
            $pdo->prepare("INSERT INTO stock_opname_lines (opname_id, variant_id, roll_id, system_qty)
                SELECT ?, v.id, NULL, COALESCE(b.qty, 0) FROM product_variants v JOIN products p ON p.id = v.product_id
                LEFT JOIN inventory_balances b ON b.variant_id = v.id AND b.branch_id = ?
                WHERE $where AND p.sell_mode = 'unit' ORDER BY p.name, v.color_name")
                ->execute(array_merge([$id, $branchId], $params));
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM stock_opname_lines WHERE opname_id = ?');
            $stmt->execute([$id]);
            if ((int) $stmt->fetchColumn() === 0) {
                throw new PosError('Tidak ada barang untuk dihitung pada pilihan ini.');
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function findOpname(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT o.*, b.name AS branch_name, b.code AS branch_code, c.name AS category_name,
                u.name AS created_by_name, su.name AS submitted_by_name, pu.name AS posted_by_name
            FROM stock_opnames o JOIN branches b ON b.id = o.branch_id LEFT JOIN product_categories c ON c.id = o.category_id
            JOIN users u ON u.id = o.created_by LEFT JOIN users su ON su.id = o.submitted_by LEFT JOIN users pu ON pu.id = o.posted_by
            WHERE o.id = ? AND o.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $o = $stmt->fetch();
        if (!$o || ($branchIds !== null && !in_array((int) $o['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.sell_mode, r.roll_code, r.remaining_length AS current_qty, r.status AS roll_status
            FROM stock_opname_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
            LEFT JOIN rolls r ON r.id = l.roll_id WHERE l.opname_id = ? ORDER BY p.name, v.color_name, r.roll_code');
        $stmt->execute([$id]);
        $o['lines'] = $stmt->fetchAll();
        $o['counted'] = count(array_filter($o['lines'], fn ($l) => $l['counted_qty'] !== null));
        $o['diffs'] = count(array_filter($o['lines'], fn ($l) => $l['counted_qty'] !== null && bccomp($l['counted_qty'], $l['system_qty'], 3) !== 0));
        return $o;
    }

    /** Simpan hasil hitung. $counts: line_id => nilai ('' = belum dihitung). $reasons: line_id => alasan. */
    public static function saveCounts(array $opname, array $counts, array $reasons): int
    {
        if ($opname['status'] !== 'counting') {
            throw new PosError('Opname ini tidak sedang dalam penghitungan.');
        }
        $lines = [];
        foreach ($opname['lines'] as $l) {
            $lines[(int) $l['id']] = $l;
        }
        $upd = db()->prepare('UPDATE stock_opname_lines SET counted_qty = ?, reason = ? WHERE id = ? AND opname_id = ?');
        $n = 0;
        foreach ($counts as $lineId => $raw) {
            $lineId = (int) $lineId;
            if (!isset($lines[$lineId])) {
                continue;
            }
            $raw = trim((string) $raw);
            $isLen = $lines[$lineId]['sell_mode'] === 'length';
            $val = $raw === '' ? null : Num::parse($raw, $isLen ? 3 : 0);
            if ($raw !== '' && $val === null) {
                throw new PosError("Hasil hitung {$lines[$lineId]['sku']}" . ($lines[$lineId]['roll_code'] ? " ({$lines[$lineId]['roll_code']})" : '') . ' tidak valid.');
            }
            $reason = mb_substr(trim((string) ($reasons[$lineId] ?? '')), 0, 255);
            $upd->execute([$val, $reason ?: null, $lineId, $opname['id']]);
            $n++;
        }
        return $n;
    }

    public static function submitOpname(array $user, array $opname): void
    {
        if ($opname['status'] !== 'counting') {
            throw new PosError('Opname ini sudah diajukan.');
        }
        if ($opname['counted'] === 0) {
            throw new PosError('Belum ada barang yang dihitung.');
        }
        foreach ($opname['lines'] as $l) {
            if ($l['counted_qty'] !== null && bccomp($l['counted_qty'], $l['system_qty'], 3) !== 0 && trim((string) $l['reason']) === '') {
                throw new PosError("Tulis alasan selisih untuk {$l['sku']}" . ($l['roll_code'] ? " ({$l['roll_code']})" : '') . '.');
            }
        }
        db()->prepare("UPDATE stock_opnames SET status = 'submitted', submitted_by = ?, submitted_at = ? WHERE id = ? AND status = 'counting'")
            ->execute([$user['id'], now(), $opname['id']]);
    }

    /**
     * Setujui dan posting selisih. Selisih dihitung terhadap snapshot, lalu diterapkan ke stok saat ini
     * sehingga penjualan selama penghitungan tetap tercatat benar.
     */
    public static function postOpname(array $user, array $opname): array
    {
        if ($opname['status'] !== 'submitted') {
            throw new PosError('Opname belum diajukan untuk disetujui.');
        }
        $companyId = (int) $user['company_id'];
        $branchId = (int) $opname['branch_id'];
        $uid = (int) $user['id'];
        $pdo = db();
        $pdo->beginTransaction();
        $result = ['lines' => 0, 'plus' => '0', 'minus' => '0'];
        try {
            foreach ($opname['lines'] as $l) {
                if ($l['counted_qty'] === null) {
                    continue;
                }
                $diff = bcsub($l['counted_qty'], $l['system_qty'], 3);
                $pdo->prepare('UPDATE stock_opname_lines SET posted_diff = ? WHERE id = ?')->execute([$diff, $l['id']]);
                if (Num::isZero($diff)) {
                    continue;
                }
                $note = "Opname {$opname['opname_no']}: " . ($l['reason'] ?? '');
                if ($l['roll_id'] !== null) {
                    $roll = self::findRoll($companyId, (int) $l['roll_id'], true);
                    if (in_array($roll['status'], ['reserved', 'in_transit'], true)) {
                        throw new PosError("Roll {$roll['roll_code']} sedang dalam transfer. Posting setelah transfer selesai.");
                    }
                    $new = bcadd($roll['remaining_length'], $diff, 3);
                    if (bccomp($new, '0', 3) < 0) {
                        $diff = bcsub('0', $roll['remaining_length'], 3);
                        $new = '0';
                    }
                    $initial = bccomp($new, $roll['initial_length'], 3) > 0 ? $new : $roll['initial_length'];
                    $status = Num::isZero($new) ? 'empty'
                        : (in_array($roll['status'], ['damaged', 'quarantine'], true) ? $roll['status'] : Pos::rollStatus($new, $initial));
                    $pdo->prepare('UPDATE rolls SET remaining_length = ?, initial_length = ?, status = ?, updated_at = ? WHERE id = ?')
                        ->execute([$new, $initial, $status, now(), $roll['id']]);
                    self::move($companyId, $branchId, (int) $l['variant_id'], (int) $roll['id'], 'opname_adjustment', $diff, 'm', 'opname', (int) $opname['id'], $uid, $note);
                    self::rollEvent((int) $roll['id'], 'opname', $roll['remaining_length'], $new, $note, $uid);
                } else {
                    $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
                    $stmt->execute([$branchId, $l['variant_id']]);
                    $have = (string) ($stmt->fetchColumn() ?: '0');
                    if (bccomp(bcadd($have, $diff, 3), '0', 3) < 0) {
                        $diff = bcsub('0', $have, 3);
                    }
                    if (!Num::isZero($diff)) {
                        self::changeUnit($companyId, $branchId, (int) $l['variant_id'], $diff, 'opname_adjustment', 'opname', (int) $opname['id'], $uid, $note);
                    }
                }
                $result['lines']++;
                $key = bccomp($diff, '0', 3) > 0 ? 'plus' : 'minus';
                $result[$key] = bcadd($result[$key], $diff, 3);
            }
            $pdo->prepare("UPDATE stock_opnames SET status = 'posted', posted_by = ?, posted_at = ? WHERE id = ?")->execute([$uid, now(), $opname['id']]);
            $pdo->commit();
            return $result;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ------------------------------------------------------------------ Reservasi

    /** Reservasi aktif: pesanan pelanggan (per roll/pcs) dan roll yang dipilih untuk transfer. */
    public static function reservations(int $companyId, array $branchIds): array
    {
        $in = self::in($branchIds);
        $stmt = db()->prepare("SELECT 'order' AS source, o.id AS doc_id, o.order_no AS doc_no, o.customer_name AS party, o.due_date, sr.created_at,
                b.code AS branch_code, v.sku, p.name AS product_name, v.color_name, p.sell_mode, r.roll_code, sr.qty
            FROM stock_reservations sr JOIN sales_orders o ON o.id = sr.order_id JOIN branches b ON b.id = sr.branch_id
            JOIN product_variants v ON v.id = sr.variant_id JOIN products p ON p.id = v.product_id LEFT JOIN rolls r ON r.id = sr.roll_id
            WHERE sr.company_id = ? AND sr.branch_id IN ($in)
            UNION ALL
            SELECT 'transfer', t.id, t.transfer_no, tb.name, NULL, t.picked_at, b.code, v.sku, p.name, v.color_name, p.sell_mode, r.roll_code, tlr.sent_length
            FROM transfer_line_rolls tlr JOIN transfer_lines tl ON tl.id = tlr.transfer_line_id JOIN transfers t ON t.id = tl.transfer_id
            JOIN rolls r ON r.id = tlr.roll_id JOIN branches b ON b.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id
            JOIN product_variants v ON v.id = tl.variant_id JOIN products p ON p.id = v.product_id
            WHERE t.company_id = ? AND t.status = 'picked' AND t.from_branch_id IN ($in)
            UNION ALL
            SELECT 'transfer', t.id, t.transfer_no, tb.name, NULL, t.picked_at, b.code, v.sku, p.name, v.color_name, p.sell_mode, NULL, tl.sent_qty
            FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id JOIN branches b ON b.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id
            JOIN product_variants v ON v.id = tl.variant_id JOIN products p ON p.id = v.product_id
            WHERE t.company_id = ? AND t.status = 'picked' AND p.sell_mode = 'unit' AND tl.sent_qty > 0 AND t.from_branch_id IN ($in)
            ORDER BY created_at DESC LIMIT 500");
        $ids = $branchIds ?: [0];
        $stmt->execute(array_merge([$companyId], $ids, [$companyId], $ids, [$companyId], $ids));
        return $stmt->fetchAll();
    }
}
