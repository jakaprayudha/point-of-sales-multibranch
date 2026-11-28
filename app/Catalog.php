<?php
declare(strict_types=1);

/** Master produk (PRD 4): kategori, produk, varian, dan foto. Dikelola Admin HO. */
final class Catalog
{
    public const SELL_MODES = [
        'length' => 'Kain: dijual per meter/yard, stok per roll',
        'unit' => 'Satuan: dijual per pcs',
        'service' => 'Jasa: tanpa stok (ongkos potong, jahit, obras, ongkir)',
    ];

    private const PHOTO_MAX_BYTES = 2_097_152; // 2 MB

    // ------------------------------------------------------------------ Kategori

    /** Kategori perusahaan dalam urutan pohon (induk lalu anak). */
    public static function categories(int $companyId, bool $activeOnly = false): array
    {
        $stmt = db()->prepare('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS products
            FROM product_categories c WHERE c.company_id = ?' . ($activeOnly ? ' AND c.is_active = 1' : '') . ' ORDER BY c.name');
        $stmt->execute([$companyId]);
        $all = $stmt->fetchAll();
        $out = [];
        foreach ($all as $c) {
            if ($c['parent_id'] === null) {
                $c['depth'] = 0;
                $out[] = $c;
                foreach ($all as $child) {
                    if ((int) $child['parent_id'] === (int) $c['id']) {
                        $child['depth'] = 1;
                        $child['parent_name'] = $c['name'];
                        $out[] = $child;
                    }
                }
            }
        }
        return $out;
    }

    /** Pilihan dropdown: id => "Induk › Anak". */
    /** Varian berdasarkan ID (untuk menampilkan ulang baris form setelah error). @return array<int,array> */
    public static function variantsById(int $companyId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $stmt = db()->prepare('SELECT v.id, v.sku, v.color_name, v.color_hex, v.pattern, v.price, v.cost_price, v.last_cost, p.name AS product_name, p.sell_mode
            FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute(array_merge([$companyId], $ids));
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['id']] = $r;
        }
        return $out;
    }

    public static function categoryOptions(int $companyId, bool $activeOnly = true): array
    {
        $opts = [];
        foreach (self::categories($companyId, $activeOnly) as $c) {
            $opts[$c['id']] = $c['depth'] ? $c['parent_name'] . ' › ' . $c['name'] : $c['name'];
        }
        return $opts;
    }

    /** @return array<string,string> error per field */
    public static function saveCategory(int $companyId, ?int $id, string $name, ?int $parentId): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            return ['name' => 'Nama kategori wajib diisi, maksimal 80 karakter.'];
        }
        $stmt = db()->prepare('SELECT id FROM product_categories WHERE company_id = ? AND name = ? AND id <> ?');
        $stmt->execute([$companyId, $name, (int) $id]);
        if ($stmt->fetchColumn()) {
            return ['name' => 'Nama kategori sudah dipakai.'];
        }
        if ($parentId) {
            // Hanya dua tingkat: induk harus kategori utama milik perusahaan ini dan bukan dirinya sendiri.
            $stmt = db()->prepare('SELECT parent_id FROM product_categories WHERE id = ? AND company_id = ?');
            $stmt->execute([$parentId, $companyId]);
            $parent = $stmt->fetch();
            if (!$parent || $parent['parent_id'] !== null || $parentId === $id) {
                return ['parent_id' => 'Pilih kategori utama sebagai induk.'];
            }
            if ($id) {
                $stmt = db()->prepare('SELECT COUNT(*) FROM product_categories WHERE parent_id = ?');
                $stmt->execute([$id]);
                if ((int) $stmt->fetchColumn() > 0) {
                    return ['parent_id' => 'Kategori ini punya subkategori, jadi tidak bisa dijadikan subkategori.'];
                }
            }
        }
        $now = now();
        if ($id) {
            db()->prepare('UPDATE product_categories SET name = ?, parent_id = ?, updated_at = ? WHERE id = ? AND company_id = ?')
                ->execute([$name, $parentId ?: null, $now, $id, $companyId]);
        } else {
            db()->prepare('INSERT INTO product_categories (company_id, parent_id, name, is_active, created_at, updated_at) VALUES (?, ?, ?, 1, ?, ?)')
                ->execute([$companyId, $parentId ?: null, $name, $now, $now]);
        }
        return [];
    }

    // ------------------------------------------------------------------ Produk

    public static function findProduct(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT p.*, c.name AS category_name FROM products p LEFT JOIN product_categories c ON c.id = p.category_id
            WHERE p.id = ? AND p.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $p = $stmt->fetch();
        if (!$p) {
            return null;
        }
        $stmt = db()->prepare('SELECT * FROM product_variants WHERE product_id = ? ORDER BY is_active DESC, color_name, id');
        $stmt->execute([$id]);
        $p['variants'] = $stmt->fetchAll();
        $p['locked_mode'] = self::hasActivity($id);
        return $p;
    }

    /** Produk sudah punya stok atau transaksi: mode jual tidak boleh diubah. */
    public static function hasActivity(int $productId): bool
    {
        $stmt = db()->prepare('SELECT EXISTS (SELECT 1 FROM inventory_movements m JOIN product_variants v ON v.id = m.variant_id WHERE v.product_id = ?)
            OR EXISTS (SELECT 1 FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id WHERE v.product_id = ?)
            OR EXISTS (SELECT 1 FROM sales_order_lines l JOIN product_variants v ON v.id = l.variant_id WHERE v.product_id = ?)');
        $stmt->execute([$productId, $productId, $productId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Stok per varian per lokasi: [variant_id][branch_id] => [qty, rolls]. */
    public static function stockByLocation(int $productId): array
    {
        $out = [];
        $stmt = db()->prepare("SELECT r.variant_id, r.branch_id, SUM(r.remaining_length) AS qty, COUNT(*) AS rolls FROM rolls r
            JOIN product_variants v ON v.id = r.variant_id WHERE v.product_id = ? AND r.remaining_length > 0 AND r.status IN ('available','partial')
            GROUP BY r.variant_id, r.branch_id");
        $stmt->execute([$productId]);
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['variant_id']][(int) $r['branch_id']] = [$r['qty'], (int) $r['rolls']];
        }
        $stmt = db()->prepare('SELECT b.variant_id, b.branch_id, b.qty FROM inventory_balances b JOIN product_variants v ON v.id = b.variant_id WHERE v.product_id = ?');
        $stmt->execute([$productId]);
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['variant_id']][(int) $r['branch_id']] = [$r['qty'], 0];
        }
        return $out;
    }

    /**
     * Validasi dan simpan produk beserta varian (baru dan yang diubah). Varian tidak dihapus; nonaktifkan bila tidak dipakai.
     * @return array{errors: array, id: ?int, row_errors: array}
     */
    public static function saveProduct(array $user, ?array $existing, array $in, array $variantsIn, ?array $photo): array
    {
        $companyId = (int) $user['company_id'];
        $errors = [];
        $rowErrors = [];
        $id = $existing ? (int) $existing['id'] : null;

        $d = [
            'code' => strtoupper(trim((string) ($in['code'] ?? ''))),
            'name' => trim((string) ($in['name'] ?? '')),
            'category_id' => (int) ($in['category_id'] ?? 0) ?: null,
            'brand' => trim((string) ($in['brand'] ?? '')),
            'material' => trim((string) ($in['material'] ?? '')),
            'width_cm' => trim((string) ($in['width_cm'] ?? '')),
            'gsm' => trim((string) ($in['gsm'] ?? '')),
            'supplier_name' => trim((string) ($in['supplier_name'] ?? '')),
            'consignment_supplier_id' => (int) ($in['consignment_supplier_id'] ?? 0) ?: null,
            'description' => trim((string) ($in['description'] ?? '')),
            'sell_mode' => (string) ($in['sell_mode'] ?? 'length'),
            'is_active' => ($in['is_active'] ?? '') === '1' ? 1 : 0,
        ];
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,39}$/D', $d['code'])) {
            $errors['code'] = 'Kode 2–40 karakter: huruf besar, angka, atau tanda hubung.';
        } else {
            $stmt = db()->prepare('SELECT 1 FROM products WHERE company_id = ? AND code = ? AND id <> ?');
            $stmt->execute([$companyId, $d['code'], (int) $id]);
            if ($stmt->fetchColumn()) {
                $errors['code'] = 'Kode produk sudah dipakai.';
            }
        }
        if ($d['name'] === '' || mb_strlen($d['name']) > 120) {
            $errors['name'] = 'Nama produk wajib diisi, maksimal 120 karakter.';
        }
        if ($d['category_id'] !== null && !isset(self::categoryOptions($companyId, false)[$d['category_id']])) {
            $errors['category_id'] = 'Kategori tidak ditemukan.';
        }
        if ($d['consignment_supplier_id'] !== null && !Purchasing::findSupplier($companyId, $d['consignment_supplier_id'])) {
            $errors['consignment_supplier_id'] = 'Supplier tidak ditemukan.';
        }
        foreach (['brand' => 80, 'material' => 120, 'supplier_name' => 120, 'description' => 1000] as $f => $max) {
            if (mb_strlen($d[$f]) > $max) {
                $errors[$f] = "Maksimal $max karakter.";
            }
        }
        foreach (['width_cm' => 'Lebar', 'gsm' => 'GSM'] as $f => $label) {
            if ($d[$f] !== '') {
                $v = Num::parse($d[$f], 1);
                if ($v === null || bccomp($v, '9999', 1) > 0) {
                    $errors[$f] = "$label tidak valid, contoh 150 atau 150,5.";
                } else {
                    $d[$f] = $v;
                }
            }
        }
        if (!isset(self::SELL_MODES[$d['sell_mode']])) {
            $errors['sell_mode'] = 'Pilih mode jual.';
        } elseif ($existing && $existing['locked_mode'] && $d['sell_mode'] !== $existing['sell_mode']) {
            $errors['sell_mode'] = 'Mode jual tidak dapat diubah karena produk sudah punya stok atau transaksi.';
        }

        // ---- Varian
        $existingById = [];
        foreach ($existing['variants'] ?? [] as $v) {
            $existingById[(int) $v['id']] = $v;
        }
        $variants = [];
        $skus = [];
        $barcodes = [];
        foreach ($variantsIn as $key => $v) {
            if (!is_array($v)) {
                continue;
            }
            $vid = (int) ($v['id'] ?? 0);
            $row = [
                'id' => $vid ?: null,
                'sku' => strtoupper(trim((string) ($v['sku'] ?? ''))),
                'barcode' => trim((string) ($v['barcode'] ?? '')),
                'color_name' => trim((string) ($v['color_name'] ?? '')),
                'color_hex' => strtoupper(trim((string) ($v['color_hex'] ?? ''))),
                'pattern' => trim((string) ($v['pattern'] ?? '')),
                'grade' => trim((string) ($v['grade'] ?? '')),
                'price' => trim(str_replace('.', '', (string) ($v['price'] ?? ''))),
                'roll_price' => array_key_exists('roll_price', $v) ? trim(str_replace('.', '', (string) $v['roll_price'])) : null,
                'is_active' => ($v['is_active'] ?? '') === '1' ? 1 : 0,
            ];
            // Baris baru yang benar-benar kosong diabaikan.
            if (!$vid && $row['sku'] === '' && $row['color_name'] === '' && $row['price'] === '' && $row['pattern'] === '') {
                continue;
            }
            if ($vid && !isset($existingById[$vid])) {
                $rowErrors[$key][] = 'Varian tidak ditemukan.';
                continue;
            }
            $e = [];
            if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,49}$/D', $row['sku'])) {
                $e[] = 'SKU 2–50 karakter: huruf besar, angka, atau tanda hubung';
            } elseif (isset($skus[$row['sku']])) {
                $e[] = 'SKU ganda di form';
            }
            $skus[$row['sku']] = true;
            if ($row['barcode'] !== '') {
                if (!preg_match('/^[A-Za-z0-9-]{4,60}$/D', $row['barcode'])) {
                    $e[] = 'Barcode 4–60 karakter: huruf, angka, atau tanda hubung';
                } elseif (isset($barcodes[$row['barcode']])) {
                    $e[] = 'Barcode ganda di form';
                }
                $barcodes[$row['barcode']] = true;
            }
            if ($row['color_name'] === '' && $row['pattern'] === '') {
                $e[] = 'Isi warna atau motif';
            }
            if (mb_strlen($row['color_name']) > 60 || mb_strlen($row['pattern']) > 60 || mb_strlen($row['grade']) > 40) {
                $e[] = 'Warna/motif maksimal 60 karakter, grade 40';
            }
            if ($row['color_hex'] !== '' && !preg_match('/^#[0-9A-F]{6}$/D', $row['color_hex'])) {
                $e[] = 'Kode warna harus #RRGGBB';
            }
            $price = Num::parse($row['price'], 2);
            if ($price === null || Num::isZero($price)) {
                $e[] = 'Harga harus lebih dari 0';
            } else {
                $row['price'] = $price;
            }
            // Harga roll utuh: opsional, harus di bawah harga eceran.
            if ($row['roll_price'] !== null && $row['roll_price'] !== '') {
                $rp = Num::parse($row['roll_price'], 2);
                if ($rp === null || Num::isZero($rp) || ($price !== null && bccomp($rp, $price, 2) >= 0)) {
                    $e[] = 'Harga roll utuh harus di bawah harga per meter';
                } else {
                    $row['roll_price'] = $rp;
                }
            }
            if ($e) {
                $rowErrors[$key] = $e;
            }
            $variants[$key] = $row;
        }
        if (!$variants) {
            $errors['variants'] = 'Tambahkan minimal satu varian.';
        }
        // Keunikan SKU dan barcode terhadap varian lain di perusahaan ini.
        foreach ($variants as $key => $row) {
            if (isset($rowErrors[$key])) {
                continue;
            }
            $stmt = db()->prepare('SELECT 1 FROM product_variants WHERE company_id = ? AND sku = ? AND id <> ?');
            $stmt->execute([$companyId, $row['sku'], (int) $row['id']]);
            if ($stmt->fetchColumn()) {
                $rowErrors[$key][] = "SKU {$row['sku']} sudah dipakai produk lain";
            }
            if ($row['barcode'] !== '') {
                $stmt = db()->prepare('SELECT 1 FROM product_variants WHERE company_id = ? AND barcode = ? AND id <> ?');
                $stmt->execute([$companyId, $row['barcode'], (int) $row['id']]);
                if ($stmt->fetchColumn()) {
                    $rowErrors[$key][] = "Barcode {$row['barcode']} sudah dipakai";
                }
            }
        }

        // ---- Foto
        $photoData = null;
        if ($photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $photoData = self::checkPhoto($photo);
            if (is_string($photoData)) {
                $errors['photo'] = $photoData;
                $photoData = null;
            }
        }

        if ($errors || $rowErrors) {
            return ['errors' => $errors, 'row_errors' => $rowErrors, 'id' => null, 'variants' => $variants];
        }

        $pdo = db();
        $now = now();
        $priceChanges = [];
        // Persetujuan harga: perubahan di atas batas persen ditahan (harga lama tetap berlaku) dan diajukan.
        $priceRequests = [];
        $oldRoll = [];
        if (PriceApproval::limit($companyId) !== null && $existingById) {
            [$rin, $rids] = Reports::in(array_keys($existingById));
            $st = $pdo->prepare("SELECT id, roll_price FROM product_variants WHERE id IN ($rin)");
            $st->execute($rids);
            $oldRoll = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        foreach ($variants as $i => $row) {
            if (!$row['id'] || PriceApproval::limit($companyId) === null) {
                continue;
            }
            $old = $existingById[$row['id']];
            if (PriceApproval::needs($companyId, (string) $old['price'], (string) $row['price'])) {
                $priceRequests[] = [(int) $row['id'], 'price', (string) $old['price'], (string) $row['price'], $row['sku']];
                $variants[$i]['price'] = (string) $old['price'];
            }
            $or = $oldRoll[$row['id']] ?? null;
            if ($row['roll_price'] !== null && $row['roll_price'] !== '' && PriceApproval::needs($companyId, $or !== null ? (string) $or : null, (string) $row['roll_price'])) {
                $priceRequests[] = [(int) $row['id'], 'roll_price', (string) $or, (string) $row['roll_price'], $row['sku']];
                $variants[$i]['roll_price'] = (string) $or;
            }
        }
        // Ikut transaksi luar bila ada (impor data menjalankan banyak produk dalam satu transaksi).
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $fields = [$d['code'], $d['name'], $d['category_id'], $d['brand'] ?: null, $d['material'] ?: null,
                $d['width_cm'] !== '' ? $d['width_cm'] : null, $d['gsm'] !== '' ? $d['gsm'] : null, $d['supplier_name'] ?: null,
                $d['description'] ?: null, $d['sell_mode'], $d['sell_mode'] === 'length' ? 'm' : 'pcs', $d['is_active']];
            if ($id) {
                $pdo->prepare('UPDATE products SET code = ?, name = ?, category_id = ?, brand = ?, material = ?, width_cm = ?, gsm = ?, supplier_name = ?,
                        description = ?, sell_mode = ?, base_uom = ?, is_active = ?, updated_by = ?, updated_at = ? WHERE id = ? AND company_id = ?')
                    ->execute(array_merge($fields, [$user['id'], $now, $id, $companyId]));
            } else {
                $pdo->prepare('INSERT INTO products (code, name, category_id, brand, material, width_cm, gsm, supplier_name, description, sell_mode, base_uom,
                        is_active, company_id, created_by, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($fields, [$companyId, $user['id'], $user['id'], $now, $now]));
                $id = (int) $pdo->lastInsertId();
            }
            // Harga roll utuh per varian (bila dikirim form).
            foreach ($variants as $row) {
                if ($row['roll_price'] !== null) {
                    $pdo->prepare('UPDATE product_variants SET roll_price = ? WHERE company_id = ? AND sku = ?')->execute([$row['roll_price'] === '' ? null : $row['roll_price'], $companyId, $row['sku']]);
                }
            }
            // Konsinyasi hanya diubah dari form produk (impor dan pemanggil lain tidak mengirim kolom ini).
            if (array_key_exists('consignment_supplier_id', $in)) {
                $pdo->prepare('UPDATE products SET consignment_supplier_id = ? WHERE id = ?')->execute([$d['consignment_supplier_id'], $id]);
            }
            foreach ($variants as $row) {
                $barcode = $row['barcode'] !== '' ? $row['barcode'] : null;
                if ($row['id']) {
                    $old = $existingById[$row['id']];
                    if ($barcode === null) {
                        $barcode = $old['barcode'] ?: Barcode::internalEan($companyId, self::nextSeq($companyId, 'EAN'));
                    }
                    if (bccomp($old['price'], $row['price'], 2) !== 0) {
                        $priceChanges[] = ['sku' => $row['sku'], 'from' => $old['price'], 'to' => $row['price']];
                    }
                    $pdo->prepare('UPDATE product_variants SET sku = ?, barcode = ?, color_name = ?, color_hex = ?, pattern = ?, grade = ?, price = ?,
                            is_active = ?, updated_at = ? WHERE id = ? AND product_id = ?')
                        ->execute([$row['sku'], $barcode, $row['color_name'] ?: null, $row['color_hex'] ?: null, $row['pattern'] ?: null,
                            $row['grade'] ?: null, $row['price'], $row['is_active'], $now, $row['id'], $id]);
                } else {
                    $barcode ??= Barcode::internalEan($companyId, self::nextSeq($companyId, 'EAN'));
                    $pdo->prepare('INSERT INTO product_variants (company_id, product_id, sku, barcode, color_name, color_hex, pattern, grade, price, is_active,
                            created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$companyId, $id, $row['sku'], $barcode, $row['color_name'] ?: null, $row['color_hex'] ?: null,
                            $row['pattern'] ?: null, $row['grade'] ?: null, $row['price'], $row['is_active'], $now, $now]);
                }
            }
            foreach ($priceRequests as [$vid, $field, $from, $to]) {
                PriceApproval::request($companyId, $vid, $field, $from, $to, (int) $user['id'], (string) ($in['price_reason'] ?? ''));
            }
            if ($photoData) {
                $path = self::storePhoto($companyId, $photoData);
                $pdo->prepare('UPDATE products SET photo_path = ? WHERE id = ?')->execute([$path, $id]);
                if (!empty($existing['photo_path'])) {
                    @unlink(self::photoFile($existing['photo_path']));
                }
            } elseif ($existing && ($in['remove_photo'] ?? '') === '1' && $existing['photo_path']) {
                $pdo->prepare('UPDATE products SET photo_path = NULL WHERE id = ?')->execute([$id]);
                @unlink(self::photoFile($existing['photo_path']));
            }
            if ($own) {
                $pdo->commit();
            }
        } catch (Throwable $ex) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $ex;
        }
        return ['errors' => [], 'row_errors' => [], 'id' => $id, 'price_changes' => $priceChanges, 'variants' => $variants,
            'price_requests' => array_map(fn ($r) => ['sku' => $r[4], 'field' => $r[1], 'from' => $r[2], 'to' => $r[3]], $priceRequests)];
    }

    /** Nomor urut atomik per perusahaan (untuk barcode internal). */
    public static function nextSeq(int $companyId, string $type): int
    {
        db()->prepare('INSERT INTO document_sequences (company_id, doc_type, scope_key, last_no) VALUES (?, ?, \'company\', LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)')->execute([$companyId, $type]);
        return (int) db()->lastInsertId();
    }

    // ------------------------------------------------------------------ Foto

    /** @return array{data:string, ext:string}|string data gambar, atau pesan error */
    private static function checkPhoto(array $file): array|string
    {
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'Foto maksimal 2 MB.' : 'Foto gagal diunggah.';
        }
        if (!is_uploaded_file($file['tmp_name']) || $file['size'] > self::PHOTO_MAX_BYTES) {
            return 'Foto maksimal 2 MB.';
        }
        $info = @getimagesize($file['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            return 'Foto harus berformat JPG, PNG, atau WebP.';
        }
        $ext = $types[$info[2]];
        $data = (string) file_get_contents($file['tmp_name']);
        // Encode ulang (bila GD tersedia): menghapus metadata seperti lokasi GPS dan memperkecil ukuran.
        if (function_exists('imagecreatefromstring') && ($img = @imagecreatefromstring($data))) {
            $w = imagesx($img);
            $h = imagesy($img);
            $max = 1200;
            if ($w > $max || $h > $max) {
                $scale = $max / max($w, $h);
                $resized = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
                imagedestroy($img);
                $img = $resized;
            }
            ob_start();
            if ($ext === 'png') {
                imagesavealpha($img, true);
                imagepng($img, null, 7);
            } elseif ($ext === 'webp') {
                imagewebp($img, null, 82);
            } else {
                imagejpeg($img, null, 85);
            }
            $data = (string) ob_get_clean();
            imagedestroy($img);
        }
        return ['data' => $data, 'ext' => $ext];
    }

    private static function storePhoto(int $companyId, array $photo): string
    {
        $dir = self::uploadRoot() . '/products/' . $companyId;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Folder unggahan tidak dapat dibuat.');
        }
        $rel = 'products/' . $companyId . '/' . bin2hex(random_bytes(12)) . '.' . $photo['ext'];
        if (file_put_contents(self::uploadRoot() . '/' . $rel, $photo['data']) === false) {
            throw new RuntimeException('Foto gagal disimpan.');
        }
        return $rel;
    }

    public static function photoFile(string $rel): string
    {
        // Hanya nama file yang dibuat sistem (mencegah path traversal).
        if (!preg_match('#^products/\d+/[0-9a-f]{24}\.(jpg|png|webp)$#D', $rel)) {
            return '';
        }
        return self::uploadRoot() . '/' . $rel;
    }

    /** Folder unggahan di luar public_html. Dapat diganti lewat config 'upload_dir' (misalnya untuk pengujian). */
    public static function uploadRoot(): string
    {
        return rtrim((string) (config('upload_dir') ?: __DIR__ . '/../storage/uploads'), '/');
    }
}
