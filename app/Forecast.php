<?php
declare(strict_types=1);

/**
 * Fase 6: Demand forecasting statistik (tanpa AI), cukup ringan untuk shared hosting.
 *
 * Permintaan harian per varian di satu lokasi diambil dari ledger:
 *   - cabang: penjualan (sales_issue) dikurangi void;
 *   - gudang: pengiriman ke cabang (transfer_out), karena gudang memasok cabang.
 * Model: rata-rata tertimbang (28 hari terakhir 60%, 56 hari sebelumnya 40%) × faktor tren (dibatasi 0,8–1,25)
 *        × indeks hari dalam seminggu (pola akhir pekan) untuk H hari ke depan.
 * Safety stock = 1,65 × simpangan baku harian × √lead time (tingkat layanan ±95%).
 * Titik pesan ulang = permintaan selama lead time + safety stock.
 * Saran = kebutuhan (lead time + periode tinjau) + safety stock − (stok tersedia + barang dalam perjalanan/dipesan),
 *         dibulatkan ke 50 m untuk kain dan 10 pcs untuk barang satuan.
 */
final class Forecast
{
    public const HISTORY_DAYS = 84;
    public const REVIEW_DAYS = 7;
    public const Z = 1.65;

    /** Permintaan harian 84 hari terakhir: [variant_id => [Y-m-d => qty]] dan total per tanggal. */
    private static function history(int $companyId, int $branchId, bool $isStore): array
    {
        $from = date('Y-m-d', clock() - (self::HISTORY_DAYS - 1) * 86400);
        $types = $isStore ? "'sales_issue', 'sales_void'" : "'transfer_out'";
        $stmt = db()->prepare("SELECT variant_id, DATE(created_at) AS d, -SUM(qty) AS q FROM inventory_movements
            WHERE company_id = ? AND branch_id = ? AND type IN ($types) AND created_at >= ? GROUP BY variant_id, d");
        $stmt->execute([$companyId, $branchId, $from . ' 00:00:00']);
        $by = [];
        $total = [];
        foreach ($stmt->fetchAll() as $r) {
            $q = max(0.0, (float) $r['q']);
            $by[(int) $r['variant_id']][$r['d']] = $q;
            $total[$r['d']] = ($total[$r['d']] ?? 0) + $q;
        }
        return [$by, $total, $from];
    }

    /** Indeks hari (0=Minggu..6=Sabtu) dari total permintaan lokasi; 1 = rata-rata. */
    private static function dowIndex(array $total, string $from): array
    {
        $sum = array_fill(0, 7, 0.0);
        $cnt = array_fill(0, 7, 0);
        for ($i = 0; $i < self::HISTORY_DAYS; $i++) {
            $t = strtotime($from) + $i * 86400;
            $w = (int) date('w', $t);
            $sum[$w] += $total[date('Y-m-d', $t)] ?? 0;
            $cnt[$w]++;
        }
        $avg = array_sum($sum) / max(1, array_sum($cnt));
        $idx = [];
        for ($w = 0; $w < 7; $w++) {
            $idx[$w] = $avg > 0 && $cnt[$w] ? max(0.4, min(2.0, ($sum[$w] / $cnt[$w]) / $avg)) : 1.0;
        }
        return $idx;
    }

    /** Lead time (hari): cabang dari gudang ±2 hari; gudang dari rata-rata PO → GRN pertama (default 7). */
    public static function leadTime(int $companyId, bool $isStore): int
    {
        if ($isStore) {
            $stmt = db()->prepare("SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, received_at)) / 24 FROM transfers WHERE company_id = ? AND received_at IS NOT NULL AND created_at >= ?");
            $stmt->execute([$companyId, date('Y-m-d', clock() - 90 * 86400)]);
            return max(1, min(14, (int) ceil((float) ($stmt->fetchColumn() ?: 2))));
        }
        $stmt = db()->prepare("SELECT AVG(DATEDIFF((SELECT MIN(g.created_at) FROM goods_receipts g WHERE g.po_id = po.id), po.order_date))
            FROM purchase_orders po WHERE po.company_id = ? AND po.order_date >= ? AND EXISTS (SELECT 1 FROM goods_receipts g WHERE g.po_id = po.id)");
        $stmt->execute([$companyId, date('Y-m-d', clock() - 120 * 86400)]);
        return max(1, min(60, (int) ceil((float) ($stmt->fetchColumn() ?: 7))));
    }

    /** Barang yang sedang datang ke lokasi: transfer masuk yang belum diterima, dan (gudang) sisa PO terbuka. */
    private static function incoming(int $companyId, int $branchId, bool $isStore): array
    {
        $stmt = db()->prepare("SELECT tl.variant_id, SUM(CASE WHEN t.status = 'dispatched' OR t.status = 'picked' THEN tl.sent_qty ELSE tl.requested_qty END)
            FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id WHERE t.company_id = ? AND t.to_branch_id = ? AND t.status IN ('submitted', 'approved', 'picked', 'dispatched')
            GROUP BY tl.variant_id");
        $stmt->execute([$companyId, $branchId]);
        $in = array_map('floatval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
        if (!$isStore) {
            $stmt = db()->prepare("SELECT l.variant_id, SUM(GREATEST(l.qty - l.received_qty, 0)) FROM purchase_order_lines l JOIN purchase_orders po ON po.id = l.po_id
                WHERE po.company_id = ? AND po.branch_id = ? AND po.status IN ('pending_approval', 'approved', 'partial') GROUP BY l.variant_id");
            $stmt->execute([$companyId, $branchId]);
            foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $vid => $q) {
                $in[(int) $vid] = ($in[(int) $vid] ?? 0) + (float) $q;
            }
            // PR yang sudah diajukan/disetujui tetapi belum jadi PO juga dihitung agar saran tidak dobel.
            $stmt = db()->prepare("SELECT l.variant_id, SUM(l.qty) FROM purchase_request_lines l JOIN purchase_requests pr ON pr.id = l.pr_id
                WHERE pr.company_id = ? AND pr.branch_id = ? AND pr.status IN ('submitted', 'approved') GROUP BY l.variant_id");
            $stmt->execute([$companyId, $branchId]);
            foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $vid => $q) {
                $in[(int) $vid] = ($in[(int) $vid] ?? 0) + (float) $q;
            }
        }
        return $in;
    }

    /**
     * Proyeksi dan saran isi ulang untuk satu lokasi.
     * @return array{rows: list<array>, lead: int, horizon: int, daily: array<string,float>, projection: array<string,float>, is_store: bool}
     */
    public static function forBranch(int $companyId, array $branch, int $horizon = 14): array
    {
        $branchId = (int) $branch['id'];
        $isStore = Company::kind($branch['type']) === 'store';
        [$by, $total, $from] = self::history($companyId, $branchId, $isStore);
        $dow = self::dowIndex($total, $from);
        $lead = self::leadTime($companyId, $isStore);
        $incoming = self::incoming($companyId, $branchId, $isStore);
        $stock = Stock::overview($companyId, [$branchId], [])['rows'];
        $now = clock();
        $today = strtotime(date('Y-m-d', $now));
        $rows = [];
        $projection = [];
        foreach ($stock as $v) {
            $id = (int) $v['id'];
            $series = [];
            for ($i = 0; $i < self::HISTORY_DAYS; $i++) {
                $series[] = $by[$id][date('Y-m-d', strtotime($from) + $i * 86400)] ?? 0.0;
            }
            $recent = array_slice($series, -28);
            $older = array_slice($series, 0, 56);
            $avgRecent = array_sum($recent) / 28;
            $avgOlder = array_sum($older) / 56;
            $base = 0.6 * $avgRecent + 0.4 * $avgOlder;
            $trend = $avgOlder > 0 ? max(0.8, min(1.25, $avgRecent / $avgOlder)) : 1.0;
            $rate = $base * $trend;
            $mean = $avgRecent;
            $sd = sqrt(array_sum(array_map(fn ($x) => ($x - $mean) ** 2, $recent)) / 27);
            $need = function (int $days) use ($rate, $dow, $today): float {
                $s = 0.0;
                for ($d = 1; $d <= $days; $d++) {
                    $s += $rate * $dow[(int) date('w', $today + $d * 86400)];
                }
                return $s;
            };
            for ($d = 1; $d <= $horizon; $d++) {
                $key = date('Y-m-d', $today + $d * 86400);
                $projection[$key] = ($projection[$key] ?? 0) + $rate * $dow[(int) date('w', $today + $d * 86400)] * (float) $v['price'];
            }
            $isLen = $v['sell_mode'] === 'length';
            $available = (float) $v['available'];
            $inbound = $incoming[$id] ?? 0.0;
            $safety = self::Z * $sd * sqrt($lead);
            $rop = $need($lead) + $safety;
            $target = $need($lead + self::REVIEW_DAYS) + $safety;
            $gap = $target - ($available + $inbound);
            $step = $isLen ? 50 : 10;
            $suggest = $gap > 0 && $rate > 0 ? (int) (ceil($gap / $step) * $step) : 0;
            $cover = $rate > 0 ? (int) floor($available / $rate) : null;
            if ($rate <= 0 && Num::isZero((string) $available) && !$inbound) {
                continue;
            }
            $status = $rate <= 0 ? 'idle' : ($available + $inbound < $rop ? 'order' : ($cover !== null && $cover > 90 ? 'excess' : 'ok'));
            $rows[] = ['id' => $id, 'sku' => $v['sku'], 'label' => variant_label($v), 'color_hex' => $v['color_hex'], 'sell_mode' => $v['sell_mode'],
                'daily' => $rate, 'trend' => $trend, 'forecast' => $need($horizon), 'safety' => $safety, 'rop' => $rop, 'available' => $available,
                'incoming' => $inbound, 'cover' => $cover, 'suggest' => $suggest, 'status' => $status,
                'spark' => array_slice($series, -28)];
        }
        $order = ['order' => 0, 'ok' => 1, 'excess' => 2, 'idle' => 3];
        usort($rows, fn ($a, $b) => [$order[$a['status']], $a['cover'] ?? PHP_INT_MAX] <=> [$order[$b['status']], $b['cover'] ?? PHP_INT_MAX]);
        // Riwayat nilai permintaan harian (rupiah harga jual) untuk grafik.
        $daily = [];
        $prices = [];
        foreach ($stock as $v) {
            $prices[(int) $v['id']] = (float) $v['price'];
        }
        for ($i = 0; $i < self::HISTORY_DAYS; $i++) {
            $d = date('Y-m-d', strtotime($from) + $i * 86400);
            $daily[$d] = 0.0;
            foreach ($by as $vid => $days) {
                $daily[$d] += ($days[$d] ?? 0) * ($prices[$vid] ?? 0);
            }
        }
        return ['rows' => $rows, 'lead' => $lead, 'horizon' => $horizon, 'daily' => array_slice($daily, -42, null, true), 'projection' => $projection, 'is_store' => $isStore];
    }

    public const AUTO_NOTE = 'Saran otomatis mingguan (Demand Forecast)';

    /**
     * Cron: setiap minggu (hari auto_pr_weekday) buat Purchase Request per gudang dari saran forecast berstatus "perlu pesan".
     * Tidak dibuat bila gudang itu sudah punya PR otomatis yang masih menunggu persetujuan. PR tetap melewati persetujuan HO.
     * @return int jumlah PR dibuat
     */
    public static function autoRequests(int $companyId, bool $force = false): int
    {
        if (Settings::get($companyId, 'auto_pr_enabled') !== '1' || (!$force && (int) date('N', clock()) !== (int) Settings::get($companyId, 'auto_pr_weekday'))) {
            return 0;
        }
        $stmt = db()->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.company_id = ? AND u.is_active = 1 AND r.code = 'ho_admin' ORDER BY u.id LIMIT 1");
        $stmt->execute([$companyId]);
        $hoId = (int) $stmt->fetchColumn();
        if (!$hoId) {
            return 0;
        }
        $user = Auth::profile($hoId);
        $stmt = db()->prepare("SELECT * FROM branches WHERE company_id = ? AND type <> 'branch' AND is_active = 1");
        $stmt->execute([$companyId]);
        $n = 0;
        foreach ($stmt->fetchAll() as $wh) {
            $open = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE branch_id = ? AND status = 'submitted' AND note = ?");
            $open->execute([$wh['id'], self::AUTO_NOTE]);
            if ((int) $open->fetchColumn() > 0) {
                continue;
            }
            $lines = [];
            foreach (self::forBranch($companyId, $wh, 14)['rows'] as $r) {
                if ($r['status'] === 'order' && $r['suggest'] > 0) {
                    $lines[] = ['variant_id' => $r['id'], 'qty' => (string) $r['suggest'], 'note' => 'Saran forecast'];
                }
            }
            if (!$lines) {
                continue;
            }
            $id = Purchasing::createPr($user, $wh, array_slice($lines, 0, 100), date('Y-m-d', clock() + 7 * 86400), self::AUTO_NOTE);
            Notifications::notify($companyId, Notifications::hoApprovers($companyId), 'approval', "PR otomatis {$wh['name']}: " . count($lines) . ' barang perlu dipesan',
                'Dibuat dari saran Demand Forecast; periksa dan setujui.', "/app/purchasing/requests/$id", "auto-pr:$id");
            $n++;
        }
        return $n;
    }
}
