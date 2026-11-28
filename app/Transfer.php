<?php
declare(strict_types=1);

/**
 * Transfer stok antar-lokasi (PRD bab 9).
 * Alur: submitted → approved → picked (roll dipilih, status "reserved") → dispatched (stok keluar dari asal, roll "in_transit")
 *       → received / discrepancy (selisih wajib beralasan, ditutup kantor pusat). Bisa ditolak atau dibatalkan sebelum dikirim.
 * Kain dikirim per roll utuh agar ID roll tetap terlacak; barang satuan per pcs.
 */
final class Transfer
{
    public const STATUS = [
        'submitted' => ['Menunggu persetujuan', 'warn'],
        'approved' => ['Disetujui · siap picking', 'info'],
        'picked' => ['Siap dikirim', 'info'],
        'dispatched' => ['Dalam perjalanan', 'info'],
        'received' => ['Diterima', 'ok'],
        'discrepancy' => ['Diterima dengan selisih', 'warn'],
        'rejected' => ['Ditolak', 'off'],
        'cancelled' => ['Dibatalkan', 'off'],
    ];

    /** @param array $lines [{variant_id, qty}] */
    public static function create(array $user, int $fromId, int $toId, array $lines, string $note): int
    {
        $companyId = (int) $user['company_id'];
        if ($fromId === $toId) {
            throw new PosError('Lokasi asal dan tujuan harus berbeda.');
        }
        $from = Company::findBranch($companyId, $fromId);
        $to = Company::findBranch($companyId, $toId);
        if (!$from || !$to || !$from['is_active'] || !$to['is_active']) {
            throw new PosError('Pilih lokasi asal dan tujuan yang aktif.');
        }
        if (!isset($user['branches'][$fromId]) && !isset($user['branches'][$toId])) {
            throw new PosError('Anda hanya dapat membuat transfer dari atau ke lokasi Anda.');
        }
        $clean = self::cleanLines($companyId, $lines);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $no = Pos::nextNumber($companyId, 'TRF', $from['code']);
            $pdo->prepare("INSERT INTO transfers (company_id, transfer_no, from_branch_id, to_branch_id, status, note, requested_by, created_at)
                VALUES (?, ?, ?, ?, 'submitted', ?, ?, ?)")
                ->execute([$companyId, $no, $fromId, $toId, mb_substr(trim($note), 0, 255) ?: null, $user['id'], now()]);
            $id = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT INTO transfer_lines (transfer_id, variant_id, requested_qty) VALUES (?, ?, ?)');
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

    /** Validasi baris dokumen (dipakai transfer, PR). @return list<array{0:int,1:string}> */
    public static function cleanLines(int $companyId, array $lines): array
    {
        if (!$lines || count($lines) > 100) {
            throw new PosError('Tambahkan minimal satu barang.');
        }
        $out = [];
        foreach (array_values($lines) as $i => $l) {
            $n = $i + 1;
            $stmt = db()->prepare('SELECT v.id, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1');
            $stmt->execute([(int) ($l['variant_id'] ?? 0), $companyId]);
            $v = $stmt->fetch();
            if (!$v) {
                throw new PosError("Baris $n: barang tidak ditemukan.");
            }
            if ($v['sell_mode'] === 'service') {
                throw new PosError("Baris $n: jasa tidak punya stok, tidak dapat dipesan/dipindah.");
            }
            $qty = Num::parse((string) ($l['qty'] ?? ''), $v['sell_mode'] === 'length' ? 3 : 0);
            if ($qty === null || Num::isZero($qty)) {
                throw new PosError("Baris $n: jumlah tidak valid" . ($v['sell_mode'] === 'unit' ? ' (bilangan bulat pcs).' : ' (meter).'));
            }
            if (isset($out[(int) $v['id']])) {
                throw new PosError("Baris $n: barang yang sama sudah ada di baris lain.");
            }
            $out[(int) $v['id']] = [(int) $v['id'], $qty];
        }
        return array_values($out);
    }

    public static function find(int $companyId, int $id, ?array $branchIds): ?array
    {
        $stmt = db()->prepare('SELECT t.*, fb.name AS from_name, fb.code AS from_code, fb.type AS from_type, tb.name AS to_name, tb.code AS to_code, tb.type AS to_type,
                tb.address AS to_address, fb.address AS from_address,
                ru.name AS requested_by_name, au.name AS approved_by_name, pu.name AS picked_by_name, du.name AS dispatched_by_name,
                rcu.name AS received_by_name, cu.name AS closed_by_name
            FROM transfers t JOIN branches fb ON fb.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id
            JOIN users ru ON ru.id = t.requested_by LEFT JOIN users au ON au.id = t.approved_by LEFT JOIN users pu ON pu.id = t.picked_by
            LEFT JOIN users du ON du.id = t.dispatched_by LEFT JOIN users rcu ON rcu.id = t.received_by LEFT JOIN users cu ON cu.id = t.closed_by
            WHERE t.id = ? AND t.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $t = $stmt->fetch();
        if (!$t || ($branchIds !== null && !in_array((int) $t['from_branch_id'], $branchIds, true) && !in_array((int) $t['to_branch_id'], $branchIds, true))) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.*, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.sell_mode
            FROM transfer_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.transfer_id = ? ORDER BY l.id');
        $stmt->execute([$id]);
        $t['lines'] = $stmt->fetchAll();
        $rolls = db()->prepare('SELECT tlr.*, r.roll_code, r.batch, r.status, r.remaining_length, r.bin_location
            FROM transfer_line_rolls tlr JOIN rolls r ON r.id = tlr.roll_id WHERE tlr.transfer_line_id = ? ORDER BY r.roll_code');
        foreach ($t['lines'] as &$l) {
            $rolls->execute([$l['id']]);
            $l['rolls'] = $rolls->fetchAll();
        }
        return $t;
    }

    /** Daftar transfer untuk lokasi. $mode: all | outgoing | incoming | transit | picking | dispatch | receiving. */
    public static function list(int $companyId, ?array $branchIds, string $mode, string $status = ''): array
    {
        $where = ['t.company_id = ?'];
        $params = [$companyId];
        $ids = $branchIds ?? [];
        $in = implode(',', array_fill(0, max(1, count($ids)), '?'));
        $scope = fn (string $col) => $branchIds === null ? '1=1' : "$col IN ($in)";
        switch ($mode) {
            case 'outgoing': $where[] = $scope('t.from_branch_id'); break;
            case 'incoming': $where[] = $scope('t.to_branch_id'); break;
            case 'picking': $where[] = $scope('t.from_branch_id'); $where[] = "t.status IN ('approved', 'picked')"; break;
            case 'dispatch': $where[] = $scope('t.from_branch_id'); $where[] = "t.status IN ('picked', 'dispatched')"; break;
            case 'receiving': $where[] = $scope('t.to_branch_id'); $where[] = "t.status IN ('dispatched', 'discrepancy')"; break;
            case 'transit': $where[] = '(' . $scope('t.from_branch_id') . ' OR ' . $scope('t.to_branch_id') . ')'; $where[] = "t.status = 'dispatched'"; break;
            default: $where[] = '(' . $scope('t.from_branch_id') . ' OR ' . $scope('t.to_branch_id') . ')';
        }
        // Isi parameter IN sesuai jumlah kemunculannya.
        $sql = implode(' AND ', $where);
        $occ = $branchIds === null ? 0 : substr_count($sql, "IN ($in)");
        for ($i = 0; $i < $occ; $i++) {
            $params = array_merge($params, $ids ?: [0]);
        }
        if ($status !== '' && isset(self::STATUS[$status])) {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }
        $stmt = db()->prepare("SELECT t.*, fb.code AS from_code, fb.name AS from_name, tb.code AS to_code, tb.name AS to_name, u.name AS requested_by_name,
                (SELECT COUNT(*) FROM transfer_lines l WHERE l.transfer_id = t.id) AS line_count,
                (SELECT COUNT(*) FROM transfer_line_rolls x JOIN transfer_lines l ON l.id = x.transfer_line_id WHERE l.transfer_id = t.id) AS roll_count
            FROM transfers t JOIN branches fb ON fb.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id JOIN users u ON u.id = t.requested_by
            WHERE $sql ORDER BY t.id DESC LIMIT 300");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Pengguna dapat bertindak di lokasi asal / tujuan transfer. */
    public static function atSource(array $user, array $t): bool
    {
        return isset($user['branches'][(int) $t['from_branch_id']]);
    }

    public static function atDestination(array $user, array $t): bool
    {
        return isset($user['branches'][(int) $t['to_branch_id']]);
    }

    private static function lock(int $companyId, int $id): array
    {
        $stmt = db()->prepare('SELECT * FROM transfers WHERE id = ? AND company_id = ? FOR UPDATE');
        $stmt->execute([$id, $companyId]);
        $t = $stmt->fetch();
        if (!$t) {
            throw new PosError('Transfer tidak ditemukan.');
        }
        return $t;
    }

    public static function approve(array $user, int $id): void
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock((int) $user['company_id'], $id);
            if ($t['status'] !== 'submitted') {
                throw new PosError('Transfer ini tidak menunggu persetujuan.');
            }
            if (!self::atSource($user, $t)) {
                throw new PosError('Persetujuan dilakukan oleh lokasi asal atau kantor pusat.');
            }
            $pdo->prepare("UPDATE transfers SET status = 'approved', approved_by = ?, approved_at = ? WHERE id = ?")->execute([$user['id'], now(), $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function reject(array $user, int $id, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new PosError('Tulis alasan penolakan (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock((int) $user['company_id'], $id);
            if ($t['status'] !== 'submitted') {
                throw new PosError('Transfer ini tidak menunggu persetujuan.');
            }
            if (!self::atSource($user, $t)) {
                throw new PosError('Penolakan dilakukan oleh lokasi asal atau kantor pusat.');
            }
            $pdo->prepare("UPDATE transfers SET status = 'rejected', approved_by = ?, approved_at = ?, reject_reason = ? WHERE id = ?")
                ->execute([$user['id'], now(), mb_substr(trim($reason), 0, 255), $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Roll kain yang bisa dipilih di lokasi asal (FIFO: terlama dulu), tanpa reservasi pesanan. */
    public static function pickableRolls(int $companyId, int $branchId, int $variantId, int $transferId): array
    {
        $stmt = db()->prepare("SELECT r.id, r.roll_code, r.batch, r.remaining_length, r.initial_length, r.bin_location, r.received_at, r.status, r.transfer_id
            FROM rolls r WHERE r.company_id = ? AND r.branch_id = ? AND r.variant_id = ? AND r.remaining_length > 0
              AND (r.status IN ('available', 'partial') OR (r.status = 'reserved' AND r.transfer_id = ?))
              AND NOT EXISTS (SELECT 1 FROM stock_reservations sr WHERE sr.roll_id = r.id)
            ORDER BY r.received_at, r.id");
        $stmt->execute([$companyId, $branchId, $variantId, $transferId]);
        return $stmt->fetchAll();
    }

    /** Stok pcs yang bisa dikirim dari lokasi asal. */
    public static function pickablePcs(int $branchId, int $variantId, int $transferId): string
    {
        $stmt = db()->prepare("SELECT COALESCE((SELECT qty FROM inventory_balances WHERE branch_id = ? AND variant_id = ?), 0)
            - (SELECT COALESCE(SUM(qty), 0) FROM stock_reservations WHERE branch_id = ? AND variant_id = ? AND roll_id IS NULL)
            - (SELECT COALESCE(SUM(tl.sent_qty), 0) FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id
                WHERE t.from_branch_id = ? AND tl.variant_id = ? AND t.status = 'picked' AND t.id <> ?)");
        $stmt->execute([$branchId, $variantId, $branchId, $variantId, $branchId, $variantId, $transferId]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * Picking: $rolls [line_id => [roll_id, ...]] untuk kain, $pcs [line_id => qty] untuk satuan.
     * Roll terpilih berstatus "reserved" sehingga tidak dapat dijual. Picking ulang mengganti pilihan sebelumnya.
     */
    /**
     * $cuts [line_id => [roll_id => meter]]: roll dipotong; potongan menjadi roll baru (anak) yang dikirim,
     * sisa tetap di roll induk. Ledger: roll_split −potong di induk dan +potong di anak (netral).
     */
    public static function pick(array $user, int $id, array $rolls, array $pcs, array $cuts = []): array
    {
        $companyId = (int) $user['company_id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock($companyId, $id);
            if (!in_array($t['status'], ['approved', 'picked'], true)) {
                throw new PosError('Transfer belum disetujui atau sudah dikirim.');
            }
            if (!self::atSource($user, $t)) {
                throw new PosError('Picking dilakukan di lokasi asal.');
            }
            self::releasePicks($id, (int) $user['id']);
            $stmt = $pdo->prepare('SELECT l.*, p.sell_mode, v.sku FROM transfer_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.transfer_id = ?');
            $stmt->execute([$id]);
            $totalRolls = 0;
            $any = false;
            foreach ($stmt->fetchAll() as $l) {
                $lineId = (int) $l['id'];
                if ($l['sell_mode'] === 'length') {
                    $chosen = array_values(array_unique(array_map('intval', (array) ($rolls[$lineId] ?? []))));
                    sort($chosen);
                    $sent = '0';
                    foreach ($chosen as $rollId) {
                        $r = $pdo->prepare('SELECT * FROM rolls WHERE id = ? AND company_id = ? FOR UPDATE');
                        $r->execute([$rollId, $companyId]);
                        $roll = $r->fetch();
                        if (!$roll || (int) $roll['branch_id'] !== (int) $t['from_branch_id'] || (int) $roll['variant_id'] !== (int) $l['variant_id']
                            || !in_array($roll['status'], ['available', 'partial'], true) || Num::isZero($roll['remaining_length'])) {
                            throw new PosError("Roll untuk {$l['sku']} tidak tersedia di lokasi asal.");
                        }
                        if (bccomp(Pos::reservedOnRoll($rollId), '0', 3) > 0) {
                            throw new PosError("Roll {$roll['roll_code']} direservasi pesanan pelanggan.");
                        }
                        $cutRaw = trim(str_replace(',', '.', (string) ($cuts[$lineId][$rollId] ?? '')));
                        if ($cutRaw !== '') {
                            $cut = Num::parse($cutRaw, 3);
                            if ($cut === null || Num::isZero($cut)) {
                                throw new PosError("Panjang potong roll {$roll['roll_code']} tidak valid.");
                            }
                            if (bccomp($cut, $roll['remaining_length'], 3) < 0) {
                                $roll = self::splitRoll($roll, $cut, (int) $t['from_branch_id'], (int) $user['id'], $t['transfer_no']);
                                $rollId = (int) $roll['id'];
                            }
                        }
                        $pdo->prepare("UPDATE rolls SET status = 'reserved', transfer_id = ?, updated_at = ? WHERE id = ?")->execute([$id, now(), $rollId]);
                        $pdo->prepare('INSERT INTO transfer_line_rolls (transfer_line_id, roll_id, sent_length) VALUES (?, ?, ?)')->execute([$lineId, $rollId, $roll['remaining_length']]);
                        Stock::rollEvent($rollId, 'status', $roll['status'], 'reserved', "Picking transfer {$t['transfer_no']}", (int) $user['id']);
                        $sent = bcadd($sent, $roll['remaining_length'], 3);
                        $totalRolls++;
                    }
                } else {
                    $raw = trim((string) ($pcs[$lineId] ?? '0'));
                    $sent = Num::parse($raw === '' ? '0' : $raw, 0);
                    if ($sent === null) {
                        throw new PosError("Jumlah kirim {$l['sku']} tidak valid.");
                    }
                    $can = self::pickablePcs((int) $t['from_branch_id'], (int) $l['variant_id'], $id);
                    if (bccomp($sent, $can, 3) > 0) {
                        throw new PosError("Stok {$l['sku']} di lokasi asal hanya " . Num::format($can) . ' pcs.');
                    }
                }
                if (!Num::isZero($sent)) {
                    $any = true;
                }
                $pdo->prepare('UPDATE transfer_lines SET sent_qty = ? WHERE id = ?')->execute([$sent, $lineId]);
            }
            if (!$any) {
                throw new PosError('Pilih minimal satu roll atau isi jumlah kirim.');
            }
            $pdo->prepare("UPDATE transfers SET status = 'picked', picked_by = ?, picked_at = ? WHERE id = ?")->execute([$user['id'], now(), $id]);
            $pdo->commit();
            return ['rolls' => $totalRolls];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Potong roll: buat roll anak sepanjang $cut dari roll induk (dipanggil di dalam transaksi). @return array roll anak */
    private static function splitRoll(array $parent, string $cut, int $branchId, int $userId, string $ref): array
    {
        $pdo = db();
        $companyId = (int) $parent['company_id'];
        $branch = Company::findBranch($companyId, $branchId);
        $code = Stock::nextRollCode($companyId, $branch['code']);
        $now = now();
        $pdo->prepare('INSERT INTO rolls (company_id, variant_id, branch_id, roll_code, batch, supplier_id, grn_id, unit_cost, bin_location, initial_length, remaining_length,
                status, note, received_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'available\', ?, ?, ?, ?)')
            ->execute([$companyId, $parent['variant_id'], $branchId, $code, $parent['batch'], $parent['supplier_id'], $parent['grn_id'], $parent['unit_cost'],
                $parent['bin_location'], $cut, $cut, "Potongan dari {$parent['roll_code']}", $parent['received_at'], $now, $now]);
        $childId = (int) $pdo->lastInsertId();
        $left = bcsub($parent['remaining_length'], $cut, 3);
        $pdo->prepare('UPDATE rolls SET remaining_length = ?, status = ?, updated_at = ? WHERE id = ?')
            ->execute([$left, Pos::rollStatus($left, $parent['initial_length']), $now, $parent['id']]);
        Stock::move($companyId, $branchId, (int) $parent['variant_id'], (int) $parent['id'], 'roll_split', '-' . $cut, 'm', 'roll', $childId, $userId, "Dipotong untuk $ref → $code");
        Stock::move($companyId, $branchId, (int) $parent['variant_id'], $childId, 'roll_split', $cut, 'm', 'roll', (int) $parent['id'], $userId, "Potongan dari {$parent['roll_code']} untuk $ref");
        Stock::rollEvent((int) $parent['id'], 'split', $parent['remaining_length'], $left, "Dipotong " . Num::length($cut) . " m menjadi $code ($ref)", $userId);
        Stock::rollEvent($childId, 'split', null, $cut, "Potongan dari {$parent['roll_code']} ($ref)", $userId);
        $stmt = $pdo->prepare('SELECT * FROM rolls WHERE id = ? FOR UPDATE');
        $stmt->execute([$childId]);
        return $stmt->fetch();
    }

    /** Lepas roll yang sudah dipilih (picking ulang / batal). Dipanggil di dalam transaksi. */
    private static function releasePicks(int $id, int $userId): void
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT tlr.roll_id, tlr.transfer_line_id FROM transfer_line_rolls tlr JOIN transfer_lines l ON l.id = tlr.transfer_line_id WHERE l.transfer_id = ?');
        $stmt->execute([$id]);
        foreach ($stmt->fetchAll() as $x) {
            $r = $pdo->prepare('SELECT * FROM rolls WHERE id = ? FOR UPDATE');
            $r->execute([$x['roll_id']]);
            $roll = $r->fetch();
            if ($roll['status'] === 'reserved' && (int) $roll['transfer_id'] === $id) {
                $status = Pos::rollStatus($roll['remaining_length'], $roll['initial_length']);
                $pdo->prepare('UPDATE rolls SET status = ?, transfer_id = NULL, updated_at = ? WHERE id = ?')->execute([$status, now(), $roll['id']]);
                Stock::rollEvent((int) $roll['id'], 'status', 'reserved', $status, 'Picking dibatalkan', $userId);
            }
        }
        $pdo->prepare('DELETE tlr FROM transfer_line_rolls tlr JOIN transfer_lines l ON l.id = tlr.transfer_line_id WHERE l.transfer_id = ?')->execute([$id]);
        $pdo->prepare('UPDATE transfer_lines SET sent_qty = 0 WHERE transfer_id = ?')->execute([$id]);
    }

    /** Kirim: stok keluar dari lokasi asal (ledger transfer_out) dan roll berstatus in_transit. */
    public static function dispatch(array $user, int $id, string $shippingRef): void
    {
        $companyId = (int) $user['company_id'];
        $uid = (int) $user['id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock($companyId, $id);
            if ($t['status'] !== 'picked') {
                throw new PosError('Selesaikan picking sebelum mengirim.');
            }
            if (!self::atSource($user, $t)) {
                throw new PosError('Pengiriman dilakukan di lokasi asal.');
            }
            $from = (int) $t['from_branch_id'];
            $stmt = $pdo->prepare('SELECT l.*, p.sell_mode FROM transfer_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.transfer_id = ?');
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll() as $l) {
                if ($l['sell_mode'] === 'length') {
                    $rs = $pdo->prepare('SELECT tlr.roll_id FROM transfer_line_rolls tlr WHERE tlr.transfer_line_id = ? ORDER BY tlr.roll_id');
                    $rs->execute([$l['id']]);
                    $sent = '0';
                    foreach ($rs->fetchAll(PDO::FETCH_COLUMN) as $rollId) {
                        $r = $pdo->prepare('SELECT * FROM rolls WHERE id = ? FOR UPDATE');
                        $r->execute([$rollId]);
                        $roll = $r->fetch();
                        if ($roll['status'] !== 'reserved' || (int) $roll['transfer_id'] !== $id) {
                            throw new PosError("Roll {$roll['roll_code']} tidak lagi siap kirim. Ulangi picking.");
                        }
                        // Panjang aktual saat dikirim (bisa berubah karena void/retur setelah picking).
                        $pdo->prepare('UPDATE transfer_line_rolls SET sent_length = ? WHERE transfer_line_id = ? AND roll_id = ?')->execute([$roll['remaining_length'], $l['id'], $rollId]);
                        $pdo->prepare("UPDATE rolls SET status = 'in_transit', bin_location = NULL, updated_at = ? WHERE id = ?")->execute([now(), $rollId]);
                        Stock::move($companyId, $from, (int) $l['variant_id'], (int) $rollId, 'transfer_out', '-' . $roll['remaining_length'], 'm', 'transfer', $id, $uid, $t['transfer_no']);
                        Stock::rollEvent((int) $rollId, 'status', 'reserved', 'in_transit', "Dikirim {$t['transfer_no']}", $uid);
                        $sent = bcadd($sent, $roll['remaining_length'], 3);
                    }
                    $pdo->prepare('UPDATE transfer_lines SET sent_qty = ? WHERE id = ?')->execute([$sent, $l['id']]);
                } elseif (!Num::isZero($l['sent_qty'])) {
                    Stock::changeUnit($companyId, $from, (int) $l['variant_id'], '-' . $l['sent_qty'], 'transfer_out', 'transfer', $id, $uid, $t['transfer_no']);
                }
            }
            $pdo->prepare("UPDATE transfers SET status = 'dispatched', dispatched_by = ?, dispatched_at = ?, shipping_ref = ? WHERE id = ?")
                ->execute([$uid, now(), mb_substr(trim($shippingRef), 0, 120) ?: null, $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /**
     * Terima di lokasi tujuan. $rollLen [roll_id => panjang diterima, 0 = tidak ada], $pcs [line_id => qty], $reasons [line_id => alasan].
     * Selisih memerlukan alasan; transfer berstatus "discrepancy" sampai ditutup kantor pusat.
     * @return array{status:string, diff:int}
     */
    public static function receive(array $user, int $id, array $rollLen, array $pcs, array $reasons, string $note): array
    {
        $companyId = (int) $user['company_id'];
        $uid = (int) $user['id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock($companyId, $id);
            if ($t['status'] !== 'dispatched') {
                throw new PosError('Transfer ini tidak sedang dalam perjalanan.');
            }
            if (!self::atDestination($user, $t)) {
                throw new PosError('Penerimaan dilakukan di lokasi tujuan.');
            }
            $to = (int) $t['to_branch_id'];
            $diffLines = 0;
            $stmt = $pdo->prepare('SELECT l.*, p.sell_mode, v.sku FROM transfer_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id WHERE l.transfer_id = ?');
            $stmt->execute([$id]);
            foreach ($stmt->fetchAll() as $l) {
                $lineId = (int) $l['id'];
                $reason = mb_substr(trim((string) ($reasons[$lineId] ?? '')), 0, 255);
                $received = '0';
                if ($l['sell_mode'] === 'length') {
                    $rs = $pdo->prepare('SELECT * FROM transfer_line_rolls WHERE transfer_line_id = ? ORDER BY roll_id');
                    $rs->execute([$lineId]);
                    foreach ($rs->fetchAll() as $x) {
                        $r = $pdo->prepare('SELECT * FROM rolls WHERE id = ? FOR UPDATE');
                        $r->execute([$x['roll_id']]);
                        $roll = $r->fetch();
                        $raw = trim((string) ($rollLen[(int) $x['roll_id']] ?? ''));
                        $got = $raw === '' ? $x['sent_length'] : Num::parse($raw, 3);
                        if ($got === null || bccomp($got, $roll['initial_length'], 3) > 0) {
                            throw new PosError("Panjang diterima roll {$roll['roll_code']} tidak valid (maks. panjang awal " . Num::length($roll['initial_length']) . ' m).');
                        }
                        $status = Num::isZero($got) ? 'lost' : Pos::rollStatus($got, $roll['initial_length']);
                        $pdo->prepare('UPDATE rolls SET branch_id = ?, remaining_length = ?, status = ?, transfer_id = NULL, bin_location = NULL, updated_at = ? WHERE id = ?')
                            ->execute([$to, $got, $status, now(), $roll['id']]);
                        $pdo->prepare('UPDATE transfer_line_rolls SET received_length = ? WHERE transfer_line_id = ? AND roll_id = ?')->execute([$got, $lineId, $roll['id']]);
                        if (!Num::isZero($got)) {
                            Stock::move($companyId, $to, (int) $l['variant_id'], (int) $roll['id'], 'transfer_in', $got, 'm', 'transfer', $id, $uid, $t['transfer_no']);
                        }
                        Stock::rollEvent((int) $roll['id'], 'transfer', $t['from_branch_id'], (string) $to,
                            Num::isZero($got) ? "Tidak diterima pada {$t['transfer_no']}" : "Diterima {$t['transfer_no']}", $uid);
                        $received = bcadd($received, $got, 3);
                    }
                } else {
                    $raw = trim((string) ($pcs[$lineId] ?? ''));
                    $received = $raw === '' ? $l['sent_qty'] : Num::parse($raw, 0);
                    if ($received === null || bccomp($received, $l['sent_qty'], 3) > 0) {
                        throw new PosError("Jumlah diterima {$l['sku']} tidak valid (maks. " . Num::format($l['sent_qty']) . ' pcs).');
                    }
                    if (!Num::isZero($received)) {
                        Stock::changeUnit($companyId, $to, (int) $l['variant_id'], $received, 'transfer_in', 'transfer', $id, $uid, $t['transfer_no']);
                    }
                }
                $hasDiff = bccomp($received, $l['sent_qty'], 3) !== 0;
                if ($hasDiff) {
                    if (mb_strlen($reason) < 3) {
                        throw new PosError("Tulis alasan selisih untuk {$l['sku']}.");
                    }
                    $diffLines++;
                }
                $pdo->prepare('UPDATE transfer_lines SET received_qty = ?, reason = ? WHERE id = ?')->execute([$received, $reason ?: null, $lineId]);
            }
            $status = $diffLines ? 'discrepancy' : 'received';
            $pdo->prepare('UPDATE transfers SET status = ?, received_by = ?, received_at = ?, receive_note = ? WHERE id = ?')
                ->execute([$status, $uid, now(), mb_substr(trim($note), 0, 255) ?: null, $id]);
            $pdo->commit();
            return ['status' => $status, 'diff' => $diffLines];
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Kantor pusat menyetujui selisih penerimaan dan menutup transfer. */
    public static function closeDiscrepancy(array $user, int $id, string $note): void
    {
        if ($user['scope'] !== 'company') {
            throw new PosError('Selisih transfer disetujui oleh kantor pusat.');
        }
        if (mb_strlen(trim($note)) < 5) {
            throw new PosError('Tulis catatan persetujuan selisih (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock((int) $user['company_id'], $id);
            if ($t['status'] !== 'discrepancy') {
                throw new PosError('Transfer ini tidak memiliki selisih terbuka.');
            }
            $pdo->prepare("UPDATE transfers SET status = 'received', closed_by = ?, closed_at = ?,
                    receive_note = CONCAT(COALESCE(receive_note, ''), CASE WHEN receive_note IS NULL THEN '' ELSE ' · ' END, ?) WHERE id = ?")
                ->execute([$user['id'], now(), 'Selisih disetujui: ' . mb_substr(trim($note), 0, 180), $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function cancel(array $user, int $id, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new PosError('Tulis alasan pembatalan (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $t = self::lock((int) $user['company_id'], $id);
            if (!in_array($t['status'], ['submitted', 'approved', 'picked'], true)) {
                throw new PosError('Transfer yang sudah dikirim tidak dapat dibatalkan.');
            }
            if (!self::atSource($user, $t) && !((int) $t['requested_by'] === (int) $user['id'] && $t['status'] === 'submitted')) {
                throw new PosError('Pembatalan dilakukan oleh lokasi asal atau pembuat permintaan.');
            }
            self::releasePicks($id, (int) $user['id']);
            $pdo->prepare("UPDATE transfers SET status = 'cancelled', reject_reason = ?, closed_by = ?, closed_at = ? WHERE id = ?")
                ->execute([mb_substr(trim($reason), 0, 255), $user['id'], now(), $id]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }
}
