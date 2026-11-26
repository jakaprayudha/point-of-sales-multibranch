<?php
declare(strict_types=1);

/**
 * Data demo untuk mencoba POS: produk kain dan aksesori, roll dengan panjang aktual berbeda,
 * dan stok awal di setiap lokasi aktif. Semua stok awal tercatat di ledger sebagai saldo awal.
 */
final class Demo
{
    /** [kode, nama, kategori, bahan, lebar cm, mode jual, [[sku, warna, hex, motif, harga], ...]] */
    private const PRODUCTS = [
        ['KT-001', 'Katun Premium', 'Katun', '100% katun', 150, 'length', [
            ['KT-001-WHT', 'Putih', '#F2F0EA', null, 38000],
            ['KT-001-BLK', 'Hitam', '#1D1D1F', null, 40000],
            ['KT-001-NVY', 'Navy', '#24365F', null, 40000],
            ['KT-001-MRN', 'Maroon', '#7A1F2B', null, 40000],
        ]],
        ['RY-204', 'Rayon Twill', 'Rayon', '100% rayon', 145, 'length', [
            ['RY-204-MRN', 'Maroon', '#7A1F2B', null, 32000],
            ['RY-204-OLV', 'Olive', '#6B7444', null, 32000],
            ['RY-204-MST', 'Mustard', '#C9962B', null, 32000],
        ]],
        ['LN-110', 'Linen Blend', 'Linen', '55% linen, 45% katun', 140, 'length', [
            ['LN-110-NAT', 'Natural', '#D9CBB0', null, 55000],
            ['LN-110-SGE', 'Sage', '#9CAF88', null, 55000],
        ]],
        ['ST-301', 'Satin Silk', 'Satin', 'Polyester satin', 150, 'length', [
            ['ST-301-CHP', 'Champagne', '#E8D3B0', null, 45000],
            ['ST-301-DPK', 'Dusty Pink', '#D8A7A7', null, 45000],
            ['ST-301-EMR', 'Emerald', '#1F6F5C', null, 45000],
        ]],
        ['BT-015', 'Batik Cap Pekalongan', 'Batik', 'Katun primisima', 115, 'length', [
            ['BT-015-PRG', 'Coklat', '#6B4A2B', 'Parang', 85000],
            ['BT-015-MGM', 'Biru', '#2C4A7A', 'Mega Mendung', 90000],
        ]],
        ['AK-018', 'Kancing Batok 18 mm', 'Aksesori', null, null, 'unit', [
            ['AK-018-NAT', 'Natural', '#8A6A48', null, 1500],
        ]],
        ['AK-RS20', 'Resleting Jepang 20 cm', 'Aksesori', null, null, 'unit', [
            ['AK-RS20-BLK', 'Hitam', '#1D1D1F', null, 3500],
        ]],
        ['AK-BNG', 'Benang Jahit Polyester', 'Aksesori', null, null, 'unit', [
            ['AK-BNG-WHT', 'Putih', '#F2F0EA', null, 2500],
        ]],
    ];

    /** Panjang roll (meter) yang dipakai bergiliran agar setiap roll berbeda. */
    private const ROLL_LENGTHS = ['50.000', '48.500', '45.250', '32.750', '52.400', '47.800', '18.000', '6.250'];

    public static function hasProducts(int $companyId): bool
    {
        $stmt = db()->prepare('SELECT 1 FROM products WHERE company_id = ? LIMIT 1');
        $stmt->execute([$companyId]);
        return (bool) $stmt->fetchColumn();
    }

    /** @return array{products:int, variants:int, rolls:int, locations:int} */
    public static function seed(int $companyId, ?int $userId): array
    {
        if (self::hasProducts($companyId)) {
            throw new RuntimeException('Perusahaan ini sudah memiliki produk. Data demo hanya untuk katalog kosong.');
        }
        $stmt = db()->prepare('SELECT id, code, type FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY id');
        $stmt->execute([$companyId]);
        $locations = $stmt->fetchAll();
        if (!$locations) {
            throw new RuntimeException('Buka minimal satu cabang terlebih dahulu.');
        }

        $pdo = db();
        $now = now();
        $count = ['products' => 0, 'variants' => 0, 'rolls' => 0, 'locations' => count($locations)];
        $pdo->beginTransaction();
        try {
            $categories = [];
            $barcode = 8990000000001;
            $rollSeq = [];
            $lengthIdx = 0;
            foreach (self::PRODUCTS as [$code, $name, $category, $material, $width, $mode, $variants]) {
                if (!isset($categories[$category])) {
                    $pdo->prepare('INSERT INTO product_categories (company_id, name, created_at) VALUES (?, ?, ?)')->execute([$companyId, $category, $now]);
                    $categories[$category] = (int) $pdo->lastInsertId();
                }
                $pdo->prepare('INSERT INTO products (company_id, category_id, code, name, material, width_cm, sell_mode, base_uom, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$companyId, $categories[$category], $code, $name, $material, $width, $mode, $mode === 'length' ? 'm' : 'pcs', $now, $now]);
                $productId = (int) $pdo->lastInsertId();
                $count['products']++;

                foreach ($variants as [$sku, $color, $hex, $pattern, $price]) {
                    $pdo->prepare('INSERT INTO product_variants (company_id, product_id, sku, barcode, color_name, color_hex, pattern, price, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$companyId, $productId, $sku, (string) $barcode++, $color, $hex, $pattern, $price, $now, $now]);
                    $variantId = (int) $pdo->lastInsertId();
                    $count['variants']++;

                    foreach ($locations as $loc) {
                        $isWarehouse = $loc['type'] !== 'branch';
                        if ($mode === 'length') {
                            // Gudang menyimpan lebih banyak roll daripada cabang.
                            $n = $isWarehouse ? 4 : 2;
                            for ($k = 0; $k < $n; $k++) {
                                $len = self::ROLL_LENGTHS[$lengthIdx++ % count(self::ROLL_LENGTHS)];
                                $seq = $rollSeq[$loc['code']] = ($rollSeq[$loc['code']] ?? 0) + 1;
                                $rollCode = sprintf('RL-%s-%04d', $loc['code'], $seq);
                                $received = date('Y-m-d H:i:s', strtotime("-" . (30 - $k * 7) . ' days'));
                                $pdo->prepare('INSERT INTO rolls (company_id, variant_id, branch_id, roll_code, batch, initial_length, remaining_length, status, received_at, created_at, updated_at)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, \'available\', ?, ?, ?)')
                                    ->execute([$companyId, $variantId, $loc['id'], $rollCode, 'B-' . date('ym', strtotime($received)), $len, $len, $received, $now, $now]);
                                $rollId = (int) $pdo->lastInsertId();
                                $pdo->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, roll_id, type, qty, uom, ref_type, note, created_by, created_at)
                                    VALUES (?, ?, ?, ?, \'opening_balance\', ?, \'m\', \'demo\', \'Saldo awal data demo\', ?, ?)')
                                    ->execute([$companyId, $loc['id'], $variantId, $rollId, $len, $userId, $now]);
                                $count['rolls']++;
                            }
                        } else {
                            $qty = $isWarehouse ? 1000 : 200;
                            $pdo->prepare('INSERT INTO inventory_balances (company_id, branch_id, variant_id, qty, updated_at) VALUES (?, ?, ?, ?, ?)')
                                ->execute([$companyId, $loc['id'], $variantId, $qty, $now]);
                            $pdo->prepare('INSERT INTO inventory_movements (company_id, branch_id, variant_id, type, qty, uom, ref_type, note, created_by, created_at)
                                VALUES (?, ?, ?, \'opening_balance\', ?, \'pcs\', \'demo\', \'Saldo awal data demo\', ?, ?)')
                                ->execute([$companyId, $loc['id'], $variantId, $qty, $userId, $now]);
                        }
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return $count;
    }
}
