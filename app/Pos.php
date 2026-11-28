<?php
declare(strict_types=1);

/** Angka desimal dengan bcmath. Panjang dalam meter (3 desimal), uang dalam rupiah (2 desimal). */
final class Num
{
    public const METERS_PER_YARD = '0.9144';

    /** Ubah input pengguna ("2,75" atau "2.75") menjadi string desimal, atau null bila tidak valid. */
    public static function parse(mixed $value, int $maxDecimals = 3): ?string
    {
        if (is_int($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = str_replace(',', '.', trim($value));
        $fraction = $maxDecimals > 0 ? '(\.\d{1,' . $maxDecimals . '})?' : '';
        if (!preg_match('/^\d{1,9}' . $fraction . '$/D', $value)) {
            return null;
        }
        return bcadd($value, '0', $maxDecimals);
    }

    /** Pembulatan setengah ke atas untuk angka positif. */
    public static function round(string $value, int $scale): string
    {
        $half = '0.' . str_repeat('0', $scale) . '5';
        return bcadd(bcadd($value, $half, $scale + 1), '0', $scale);
    }

    public static function isZero(string $value): bool
    {
        return bccomp($value, '0', 3) === 0;
    }

    /** Format tampilan Indonesia: 1.234,5 */
    public static function format(string|float|int|null $value, int $decimals = 0): string
    {
        return number_format((float) $value, $decimals, ',', '.');
    }

    /** Panjang: tanpa nol berlebih, minimal 2 desimal ("2,75", "48,00"). */
    public static function length(string|float|null $value): string
    {
        $s = rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
        $decimals = str_contains($s, '.') ? max(2, strlen(substr($s, strpos($s, '.') + 1))) : 2;
        return number_format((float) $value, $decimals, ',', '.');
    }
}

final class Pos
{
    public const UOM_LABELS = ['m' => 'meter', 'yd' => 'yard', 'pcs' => 'pcs'];

    public const PAYMENT_METHODS = [
        'cash' => 'Tunai',
        'qris' => 'QRIS',
        'debit' => 'Kartu Debit',
        'credit' => 'Kartu Kredit',
        'transfer' => 'Transfer Bank',
        'ewallet' => 'E-Wallet',
    ];

    /** Pembayaran tempo: menjadi piutang pelanggan, dalam batas kredit pelanggan. */
    public const CREDIT = 'tempo';

    /** Tukar barang: kredit dari retur dipakai membayar belanja pengganti. */
    public const EXCHANGE = 'exchange';

    /** Label untuk tampilan, termasuk uang muka pesanan dan tempo yang tidak termasuk metode kas. */
    public const PAYMENT_LABELS = self::PAYMENT_METHODS + ['tempo' => 'Tempo (piutang)', 'dp' => 'Uang muka pesanan', 'points' => 'Poin loyalitas', 'exchange' => 'Tukar barang', 'saldo' => 'Saldo pelanggan'];

    /**
     * Batas diskon transaksi (persen dari subtotal): nilai terbesar dari peran pengguna, diatur di Users & Roles.
     * Dibulatkan ke bawah agar tidak melebihi batas.
     */
    public static function discountLimit(array $user): int
    {
        return (int) floor((float) ($user['discount_limit'] ?? 0));
    }

    // ------------------------------------------------------------------ Katalog

    /** Cari varian berdasarkan SKU, barcode, nama, warna, atau kode roll. Menyertakan stok di lokasi ini. */
    public static function search(int $companyId, int $branchId, string $q, int $exceptOrder = 0): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        // Scan kode roll: langsung ke varian roll tersebut, dengan roll terpilih.
        $stmt = db()->prepare("SELECT r.id, r.variant_id FROM rolls r
            WHERE r.company_id = ? AND r.branch_id = ? AND r.roll_code = ? AND r.remaining_length > 0 AND r.status IN ('available', 'partial')");
        $stmt->execute([$companyId, $branchId, $q]);
        $roll = $stmt->fetch();

        $like = '%' . addcslashes($q, '%_\\') . '%';
        $sql = self::variantSelect() . "
            WHERE v.company_id = ? AND v.is_active = 1 AND p.is_active = 1 AND " .
            ($roll ? 'v.id = ?' : '(v.sku = ? OR v.barcode = ? OR p.name LIKE ? OR v.color_name LIKE ? OR v.pattern LIKE ? OR p.code LIKE ? OR v.sku LIKE ?)') . "
            ORDER BY p.name, v.color_name LIMIT 20";
        $params = array_merge(self::stockParams($branchId, $exceptOrder), [$companyId]);
        $params = array_merge($params, $roll ? [$roll['variant_id']] : [$q, $q, $like, $like, $like, $like, $like]);
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = array_map([self::class, 'presentVariant'], $stmt->fetchAll());
        if ($roll && $rows) {
            $rows[0]['scanned_roll_id'] = (int) $roll['id'];
        }
        return $rows;
    }

    /** Detail varian untuk POS: data produk, varian lain (warna), dan roll yang tersedia di lokasi ini. */
    public static function variantDetail(int $companyId, int $branchId, int $variantId, int $exceptOrder = 0): ?array
    {
        $stmt = db()->prepare(self::variantSelect() . ' WHERE v.company_id = ? AND v.id = ? AND v.is_active = 1');
        $stmt->execute(array_merge(self::stockParams($branchId, $exceptOrder), [$companyId, $variantId]));
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $variant = self::presentVariant($row);

        $stmt = db()->prepare(self::variantSelect() . ' WHERE v.company_id = ? AND v.product_id = ? AND v.is_active = 1 ORDER BY v.color_name');
        $stmt->execute(array_merge(self::stockParams($branchId, $exceptOrder), [$companyId, $row['product_id']]));
        $variant['siblings'] = array_map([self::class, 'presentVariant'], $stmt->fetchAll());

        $variant['rolls'] = [];
        if ($variant['sell_mode'] === 'length') {
            $stmt = db()->prepare("SELECT r.id, r.roll_code, r.batch, r.initial_length, r.remaining_length, r.received_at,
                    (SELECT COALESCE(SUM(sr.qty), 0) FROM stock_reservations sr WHERE sr.roll_id = r.id AND sr.order_id <> ?) AS reserved
                FROM rolls r
                WHERE r.company_id = ? AND r.branch_id = ? AND r.variant_id = ? AND r.remaining_length > 0 AND r.status IN ('available', 'partial')
                ORDER BY r.received_at, r.id");
            $stmt->execute([$exceptOrder, $companyId, $branchId, $variantId]);
            foreach ($stmt->fetchAll() as $r) {
                // "remaining" untuk POS adalah panjang yang boleh dijual (sisa fisik dikurangi reservasi pesanan lain).
                $variant['rolls'][] = [
                    'id' => (int) $r['id'],
                    'code' => $r['roll_code'],
                    'batch' => $r['batch'],
                    'initial' => $r['initial_length'],
                    'remaining' => bcsub($r['remaining_length'], $r['reserved'], 3),
                    'reserved' => $r['reserved'],
                    'remnant' => Num::isZero((string) $r['reserved']) && Remnants::isRemnant($companyId, (string) $r['remaining_length']),
                ];
            }
            if (Remnants::enabled($companyId)) {
                $variant['remnant_pct'] = (float) Remnants::config($companyId)['pct'];
            }
            $rp = db()->prepare('SELECT roll_price FROM product_variants WHERE id = ?');
            $rp->execute([$variantId]);
            $variant['roll_price'] = ($x = $rp->fetchColumn()) ? (int) $x : null;
        }
        return $variant;
    }

    private static function variantSelect(): string
    {
        return "SELECT v.id, v.product_id, v.sku, v.barcode, v.color_name, v.color_hex, v.pattern, v.price,
                p.name AS product_name, p.code AS product_code, p.material, p.width_cm, p.sell_mode, p.base_uom,
                (SELECT COALESCE(SUM(r.remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id = ? AND r.status IN ('available', 'partial'))
                  - (SELECT COALESCE(SUM(sr.qty), 0) FROM stock_reservations sr WHERE sr.variant_id = v.id AND sr.branch_id = ? AND sr.roll_id IS NOT NULL AND sr.order_id <> ?) AS roll_stock,
                (SELECT COUNT(*) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id = ? AND r.remaining_length > 0 AND r.status IN ('available', 'partial')) AS roll_count,
                (SELECT COALESCE(b.qty, 0) FROM inventory_balances b WHERE b.variant_id = v.id AND b.branch_id = ?)
                  - (SELECT COALESCE(SUM(sr.qty), 0) FROM stock_reservations sr WHERE sr.variant_id = v.id AND sr.branch_id = ? AND sr.roll_id IS NULL AND sr.order_id <> ?) AS unit_stock
            FROM product_variants v JOIN products p ON p.id = v.product_id";
    }

    /** Parameter untuk subquery stok di variantSelect(). */
    private static function stockParams(int $branchId, int $exceptOrder): array
    {
        return [$branchId, $branchId, $exceptOrder, $branchId, $branchId, $branchId, $exceptOrder];
    }

    /** Panjang roll yang direservasi pesanan lain (dipanggil setelah roll dikunci). */
    public static function reservedOnRoll(int $rollId, int $exceptOrder = 0): string
    {
        $stmt = db()->prepare('SELECT COALESCE(SUM(qty), 0) FROM stock_reservations WHERE roll_id = ? AND order_id <> ?');
        $stmt->execute([$rollId, $exceptOrder]);
        return (string) $stmt->fetchColumn();
    }

    /** Pcs yang direservasi pesanan lain di lokasi ini. */
    public static function reservedUnit(int $branchId, int $variantId, int $exceptOrder = 0): string
    {
        $stmt = db()->prepare('SELECT COALESCE(SUM(qty), 0) FROM stock_reservations WHERE branch_id = ? AND variant_id = ? AND roll_id IS NULL AND order_id <> ?');
        $stmt->execute([$branchId, $variantId, $exceptOrder]);
        return (string) $stmt->fetchColumn();
    }

    /** Status roll berdasarkan sisa panjang. */
    public static function rollStatus(string $remaining, string $initial): string
    {
        return Num::isZero($remaining) ? 'empty' : (bccomp($remaining, $initial, 3) < 0 ? 'partial' : 'available');
    }

    /** Kembalikan panjang ke roll (void/retur) dan catat di ledger. Roll harus sudah dikunci oleh pemanggil. */
    public static function restoreRoll(array $roll, string $length, string $type, string $refType, int $refId, ?int $userId): void
    {
        $left = bcadd($roll['remaining_length'], $length, 3);
        if (bccomp($left, $roll['initial_length'], 3) > 0) {
            throw new PosError("Roll {$roll['roll_code']} akan melebihi panjang awalnya.");
        }
        $status = $roll['status'] ?? 'available';
        if (in_array($status, ['in_transit', 'lost'], true)) {
            throw new PosError("Roll {$roll['roll_code']} sedang dalam transfer atau hilang. Selesaikan transfer terlebih dahulu.");
        }
        // Roll yang dipilih untuk transfer, rusak, atau dikarantina mempertahankan statusnya.
        $newStatus = in_array($status, ['reserved', 'damaged', 'quarantine'], true) ? $status : self::rollStatus($left, $roll['initial_length']);
        $now = now();
        db()->prepare('UPDATE rolls SET remaining_length = ?, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$left, $newStatus, $now, $roll['id']]);
        db()->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, roll_id, type, qty, uom, ref_type, ref_id, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, \'m\', ?, ?, ?, ?)')
            ->execute([$roll['company_id'], $roll['branch_id'], $roll['variant_id'], $roll['id'], $type, $length, $refType, $refId, $userId, $now]);
    }

    /** Kembalikan pcs ke stok lokasi dan catat di ledger. */
    public static function restoreUnit(int $companyId, int $branchId, int $variantId, string $qty, string $type, string $refType, int $refId, ?int $userId): void
    {
        $now = now();
        db()->prepare('INSERT INTO inventory_balances (company_id, branch_id, variant_id, qty, updated_at) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty), updated_at = VALUES(updated_at)')
            ->execute([$companyId, $branchId, $variantId, $qty, $now]);
        db()->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, roll_id, type, qty, uom, ref_type, ref_id, created_by, created_at)
            VALUES (?, ?, ?, NULL, ?, ?, \'pcs\', ?, ?, ?, ?)')
            ->execute([$companyId, $branchId, $variantId, $type, $qty, $refType, $refId, $userId, $now]);
    }

    private static function presentVariant(array $r): array
    {
        $isLength = $r['sell_mode'] === 'length';
        return [
            'id' => (int) $r['id'],
            'product_id' => (int) $r['product_id'],
            'sku' => $r['sku'],
            'barcode' => $r['barcode'],
            'name' => $r['product_name'],
            'color' => $r['color_name'],
            'color_hex' => $r['color_hex'],
            'pattern' => $r['pattern'],
            'material' => $r['material'],
            'width_cm' => $r['width_cm'] !== null ? (float) $r['width_cm'] : null,
            'sell_mode' => $r['sell_mode'],
            'base_uom' => $r['base_uom'],
            'price' => $r['price'],
            'stock' => $isLength ? $r['roll_stock'] : ($r['sell_mode'] === 'service' ? '999999' : (string) ($r['unit_stock'] ?? '0')),
            'roll_count' => (int) $r['roll_count'],
            'label' => trim($r['product_name'] . ' ' . ($r['color_name'] ?? '') . ($r['pattern'] ? ' ' . $r['pattern'] : '')),
        ];
    }

    // ------------------------------------------------------------------ Shift kasir

    public static function openShift(array $user, int $branchId): ?array
    {
        $stmt = db()->prepare("SELECT * FROM cashier_shifts WHERE company_id = ? AND branch_id = ? AND user_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
        $stmt->execute([$user['company_id'], $branchId, $user['id']]);
        return $stmt->fetch() ?: null;
    }

    /** Ringkasan shift: jumlah transaksi, total penjualan, kas yang diharapkan, dan per metode bayar. */
    public static function shiftSummary(array $shift): array
    {
        $stmt = db()->prepare("SELECT COUNT(*) AS trx, COALESCE(SUM(total), 0) AS sales, COALESCE(SUM(change_amount), 0) AS change_total
            FROM sales WHERE shift_id = ? AND status = 'completed'");
        $stmt->execute([$shift['id']]);
        $sum = $stmt->fetch();
        $stmt = db()->prepare("SELECT p.method, SUM(p.amount) AS amount FROM payments p JOIN sales s ON s.id = p.sale_id
            WHERE s.shift_id = ? AND s.status = 'completed' GROUP BY p.method");
        $stmt->execute([$shift['id']]);
        $byMethod = [];
        foreach ($stmt->fetchAll() as $row) {
            $byMethod[$row['method']] = $row['amount'];
        }
        $cashIn = bcsub($byMethod['cash'] ?? '0', $sum['change_total'], 2);
        // Uang muka pesanan sudah masuk kas saat pesanan dibuat, bukan saat diselesaikan.
        unset($byMethod['dp']);

        $stmt = db()->prepare("SELECT kind, method, SUM(amount) AS amount FROM order_payments WHERE shift_id = ? GROUP BY kind, method");
        $stmt->execute([$shift['id']]);
        $dpIn = '0'; $dpOut = '0'; $dpCash = '0';
        foreach ($stmt->fetchAll() as $row) {
            if ($row['kind'] === 'dp') {
                $dpIn = bcadd($dpIn, $row['amount'], 2);
            } else {
                $dpOut = bcadd($dpOut, $row['amount'], 2);
            }
            if ($row['method'] === 'cash') {
                $dpCash = $row['kind'] === 'dp' ? bcadd($dpCash, $row['amount'], 2) : bcsub($dpCash, $row['amount'], 2);
            }
        }
        $stmt = db()->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(refund_amount), 0) AS total,
                COALESCE(SUM(CASE WHEN refund_method = 'cash' THEN refund_amount ELSE 0 END), 0) AS cash
            FROM sales_returns WHERE shift_id = ?");
        $stmt->execute([$shift['id']]);
        $ret = $stmt->fetch();
        $stmt = db()->prepare("SELECT COUNT(*) FROM sales WHERE shift_id = ? AND status = 'void'");
        $stmt->execute([$shift['id']]);
        $voids = (int) $stmt->fetchColumn();

        // Biaya operasional yang dibayar dari laci kasir selama shift ini.
        $stmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE shift_id = ? AND voided_at IS NULL');
        $stmt->execute([$shift['id']]);
        $expenses = (string) $stmt->fetchColumn();

        // Isi ulang saldo pelanggan tunai masuk laci.
        $topups = StoreCredit::shiftTopups((int) $shift['id']);
        $cashIn = bcadd(bcsub(bcsub(bcadd($cashIn, $dpCash, 2), $ret['cash'], 2), $expenses, 2), (string) ($topups['cash'] ?? '0'), 2);
        return [
            'expenses' => $expenses,
            'topups' => (string) array_sum(array_map('floatval', $topups)),
            'topups_cash' => (string) ($topups['cash'] ?? '0'),
            'trx' => (int) $sum['trx'],
            'sales' => $sum['sales'],
            'by_method' => $byMethod,
            'dp_in' => $dpIn,
            'dp_out' => $dpOut,
            'returns' => (int) $ret['n'],
            'refunds' => $ret['total'],
            'refunds_cash' => $ret['cash'],
            'voids' => $voids,
            'cash_in' => $cashIn,
            'expected_cash' => bcadd($shift['opening_cash'], $cashIn, 2),
        ];
    }

    // ------------------------------------------------------------------ Nomor dokumen

    /** Nomor berikutnya secara atomik, misalnya INV/BDG-01/2611/0001. */
    public static function nextNumber(int $companyId, string $docType, string $branchCode): string
    {
        $period = date('ym', clock());
        $scope = $branchCode . '/' . $period;
        db()->prepare('INSERT INTO document_sequences (company_id, doc_type, scope_key, last_no) VALUES (?, ?, ?, LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)')->execute([$companyId, $docType, $scope]);
        $no = (int) db()->lastInsertId();
        return sprintf('%s/%s/%s/%04d', Settings::get($companyId, 'prefix_' . $docType) ?: $docType, $branchCode, $period, $no);
    }

    // ------------------------------------------------------------------ Checkout

    /**
     * Simpan penjualan. Harga diambil dari server, stok roll dikunci (FOR UPDATE) dan divalidasi,
     * dan semua perubahan (penjualan, ledger, sisa roll, pembayaran) terjadi dalam satu transaksi.
     * @return array{sale_id:int, sale_no:string, total:string, change:string, duplicate:bool}
     * @throws PosError bila data tidak valid atau stok tidak cukup
     */
    public static function checkout(array $user, array $branch, array $shift, array $input): array
    {
        $companyId = (int) $user['company_id'];
        $branchId = (int) $branch['id'];

        $key = (string) ($input['idempotency_key'] ?? '');
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $key)) {
            throw new PosError('Permintaan tidak valid. Muat ulang halaman POS.');
        }
        if ($existing = self::findByKey($companyId, $key)) {
            return $existing + ['duplicate' => true];
        }

        $orderId = (int) ($input['order_id'] ?? 0);
        $linesIn = $input['lines'] ?? [];
        [$offlineNo, $offlineAt] = self::offlineFields($input);
        if (!is_array($linesIn) || count($linesIn) > 100 || (!$linesIn && $orderId === 0)) {
            throw new PosError('Keranjang masih kosong.');
        }
        $customer = mb_substr(trim((string) ($input['customer_name'] ?? '')), 0, 120);
        // Pelanggan terdaftar: harga kelompok/price list dan pembayaran tempo.
        $cust = null;
        if ((int) ($input['customer_id'] ?? 0) > 0) {
            $cust = Customers::find($companyId, (int) $input['customer_id']);
            if (!$cust || !$cust['is_active']) {
                throw new PosError('Pelanggan tidak ditemukan atau nonaktif.');
            }
            $customer = $cust['name'];
        }
        $groupId = $cust && $cust['group_id'] !== null ? (int) $cust['group_id'] : null;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            // ---- Susun baris dan kebutuhan stok.
            $lines = [];
            $rollNeed = [];   // roll_id => total meter yang diambil
            $unitNeed = [];   // variant_id => total pcs
            $order = null;

            // Pesanan: baris, harga, dan roll diambil dari pesanan dan reservasinya, bukan dari klien.
            if ($orderId > 0) {
                $stmt = $pdo->prepare("SELECT * FROM sales_orders WHERE id = ? AND company_id = ? AND branch_id = ? FOR UPDATE");
                $stmt->execute([$orderId, $companyId, $branchId]);
                $order = $stmt->fetch();
                if (!$order || $order['status'] !== 'open') {
                    throw new PosError('Pesanan tidak ditemukan atau sudah tidak aktif.');
                }
                $customer = $customer ?: $order['customer_name'];
                // Pesanan milik pelanggan terdaftar: pelanggan ikut ke penjualan (harga kelompok & tempo).
                if (!$cust && !empty($order['customer_id'])) {
                    $cust = Customers::find($companyId, (int) $order['customer_id']);
                    if ($cust && $cust['is_active']) {
                        $customer = $cust['name'];
                        $groupId = $cust['group_id'] !== null ? (int) $cust['group_id'] : null;
                    } else {
                        $cust = null;
                    }
                }
                $stmt = $pdo->prepare('SELECT * FROM sales_order_lines WHERE order_id = ? ORDER BY id');
                $stmt->execute([$orderId]);
                foreach ($stmt->fetchAll() as $ol) {
                    $variant = self::lockVariant($companyId, (int) $ol['variant_id']);
                    if (!$variant) {
                        throw new PosError("Barang {$ol['description']} di pesanan sudah nonaktif.");
                    }
                    $res = $pdo->prepare('SELECT roll_id, qty FROM stock_reservations WHERE order_line_id = ?');
                    $res->execute([$ol['id']]);
                    $allocs = [];
                    foreach ($res->fetchAll() as $r) {
                        if ($r['roll_id'] !== null) {
                            $allocs[(int) $r['roll_id']] = bcadd($allocs[(int) $r['roll_id']] ?? '0', $r['qty'], 3);
                            $rollNeed[(int) $r['roll_id']] = bcadd($rollNeed[(int) $r['roll_id']] ?? '0', $r['qty'], 3);
                        }
                    }
                    if ($variant['sell_mode'] === 'unit') {
                        $unitNeed[(int) $variant['id']] = bcadd($unitNeed[(int) $variant['id']] ?? '0', $ol['base_qty'], 3);
                    }
                    $lines[] = ['variant' => $variant, 'uom' => $ol['uom'], 'qty' => $ol['qty'], 'base' => $ol['base_qty'],
                        'allocs' => $allocs, 'price' => $ol['unit_price'], 'total' => $ol['line_total'], 'from_order' => true];
                }
            }

            foreach (array_values($linesIn) as $i => $in) {
                $n = $i + 1;
                $variant = self::lockVariant($companyId, (int) ($in['variant_id'] ?? 0));
                if (!$variant) {
                    throw new PosError("Baris $n: barang tidak ditemukan atau nonaktif.");
                }
                $uom = (string) ($in['uom'] ?? '');
                if ($variant['sell_mode'] === 'length') {
                    if (!in_array($uom, ['m', 'yd'], true)) {
                        throw new PosError("Baris $n: satuan harus meter atau yard.");
                    }
                    $qty = Num::parse($in['qty'] ?? null, Settings::lengthDecimals($companyId, $uom));
                    if ($qty === null || Num::isZero($qty)) {
                        throw new PosError("Baris $n: panjang tidak valid.");
                    }
                    $base = $uom === 'yd' ? Num::round(bcmul($qty, Num::METERS_PER_YARD, 6), 3) : $qty;
                    $allocs = self::normalizeAllocations($in['rolls'] ?? [], $n);
                    $allocSum = array_reduce($allocs, fn ($c, $a) => bcadd($c, $a, 3), '0');
                    if (bccomp($allocSum, $base, 3) !== 0) {
                        throw new PosError("Baris $n: alokasi roll ({$allocSum} m) tidak sama dengan panjang jual ({$base} m).");
                    }
                    foreach ($allocs as $rollId => $len) {
                        $rollNeed[$rollId] = bcadd($rollNeed[$rollId] ?? '0', $len, 3);
                    }
                } else {
                    if ($uom !== 'pcs') {
                        throw new PosError("Baris $n: satuan harus pcs.");
                    }
                    $qty = Num::parse($in['qty'] ?? null, 0);
                    if ($qty === null || Num::isZero($qty)) {
                        throw new PosError("Baris $n: jumlah harus bilangan bulat lebih dari 0.");
                    }
                    $base = $qty;
                    $allocs = [];
                    // Jasa tidak punya stok.
                    if ($variant['sell_mode'] === 'unit') {
                        $unitNeed[(int) $variant['id']] = bcadd($unitNeed[(int) $variant['id']] ?? '0', $qty, 3);
                    }
                }
                // Harga dari pricing engine (kelompok pelanggan, price list, minimum qty), dihitung di server.
                $price = Pricing::priceFor(Pricing::tiers($companyId, $branchId, $groupId, (int) $variant['id'], $cust ? (int) $cust['id'] : null), $base)['price'];
                // Kain sisa: seluruh sisa satu roll pendek dijual dengan harga kain sisa (divalidasi setelah roll dikunci).
                $remnant = !empty($in['remnant']) && $variant['sell_mode'] === 'length';
                if ($remnant) {
                    if (count($allocs) !== 1) {
                        throw new PosError("Baris $n: harga kain sisa hanya untuk seluruh sisa satu roll.");
                    }
                    $price = min($price, Remnants::price($companyId, (string) $variant['price']));
                }
                $lines[] = [
                    'variant' => $variant,
                    'uom' => $uom,
                    'qty' => $qty,
                    'base' => $base,
                    'allocs' => $allocs,
                    'price' => $price,
                    'total' => Num::round(bcmul($price, $base, 6), 0),
                    'remnant' => $remnant,
                ];
            }

            // ---- Kunci dan validasi roll (urut ID agar tidak deadlock).
            ksort($rollNeed);
            $rolls = [];
            foreach ($rollNeed as $rollId => $need) {
                $stmt = $pdo->prepare('SELECT id, variant_id, roll_code, remaining_length, initial_length, status FROM rolls
                    WHERE id = ? AND company_id = ? AND branch_id = ? FOR UPDATE');
                $stmt->execute([$rollId, $companyId, $branchId]);
                $roll = $stmt->fetch();
                if (!$roll || !in_array($roll['status'], ['available', 'partial'], true)) {
                    throw new PosError('Roll tidak tersedia di lokasi ini.');
                }
                // Panjang yang boleh dijual = sisa fisik dikurangi reservasi pesanan lain.
                $available = bcsub($roll['remaining_length'], self::reservedOnRoll((int) $rollId, $orderId), 3);
                if (bccomp($need, $available, 3) > 0) {
                    throw new PosError("Sisa roll {$roll['roll_code']} yang tersedia hanya " . Num::length($available) . ' m, diminta ' . Num::length($need) . ' m.');
                }
                $rolls[$rollId] = $roll;
            }
            foreach ($lines as $i => &$line) {
                // Harga roll utuh: semua roll pada baris diambil utuh dan belum pernah dipotong.
                if (empty($line['from_order']) && empty($line['remnant']) && $line['variant']['sell_mode'] === 'length' && $line['variant']['roll_price'] !== null && $line['allocs']) {
                    $whole = true;
                    foreach ($line['allocs'] as $rid => $len) {
                        $rl = $rolls[$rid];
                        if (bccomp($len, (string) $rl['remaining_length'], 3) !== 0 || bccomp((string) $rl['remaining_length'], (string) $rl['initial_length'], 3) !== 0) {
                            $whole = false;
                        }
                    }
                    $rp = Num::round((string) $line['variant']['roll_price'], 0);
                    if ($whole && bccomp($rp, $line['price'], 2) < 0) {
                        $line['price'] = $rp;
                        $line['total'] = Num::round(bcmul($rp, $line['base'], 6), 0);
                    }
                }
                if (!empty($line['remnant'])) {
                    $rid = (int) array_key_first($line['allocs']);
                    if (!Remnants::isRemnant($companyId, (string) $rolls[$rid]['remaining_length']) || bccomp($line['base'], $rolls[$rid]['remaining_length'], 3) !== 0
                        || !Num::isZero(self::reservedOnRoll($rid, $orderId))) {
                        throw new PosError('Baris ' . ($i + 1) . ": roll {$rolls[$rid]['roll_code']} bukan kain sisa atau tidak dijual seluruhnya.");
                    }
                }
                foreach (array_keys($line['allocs']) as $rollId) {
                    if ((int) $rolls[$rollId]['variant_id'] !== (int) $line['variant']['id']) {
                        throw new PosError('Baris ' . ($i + 1) . ": roll {$rolls[$rollId]['roll_code']} bukan untuk barang ini.");
                    }
                }
            }
            unset($line);
            // ---- Kunci dan validasi stok satuan.
            ksort($unitNeed);
            foreach ($unitNeed as $variantId => $need) {
                $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
                $stmt->execute([$branchId, $variantId]);
                $have = bcsub((string) ($stmt->fetchColumn() ?: '0'), self::reservedUnit($branchId, (int) $variantId, $orderId), 3);
                if (bccomp($need, $have, 3) > 0) {
                    throw new PosError('Stok tidak cukup: tersedia ' . Num::format($have) . ' pcs, diminta ' . Num::format($need) . ' pcs.');
                }
            }

            // ---- Total, diskon, dan pembayaran.
            $subtotal = array_reduce($lines, fn ($c, $l) => bcadd($c, $l['total'], 2), '0');
            // Promo otomatis (tidak untuk transaksi offline: kasir tidak dapat melihatnya saat offline).
            // Transaksi offline: promo dihitung pada waktu transaksi di perangkat, hanya bila kasir memakainya.
            $usePromo = $offlineNo === null ? ($input['promotions'] ?? true) !== false : ($input['promotions'] ?? false) === true;
            $promo = $usePromo
                ? Promotions::apply($companyId, $branchId, array_map(fn ($l) => ['product_id' => $l['variant']['product_id'] ?? 0, 'category_id' => $l['variant']['category_id'] ?? 0,
                    'category_parent' => $l['variant']['category_parent'] ?? 0, 'base' => $l['base'], 'total' => $l['total']], $lines), $offlineAt !== null ? strtotime($offlineAt) : null)
                : ['total' => '0', 'applied' => []];
            $promoTotal = $promo['total'];
            $discount = Num::parse((string) ($input['discount'] ?? '0'), 2) ?? throw new PosError('Diskon tidak valid.');
            $limitPct = self::discountLimit($user);
            $maxDiscount = Num::round(bcdiv(bcmul($subtotal, (string) $limitPct, 4), '100', 4), 0);
            if (bccomp($discount, $maxDiscount, 2) > 0) {
                throw new PosError("Diskon melebihi batas peran Anda ($limitPct% = Rp " . Num::format($maxDiscount) . ').');
            }
            // Voucher memotong setelah diskon kasir dan tidak dihitung dalam batas diskon peran.
            $voucher = null;
            $voucherAmount = '0';
            $voucherCode = trim((string) ($input['voucher_code'] ?? ''));
            if ($voucherCode !== '') {
                $vd = Pricing::voucherDiscount($companyId, $voucherCode, bcsub(bcsub($subtotal, $promoTotal, 2), $discount, 2), true, $cust ? (int) $cust['id'] : null);
                $voucher = $vd['voucher'];
                $voucherAmount = $vd['amount'];
            }
            $total = bcsub(bcsub(bcsub($subtotal, $promoTotal, 2), $discount, 2), $voucherAmount, 2);
            if (bccomp($total, '0', 2) < 0) {
                throw new PosError('Diskon melebihi subtotal.');
            }

            $paymentsIn = $input['payments'] ?? [];
            $dp = $order ? $order['dp_amount'] : '0';
            if (!is_array($paymentsIn) || count($paymentsIn) > 10 || (!$paymentsIn && bccomp($dp, $total, 2) < 0)) {
                throw new PosError('Tambahkan metode pembayaran.');
            }
            $payments = [];
            $paid = '0';
            $cash = '0';
            $credit = '0';
            $pointsAmount = '0';
            $saldoAmount = '0';
            $exchangeReturns = [];
            // Uang muka pesanan dihitung sebagai bagian pembayaran (bukan kas baru di shift ini).
            if (bccomp($dp, '0', 2) > 0) {
                $payments[] = ['method' => 'dp', 'amount' => $dp, 'reference' => $order['order_no']];
                $paid = $dp;
            }
            foreach ($paymentsIn as $p) {
                $method = (string) ($p['method'] ?? '');
                $amount = Num::parse((string) ($p['amount'] ?? ''), 2);
                if ((!isset(self::PAYMENT_METHODS[$method]) && !in_array($method, [self::CREDIT, Loyalty::METHOD, self::EXCHANGE, StoreCredit::METHOD], true)) || $amount === null || Num::isZero($amount)) {
                    throw new PosError('Pembayaran tidak valid.');
                }
                if ($method === self::EXCHANGE) {
                    // Kredit tukar dari retur di cabang ini, belum dipakai/dicairkan, dipakai penuh.
                    $stmt = $pdo->prepare("SELECT id, return_no, refund_amount FROM sales_returns WHERE id = ? AND company_id = ? AND branch_id = ? AND refund_method = 'exchange'
                        AND exchange_sale_id IS NULL AND exchange_closed_at IS NULL FOR UPDATE");
                    $stmt->execute([(int) ($p['return_id'] ?? 0), $companyId, $branchId]);
                    $exRet = $stmt->fetch() ?: throw new PosError('Kredit tukar barang tidak ditemukan atau sudah dipakai.');
                    if (bccomp($amount, (string) $exRet['refund_amount'], 2) !== 0) {
                        throw new PosError('Kredit tukar barang harus dipakai penuh (Rp ' . Num::format((string) $exRet['refund_amount']) . ').');
                    }
                    $p['reference'] = $exRet['return_no'];
                    $exchangeReturns[] = (int) $exRet['id'];
                }
                if ($method === StoreCredit::METHOD) {
                    if (!$cust) {
                        throw new PosError('Pembayaran saldo hanya untuk pelanggan terdaftar.');
                    }
                    $saldoAmount = bcadd($saldoAmount, $amount, 2);
                }
                if ($method === Loyalty::METHOD) {
                    if (!$cust) {
                        throw new PosError('Penukaran poin hanya untuk pelanggan terdaftar.');
                    }
                    $pointsAmount = bcadd($pointsAmount, $amount, 2);
                }
                if ($method === self::CREDIT) {
                    if (!$cust) {
                        throw new PosError('Pembayaran tempo hanya untuk pelanggan terdaftar.');
                    }
                    $credit = bcadd($credit, $amount, 2);
                    $availableCredit = bcsub($cust['credit_limit'], $cust['outstanding'], 2);
                    if (bccomp($credit, $availableCredit, 2) > 0) {
                        throw new PosError('Melebihi sisa limit kredit ' . $cust['name'] . ' (Rp ' . Num::format(max(0, (float) $availableCredit)) . ').');
                    }
                }
                $ref = mb_substr(trim((string) ($p['reference'] ?? '')), 0, 60) ?: null;
                $intent = null;
                // QRIS dinamis: tagihan gateway harus lunas, nominal sama, dan belum dipakai.
                if ($method === 'qris' && (int) ($p['intent_id'] ?? 0) > 0) {
                    $intent = Payments::lockForSale($companyId, $branchId, (int) $p['intent_id'], $amount);
                    $ref = $intent['ref'];
                }
                $payments[] = ['method' => $method, 'amount' => $amount, 'reference' => $ref, 'intent' => $intent];
                $paid = bcadd($paid, $amount, 2);
                if ($method === 'cash') {
                    $cash = bcadd($cash, $amount, 2);
                }
            }
            if (bccomp($paid, $total, 2) < 0) {
                throw new PosError('Pembayaran kurang Rp ' . Num::format(bcsub($total, $paid, 2)) . '.');
            }
            $change = bcsub($paid, $total, 2);
            // Kembalian hanya dari uang tunai; pembayaran non-tunai tidak boleh melebihi total.
            if (bccomp($change, $cash, 2) > 0) {
                throw new PosError('Pembayaran non-tunai melebihi total belanja.');
            }
            if (bccomp($saldoAmount, '0', 2) > 0) {
                StoreCredit::check($companyId, (int) $cust['id'], $saldoAmount);
            }
            $pointsUsed = bccomp($pointsAmount, '0', 2) > 0 ? Loyalty::pointsFor($companyId, (int) $cust['id'], $pointsAmount) : 0;
            foreach ($payments as &$p) {
                if ($p['method'] === Loyalty::METHOD) {
                    $p['reference'] = $pointsUsed . ' poin';
                }
            }
            unset($p);

            // ---- Simpan penjualan.
            $now = now();
            $costingByRoll = Settings::get($companyId, 'costing_method') === 'roll';
            $rollCosts = [];
            if ($costingByRoll && $rollNeed) {
                $rc = $pdo->prepare('SELECT id, unit_cost FROM rolls WHERE id IN (' . implode(',', array_fill(0, count($rollNeed), '?')) . ')');
                $rc->execute(array_keys($rollNeed));
                foreach ($rc->fetchAll() as $r) {
                    $rollCosts[(int) $r['id']] = $r['unit_cost'];
                }
            }
            $saleNo = self::nextNumber($companyId, 'INV', $branch['code']);
            $pdo->prepare('INSERT INTO sales (company_id, branch_id, shift_id, order_id, sale_no, idempotency_key, offline_no, offline_at, customer_name, customer_id, subtotal, discount_total, promo_total,
                    voucher_code, voucher_amount, total, paid_total, change_amount, status, cashier_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'completed\', ?, ?)')
                ->execute([$companyId, $branchId, $shift['id'], $order ? $order['id'] : null, $saleNo, $key, $offlineNo, $offlineAt, $customer ?: null, $cust ? $cust['id'] : null, $subtotal, $discount, $promoTotal,
                    $voucher ? $voucher['code'] : null, $voucherAmount, $total, $paid, $change, $user['id'], $now]);
            $saleId = (int) $pdo->lastInsertId();
            $insPromo = $pdo->prepare('INSERT INTO sale_promotions (sale_id, promotion_id, name, amount) VALUES (?, ?, ?, ?)');
            foreach ($promo['applied'] as $a) {
                $insPromo->execute([$saleId, $a['id'], $a['name'], $a['amount']]);
            }
            if ($voucher) {
                $pdo->prepare('UPDATE vouchers SET used_count = used_count + 1 WHERE id = ?')->execute([$voucher['id']]);
            }
            if (bccomp($credit, '0', 2) > 0) {
                $pdo->prepare("INSERT INTO receivables (company_id, customer_id, branch_id, sale_id, amount, due_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'open', ?)")
                    ->execute([$companyId, $cust['id'], $branchId, $saleId, $credit, date('Y-m-d', clock() + (int) $cust['payment_terms'] * 86400), $now]);
            }
            if ($order) {
                $pdo->prepare('DELETE FROM stock_reservations WHERE order_id = ?')->execute([$order['id']]);
                $pdo->prepare("UPDATE sales_orders SET status = 'completed', sale_id = ?, closed_at = ?, closed_by = ? WHERE id = ?")
                    ->execute([$saleId, $now, $user['id'], $order['id']]);
            }

            $insLine = $pdo->prepare('INSERT INTO sale_lines (sale_id, variant_id, sku, description, uom, qty, base_qty, unit_price, unit_cost, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insAlloc = $pdo->prepare('INSERT INTO sale_line_rolls (sale_line_id, roll_id, length) VALUES (?, ?, ?)');
            $insMove = $pdo->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, roll_id, type, qty, uom, ref_type, ref_id, created_by, created_at)
                VALUES (?, ?, ?, ?, \'sales_issue\', ?, ?, \'sale\', ?, ?, ?)');
            foreach ($lines as $line) {
                $v = $line['variant'];
                $desc = trim($v['product_name'] . ' ' . ($v['color_name'] ?? '') . ($v['pattern'] ? ' ' . $v['pattern'] : '')) . (!empty($line['remnant']) ? ' · kain sisa' : '');
                // HPP: rata-rata bergerak, atau (metode per roll) rata-rata tertimbang harga beli roll yang dipotong.
                $unitCost = $v['cost_price'];
                if ($costingByRoll && $line['allocs']) {
                    $sum = '0';
                    $ok = true;
                    foreach ($line['allocs'] as $rid => $len) {
                        $rc = $rollCosts[$rid] ?? null;
                        if ($rc === null) {
                            $ok = false;
                            break;
                        }
                        $sum = bcadd($sum, bcmul($len, $rc, 6), 6);
                    }
                    if ($ok) {
                        $unitCost = Num::round(bcdiv($sum, $line['base'], 6), 2);
                    }
                }
                $insLine->execute([$saleId, $v['id'], $v['sku'], $desc, $line['uom'], $line['qty'], $line['base'], $line['price'], $unitCost, $line['total']]);
                $lineId = (int) $pdo->lastInsertId();
                foreach ($line['allocs'] as $rollId => $len) {
                    $insAlloc->execute([$lineId, $rollId, $len]);
                    $insMove->execute([$companyId, $branchId, $v['id'], $rollId, '-' . $len, 'm', $saleId, $user['id'], $now]);
                }
                if ($v['sell_mode'] === 'unit') {
                    $insMove->execute([$companyId, $branchId, $v['id'], null, '-' . $line['base'], 'pcs', $saleId, $user['id'], $now]);
                }
            }
            // ---- Kurangi sisa roll dan stok satuan.
            foreach ($rollNeed as $rollId => $need) {
                $left = bcsub($rolls[$rollId]['remaining_length'], $need, 3);
                $status = self::rollStatus($left, $rolls[$rollId]['initial_length']);
                $pdo->prepare('UPDATE rolls SET remaining_length = ?, status = ?, updated_at = ? WHERE id = ?')->execute([$left, $status, $now, $rollId]);
            }
            foreach ($unitNeed as $variantId => $need) {
                $pdo->prepare('UPDATE inventory_balances SET qty = qty - ?, updated_at = ? WHERE branch_id = ? AND variant_id = ?')
                    ->execute([$need, $now, $branchId, $variantId]);
            }
            $insPay = $pdo->prepare('INSERT INTO payments (sale_id, method, amount, reference, created_at) VALUES (?, ?, ?, ?, ?)');
            foreach ($payments as $p) {
                $insPay->execute([$saleId, $p['method'], $p['amount'], $p['reference'], $now]);
                if (!empty($p['intent'])) {
                    $pdo->prepare('UPDATE payment_intents SET sale_id = ? WHERE id = ? AND sale_id IS NULL')->execute([$saleId, $p['intent']['id']]);
                }
            }
            if (bccomp($saldoAmount, '0', 2) > 0) {
                StoreCredit::spend($companyId, (int) $cust['id'], $saleId, $saleNo, $saldoAmount, $branchId, (int) $user['id']);
            }
            foreach ($exchangeReturns as $rid) {
                $pdo->prepare('UPDATE sales_returns SET exchange_sale_id = ? WHERE id = ?')->execute([$saleId, $rid]);
            }
            $earned = $cust ? Loyalty::onSale($companyId, $cust, $saleId, $saleNo, $total, $pointsUsed, $pointsAmount, (int) $user['id']) : 0;
            $pdo->commit();
            return ['sale_id' => $saleId, 'sale_no' => $saleNo, 'total' => $total, 'change' => $change, 'duplicate' => false, 'points_earned' => $earned, 'promotions' => $promo['applied']];
        } catch (PDOException $ex) {
            $pdo->rollBack();
            // Permintaan yang sama terkirim dua kali bersamaan: kembalikan penjualan yang sudah tersimpan.
            if ($ex->getCode() === '23000' && ($existing = self::findByKey($companyId, $key))) {
                return $existing + ['duplicate' => true];
            }
            throw $ex;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /**
     * Data transaksi offline: nomor lokal perangkat (OFF-...) dan waktu transaksi di perangkat.
     * Waktu dibatasi 14 hari ke belakang dan tidak boleh di masa depan (toleransi 5 menit jam perangkat).
     * @return array{0:?string,1:?string}
     */
    private static function offlineFields(array $input): array
    {
        $no = trim((string) ($input['offline_no'] ?? ''));
        if ($no === '') {
            return [null, null];
        }
        if (!preg_match('/^OFF-[A-Z0-9-]{3,30}$/D', $no)) {
            throw new PosError('Nomor transaksi offline tidak valid.');
        }
        $at = strtotime((string) ($input['offline_at'] ?? ''));
        if ($at === false || $at > clock() + 300 || $at < clock() - 14 * 86400) {
            throw new PosError('Waktu transaksi offline tidak valid (lebih dari 14 hari atau di masa depan).');
        }
        return [$no, date('Y-m-d H:i:s', $at)];
    }

    /**
     * Ganti roll sumber transaksi offline dengan alokasi FIFO dari roll yang masih tersedia di cabang
     * (untuk rekonsiliasi saat roll aslinya sudah habis terjual di perangkat lain).
     */
    public static function reallocate(int $companyId, int $branchId, array $input): array
    {
        $used = [];
        foreach ($input['lines'] ?? [] as $i => $l) {
            if (($l['uom'] ?? '') === 'pcs' || empty($l['rolls'])) {
                continue;
            }
            $need = '0';
            foreach ($l['rolls'] as $a) {
                $need = bcadd($need, (string) ($a['length'] ?? '0'), 3);
            }
            $stmt = db()->prepare("SELECT r.id, r.remaining_length - COALESCE((SELECT SUM(sr.qty) FROM stock_reservations sr WHERE sr.roll_id = r.id), 0) AS free
                FROM rolls r WHERE r.company_id = ? AND r.branch_id = ? AND r.variant_id = ? AND r.status IN ('available', 'partial') AND r.remaining_length > 0
                ORDER BY r.received_at, r.id");
            $stmt->execute([$companyId, $branchId, (int) ($l['variant_id'] ?? 0)]);
            $allocs = [];
            foreach ($stmt->fetchAll() as $r) {
                $free = bcsub((string) $r['free'], $used[(int) $r['id']] ?? '0', 3);
                if (bccomp($need, '0', 3) <= 0 || bccomp($free, '0', 3) <= 0) {
                    continue;
                }
                $take = bccomp($free, $need, 3) >= 0 ? $need : $free;
                $allocs[] = ['roll_id' => (int) $r['id'], 'length' => $take];
                $used[(int) $r['id']] = bcadd($used[(int) $r['id']] ?? '0', $take, 3);
                $need = bcsub($need, $take, 3);
            }
            if (bccomp($need, '0', 3) > 0) {
                throw new PosError('Baris ' . ($i + 1) . ': stok kain di cabang tidak cukup untuk dialokasikan ulang.');
            }
            $input['lines'][$i]['rolls'] = $allocs;
        }
        return $input;
    }

    /**
     * Paket katalog untuk POS offline: semua varian aktif dengan harga dasar, tingkatan harga umum,
     * roll yang bisa dijual, dan stok satuan di cabang ini. Disimpan di perangkat kasir.
     */
    public static function offlinePack(int $companyId, int $branchId): array
    {
        $stmt = db()->prepare(self::variantSelect() . ' WHERE v.company_id = ? AND v.is_active = 1 AND p.is_active = 1 ORDER BY p.name, v.color_name');
        $stmt->execute(array_merge(self::stockParams($branchId, 0), [$companyId]));
        $variants = [];
        foreach ($stmt->fetchAll() as $row) {
            $v = self::presentVariant($row);
            $v['product_id'] = (int) $row['product_id'];
            $v['rolls'] = [];
            $v['tiers'] = array_map(fn ($t) => ['min' => (int) bcmul($t['min'], '1000', 0), 'price' => (int) $t['price'], 'source' => $t['source']],
                Pricing::tiers($companyId, $branchId, null, (int) $v['id']));
            $variants[(int) $v['id']] = $v;
        }
        $stmt = db()->prepare("SELECT r.id, r.variant_id, r.roll_code, r.batch, r.initial_length,
                r.remaining_length - COALESCE((SELECT SUM(sr.qty) FROM stock_reservations sr WHERE sr.roll_id = r.id), 0) AS remaining
            FROM rolls r WHERE r.company_id = ? AND r.branch_id = ? AND r.remaining_length > 0 AND r.status IN ('available', 'partial') ORDER BY r.received_at, r.id");
        $stmt->execute([$companyId, $branchId]);
        $rollCodes = [];
        foreach ($stmt->fetchAll() as $r) {
            if (isset($variants[(int) $r['variant_id']]) && bccomp($r['remaining'], '0', 3) > 0) {
                $variants[(int) $r['variant_id']]['rolls'][] = ['id' => (int) $r['id'], 'code' => $r['roll_code'], 'batch' => $r['batch'],
                    'initial' => $r['initial_length'], 'remaining' => $r['remaining']];
                $rollCodes[$r['roll_code']] = (int) $r['variant_id'];
            }
        }
        return ['generated_at' => date('c', clock()), 'variants' => array_values($variants), 'roll_codes' => $rollCodes];
    }

    /** @return array<int,string> roll_id => meter */
    private static function normalizeAllocations(mixed $rolls, int $n): array
    {
        if (!is_array($rolls) || !$rolls || count($rolls) > 20) {
            throw new PosError("Baris $n: pilih roll sumber.");
        }
        $out = [];
        foreach ($rolls as $a) {
            $id = (int) ($a['roll_id'] ?? 0);
            $len = Num::parse((string) ($a['length'] ?? ''), 3);
            if ($id <= 0 || $len === null || Num::isZero($len)) {
                throw new PosError("Baris $n: alokasi roll tidak valid.");
            }
            $out[$id] = bcadd($out[$id] ?? '0', $len, 3);
        }
        return $out;
    }

    /** Promo otomatis untuk isi keranjang (harga dihitung ulang di server seperti saat checkout). */
    public static function promoPreview(int $companyId, int $branchId, ?int $groupId, array $in, ?int $customerId = null): array
    {
        $lines = [];
        foreach ($in as $l) {
            $v = is_array($l) ? self::lockVariant($companyId, (int) ($l['v'] ?? 0)) : false;
            $base = is_array($l) ? Num::parse((string) ($l['q'] ?? ''), 3) : null;
            if (!$v || $base === null || Num::isZero($base)) {
                continue;
            }
            $price = Pricing::priceFor(Pricing::tiers($companyId, $branchId, $groupId, (int) $v['id'], $customerId), $base)['price'];
            $lines[] = ['product_id' => $v['product_id'], 'category_id' => $v['category_id'], 'category_parent' => $v['category_parent'], 'base' => $base,
                'total' => Num::round(bcmul($price, $base, 6), 0)];
        }
        $r = $lines ? Promotions::apply($companyId, $branchId, $lines) : ['total' => '0', 'applied' => []];
        return ['total' => (int) $r['total'], 'applied' => array_map(fn ($a) => ['name' => $a['name'], 'amount' => (int) $a['amount']], $r['applied'])];
    }

    private static function lockVariant(int $companyId, int $variantId): array|false
    {
        $stmt = db()->prepare('SELECT v.id, v.sku, v.color_name, v.pattern, v.price, v.roll_price, v.cost_price, p.name AS product_name, p.sell_mode,
                p.id AS product_id, p.category_id, c.parent_id AS category_parent
            FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_categories c ON c.id = p.category_id
            WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1 AND p.is_active = 1');
        $stmt->execute([$variantId, $companyId]);
        return $stmt->fetch();
    }

    private static function findByKey(int $companyId, string $key): ?array
    {
        $stmt = db()->prepare('SELECT id, sale_no, total, change_amount FROM sales WHERE company_id = ? AND idempotency_key = ?');
        $stmt->execute([$companyId, $key]);
        $s = $stmt->fetch();
        return $s ? ['sale_id' => (int) $s['id'], 'sale_no' => $s['sale_no'], 'total' => $s['total'], 'change' => $s['change_amount']] : null;
    }

    // ------------------------------------------------------------------ Riwayat

    /** $anyCompany: hanya untuk struk publik bertanda tangan (perusahaan diambil dari transaksi). */
    public static function findSale(int $companyId, int $saleId, ?array $branchIds, bool $anyCompany = false): ?array
    {
        $stmt = db()->prepare('SELECT s.*, b.name AS branch_name, b.code AS branch_code, b.address AS branch_address, b.phone AS branch_phone,
                c.name AS company_name, u.name AS cashier_name, sh.status AS shift_status, vu.name AS voided_by_name, o.order_no
            FROM sales s JOIN branches b ON b.id = s.branch_id JOIN companies c ON c.id = s.company_id JOIN users u ON u.id = s.cashier_id
            LEFT JOIN cashier_shifts sh ON sh.id = s.shift_id LEFT JOIN users vu ON vu.id = s.voided_by LEFT JOIN sales_orders o ON o.id = s.order_id
            WHERE s.id = ? AND (s.company_id = ? OR ?)');
        $stmt->execute([$saleId, $companyId, $anyCompany ? 1 : 0]);
        $sale = $stmt->fetch();
        if (!$sale || ($branchIds !== null && !in_array((int) $sale['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, COALESCE((SELECT SUM(rl.base_qty) FROM sales_return_lines rl WHERE rl.sale_line_id = l.id), 0) AS returned
            FROM sale_lines l WHERE l.sale_id = ? ORDER BY l.id');
        $stmt->execute([$saleId]);
        $sale['lines'] = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT id, return_no, refund_amount, refund_method, item_condition, created_at FROM sales_returns WHERE sale_id = ? ORDER BY id');
        $stmt->execute([$saleId]);
        $sale['returns'] = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT name, amount FROM sale_promotions WHERE sale_id = ? ORDER BY id');
        $stmt->execute([$saleId]);
        $sale['promotions'] = $stmt->fetchAll();
        // Poin loyalitas transaksi ini dan saldo pelanggan (untuk struk).
        $sale['loyalty'] = null;
        if ($sale['customer_id']) {
            $stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN l.kind = 'earn' THEN l.points END), 0) AS earned, COALESCE(-SUM(CASE WHEN l.kind = 'redeem' THEN l.points END), 0) AS redeemed,
                    (SELECT points_balance FROM customers WHERE id = ?) AS balance, COUNT(*) AS n FROM loyalty_ledger l WHERE l.sale_id = ?");
            $stmt->execute([$sale['customer_id'], $saleId]);
            $lo = $stmt->fetch();
            $sale['loyalty'] = (int) $lo['n'] > 0 ? ['earned' => (int) $lo['earned'], 'redeemed' => (int) $lo['redeemed'], 'balance' => (int) $lo['balance']] : null;
        }
        $stmt = db()->prepare('SELECT a.sale_line_id, a.length, r.roll_code FROM sale_line_rolls a JOIN rolls r ON r.id = a.roll_id
            JOIN sale_lines l ON l.id = a.sale_line_id WHERE l.sale_id = ? ORDER BY r.roll_code');
        $stmt->execute([$saleId]);
        foreach ($stmt->fetchAll() as $a) {
            foreach ($sale['lines'] as &$line) {
                if ((int) $line['id'] === (int) $a['sale_line_id']) {
                    $line['rolls'][] = $a;
                }
            }
            unset($line);
        }
        $stmt = db()->prepare('SELECT * FROM payments WHERE sale_id = ? ORDER BY id');
        $stmt->execute([$saleId]);
        $sale['payments'] = $stmt->fetchAll();
        return $sale;
    }
}

final class PosError extends RuntimeException
{
}
