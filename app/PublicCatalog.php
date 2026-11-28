<?php
declare(strict_types=1);

/**
 * Katalog publik untuk pelanggan grosir: /katalog/{kode perusahaan}. Hanya produk aktif, ketersediaan per cabang
 * (Tersedia/Terbatas/Habis, atau jumlah bila diizinkan), harga opsional, dan tombol pesan via WhatsApp.
 * Pengaturan: catalog_enabled, catalog_show_prices, catalog_show_stock (level|qty|none), catalog_whatsapp, catalog_indexable.
 */
final class PublicCatalog
{
    public const STOCK_MODES = ['level' => 'Tersedia / terbatas / habis', 'qty' => 'Jumlah persis', 'none' => 'Tidak ditampilkan'];

    public static function company(string $slug): ?array
    {
        $stmt = db()->prepare('SELECT id, code, name FROM companies WHERE LOWER(code) = ? AND is_active = 1');
        $stmt->execute([strtolower($slug)]);
        $c = $stmt->fetch();
        return $c && Settings::get((int) $c['id'], 'catalog_enabled') === '1' ? $c : null;
    }

    public static function slug(array $company): string
    {
        return strtolower($company['code']);
    }

    /** Daftar produk (dengan cache 5 menit). */
    public static function products(int $companyId, string $q, int $categoryId): array
    {
        return Cache::remember("catalog:$companyId:" . md5($q . '|' . $categoryId), 300, function () use ($companyId, $q, $categoryId) {
            $where = "p.company_id = ? AND p.is_active = 1 AND p.sell_mode <> 'service' AND EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1)";
            $params = [$companyId];
            if ($q !== '') {
                $where .= ' AND (p.name LIKE ? OR p.code LIKE ? OR p.material LIKE ? OR EXISTS (SELECT 1 FROM product_variants v2 WHERE v2.product_id = p.id AND v2.color_name LIKE ?))';
                $like = '%' . addcslashes($q, '%_\\') . '%';
                array_push($params, $like, $like, $like, $like);
            }
            if ($categoryId) {
                $where .= ' AND (p.category_id = ? OR p.category_id IN (SELECT id FROM product_categories WHERE parent_id = ?))';
                array_push($params, $categoryId, $categoryId);
            }
            $stmt = db()->prepare("SELECT p.id, p.code, p.name, p.material, p.width_cm, p.sell_mode, p.photo_path, c.name AS category,
                    (SELECT MIN(v.price) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS price_from,
                    (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS variants
                FROM products p LEFT JOIN product_categories c ON c.id = p.category_id WHERE $where ORDER BY p.name LIMIT 300");
            $stmt->execute($params);
            return $stmt->fetchAll();
        })[0];
    }

    /** Detail produk: varian beserta ketersediaan per cabang (toko saja). */
    public static function product(int $companyId, int $productId): ?array
    {
        $stmt = db()->prepare('SELECT p.*, c.name AS category FROM products p LEFT JOIN product_categories c ON c.id = p.category_id WHERE p.id = ? AND p.company_id = ? AND p.is_active = 1');
        $stmt->execute([$productId, $companyId]);
        $p = $stmt->fetch();
        if (!$p) {
            return null;
        }
        $stmt = db()->prepare("SELECT id, code, name, address FROM branches WHERE company_id = ? AND type = 'branch' AND is_active = 1 ORDER BY name");
        $stmt->execute([$companyId]);
        $stores = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT id, sku, color_name, color_hex, pattern, price FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY color_name, id');
        $stmt->execute([$productId]);
        $variants = $stmt->fetchAll();
        foreach ($variants as &$v) {
            $v['stock'] = [];
            foreach ($stores as $s) {
                $q = db()->prepare($p['sell_mode'] === 'length'
                    ? "SELECT COALESCE(SUM(remaining_length), 0) FROM rolls WHERE variant_id = ? AND branch_id = ? AND status IN ('available', 'partial')"
                    : 'SELECT COALESCE(SUM(qty), 0) FROM inventory_balances WHERE variant_id = ? AND branch_id = ?');
                $q->execute([$v['id'], $s['id']]);
                $v['stock'][(int) $s['id']] = (float) $q->fetchColumn();
            }
        }
        unset($v);
        return $p + ['variants' => $variants, 'stores' => $stores];
    }

    /** Label ketersediaan: kain terbatas < 10 m, pcs terbatas < 10 pcs. */
    public static function level(float $qty, string $mode): array
    {
        if ($qty <= 0) {
            return ['Habis', 'off'];
        }
        return $qty < 10 ? ['Terbatas', 'warn'] : ['Tersedia', 'ok'];
    }

    public static function waLink(int $companyId, string $text): ?string
    {
        $n = Messaging::normalize(Settings::get($companyId, 'catalog_whatsapp'));
        return $n ? "https://wa.me/$n?text=" . rawurlencode($text) : null;
    }
}
