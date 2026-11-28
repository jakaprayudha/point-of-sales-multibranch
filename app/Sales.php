<?php
declare(strict_types=1);

/**
 * Operasi penjualan setelah checkout: void, retur, dan sales order (pesanan dengan reservasi stok).
 * Semua perubahan stok tercatat di ledger (inventory_movements) dan berjalan dalam transaksi database.
 */
final class Sales
{
    public const RETURN_REASONS = [
        'defect' => 'Cacat / rusak dari pabrik',
        'wrong_item' => 'Salah barang / warna',
        'wrong_length' => 'Salah ukur / potong',
        'changed_mind' => 'Pelanggan berubah pikiran',
        'other' => 'Lainnya',
    ];

    public const CONDITIONS = [
        'good' => 'Baik, masuk stok kembali',
        'damaged' => 'Rusak, tidak masuk stok',
    ];

    // ------------------------------------------------------------------ Void

    /** Alasan void tidak diizinkan, atau null bila boleh. */
    public static function voidBlocker(array $sale): ?string
    {
        if ($sale['status'] !== 'completed') {
            return 'Transaksi sudah dibatalkan.';
        }
        if (!empty($sale['order_id'])) {
            return 'Transaksi dari pesanan tidak dapat di-void. Gunakan retur.';
        }
        if (!empty($sale['returns'])) {
            return 'Transaksi sudah memiliki retur. Gunakan retur untuk koreksi.';
        }
        if (($sale['shift_status'] ?? null) !== 'open') {
            return 'Shift transaksi ini sudah ditutup. Gunakan retur untuk koreksi.';
        }
        return null;
    }

    /**
     * Approval Settings: void oleh pengguna lokasi untuk transaksi di atas batas (Rp) harus disetujui kantor pusat.
     * Batas kosong = tidak perlu persetujuan; 0 = semua void perlu persetujuan.
     */
    public static function voidNeedsApproval(array $user, array $sale): bool
    {
        if ($user['scope'] === 'company') {
            return false;
        }
        $limit = Settings::get((int) $user['company_id'], 'void_approval_limit');
        return $limit !== '' && bccomp($sale['total'], $limit, 2) > 0;
    }

    /** Ajukan void ke kantor pusat. Stok belum berubah sampai disetujui. */
    public static function requestVoid(array $user, array $sale, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new PosError('Tulis alasan void (minimal 5 karakter).');
        }
        if ($blocker = self::voidBlocker($sale)) {
            throw new PosError($blocker);
        }
        if (!empty($sale['void_requested_at'])) {
            throw new PosError('Permintaan void untuk transaksi ini sudah diajukan dan menunggu persetujuan.');
        }
        db()->prepare("UPDATE sales SET void_requested_by = ?, void_requested_at = ?, void_request_reason = ? WHERE id = ? AND status = 'completed' AND void_requested_at IS NULL")
            ->execute([$user['id'], now(), mb_substr($reason, 0, 255), $sale['id']]);
    }

    /** Tolak permintaan void: transaksi tetap berlaku. */
    public static function rejectVoid(array $sale): void
    {
        if (empty($sale['void_requested_at']) || $sale['status'] !== 'completed') {
            throw new PosError('Tidak ada permintaan void yang menunggu.');
        }
        db()->prepare('UPDATE sales SET void_requested_by = NULL, void_requested_at = NULL, void_request_reason = NULL WHERE id = ?')->execute([$sale['id']]);
    }

    /** Batalkan penjualan: stok dikembalikan ke roll/lokasi asal dan dicatat di ledger. */
    public static function void(array $user, int $saleId, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new PosError('Tulis alasan void (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT s.*, sh.status AS shift_status FROM sales s LEFT JOIN cashier_shifts sh ON sh.id = s.shift_id
                WHERE s.id = ? AND s.company_id = ? FOR UPDATE');
            $stmt->execute([$saleId, $user['company_id']]);
            $sale = $stmt->fetch();
            if (!$sale) {
                throw new PosError('Transaksi tidak ditemukan.');
            }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM sales_returns WHERE sale_id = ?');
            $stmt->execute([$saleId]);
            $sale['returns'] = (int) $stmt->fetchColumn() > 0 ? [1] : [];
            if ($blocker = self::voidBlocker($sale)) {
                throw new PosError($blocker);
            }
            // Piutang tempo ikut dibatalkan, kecuali sudah ada pembayaran (gunakan retur).
            $stmt = $pdo->prepare("SELECT id, paid_amount FROM receivables WHERE sale_id = ? AND status <> 'void' FOR UPDATE");
            $stmt->execute([$saleId]);
            foreach ($stmt->fetchAll() as $rcv) {
                if (bccomp($rcv['paid_amount'], '0', 2) > 0) {
                    throw new PosError('Piutang transaksi ini sudah dibayar sebagian. Gunakan retur untuk koreksi.');
                }
                $pdo->prepare("UPDATE receivables SET status = 'void' WHERE id = ?")->execute([$rcv['id']]);
            }
            if (!empty($sale['voucher_code'])) {
                $pdo->prepare('UPDATE vouchers SET used_count = GREATEST(used_count - 1, 0) WHERE company_id = ? AND code = ?')->execute([$sale['company_id'], $sale['voucher_code']]);
            }
            self::returnStock($sale, $saleId, null, 'sales_void', 'sale_void', (int) $user['id']);
            Loyalty::onVoid((int) $user['company_id'], $sale, (int) $user['id']);
            StoreCredit::onVoid((int) $user['company_id'], $sale, (int) $user['id']);
            $pdo->prepare("UPDATE sales SET status = 'void', voided_at = ?, voided_by = ?, void_reason = ? WHERE id = ?")
                ->execute([now(), $user['id'], mb_substr($reason, 0, 255), $saleId]);
            $pdo->commit();
            return $sale;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /**
     * Kembalikan stok penjualan (seluruhnya untuk void, atau per baris retur).
     * $only: null = semua baris; atau [sale_line_id => meter/pcs] untuk retur.
     * @return array<int, array<int,string>> sale_line_id => [roll_id => meter] yang dikembalikan
     */
    private static function returnStock(array $sale, int $refId, ?array $only, string $type, string $refType, int $userId): array
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT l.*, p.sell_mode FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id
            JOIN products p ON p.id = v.product_id WHERE l.sale_id = ? ORDER BY l.id');
        $stmt->execute([$sale['id']]);
        $result = [];
        foreach ($stmt->fetchAll() as $line) {
            $lineId = (int) $line['id'];
            if ($only !== null && !isset($only[$lineId])) {
                continue;
            }
            $qty = $only[$lineId] ?? $line['base_qty'];
            if ($line['sell_mode'] === 'service') {
                $result[$lineId] = [];
                continue;
            }
            if ($line['sell_mode'] !== 'length') {
                Pos::restoreUnit((int) $sale['company_id'], (int) $sale['branch_id'], (int) $line['variant_id'], $qty, $type, $refType, $refId, $userId);
                $result[$lineId] = [];
                continue;
            }
            // Kembalikan ke roll asal, mulai dari roll terakhir yang dipotong, dikurangi yang sudah diretur.
            $alloc = $pdo->prepare('SELECT a.roll_id, a.length - COALESCE((SELECT SUM(rr.length) FROM sales_return_line_rolls rr
                    JOIN sales_return_lines rl ON rl.id = rr.return_line_id WHERE rl.sale_line_id = a.sale_line_id AND rr.roll_id = a.roll_id), 0) AS open_len
                FROM sale_line_rolls a WHERE a.sale_line_id = ? ORDER BY a.roll_id DESC');
            $alloc->execute([$lineId]);
            $left = $qty;
            foreach ($alloc->fetchAll() as $a) {
                if (Num::isZero($left)) {
                    break;
                }
                $take = bccomp($left, $a['open_len'], 3) > 0 ? $a['open_len'] : $left;
                if (bccomp($take, '0', 3) <= 0) {
                    continue;
                }
                $r = $pdo->prepare('SELECT * FROM rolls WHERE id = ? FOR UPDATE');
                $r->execute([$a['roll_id']]);
                Pos::restoreRoll($r->fetch(), $take, $type, $refType, $refId, $userId);
                $result[$lineId][(int) $a['roll_id']] = $take;
                $left = bcsub($left, $take, 3);
            }
            if (!Num::isZero($left)) {
                throw new PosError("Panjang yang dikembalikan untuk {$line['description']} melebihi yang terjual.");
            }
        }
        return $result;
    }

    // ------------------------------------------------------------------ Retur

    /** Baris penjualan beserta jumlah yang masih bisa diretur. */
    public static function returnableLines(int $saleId): array
    {
        $stmt = db()->prepare('SELECT l.*, p.sell_mode,
                COALESCE((SELECT SUM(rl.base_qty) FROM sales_return_lines rl WHERE rl.sale_line_id = l.id), 0) AS returned
            FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
            WHERE l.sale_id = ? ORDER BY l.id');
        $stmt->execute([$saleId]);
        $lines = $stmt->fetchAll();
        foreach ($lines as &$l) {
            $l['returnable'] = bcsub($l['base_qty'], $l['returned'], 3);
        }
        return $lines;
    }

    /** Alasan retur tidak diizinkan, atau null bila boleh. */
    public static function returnBlocker(array $user, array $sale): ?string
    {
        if ($sale['status'] !== 'completed') {
            return 'Transaksi sudah dibatalkan (void).';
        }
        $days = (clock() - strtotime($sale['created_at'])) / 86400;
        $limit = Settings::int((int) $user['company_id'], 'return_days');
        if ($days > $limit && $user['scope'] !== 'company') {
            return "Batas retur $limit hari sudah lewat. Retur di luar kebijakan hanya dapat diproses kantor pusat.";
        }
        return null;
    }

    /**
     * Simpan retur. $qtys: [sale_line_id => jumlah dalam satuan dasar (meter/pcs)].
     * Refund = nilai barang diretur dikurangi porsi diskon transaksi.
     */
    public static function createReturn(array $user, array $branch, array $shift, int $saleId, array $qtys, string $reason, string $condition, string $method): array
    {
        if (!isset(self::RETURN_REASONS[$reason])) {
            throw new PosError('Pilih alasan retur.');
        }
        if (!isset(self::CONDITIONS[$condition])) {
            throw new PosError('Pilih kondisi barang.');
        }
        if (!isset(Pos::PAYMENT_METHODS[$method]) && !in_array($method, [Pos::CREDIT, Pos::EXCHANGE, StoreCredit::METHOD], true)) {
            throw new PosError('Pilih metode pengembalian dana.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM sales WHERE id = ? AND company_id = ? AND branch_id = ? FOR UPDATE');
            $stmt->execute([$saleId, $user['company_id'], $branch['id']]);
            $sale = $stmt->fetch();
            if (!$sale) {
                throw new PosError('Transaksi tidak ditemukan di cabang ini.');
            }
            if ($blocker = self::returnBlocker($user, $sale)) {
                throw new PosError($blocker);
            }

            $wanted = [];
            $gross = '0';
            foreach (self::returnableLines($saleId) as $line) {
                $raw = $qtys[$line['id']] ?? '';
                if ($raw === '' || $raw === '0') {
                    continue;
                }
                $qty = Num::parse((string) $raw, $line['sell_mode'] === 'length' ? 3 : 0);
                if ($qty === null) {
                    throw new PosError("Jumlah retur {$line['description']} tidak valid.");
                }
                if (Num::isZero($qty)) {
                    continue;
                }
                if (Num::isZero($line['returnable'])) {
                    throw new PosError("{$line['description']} sudah diretur seluruhnya.");
                }
                if (bccomp($qty, $line['returnable'], 3) > 0) {
                    throw new PosError("Retur {$line['description']} melebihi yang bisa diretur (" . ($line['sell_mode'] === 'length' ? Num::length($line['returnable']) . ' m' : Num::format($line['returnable']) . ' pcs') . ').');
                }
                // Nilai proporsional dari subtotal baris (harga snapshot saat transaksi).
                $amount = Num::round(bcdiv(bcmul($line['line_total'], $qty, 6), $line['base_qty'], 6), 0);
                $wanted[(int) $line['id']] = ['qty' => $qty, 'amount' => $amount];
                $gross = bcadd($gross, $amount, 2);
            }
            if (!$wanted) {
                throw new PosError('Isi jumlah barang yang diretur.');
            }
            // Porsi diskon transaksi ikut dipotong agar refund tidak melebihi yang dibayar.
            $refund = bccomp($sale['subtotal'], '0', 2) > 0
                ? Num::round(bcdiv(bcmul($gross, $sale['total'], 6), $sale['subtotal'], 6), 0)
                : '0.00';
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(refund_amount), 0) FROM sales_returns WHERE sale_id = ?');
            $stmt->execute([$saleId]);
            $alreadyRefunded = (string) $stmt->fetchColumn();
            // Bagian yang dibayar dengan poin dikembalikan sebagai poin, bukan uang.
            $valueReturned = $refund;
            [$refund, $pointsBack] = Loyalty::returnSplit($sale, $refund);
            $maxRefund = bcsub(bcsub($sale['total'], Loyalty::paidWithPoints((int) $sale['id']), 2), $alreadyRefunded, 2);
            if (bccomp($refund, $maxRefund, 2) > 0) {
                $refund = bccomp($maxRefund, '0', 2) > 0 ? $maxRefund : '0.00';
            }
            // Penjualan tempo: retur memotong piutang yang belum dibayar.
            if ($method === Pos::CREDIT) {
                $stmt = $pdo->prepare("SELECT * FROM receivables WHERE sale_id = ? AND status = 'open' FOR UPDATE");
                $stmt->execute([$saleId]);
                $rcv = $stmt->fetch();
                $open = $rcv ? bcsub($rcv['amount'], $rcv['paid_amount'], 2) : '0';
                if (!$rcv || bccomp($refund, $open, 2) > 0) {
                    throw new PosError('Sisa piutang transaksi ini Rp ' . Num::format($open) . '. Kembalikan selisihnya dengan metode lain.');
                }
                $newAmount = bcsub($rcv['amount'], $refund, 2);
                $pdo->prepare('UPDATE receivables SET amount = ?, status = ? WHERE id = ?')
                    ->execute([$newAmount, bccomp($rcv['paid_amount'], $newAmount, 2) >= 0 ? 'paid' : 'open', $rcv['id']]);
            }

            $now = now();
            $returnNo = Pos::nextNumber((int) $user['company_id'], 'RTN', $branch['code']);
            $pdo->prepare('INSERT INTO sales_returns (company_id, branch_id, sale_id, shift_id, return_no, reason, item_condition, gross_amount,
                    refund_amount, refund_method, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['company_id'], $branch['id'], $saleId, $shift['id'], $returnNo, $reason, $condition, $gross, $refund, $method, $user['id'], $now]);
            $returnId = (int) $pdo->lastInsertId();

            $insLine = $pdo->prepare('INSERT INTO sales_return_lines (return_id, sale_line_id, base_qty, amount) VALUES (?, ?, ?, ?)');
            $lineIds = [];
            foreach ($wanted as $saleLineId => $w) {
                $insLine->execute([$returnId, $saleLineId, $w['qty'], $w['amount']]);
                $lineIds[$saleLineId] = (int) $pdo->lastInsertId();
            }

            // Barang baik kembali ke roll asal / stok lokasi. Barang rusak tidak menambah stok yang bisa dijual.
            $insRoll = $pdo->prepare('INSERT INTO sales_return_line_rolls (return_line_id, roll_id, length) VALUES (?, ?, ?)');
            if ($condition === 'good') {
                $restored = self::returnStock($sale, $returnId, array_map(fn ($w) => $w['qty'], $wanted), 'sales_return', 'sales_return', (int) $user['id']);
                foreach ($restored as $saleLineId => $rolls) {
                    foreach ($rolls as $rollId => $len) {
                        $insRoll->execute([$lineIds[$saleLineId], $rollId, $len]);
                    }
                }
            } else {
                // Catat roll asal (tanpa menambah stok) agar retur berikutnya tidak melebihi yang terjual dari roll itu.
                $alloc = $pdo->prepare('SELECT roll_id, length FROM sale_line_rolls WHERE sale_line_id = ? ORDER BY roll_id DESC');
                foreach ($wanted as $saleLineId => $w) {
                    $alloc->execute([$saleLineId]);
                    $left = $w['qty'];
                    foreach ($alloc->fetchAll() as $a) {
                        if (Num::isZero($left)) {
                            break;
                        }
                        $take = bccomp($left, $a['length'], 3) > 0 ? $a['length'] : $left;
                        $insRoll->execute([$lineIds[$saleLineId], $a['roll_id'], $take]);
                        $left = bcsub($left, $take, 3);
                    }
                }
            }
            if ($method === StoreCredit::METHOD && bccomp($refund, '0', 2) > 0) {
                StoreCredit::onReturn((int) $user['company_id'], $sale, $returnId, $returnNo, $refund, (int) $user['id']);
            }
            $points = Loyalty::onReturn((int) $user['company_id'], $sale, $returnId, $valueReturned, $pointsBack, (int) $user['id']);
            $pdo->commit();
            return ['return_id' => $returnId, 'return_no' => $returnNo, 'refund' => $refund, 'points_back' => $pointsBack, 'points_reversed' => $points];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function findReturn(int $companyId, int $returnId, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT r.*, s.sale_no, s.customer_name, s.created_at AS sale_date, b.name AS branch_name, b.code AS branch_code,
                b.address AS branch_address, b.phone AS branch_phone, c.name AS company_name, u.name AS created_by_name
            FROM sales_returns r JOIN sales s ON s.id = r.sale_id JOIN branches b ON b.id = r.branch_id
            JOIN companies c ON c.id = r.company_id JOIN users u ON u.id = r.created_by
            WHERE r.id = ? AND r.company_id = ?');
        $stmt->execute([$returnId, $companyId]);
        $ret = $stmt->fetch();
        if (!$ret || ($branchIds !== null && !in_array((int) $ret['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT rl.*, l.description, l.sku, l.uom, l.unit_price,
                (SELECT GROUP_CONCAT(CONCAT(ro.roll_code, \' \', rr.length) SEPARATOR \', \') FROM sales_return_line_rolls rr
                 JOIN rolls ro ON ro.id = rr.roll_id WHERE rr.return_line_id = rl.id) AS rolls
            FROM sales_return_lines rl JOIN sale_lines l ON l.id = rl.sale_line_id WHERE rl.return_id = ? ORDER BY rl.id');
        $stmt->execute([$returnId]);
        $ret['lines'] = $stmt->fetchAll();
        return $ret;
    }

    // ------------------------------------------------------------------ Sales order

    /**
     * Buat pesanan dan reservasi stok. $lines: [[variant_id, uom, qty]].
     * Roll dipilih otomatis (terlama lebih dulu) dari stok yang tersedia; harga disimpan sebagai snapshot.
     */
    public static function createOrder(array $user, array $branch, ?array $shift, array $data): array
    {
        $customer = trim((string) ($data['customer_name'] ?? ''));
        $phone = trim((string) ($data['customer_phone'] ?? ''));
        // Pelanggan terdaftar: nama/telepon dari data pelanggan dan harga kelompoknya.
        $cust = null;
        if ((int) ($data['customer_id'] ?? 0) > 0) {
            $cust = Customers::find((int) $user['company_id'], (int) $data['customer_id']);
            if (!$cust || !$cust['is_active']) {
                throw new PosError('Pelanggan tidak ditemukan atau nonaktif.');
            }
            $customer = $cust['name'];
            $phone = $phone !== '' ? $phone : (string) $cust['phone'];
        }
        $groupId = $cust && $cust['group_id'] !== null ? (int) $cust['group_id'] : null;
        $due = (string) ($data['due_date'] ?? '');
        if ($customer === '' || mb_strlen($customer) > 120) {
            throw new PosError('Nama pelanggan wajib diisi.');
        }
        if ($phone !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $phone)) {
            throw new PosError('Nomor telepon tidak valid.');
        }
        if ($due !== '') {
            $d = DateTime::createFromFormat('!Y-m-d', $due);
            if (!$d || $d->format('Y-m-d') !== $due) {
                throw new PosError('Tanggal ambil tidak valid.');
            }
        }
        $linesIn = $data['lines'] ?? [];
        if (!is_array($linesIn) || !$linesIn || count($linesIn) > 50) {
            throw new PosError('Tambahkan minimal satu barang.');
        }
        $dp = Num::parse(str_replace('.', '', (string) ($data['dp_amount'] ?? '0')), 2) ?? throw new PosError('Uang muka tidak valid.');
        $dpMethod = (string) ($data['dp_method'] ?? 'cash');
        if (!Num::isZero($dp)) {
            if (!isset(Pos::PAYMENT_METHODS[$dpMethod])) {
                throw new PosError('Pilih metode pembayaran uang muka.');
            }
            if ($shift === null) {
                throw new PosError('Buka shift kasir terlebih dahulu untuk menerima uang muka.');
            }
        }

        $companyId = (int) $user['company_id'];
        $branchId = (int) $branch['id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $prepared = [];
            $subtotal = '0';
            foreach (array_values($linesIn) as $i => $in) {
                $n = $i + 1;
                $stmt = $pdo->prepare('SELECT v.id, v.sku, v.color_name, v.pattern, v.price, p.name AS product_name, p.sell_mode
                    FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1');
                $stmt->execute([(int) ($in['variant_id'] ?? 0), $companyId]);
                $v = $stmt->fetch();
                if (!$v) {
                    throw new PosError("Baris $n: barang tidak ditemukan.");
                }
                $uom = (string) ($in['uom'] ?? '');
                if ($v['sell_mode'] === 'length') {
                    if (!in_array($uom, ['m', 'yd'], true)) {
                        throw new PosError("Baris $n: satuan harus meter atau yard.");
                    }
                    $qty = Num::parse($in['qty'] ?? null, Settings::lengthDecimals((int) $user['company_id'], $uom));
                    $base = $qty !== null ? ($uom === 'yd' ? Num::round(bcmul($qty, Num::METERS_PER_YARD, 6), 3) : $qty) : null;
                } else {
                    $uom = 'pcs';
                    $qty = Num::parse($in['qty'] ?? null, 0);
                    $base = $qty;
                }
                if ($qty === null || Num::isZero($qty)) {
                    throw new PosError("Baris $n: jumlah tidak valid.");
                }
                // Harga dari pricing engine (kelompok pelanggan, price list, minimum qty), dikunci di pesanan.
                $v['price'] = Pricing::priceFor(Pricing::tiers($companyId, $branchId, $groupId, (int) $v['id'], isset($cust) && $cust ? (int) $cust['id'] : null), $base)['price'];
                $total = Num::round(bcmul($v['price'], $base, 6), 0);
                $subtotal = bcadd($subtotal, $total, 2);
                $prepared[] = compact('v', 'uom', 'qty', 'base', 'total');
            }
            if (bccomp($dp, $subtotal, 2) > 0) {
                throw new PosError('Uang muka tidak boleh melebihi total pesanan.');
            }

            $now = now();
            $orderNo = Pos::nextNumber($companyId, 'SO', $branch['code']);
            $pdo->prepare('INSERT INTO sales_orders (company_id, branch_id, order_no, customer_name, customer_phone, customer_id, due_date, note, status,
                    subtotal, dp_amount, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'open\', ?, ?, ?, ?)')
                ->execute([$companyId, $branchId, $orderNo, $customer, $phone ?: null, $cust ? $cust['id'] : null, $due ?: null,
                    mb_substr(trim((string) ($data['note'] ?? '')), 0, 255) ?: null, $subtotal, $dp, $user['id'], $now]);
            $orderId = (int) $pdo->lastInsertId();

            $insLine = $pdo->prepare('INSERT INTO sales_order_lines (order_id, variant_id, sku, description, uom, qty, base_qty, unit_price, line_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $insRes = $pdo->prepare('INSERT INTO stock_reservations (company_id, branch_id, order_id, order_line_id, variant_id, roll_id, qty, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($prepared as $i => $p) {
                $v = $p['v'];
                $desc = trim($v['product_name'] . ' ' . ($v['color_name'] ?? '') . ($v['pattern'] ? ' ' . $v['pattern'] : ''));
                $insLine->execute([$orderId, $v['id'], $v['sku'], $desc, $p['uom'], $p['qty'], $p['base'], $v['price'], $p['total']]);
                $lineId = (int) $pdo->lastInsertId();

                if ($v['sell_mode'] === 'length') {
                    // Kunci roll varian ini lalu reservasi dari roll terlama yang masih tersedia.
                    $stmt = $pdo->prepare("SELECT * FROM rolls WHERE company_id = ? AND branch_id = ? AND variant_id = ?
                        AND remaining_length > 0 AND status IN ('available', 'partial') ORDER BY received_at, id FOR UPDATE");
                    $stmt->execute([$companyId, $branchId, $v['id']]);
                    $need = $p['base'];
                    foreach ($stmt->fetchAll() as $roll) {
                        if (Num::isZero($need)) {
                            break;
                        }
                        $free = bcsub($roll['remaining_length'], Pos::reservedOnRoll((int) $roll['id']), 3);
                        if (bccomp($free, '0', 3) <= 0) {
                            continue;
                        }
                        $take = bccomp($need, $free, 3) > 0 ? $free : $need;
                        $insRes->execute([$companyId, $branchId, $orderId, $lineId, $v['id'], $roll['id'], $take, $now]);
                        $need = bcsub($need, $take, 3);
                    }
                    if (!Num::isZero($need)) {
                        throw new PosError('Baris ' . ($i + 1) . ": stok $desc tidak cukup, kurang " . Num::length($need) . ' m.');
                    }
                } elseif ($v['sell_mode'] === 'unit') {
                    $stmt = $pdo->prepare('SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ? FOR UPDATE');
                    $stmt->execute([$branchId, $v['id']]);
                    $free = bcsub((string) ($stmt->fetchColumn() ?: '0'), Pos::reservedUnit($branchId, (int) $v['id']), 3);
                    if (bccomp($p['base'], $free, 3) > 0) {
                        throw new PosError('Baris ' . ($i + 1) . ": stok $desc tidak cukup, tersedia " . Num::format($free) . ' pcs.');
                    }
                    $insRes->execute([$companyId, $branchId, $orderId, $lineId, $v['id'], null, $p['base'], $now]);
                }
            }
            if (!Num::isZero($dp)) {
                $pdo->prepare('INSERT INTO order_payments (order_id, shift_id, kind, method, amount, created_by, created_at) VALUES (?, ?, \'dp\', ?, ?, ?, ?)')
                    ->execute([$orderId, $shift['id'], $dpMethod, $dp, $user['id'], $now]);
            }
            $pdo->commit();
            return ['order_id' => $orderId, 'order_no' => $orderNo];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Batalkan pesanan: reservasi dilepas; uang muka dikembalikan bila ada. */
    public static function cancelOrder(array $user, array $branch, ?array $shift, int $orderId, string $reason, string $refundMethod): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM sales_orders WHERE id = ? AND company_id = ? AND branch_id = ? FOR UPDATE');
            $stmt->execute([$orderId, $user['company_id'], $branch['id']]);
            $order = $stmt->fetch();
            if (!$order || $order['status'] !== 'open') {
                throw new PosError('Pesanan tidak ditemukan atau sudah tidak aktif.');
            }
            if (bccomp($order['dp_amount'], '0', 2) > 0) {
                if (!isset(Pos::PAYMENT_METHODS[$refundMethod])) {
                    throw new PosError('Pilih metode pengembalian uang muka.');
                }
                if ($shift === null) {
                    throw new PosError('Buka shift kasir terlebih dahulu untuk mengembalikan uang muka.');
                }
                $pdo->prepare('INSERT INTO order_payments (order_id, shift_id, kind, method, amount, created_by, created_at) VALUES (?, ?, \'dp_refund\', ?, ?, ?, ?)')
                    ->execute([$orderId, $shift['id'], $refundMethod, $order['dp_amount'], $user['id'], now()]);
            }
            $pdo->prepare('DELETE FROM stock_reservations WHERE order_id = ?')->execute([$orderId]);
            $pdo->prepare("UPDATE sales_orders SET status = 'cancelled', closed_at = ?, closed_by = ?, cancel_reason = ? WHERE id = ?")
                ->execute([now(), $user['id'], mb_substr($reason, 0, 255), $orderId]);
            $pdo->commit();
            return $order;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function findOrder(int $companyId, int $orderId, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT o.*, b.name AS branch_name, b.code AS branch_code, u.name AS created_by_name, s.sale_no
            FROM sales_orders o JOIN branches b ON b.id = o.branch_id JOIN users u ON u.id = o.created_by LEFT JOIN sales s ON s.id = o.sale_id
            WHERE o.id = ? AND o.company_id = ?');
        $stmt->execute([$orderId, $companyId]);
        $order = $stmt->fetch();
        if (!$order || ($branchIds !== null && !in_array((int) $order['branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, (SELECT GROUP_CONCAT(CONCAT(r.roll_code, \' \', sr.qty) SEPARATOR \', \') FROM stock_reservations sr
                LEFT JOIN rolls r ON r.id = sr.roll_id WHERE sr.order_line_id = l.id AND sr.roll_id IS NOT NULL) AS rolls
            FROM sales_order_lines l WHERE l.order_id = ? ORDER BY l.id');
        $stmt->execute([$orderId]);
        $order['lines'] = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT * FROM order_payments WHERE order_id = ? ORDER BY id');
        $stmt->execute([$orderId]);
        $order['payments'] = $stmt->fetchAll();
        return $order;
    }

    /** Batal tukar barang: kredit tukar yang belum dipakai dikembalikan tunai dari shift berjalan. */
    public static function cashOutExchange(array $user, array $shift, int $returnId): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT * FROM sales_returns WHERE id = ? AND company_id = ? AND branch_id = ? AND refund_method = 'exchange' AND exchange_sale_id IS NULL AND exchange_closed_at IS NULL FOR UPDATE");
            $stmt->execute([$returnId, $user['company_id'], $shift['branch_id']]);
            $r = $stmt->fetch() ?: throw new PosError('Kredit tukar tidak ditemukan atau sudah dipakai.');
            $summary = Pos::shiftSummary($shift);
            if (bccomp((string) $r['refund_amount'], $summary['expected_cash'], 2) > 0) {
                throw new PosError('Kas di laci tidak cukup (Rp ' . Num::format($summary['expected_cash']) . ').');
            }
            // Pencairan tercatat sebagai refund tunai pada shift saat ini.
            $pdo->prepare("UPDATE sales_returns SET refund_method = 'cash', shift_id = ?, exchange_closed_at = ? WHERE id = ?")->execute([$shift['id'], now(), $returnId]);
            $pdo->commit();
            return $r;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }
}

