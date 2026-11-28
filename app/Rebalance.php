<?php
declare(strict_types=1);

/**
 * Penyeimbangan stok antarcabang: saran transfer dari cabang yang kelebihan ke cabang yang hampir kehabisan,
 * berdasarkan laju jual 30 hari per cabang+varian (warna/motif).
 *
 *   laju      = terjual 30 hari / 30 (meter atau pcs per hari)
 *   cakupan   = stok bebas (dikurangi reservasi) / laju, dalam hari
 *   kurang    = laju > 0 dan cakupan < rebalance_min_days → butuh sampai rebalance_target_days (dikurangi barang yang sudah menuju cabang)
 *   lebih     = cakupan > rebalance_over_days, atau tidak terjual 30 hari → boleh dilepas di atas rebalance_target_days
 * Kain dibulatkan ke 0,5 m (minimal 5 m), pcs ke bilangan bulat (minimal 1).
 */
final class Rebalance
{
    public const DAYS = 30;

    public static function params(int $companyId): array
    {
        $g = fn (string $k, int $d) => max(1, (int) (Settings::get($companyId, $k) ?: $d));
        return ['min' => $g('rebalance_min_days', 7), 'target' => $g('rebalance_target_days', 21), 'over' => $g('rebalance_over_days', 60)];
    }

    /** @return list<array{from:int, to:int, variant_id:int, qty:float, uom:string, sku:string, name:string, from_cover:?float, to_cover:float, rate_to:float}> */
    public static function suggestions(int $companyId): array
    {
        $p = self::params($companyId);
        $q = function (string $sql, array $args): array {
            $s = db()->prepare($sql);
            $s->execute($args);
            return $s->fetchAll();
        };
        $stores = array_column($q("SELECT id, code, name FROM branches WHERE company_id = ? AND type = 'branch' AND is_active = 1", [$companyId]), null, 'id');
        if (count($stores) < 2) {
            return [];
        }
        [$in, $ids] = Reports::in(array_keys($stores));
        $since = date('Y-m-d H:i:s', clock() - self::DAYS * 86400);
        $sold = [];
        foreach ($q("SELECT branch_id, variant_id, -SUM(qty) AS q FROM inventory_movements WHERE branch_id IN ($in) AND type = 'sales_issue' AND created_at >= ? GROUP BY branch_id, variant_id",
            array_merge($ids, [$since])) as $r) {
            $sold[(int) $r['variant_id']][(int) $r['branch_id']] = max(0.0, (float) $r['q']);
        }
        $stock = [];
        foreach ($q("SELECT branch_id, variant_id, SUM(remaining_length) AS q FROM rolls WHERE branch_id IN ($in) AND status IN ('available', 'partial') GROUP BY branch_id, variant_id", $ids) as $r) {
            $stock[(int) $r['variant_id']][(int) $r['branch_id']] = (float) $r['q'];
        }
        foreach ($q("SELECT branch_id, variant_id, qty AS q FROM inventory_balances WHERE branch_id IN ($in) AND qty > 0", $ids) as $r) {
            $stock[(int) $r['variant_id']][(int) $r['branch_id']] = (float) $r['q'];
        }
        foreach ($q("SELECT branch_id, variant_id, SUM(qty) AS q FROM stock_reservations WHERE branch_id IN ($in) GROUP BY branch_id, variant_id", $ids) as $r) {
            $v = (int) $r['variant_id'];
            $b = (int) $r['branch_id'];
            $stock[$v][$b] = ($stock[$v][$b] ?? 0.0) - (float) $r['q'];
        }
        // Barang yang sudah diminta/dalam perjalanan ke cabang: dihitung sebagai stok tujuan, dan stok asal yang sudah dijanjikan dikurangi.
        $incoming = [];
        foreach ($q("SELECT t.from_branch_id, t.to_branch_id, l.variant_id, l.requested_qty, l.sent_qty, t.status FROM transfers t JOIN transfer_lines l ON l.transfer_id = t.id
            WHERE t.company_id = ? AND t.status IN ('submitted', 'approved', 'picked', 'dispatched')", [$companyId]) as $r) {
            $v = (int) $r['variant_id'];
            $qty = (float) ($r['status'] === 'dispatched' ? $r['sent_qty'] : $r['requested_qty']);
            $incoming[$v][(int) $r['to_branch_id']] = ($incoming[$v][(int) $r['to_branch_id']] ?? 0.0) + $qty;
            if ($r['status'] !== 'dispatched' && isset($stores[(int) $r['from_branch_id']])) {
                $stock[$v][(int) $r['from_branch_id']] = ($stock[$v][(int) $r['from_branch_id']] ?? 0.0) - $qty;
            }
        }
        $variantIds = array_keys($sold);
        if (!$variantIds) {
            return [];
        }
        [$vin, $vids] = Reports::in($variantIds);
        $meta = array_column($q("SELECT v.id, v.sku, p.name, v.color_name, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id
            WHERE v.id IN ($vin) AND v.is_active = 1 AND p.is_active = 1 AND p.sell_mode <> 'service'", $vids), null, 'id');

        $out = [];
        foreach ($meta as $vid => $m) {
            $len = $m['sell_mode'] === 'length';
            $round = fn (float $x) => $len ? floor($x * 2) / 2 : floor($x);
            $minMove = $len ? 5.0 : 1.0;
            $need = [];
            $give = [];
            foreach ($stores as $bid => $_) {
                $rate = ($sold[$vid][$bid] ?? 0.0) / self::DAYS;
                $have = max(0.0, $stock[$vid][$bid] ?? 0.0);
                $inc = $incoming[$vid][$bid] ?? 0.0;
                $cover = $rate > 0 ? ($have + $inc) / $rate : null;
                if ($rate > 0 && $cover < $p['min']) {
                    $n = $round($p['target'] * $rate - $have - $inc);
                    if ($n >= $minMove) {
                        $need[$bid] = [$n, $cover, $rate];
                    }
                } elseif ($have > 0 && ($cover === null || $cover > $p['over'])) {
                    $g = $round($have - $p['target'] * $rate);
                    if ($g >= $minMove) {
                        $give[$bid] = [$g, $cover];
                    }
                }
            }
            if (!$need || !$give) {
                continue;
            }
            uasort($need, fn ($a, $b) => $a[1] <=> $b[1]);   // paling mendesak dulu
            uasort($give, fn ($a, $b) => $b[0] <=> $a[0]);   // kelebihan terbesar dulu
            foreach ($need as $to => [$n, $cover, $rate]) {
                foreach ($give as $from => &$g) {
                    if ($n < $minMove || $g[0] < $minMove) {
                        continue;
                    }
                    $qty = min($n, $g[0]);
                    $out[] = ['from' => $from, 'to' => $to, 'variant_id' => $vid, 'qty' => $qty, 'uom' => $len ? 'm' : 'pcs', 'sku' => $m['sku'],
                        'name' => trim($m['name'] . ' ' . ($m['color_name'] ?? '')), 'from_cover' => $g[1] === null ? null : round($g[1]), 'to_cover' => round($cover, 1), 'rate_to' => round($rate, 2)];
                    $n -= $qty;
                    $g[0] -= $qty;
                }
                unset($g);
            }
        }
        usort($out, fn ($a, $b) => [$a['from'], $a['to'], $a['to_cover']] <=> [$b['from'], $b['to'], $b['to_cover']]);
        return $out;
    }

    /** Buat permintaan transfer dari saran terpilih ("from-to-variant" => qty); satu transfer per pasangan lokasi. */
    public static function create(array $user, array $picked): array
    {
        $companyId = (int) $user['company_id'];
        $valid = [];
        foreach (self::suggestions($companyId) as $s) {
            $valid[$s['from'] . '-' . $s['to'] . '-' . $s['variant_id']] = $s;
        }
        $groups = [];
        foreach ($picked as $key => $qty) {
            if (!isset($valid[$key])) {
                continue;
            }
            $s = $valid[$key];
            $q = (float) str_replace(',', '.', (string) $qty);
            if ($q <= 0 || $q > $s['qty'] + 1e-9) {
                throw new PosError("Jumlah {$s['sku']} harus 0–" . Num::format((string) $s['qty']) . " {$s['uom']}.");
            }
            $groups[$s['from'] . '-' . $s['to']][] = ['variant_id' => $s['variant_id'], 'qty' => (string) $q];
        }
        if (!$groups) {
            throw new PosError('Pilih minimal satu saran.');
        }
        $made = [];
        foreach ($groups as $pair => $lines) {
            [$from, $to] = array_map('intval', explode('-', $pair));
            $id = Transfer::create($user, $from, $to, $lines, 'Penyeimbangan stok (saran otomatis)');
            Audit::log('transfers.created', $companyId, (int) $user['id'], 'transfer', (string) $id, ['source' => 'rebalance', 'lines' => count($lines)]);
            $made[] = $id;
        }
        return $made;
    }

    /** Ringkasan mingguan ke HO bila ada saran (dipanggil cron). */
    public static function notify(int $companyId): int
    {
        $s = self::suggestions($companyId);
        if (!$s) {
            return 0;
        }
        return Notifications::notify($companyId, Notifications::hoApprovers($companyId), 'stock', count($s) . ' saran penyeimbangan stok antarcabang',
            'Pindahkan stok yang tidak laku ke cabang yang hampir habis.', '/app/inventory/rebalance', 'rebalance:' . date('o-W', clock()));
    }
}
