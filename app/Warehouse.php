<?php
declare(strict_types=1);

/**
 * Fase 6: Advanced warehouse management.
 * - Master lokasi rak (bin) per gudang dengan zona dan kapasitas; putaway hanya ke rak terdaftar bila master diisi.
 * - Klasifikasi ABC (nilai penjualan 90 hari seluruh perusahaan) dan jadwal cycle count per kelas.
 * - Wave picking: satu daftar ambil untuk beberapa transfer sekaligus, urut lokasi rak, dan picking FIFO otomatis.
 */
final class Warehouse
{
    public const ABC_SHARE = ['A' => 80, 'B' => 95];   // batas kumulatif nilai penjualan (%)
    public const ABC_LABELS = ['A' => ['Kelas A', 'ok'], 'B' => ['Kelas B', 'info'], 'C' => ['Kelas C', 'off']];

    // ================================================================== Bin
    /** Rak terdaftar beserta isinya, plus lokasi yang dipakai roll tetapi belum terdaftar. */
    public static function bins(int $companyId, int $branchId): array
    {
        $stmt = db()->prepare('SELECT * FROM warehouse_bins WHERE company_id = ? AND branch_id = ? ORDER BY zone, code');
        $stmt->execute([$companyId, $branchId]);
        $bins = [];
        foreach ($stmt->fetchAll() as $b) {
            $bins[strtoupper($b['code'])] = $b + ['rolls' => 0, 'meters' => '0', 'registered' => true];
        }
        $stmt = db()->prepare("SELECT UPPER(bin_location) AS code, COUNT(*) AS n, SUM(remaining_length) AS len FROM rolls
            WHERE branch_id = ? AND bin_location IS NOT NULL AND status NOT IN ('empty', 'lost', 'in_transit') GROUP BY UPPER(bin_location)");
        $stmt->execute([$branchId]);
        foreach ($stmt->fetchAll() as $r) {
            if (!isset($bins[$r['code']])) {
                $bins[$r['code']] = ['id' => null, 'code' => $r['code'], 'zone' => null, 'capacity_rolls' => null, 'is_active' => 1, 'note' => null, 'registered' => false];
            }
            $bins[$r['code']]['rolls'] = (int) $r['n'];
            $bins[$r['code']]['meters'] = (string) $r['len'];
        }
        return $bins;
    }

    public static function hasRegistry(int $branchId): bool
    {
        $stmt = db()->prepare('SELECT 1 FROM warehouse_bins WHERE branch_id = ? LIMIT 1');
        $stmt->execute([$branchId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Validasi tujuan putaway. Tanpa master rak semua kode diterima (kompatibel dengan cara lama).
     * @throws PosError
     */
    public static function checkBin(int $branchId, string $code): void
    {
        if (!self::hasRegistry($branchId)) {
            return;
        }
        $stmt = db()->prepare('SELECT * FROM warehouse_bins WHERE branch_id = ? AND code = ?');
        $stmt->execute([$branchId, $code]);
        $bin = $stmt->fetch();
        if (!$bin || !$bin['is_active']) {
            throw new PosError("Lokasi $code tidak terdaftar atau nonaktif di Bin Locations gudang ini.");
        }
        if ($bin['capacity_rolls'] !== null) {
            $stmt = db()->prepare("SELECT COUNT(*) FROM rolls WHERE branch_id = ? AND UPPER(bin_location) = ? AND status NOT IN ('empty', 'lost', 'in_transit')");
            $stmt->execute([$branchId, $code]);
            if ((int) $stmt->fetchColumn() >= (int) $bin['capacity_rolls']) {
                throw new PosError("Rak $code sudah penuh ({$bin['capacity_rolls']} roll). Pilih rak lain.");
            }
        }
    }

    /** Buat rak dari pola: zona + baris rak 1..N + tingkat 1..M, misalnya A-01-1 s/d A-05-3. @return int jumlah rak baru */
    public static function generateBins(int $companyId, int $branchId, string $zone, int $racks, int $levels, ?int $capacity): int
    {
        $zone = strtoupper(trim($zone));
        if (!preg_match('/^[A-Z0-9]{1,6}$/D', $zone)) {
            throw new PosError('Kode zona 1–6 huruf atau angka, misalnya A.');
        }
        if ($racks < 1 || $racks > 99 || $levels < 1 || $levels > 9) {
            throw new PosError('Jumlah rak 1–99 dan tingkat 1–9.');
        }
        if ($capacity !== null && ($capacity < 1 || $capacity > 9999)) {
            throw new PosError('Kapasitas 1–9999 roll, atau kosongkan.');
        }
        $ins = db()->prepare('INSERT IGNORE INTO warehouse_bins (company_id, branch_id, code, zone, capacity_rolls, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?)');
        $n = 0;
        for ($r = 1; $r <= $racks; $r++) {
            for ($l = 1; $l <= $levels; $l++) {
                $ins->execute([$companyId, $branchId, sprintf('%s-%02d-%d', $zone, $r, $l), $zone, $capacity, now(), now()]);
                $n += $ins->rowCount();
            }
        }
        return $n;
    }

    public static function saveBin(int $companyId, int $branchId, string $code, string $zone, string $capacity, string $note): void
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9][A-Z0-9.\/-]{0,39}$/D', $code)) {
            throw new PosError('Kode rak 1–40 karakter: huruf, angka, titik, garis miring, atau tanda hubung.');
        }
        $cap = trim($capacity) === '' ? null : (int) $capacity;
        if ($cap !== null && ($cap < 1 || $cap > 9999 || !ctype_digit(trim($capacity)))) {
            throw new PosError('Kapasitas 1–9999 roll, atau kosongkan.');
        }
        db()->prepare('INSERT INTO warehouse_bins (company_id, branch_id, code, zone, capacity_rolls, is_active, note, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)
            ON DUPLICATE KEY UPDATE zone = VALUES(zone), capacity_rolls = VALUES(capacity_rolls), note = VALUES(note), is_active = 1, updated_at = VALUES(updated_at)')
            ->execute([$companyId, $branchId, $code, strtoupper(trim($zone)) ?: null, $cap, mb_substr(trim($note), 0, 160) ?: null, now(), now()]);
    }

    // ================================================================== ABC & cycle count
    /** @return array<int,string> variant_id => 'A'|'B'|'C' dari nilai penjualan bersih 90 hari (seluruh perusahaan). */
    public static function abc(int $companyId): array
    {
        $stmt = db()->prepare("SELECT v.id, COALESCE(x.net, 0) AS net FROM product_variants v
            LEFT JOIN (SELECT l.variant_id, SUM(l.line_total * s.total / NULLIF(s.subtotal, 0)) AS net FROM sale_lines l JOIN sales s ON s.id = l.sale_id
                WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? GROUP BY l.variant_id) x ON x.variant_id = v.id
            WHERE v.company_id = ? AND v.is_active = 1 ORDER BY net DESC, v.id");
        $stmt->execute([$companyId, date('Y-m-d H:i:s', clock() - 90 * 86400), $companyId]);
        $rows = $stmt->fetchAll();
        $total = array_sum(array_map(fn ($r) => (float) $r['net'], $rows));
        $out = [];
        $cum = 0.0;
        foreach ($rows as $r) {
            $net = (float) $r['net'];
            if ($net <= 0 || $total <= 0) {
                $out[(int) $r['id']] = 'C';
                continue;
            }
            // Kelas ditentukan oleh posisi kumulatif sebelum barang ini masuk.
            $pct = $cum / $total * 100;
            $out[(int) $r['id']] = $pct < self::ABC_SHARE['A'] ? 'A' : ($pct < self::ABC_SHARE['B'] ? 'B' : 'C');
            $cum += $net;
        }
        return $out;
    }

    /**
     * Jadwal cycle count di satu lokasi: kelas ABC, hitung terakhir (opname diposting), dan jatuh tempo.
     * @return list<array>
     */
    public static function cycleSchedule(int $companyId, int $branchId): array
    {
        $abc = self::abc($companyId);
        $days = ['A' => Settings::int($companyId, 'cycle_days_a') ?: 30, 'B' => Settings::int($companyId, 'cycle_days_b') ?: 60, 'C' => Settings::int($companyId, 'cycle_days_c') ?: 90];
        $stmt = db()->prepare("SELECT l.variant_id, MAX(o.posted_at) FROM stock_opname_lines l JOIN stock_opnames o ON o.id = l.opname_id
            WHERE o.branch_id = ? AND o.status = 'posted' AND l.counted_qty IS NOT NULL GROUP BY l.variant_id");
        $stmt->execute([$branchId]);
        $last = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        // Barang yang sedang dihitung di opname terbuka tidak dijadwalkan lagi.
        $stmt = db()->prepare("SELECT DISTINCT l.variant_id FROM stock_opname_lines l JOIN stock_opnames o ON o.id = l.opname_id WHERE o.branch_id = ? AND o.status IN ('counting', 'submitted')");
        $stmt->execute([$branchId]);
        $open = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        $stock = Stock::overview($companyId, [$branchId], [])['rows'];
        $now = clock();
        $out = [];
        foreach ($stock as $r) {
            $id = (int) $r['id'];
            if (Num::isZero($r['on_hand'])) {
                continue;
            }
            $class = $abc[$id] ?? 'C';
            $lastAt = $last[$id] ?? null;
            $dueAt = $lastAt ? strtotime($lastAt) + $days[$class] * 86400 : $now;
            $out[] = $r + ['class' => $class, 'interval' => $days[$class], 'last_count' => $lastAt, 'due_at' => date('Y-m-d', $dueAt),
                'overdue' => $lastAt ? max(0, (int) floor(($now - $dueAt) / 86400)) : null, 'due' => $dueAt <= $now && !isset($open[$id]), 'in_progress' => isset($open[$id])];
        }
        usort($out, fn ($a, $b) => [!$a['due'], $a['class'], $a['due_at']] <=> [!$b['due'], $b['class'], $b['due_at']]);
        return $out;
    }

    // ================================================================== Wave picking
    /** Transfer yang sudah disetujui dan siap di-picking dari gudang ini. */
    public static function pickable(int $companyId, int $branchId): array
    {
        $stmt = db()->prepare("SELECT t.id, t.transfer_no, t.created_at, t.status, tb.code AS to_code, tb.name AS to_name,
                (SELECT COUNT(*) FROM transfer_lines l WHERE l.transfer_id = t.id) AS line_count
            FROM transfers t JOIN branches tb ON tb.id = t.to_branch_id WHERE t.company_id = ? AND t.from_branch_id = ? AND t.status = 'approved' ORDER BY t.created_at");
        $stmt->execute([$companyId, $branchId]);
        return $stmt->fetchAll();
    }

    /**
     * Daftar ambil gabungan: roll FIFO per baris transfer (roll tidak dipakai dua kali dalam satu wave),
     * diurutkan per lokasi rak agar petugas berjalan satu kali.
     * @return array{picks: list<array>, plan: array<int, array{rolls: array, pcs: array}>, short: list<string>}
     */
    public static function wave(int $companyId, int $branchId, array $transferIds): array
    {
        $picks = [];
        $plan = [];
        $short = [];
        $taken = [];
        $pcsTaken = [];
        foreach ($transferIds as $tid) {
            $t = Transfer::find($companyId, (int) $tid, [$branchId]);
            if (!$t || $t['status'] !== 'approved' || (int) $t['from_branch_id'] !== $branchId) {
                continue;
            }
            $plan[(int) $tid] = ['rolls' => [], 'pcs' => [], 'cuts' => []];
            foreach ($t['lines'] as $l) {
                $lineId = (int) $l['id'];
                if ($l['sell_mode'] === 'length') {
                    $sum = '0';
                    foreach (Transfer::pickableRolls($companyId, $branchId, (int) $l['variant_id'], (int) $tid) as $r) {
                        if (bccomp($sum, $l['requested_qty'], 3) >= 0) {
                            break;
                        }
                        if (isset($taken[(int) $r['id']])) {
                            continue;
                        }
                        $taken[(int) $r['id']] = true;
                        $plan[(int) $tid]['rolls'][$lineId][] = (int) $r['id'];
                        // Roll terakhir dipotong agar kiriman pas dengan permintaan.
                        $need = bcsub($l['requested_qty'], $sum, 3);
                        $take = bccomp($r['remaining_length'], $need, 3) > 0 ? $need : $r['remaining_length'];
                        if (bccomp($take, $r['remaining_length'], 3) < 0) {
                            $plan[(int) $tid]['cuts'][$lineId][(int) $r['id']] = $take;
                        }
                        $sum = bcadd($sum, $take, 3);
                        $picks[] = ['bin' => $r['bin_location'] ?: 'Area penerimaan', 'roll' => $r['roll_code'], 'batch' => $r['batch'], 'item' => variant_label($l), 'sku' => $l['sku'],
                            'qty' => Num::length($take) . ' m' . (bccomp($take, $r['remaining_length'], 3) < 0 ? ' (potong dari ' . Num::length($r['remaining_length']) . ')' : ''),
                            'transfer' => $t['transfer_no'], 'to' => $t['to_code'], 'received_at' => $r['received_at']];
                    }
                    if (bccomp($sum, '0', 3) === 0) {
                        $short[] = "{$t['transfer_no']}: {$l['sku']} tidak ada roll tersedia";
                    }
                } else {
                    $avail = (int) floor((float) Transfer::pickablePcs($branchId, (int) $l['variant_id'], (int) $tid)) - ($pcsTaken[(int) $l['variant_id']] ?? 0);
                    $qty = max(0, min((int) $l['requested_qty'], $avail));
                    $pcsTaken[(int) $l['variant_id']] = ($pcsTaken[(int) $l['variant_id']] ?? 0) + $qty;
                    $plan[(int) $tid]['pcs'][$lineId] = (string) $qty;
                    if ($qty < (int) $l['requested_qty']) {
                        $short[] = "{$t['transfer_no']}: {$l['sku']} hanya $qty dari " . Num::format($l['requested_qty']) . ' pcs';
                    }
                    if ($qty > 0) {
                        $picks[] = ['bin' => 'Rak aksesori', 'roll' => null, 'batch' => null, 'item' => variant_label($l), 'sku' => $l['sku'],
                            'qty' => Num::format($qty) . ' pcs', 'transfer' => $t['transfer_no'], 'to' => $t['to_code'], 'received_at' => null];
                    }
                }
            }
        }
        usort($picks, fn ($a, $b) => [$a['bin'], $a['sku'], $a['received_at']] <=> [$b['bin'], $b['sku'], $b['received_at']]);
        return ['picks' => $picks, 'plan' => $plan, 'short' => $short];
    }

    /** Terapkan rencana wave: picking setiap transfer sesuai roll FIFO yang dipilih. @return int transfer yang berhasil */
    public static function confirmWave(array $user, int $branchId, array $transferIds, array &$errors): int
    {
        $wave = self::wave((int) $user['company_id'], $branchId, $transferIds);
        $ok = 0;
        foreach ($wave['plan'] as $tid => $p) {
            try {
                Transfer::pick($user, $tid, $p['rolls'], $p['pcs'], $p['cuts']);
                Audit::log('transfers.pick', (int) $user['company_id'], (int) $user['id'], 'transfer', (string) $tid, ['wave' => true]);
                $ok++;
            } catch (PosError $ex) {
                $errors[] = $ex->getMessage();
            }
        }
        return $ok;
    }
}
