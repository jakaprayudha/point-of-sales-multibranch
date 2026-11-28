<?php
declare(strict_types=1);

/**
 * Menu Products (Fase 1): katalog, kategori, varian, barcode, dan foto produk.
 * Melihat: permission products.{item}.view. Mengubah: products.catalog.manage (HO Admin).
 * Dimuat dari routes/app.php. @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth
 */

$productsPage = function (string $item) use ($requireAuth, $appPage): array {
    $user = $requireAuth();
    $module = Modules::find('products', $item);
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    return [$user, $module, (int) $user['company_id'], Auth::hasPermission('products.catalog.manage')];
};

// ---------------------------------------------------------------- Foto produk (dilayani lewat PHP, bukan folder publik)
if (preg_match('#^/app/files/product/(\d+)$#', $path, $fm)) {
    $user = $requireAuth();
    $stmt = db()->prepare('SELECT photo_path FROM products WHERE id = ? AND company_id = ?');
    $stmt->execute([(int) $fm[1], (int) $user['company_id']]);
    $file = Catalog::photoFile((string) $stmt->fetchColumn());
    if ($file === '' || !is_file($file)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . $types[pathinfo($file, PATHINFO_EXTENSION)]);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($file);
    exit;
}

// ---------------------------------------------------------------- Katalog: daftar
if ($path === '/app/products/catalog') {
    [$user, $module, $companyId, $canManage] = $productsPage('catalog');

    if ($method === 'POST' && input('action') === 'seed_demo' && $canManage) {
        try {
            $count = Demo::seed($companyId, (int) $user['id']);
            Audit::log('company.demo_data_seeded', $companyId, (int) $user['id'], null, null, $count);
            flash('success', "Data demo dibuat: {$count['products']} produk, {$count['variants']} varian, dan {$count['rolls']} roll di {$count['locations']} lokasi.");
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/products/catalog');
    }

    $filter = [
        'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60),
        'category' => (int) ($_GET['category'] ?? 0),
        'status' => (string) ($_GET['status'] ?? 'active'),
        'mode' => (string) ($_GET['mode'] ?? ''),
    ];
    $where = ['p.company_id = ?'];
    $params = [$companyId];
    if ($filter['q'] !== '') {
        $where[] = '(p.name LIKE ? OR p.code LIKE ? OR p.brand LIKE ? OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id = p.id AND (v.sku LIKE ? OR v.barcode = ? OR v.color_name LIKE ?)))';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like, $like, $filter['q'], $like);
    }
    if ($filter['category'] > 0) {
        $where[] = '(p.category_id = ? OR p.category_id IN (SELECT id FROM product_categories WHERE parent_id = ?))';
        array_push($params, $filter['category'], $filter['category']);
    }
    if ($filter['status'] === 'active' || $filter['status'] === 'inactive') {
        $where[] = 'p.is_active = ?';
        $params[] = $filter['status'] === 'active' ? 1 : 0;
    } else {
        $filter['status'] = '';
    }
    if (isset(Catalog::SELL_MODES[$filter['mode']])) {
        $where[] = 'p.sell_mode = ?';
        $params[] = $filter['mode'];
    } else {
        $filter['mode'] = '';
    }
    // Stok di lokasi terpilih, atau semua lokasi yang boleh diakses.
    $locIds = $user['branch'] ? [(int) $user['branch']['id']] : array_keys($user['branches']);
    $in = $locIds ? implode(',', array_map('intval', $locIds)) : '0';
    $stmt = db()->prepare("SELECT p.*, c.name AS category_name,
            (SELECT COUNT(*) FROM product_variants v WHERE v.product_id = p.id) AS variant_count,
            (SELECT MIN(price) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS price_min,
            (SELECT MAX(price) FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS price_max,
            (SELECT GROUP_CONCAT(COALESCE(v.color_hex, '#cccccc') ORDER BY v.color_name SEPARATOR ',') FROM product_variants v WHERE v.product_id = p.id AND v.is_active = 1) AS swatches,
            (SELECT COALESCE(SUM(r.remaining_length), 0) FROM rolls r JOIN product_variants v ON v.id = r.variant_id
                WHERE v.product_id = p.id AND r.branch_id IN ($in) AND r.status IN ('available','partial')) AS roll_stock,
            (SELECT COALESCE(SUM(b.qty), 0) FROM inventory_balances b JOIN product_variants v ON v.id = b.variant_id
                WHERE v.product_id = p.id AND b.branch_id IN ($in)) AS unit_stock
        FROM products p LEFT JOIN product_categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . ' ORDER BY p.name LIMIT 300');
    $stmt->execute($params);
    $products = $stmt->fetchAll();
    $categories = Catalog::categoryOptions($companyId, false);
    $hasAny = Demo::hasProducts($companyId);
    $appPage('catalog', $module['label'], compact('user', 'module', 'products', 'filter', 'categories', 'canManage', 'hasAny'));
}

// ---------------------------------------------------------------- Katalog: tambah / ubah
if (preg_match('#^/app/products/catalog/(new|\d+)$#', $path, $pm)) {
    [$user, $module, $companyId, $canManage] = $productsPage('catalog');
    $existing = $pm[1] === 'new' ? null : Catalog::findProduct($companyId, (int) $pm[1]);
    if ($pm[1] !== 'new' && !$existing) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
    }
    if ($pm[1] === 'new' && !$canManage) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $result = ['errors' => [], 'row_errors' => []];
    $form = $existing ?? ['sell_mode' => 'length', 'is_active' => 1, 'variants' => []];

    if ($method === 'POST' && $canManage) {
        $variantsIn = is_array($_POST['variants'] ?? null) ? $_POST['variants'] : [];
        $result = Catalog::saveProduct($user, $existing, $_POST, $variantsIn, $_FILES['photo'] ?? null);
        if ($result['id']) {
            Audit::log($existing ? 'products.updated' : 'products.created', $companyId, (int) $user['id'], 'product', (string) $result['id'], ['code' => strtoupper(input('code'))]);
            foreach ($result['price_changes'] as $pc) {
                Audit::log('products.price_changed', $companyId, (int) $user['id'], 'product', (string) $result['id'], $pc);
            }
            flash('success', 'Produk ' . input('name') . ' tersimpan.' . ($result['price_changes'] ? ' ' . count($result['price_changes']) . ' perubahan harga dicatat.' : '')
                . ($result['price_requests'] ? ' ' . count($result['price_requests']) . ' perubahan harga di atas batas menunggu persetujuan; harga lama tetap berlaku.' : ''));
            redirect('/app/products/catalog/' . $result['id']);
        }
        // Tampilkan kembali isian pengguna beserta error.
        $form = array_merge($form, array_map(fn ($v) => is_string($v) ? $v : '', $_POST));
        $form['is_active'] = ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
        $form['variants'] = array_values(array_map(fn ($v) => is_array($v) ? $v : [], $variantsIn));
        $form['row_errors'] = array_values(array_map(fn ($k) => $result['row_errors'][$k] ?? [], array_keys($variantsIn)));
    }

    $categories = Catalog::categoryOptions($companyId, true);
    if ($existing && $existing['category_id'] && !isset($categories[$existing['category_id']])) {
        $categories[$existing['category_id']] = $existing['category_name'] . ' (nonaktif)';
    }
    $stock = $existing ? Catalog::stockByLocation((int) $existing['id']) : [];
    $locations = $user['branches'];
    $module = $module + ['crumb' => $existing ? $existing['name'] : 'Produk baru'];
    $pendingPrices = $existing ? PriceApproval::forVariants($companyId, array_map(fn ($v) => (int) $v['id'], $existing['variants'] ?? [])) : [];
    $priceLimit = PriceApproval::limit($companyId);
    $appPage('product-form', $existing ? $existing['name'] : 'Produk Baru',
        compact('user', 'module', 'existing', 'form', 'result', 'categories', 'canManage', 'stock', 'locations', 'pendingPrices', 'priceLimit'),
        $result['errors'] || $result['row_errors'] ? 422 : 200);
}

// ---------------------------------------------------------------- Kategori
if ($path === '/app/products/categories') {
    [$user, $module, $companyId, $canManage] = $productsPage('categories');
    $errors = [];
    $editing = null;
    if ($method === 'POST' && $canManage) {
        $action = input('action');
        $id = (int) input('id') ?: null;
        if ($id) {
            $stmt = db()->prepare('SELECT * FROM product_categories WHERE id = ? AND company_id = ?');
            $stmt->execute([$id, $companyId]);
            $editing = $stmt->fetch() ?: null;
            if (!$editing) {
                redirect('/app/products/categories');
            }
        }
        if ($action === 'save') {
            $errors = Catalog::saveCategory($companyId, $id, input('name'), (int) input('parent_id') ?: null);
            if (!$errors) {
                Audit::log($id ? 'products.category_updated' : 'products.category_created', $companyId, (int) $user['id'], 'category', $id ? (string) $id : null, ['name' => input('name')]);
                flash('success', 'Kategori ' . input('name') . ' tersimpan.');
                redirect('/app/products/categories');
            }
        }
        if ($action === 'toggle' && $editing) {
            db()->prepare('UPDATE product_categories SET is_active = 1 - is_active, updated_at = ? WHERE id = ?')->execute([now(), $id]);
            flash('success', 'Kategori ' . $editing['name'] . ($editing['is_active'] ? ' dinonaktifkan. Produk di dalamnya tetap ada.' : ' diaktifkan kembali.'));
            redirect('/app/products/categories');
        }
    }
    if (!$editing && isset($_GET['edit'])) {
        $stmt = db()->prepare('SELECT * FROM product_categories WHERE id = ? AND company_id = ?');
        $stmt->execute([(int) $_GET['edit'], $companyId]);
        $editing = $stmt->fetch() ?: null;
    }
    $categories = Catalog::categories($companyId);
    $parents = [];
    foreach ($categories as $c) {
        if ($c['depth'] === 0 && (!$editing || (int) $c['id'] !== (int) $editing['id'])) {
            $parents[$c['id']] = $c['name'];
        }
    }
    $appPage('categories', $module['label'], compact('user', 'module', 'categories', 'parents', 'editing', 'errors', 'canManage'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Varian
if ($path === '/app/products/variants') {
    [$user, $module, $companyId, $canManage] = $productsPage('variants');
    $filter = [
        'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60),
        'category' => (int) ($_GET['category'] ?? 0),
        'status' => (string) ($_GET['status'] ?? 'active'),
        'stock' => (string) ($_GET['stock'] ?? ''),
    ];
    $locIds = $user['branch'] ? [(int) $user['branch']['id']] : array_keys($user['branches']);
    $in = $locIds ? implode(',', array_map('intval', $locIds)) : '0';
    $where = ['v.company_id = ?'];
    $params = [$companyId];
    if ($filter['q'] !== '') {
        $where[] = '(v.sku LIKE ? OR v.barcode = ? OR v.color_name LIKE ? OR v.pattern LIKE ? OR p.name LIKE ?)';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $filter['q'], $like, $like, $like);
    }
    if ($filter['category'] > 0) {
        $where[] = '(p.category_id = ? OR p.category_id IN (SELECT id FROM product_categories WHERE parent_id = ?))';
        array_push($params, $filter['category'], $filter['category']);
    }
    if ($filter['status'] === 'active' || $filter['status'] === 'inactive') {
        $where[] = $filter['status'] === 'active' ? '(v.is_active = 1 AND p.is_active = 1)' : '(v.is_active = 0 OR p.is_active = 0)';
    } else {
        $filter['status'] = '';
    }
    $stockExpr = "CASE WHEN p.sell_mode = 'length'
        THEN (SELECT COALESCE(SUM(r.remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id IN ($in) AND r.status IN ('available','partial'))
        ELSE (SELECT COALESCE(SUM(b.qty), 0) FROM inventory_balances b WHERE b.variant_id = v.id AND b.branch_id IN ($in)) END";
    $having = $filter['stock'] === 'empty' ? ' HAVING stock <= 0' : ($filter['stock'] === 'available' ? ' HAVING stock > 0' : '');
    if (!in_array($filter['stock'], ['empty', 'available'], true)) {
        $filter['stock'] = '';
    }
    $stmt = db()->prepare("SELECT v.*, p.name AS product_name, p.code AS product_code, p.sell_mode, p.is_active AS product_active, c.name AS category_name,
            $stockExpr AS stock,
            (SELECT COUNT(*) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id IN ($in) AND r.remaining_length > 0 AND r.status IN ('available','partial')) AS rolls
        FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . $having . ' ORDER BY p.name, v.color_name LIMIT 500');
    $stmt->execute($params);
    $variants = $stmt->fetchAll();
    $categories = Catalog::categoryOptions($companyId, false);
    $appPage('variants', $module['label'], compact('user', 'module', 'variants', 'filter', 'categories', 'canManage'));
}

// ---------------------------------------------------------------- Barcode & label
if ($path === '/app/products/barcode' || $path === '/app/products/barcode/print') {
    [$user, $module, $companyId] = $productsPage('barcode');
    $sizes = ['50x30' => 'Thermal 50 × 30 mm', '38x25' => 'Thermal 38 × 25 mm', 'a4' => 'Kertas A4 (3 × 8 label)'];

    if ($path === '/app/products/barcode/print' && $method === 'POST') {
        $size = isset($sizes[input('size')]) ? input('size') : '50x30';
        $showPrice = input('show_price') === '1';
        $labels = [];
        $qty = is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [];
        $ids = array_filter(array_map('intval', array_keys(array_filter($qty, fn ($n) => (int) $n > 0))));
        $qr = input('format') === 'qr' || input('kind') === 'bin';
        $scanUrl = fn (string $code) => rtrim((string) config('base_url'), '/') . '/app/scan/' . rawurlencode($code);
        if (input('kind') === 'bin') {
            $binIds = array_map('intval', is_array($_POST['bin'] ?? null) ? $_POST['bin'] : []);
            $locIds = array_map('intval', array_keys($user['branches']));
            if ($binIds && $locIds) {
                $stmt = db()->prepare('SELECT wb.code, wb.zone, b.code AS loc, b.name AS loc_name FROM warehouse_bins wb JOIN branches b ON b.id = wb.branch_id
                    WHERE wb.company_id = ? AND wb.id IN (' . implode(',', array_fill(0, count($binIds), '?')) . ') AND wb.branch_id IN (' . implode(',', $locIds) . ') ORDER BY wb.code');
                $stmt->execute(array_merge([$companyId], $binIds));
                foreach ($stmt->fetchAll() as $bn) {
                    $labels[] = ['code' => $bn['code'], 'title' => 'RAK', 'sub' => $bn['loc_name'] . ($bn['zone'] ? ' · zona ' . $bn['zone'] : ''), 'price' => null,
                        'qr' => $scanUrl($bn['code']), 'big' => true];
                }
            }
        } elseif (input('kind') === 'roll') {
            $rollIds = array_map('intval', is_array($_POST['roll'] ?? null) ? $_POST['roll'] : []);
            if ($rollIds) {
                $stmt = db()->prepare('SELECT r.roll_code, r.batch, r.remaining_length, v.sku, v.color_name, v.pattern, p.name, b.code AS loc
                    FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN branches b ON b.id = r.branch_id
                    WHERE r.company_id = ? AND r.id IN (' . implode(',', array_fill(0, count($rollIds), '?')) . ') ORDER BY r.roll_code');
                $stmt->execute(array_merge([$companyId], $rollIds));
                foreach ($stmt->fetchAll() as $r) {
                    $labels[] = ['code' => $r['roll_code'], 'title' => trim($r['name'] . ' ' . $r['color_name'] . ' ' . ($r['pattern'] ?? '')),
                        'sub' => $r['sku'] . ' · ' . Num::length($r['remaining_length']) . ' m' . ($r['batch'] ? ' · ' . $r['batch'] : ''), 'price' => null,
                        'qr' => $qr ? $scanUrl($r['roll_code']) : null];
                }
            }
        } elseif ($ids) {
            $stmt = db()->prepare('SELECT v.id, v.sku, v.barcode, v.color_name, v.pattern, v.price, p.name, p.sell_mode FROM product_variants v
                JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY p.name, v.color_name');
            $stmt->execute(array_merge([$companyId], $ids));
            foreach ($stmt->fetchAll() as $v) {
                $n = min(200, max(0, (int) $qty[$v['id']]));
                for ($k = 0; $k < $n; $k++) {
                    $labels[] = ['code' => $v['barcode'] ?: $v['sku'], 'title' => trim($v['name'] . ' ' . $v['color_name'] . ' ' . ($v['pattern'] ?? '')),
                        'sub' => $v['sku'], 'price' => 'Rp ' . Num::format($v['price']) . ($v['sell_mode'] === 'length' ? '/m' : '')];
                }
            }
        }
        if (!$labels) {
            flash('error', 'Pilih minimal satu label untuk dicetak.');
            redirect('/app/products/barcode' . (in_array(input('kind'), ['roll', 'bin'], true) ? '?tab=' . input('kind') : ''));
        }
        render('app/labels', ['title' => 'Cetak Label'], compact('labels', 'size', 'showPrice'), 200, 'app/labels-layout');
        exit;
    }

    $tab = in_array($_GET['tab'] ?? '', ['roll', 'bin'], true) ? (string) $_GET['tab'] : 'variant';
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
    $like = '%' . addcslashes($q, '%_\\') . '%';
    if ($tab === 'variant') {
        $stmt = db()->prepare('SELECT v.id, v.sku, v.barcode, v.color_name, v.color_hex, v.pattern, v.price, p.name, p.sell_mode FROM product_variants v
            JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.is_active = 1 AND p.is_active = 1'
            . ($q !== '' ? ' AND (v.sku LIKE ? OR v.barcode = ? OR p.name LIKE ? OR v.color_name LIKE ?)' : '') . ' ORDER BY p.name, v.color_name LIMIT 300');
        $stmt->execute($q !== '' ? [$companyId, $like, $q, $like, $like] : [$companyId]);
        $items = $stmt->fetchAll();
    } elseif ($tab === 'bin') {
        $locIds = $user['branch'] ? [(int) $user['branch']['id']] : array_map('intval', array_keys($user['branches']));
        $in = $locIds ? implode(',', $locIds) : '0';
        $stmt = db()->prepare("SELECT wb.id, wb.code, wb.zone, b.name AS loc, (SELECT COUNT(*) FROM rolls r WHERE r.branch_id = wb.branch_id AND r.bin_location = wb.code
                AND r.remaining_length > 0 AND r.status NOT IN ('empty','lost')) AS rolls
            FROM warehouse_bins wb JOIN branches b ON b.id = wb.branch_id WHERE wb.company_id = ? AND wb.branch_id IN ($in) AND wb.is_active = 1"
            . ($q !== '' ? ' AND wb.code LIKE ?' : '') . ' ORDER BY b.name, wb.code LIMIT 500');
        $stmt->execute($q !== '' ? [$companyId, $like] : [$companyId]);
        $items = $stmt->fetchAll();
    } else {
        $locIds = $user['branch'] ? [(int) $user['branch']['id']] : array_keys($user['branches']);
        $in = $locIds ? implode(',', array_map('intval', $locIds)) : '0';
        $stmt = db()->prepare("SELECT r.id, r.roll_code, r.batch, r.remaining_length, r.initial_length, v.sku, v.color_name, v.color_hex, v.pattern, p.name, b.name AS loc
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN branches b ON b.id = r.branch_id
            WHERE r.company_id = ? AND r.branch_id IN ($in) AND r.remaining_length > 0 AND r.status IN ('available','partial')"
            . ($q !== '' ? ' AND (r.roll_code LIKE ? OR v.sku LIKE ? OR p.name LIKE ? OR v.color_name LIKE ?)' : '') . ' ORDER BY b.name, r.roll_code LIMIT 300');
        $stmt->execute($q !== '' ? [$companyId, $like, $like, $like, $like] : [$companyId]);
        $items = $stmt->fetchAll();
    }
    $appPage('barcode', $module['label'], compact('user', 'module', 'tab', 'items', 'q', 'sizes'));
}
