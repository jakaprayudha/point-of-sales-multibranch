<?php
declare(strict_types=1);

/**
 * Kain sisa (remnant): roll yang sisanya ≤ remnant_max_length meter. Menjual seluruh sisa satu roll di POS
 * mendapat harga kain sisa (diskon remnant_discount_pct %). Laporan susut potong: penjualan vs koreksi/write-off roll.
 */
final class Remnants
{
    public static function config(int $companyId): array
    {
        return ['max' => (string) Settings::get($companyId, 'remnant_max_length'), 'pct' => (string) Settings::get($companyId, 'remnant_discount_pct')];
    }

    public static function enabled(int $companyId): bool
    {
        $c = self::config($companyId);
        return bccomp($c['max'], '0', 3) > 0 && bccomp($c['pct'], '0', 2) > 0;
    }

    public static function saveConfig(int $companyId, array $in, int $userId): array
    {
        $max = Num::parse(trim((string) ($in['remnant_max_length'] ?? '')), 3);
        $pct = Num::parse(trim((string) ($in['remnant_discount_pct'] ?? '')), 2);
        if ($max === null || bccomp($max, '20', 3) > 0) {
            throw new PosError('Batas kain sisa 0–20 meter (0 = nonaktif).');
        }
        if ($pct === null || bccomp($pct, '90', 2) > 0) {
            throw new PosError('Diskon kain sisa 0–90%.');
        }
        return Settings::save($companyId, ['remnant_max_length' => rtrim(rtrim($max, '0'), '.') ?: '0', 'remnant_discount_pct' => rtrim(rtrim($pct, '0'), '.') ?: '0'], $userId);
    }

    public static function isRemnant(int $companyId, string $remaining): bool
    {
        $c = self::config($companyId);
        return self::enabled($companyId) && bccomp($remaining, '0', 3) > 0 && bccomp($remaining, $c['max'], 3) <= 0;
    }

    /** Harga per meter kain sisa. */
    public static function price(int $companyId, string $price): string
    {
        return Num::round(bcdiv(bcmul($price, bcsub('100', self::config($companyId)['pct'], 2), 6), '100', 6), 0);
    }

    /** Daftar kain sisa di lokasi. */
    public static function list(int $companyId, array $branchIds): array
    {
        if (!self::enabled($companyId)) {
            return [];
        }
        [$in, $ids] = Reports::in($branchIds);
        $stmt = db()->prepare("SELECT r.id, r.roll_code, r.remaining_length, r.initial_length, r.bin_location, r.updated_at, b.code AS branch_code, v.sku, v.price, v.color_name,
                p.name AS product_name FROM rolls r JOIN branches b ON b.id = r.branch_id JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id
            WHERE r.company_id = ? AND r.branch_id IN ($in) AND r.status IN ('available', 'partial') AND r.remaining_length > 0 AND r.remaining_length <= ?
            ORDER BY b.code, p.name, r.remaining_length DESC LIMIT 500");
        $stmt->execute(array_merge([$companyId], $ids, [self::config($companyId)['max']]));
        return array_map(fn ($r) => $r + ['value' => Num::round(bcmul($r['remaining_length'], $r['price'], 4), 0),
            'remnant_value' => Num::round(bcmul($r['remaining_length'], self::price($companyId, $r['price']), 4), 0)], $stmt->fetchAll());
    }

    /** Susut potong per produk: panjang terjual vs berkurang karena koreksi/opname/write-off/rusak pada roll. */
    public static function shrinkage(int $companyId, array $branchIds, string $from, string $to): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $stmt = db()->prepare("SELECT p.id, p.name, p.code,
                -SUM(CASE WHEN m.type IN ('sales_issue', 'sales_void', 'sales_return') THEN m.qty ELSE 0 END) AS sold,
                -SUM(CASE WHEN m.type IN ('adjustment', 'opname_adjustment', 'write_off') AND m.qty < 0 THEN m.qty ELSE 0 END) AS shrink
            FROM inventory_movements m JOIN product_variants v ON v.id = m.variant_id JOIN products p ON p.id = v.product_id
            WHERE m.company_id = ? AND m.branch_id IN ($in) AND m.roll_id IS NOT NULL AND m.created_at >= ? AND m.created_at < ?
            GROUP BY p.id, p.name, p.code HAVING sold > 0 OR shrink > 0 ORDER BY shrink DESC, sold DESC LIMIT 100");
        $stmt->execute(array_merge([$companyId], $ids, [$from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00']));
        return array_map(fn ($r) => $r + ['pct' => (float) $r['sold'] + (float) $r['shrink'] > 0 ? round(100 * (float) $r['shrink'] / ((float) $r['sold'] + (float) $r['shrink']), 2) : 0.0],
            $stmt->fetchAll());
    }
}
