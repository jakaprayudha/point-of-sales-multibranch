<?php
declare(strict_types=1);

/**
 * Katalog produk, POS, shift kasir, dan riwayat penjualan.
 * Dimuat dari routes/app.php. @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth
 */

/**
 * Halaman yang hanya berjalan di cabang (penjualan). Mengembalikan [user, branch].
 * Tanpa cabang terpilih: tampilkan pilihan cabang. Di gudang: tampilkan penjelasan lokasi.
 */
$storeContext = function (string $group, string $item) use ($requireAuth, $appPage, $path): array {
    $user = $requireAuth();
    $module = Modules::find($group, $item);
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], compact('user', 'module'), 403);
    }
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($user['branch'] === null) {
        $stores = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store');
        $appPage('pick-store', $module['label'], compact('user', 'module', 'stores') + ['back' => $path]);
    }
    return [$user, $user['branch']];
};

/** Cabang yang boleh dilihat riwayatnya: cabang terpilih, atau semua (null) untuk tampilan kantor pusat. */
$saleScope = fn (array $user): ?array => $user['branch'] ? [(int) $user['branch']['id']]
    : ($user['scope'] === 'branch' ? array_keys($user['branches']) : null);

// ---------------------------------------------------------------- POS
if ($path === '/app/sales/pos') {
    [$user, $branch] = $storeContext('sales', 'pos');
    $shift = Pos::openShift($user, (int) $branch['id']);
    $module = Modules::find('sales', 'pos');
    $hasProducts = Demo::hasProducts((int) $user['company_id']);
    $appPage('pos', 'POS', compact('user', 'module', 'branch', 'shift', 'hasProducts') + [
        'discountLimit' => Pos::discountLimit($user),
    ]);
}

if ($path === '/app/sales/pos/search' || preg_match('#^/app/sales/pos/variant/(\d+)$#', $path, $vm) || $path === '/app/sales/pos/checkout') {
    $user = Auth::user();
    if ($user === null) {
        json_response(['error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    if (!Auth::can('sales.pos.view') || $user['branch'] === null || $user['must_change_password']) {
        json_response(['error' => 'POS hanya dapat dipakai di cabang yang dipilih.'], 403);
    }
    $companyId = (int) $user['company_id'];
    $branchId = (int) $user['branch']['id'];

    if ($path === '/app/sales/pos/search') {
        json_response(['results' => Pos::search($companyId, $branchId, mb_substr((string) ($_GET['q'] ?? ''), 0, 80))]);
    }
    if (isset($vm[1])) {
        $variant = Pos::variantDetail($companyId, $branchId, (int) $vm[1]);
        $variant ? json_response(['variant' => $variant]) : json_response(['error' => 'Barang tidak ditemukan.'], 404);
    }
    if ($method !== 'POST') {
        json_response(['error' => 'Metode tidak didukung.'], 405);
    }
    $shift = Pos::openShift($user, $branchId);
    if (!$shift) {
        json_response(['error' => 'Shift kasir belum dibuka.'], 409);
    }
    $branch = Company::findBranch($companyId, $branchId);
    try {
        $result = Pos::checkout($user, $branch, $shift, json_input());
        json_response(['ok' => true] + $result + ['receipt_url' => '/app/sales/receipt/' . $result['sale_id']]);
    } catch (PosError $ex) {
        json_response(['error' => $ex->getMessage()], 422);
    }
}

// ---------------------------------------------------------------- Shift kasir (Cash Management)
if ($path === '/app/finance/cash') {
    [$user, $branch] = $storeContext('finance', 'cash');
    $module = Modules::find('finance', 'cash');
    $branchId = (int) $branch['id'];
    $shift = Pos::openShift($user, $branchId);
    $errors = [];

    if ($method === 'POST') {
        $action = input('action');
        if ($action === 'open' && !$shift) {
            $opening = Num::parse(str_replace('.', '', input('opening_cash')), 2);
            if ($opening === null) {
                $errors['opening_cash'] = 'Masukkan saldo awal kas, misalnya 500000.';
            } else {
                db()->prepare("INSERT INTO cashier_shifts (company_id, branch_id, user_id, status, opening_cash, opened_at) VALUES (?, ?, ?, 'open', ?, ?)")
                    ->execute([$user['company_id'], $branchId, $user['id'], $opening, now()]);
                flash('success', 'Shift dibuka dengan saldo awal Rp ' . Num::format($opening) . '.');
                redirect(input('back') === '/app/sales/pos' ? '/app/sales/pos' : '/app/finance/cash');
            }
        }
        if ($action === 'close' && $shift) {
            $counted = Num::parse(str_replace('.', '', input('closing_cash')), 2);
            if ($counted === null) {
                $errors['closing_cash'] = 'Masukkan jumlah kas yang dihitung.';
            } else {
                $summary = Pos::shiftSummary($shift);
                $diff = bcsub($counted, $summary['expected_cash'], 2);
                db()->prepare("UPDATE cashier_shifts SET status = 'closed', expected_cash = ?, closing_cash = ?, difference = ?, note = ?, closed_at = ?
                    WHERE id = ? AND status = 'open'")
                    ->execute([$summary['expected_cash'], $counted, $diff, mb_substr(input('note'), 0, 255) ?: null, now(), $shift['id']]);
                flash(bccomp($diff, '0', 2) === 0 ? 'success' : 'info', 'Shift ditutup. ' . (bccomp($diff, '0', 2) === 0
                    ? 'Kas sesuai.'
                    : 'Selisih kas Rp ' . Num::format($diff) . (bccomp($diff, '0', 2) > 0 ? ' (lebih).' : ' (kurang).')));
                redirect('/app/finance/cash');
            }
        }
    }

    $summary = $shift ? Pos::shiftSummary($shift) : null;
    $stmt = db()->prepare("SELECT s.*, u.name AS cashier_name FROM cashier_shifts s JOIN users u ON u.id = s.user_id
        WHERE s.branch_id = ? ORDER BY s.id DESC LIMIT 20");
    $stmt->execute([$branchId]);
    $history = $stmt->fetchAll();
    $appPage('cash', $module['label'], compact('user', 'module', 'branch', 'shift', 'summary', 'history', 'errors'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Riwayat penjualan
if ($path === '/app/sales/history' || preg_match('#^/app/sales/history/(\d+)$#', $path, $hm)) {
    $user = $requireAuth();
    $module = Modules::find('sales', 'history');
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], compact('user', 'module'), 403);
    }
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $companyId = (int) $user['company_id'];
    $scope = $saleScope($user);

    if (isset($hm[1])) {
        $sale = Pos::findSale($companyId, (int) $hm[1], $scope);
        if (!$sale) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $module = $module + ['crumb' => $sale['sale_no']];
        $appPage('sale-detail', $sale['sale_no'], compact('user', 'module', 'sale'));
    }

    $filter = ['from' => (string) ($_GET['from'] ?? date('Y-m-d')), 'to' => (string) ($_GET['to'] ?? date('Y-m-d')), 'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 40)];
    $where = ['s.company_id = ?'];
    $params = [$companyId];
    if ($scope !== null) {
        $where[] = 's.branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($params, ...$scope);
    }
    foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
        $d = DateTime::createFromFormat('!Y-m-d', $filter[$k]);
        if ($d && $d->format('Y-m-d') === $filter[$k]) {
            if ($k === 'to') {
                $d->modify('+1 day');
            }
            $where[] = "s.created_at $op ?";
            $params[] = $d->format('Y-m-d H:i:s');
        } else {
            $filter[$k] = '';
        }
    }
    if ($filter['q'] !== '') {
        $where[] = '(s.sale_no LIKE ? OR s.customer_name LIKE ?)';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    $stmt = db()->prepare('SELECT s.id, s.sale_no, s.customer_name, s.total, s.status, s.created_at, b.name AS branch_name, u.name AS cashier_name,
            (SELECT GROUP_CONCAT(DISTINCT p.method) FROM payments p WHERE p.sale_id = s.id) AS methods,
            (SELECT COUNT(*) FROM sale_lines l WHERE l.sale_id = s.id) AS items
        FROM sales s JOIN branches b ON b.id = s.branch_id JOIN users u ON u.id = s.cashier_id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY s.id DESC LIMIT 200');
    $stmt->execute($params);
    $sales = $stmt->fetchAll();
    $totals = ['count' => count($sales), 'amount' => array_reduce($sales, fn ($c, $s) => bcadd($c, $s['total'], 2), '0')];
    $appPage('sales-history', $module['label'], compact('user', 'module', 'sales', 'filter', 'totals'));
}

// ---------------------------------------------------------------- Struk (cetak 80 mm)
if (preg_match('#^/app/sales/receipt/(\d+)$#', $path, $rm)) {
    $user = $requireAuth();
    if (!Auth::hasPermission('sales.history.view') && !Auth::hasPermission('sales.pos.view')) {
        $appPage('forbidden', 'Akses Ditolak', ['user' => $user, 'module' => null], 403);
    }
    $sale = $user['company_id'] !== null ? Pos::findSale((int) $user['company_id'], (int) $rm[1], $saleScope($user)) : null;
    if (!$sale) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => null], 404);
    }
    render('app/receipt', ['title' => 'Struk ' . $sale['sale_no']], compact('sale'), 200, 'app/receipt-layout');
    exit;
}

// ---------------------------------------------------------------- Katalog produk
if ($path === '/app/products/catalog') {
    $user = $requireAuth();
    $module = Modules::find('products', 'catalog');
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $companyId = (int) $user['company_id'];
    $canSeed = Auth::hasPermission('products.catalog.manage');

    if ($method === 'POST' && input('action') === 'seed_demo' && $canSeed) {
        try {
            $count = Demo::seed($companyId, (int) $user['id']);
            Audit::log('company.demo_data_seeded', $companyId, (int) $user['id'], null, null, $count);
            flash('success', "Data demo dibuat: {$count['products']} produk, {$count['variants']} varian, dan {$count['rolls']} roll di {$count['locations']} lokasi.");
        } catch (RuntimeException $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/products/catalog');
    }

    $branchFilter = $user['branch'] ? (int) $user['branch']['id'] : null;
    $branchIds = $branchFilter ? [$branchFilter] : array_keys($user['branches']);
    $in = $branchIds ? implode(',', array_map('intval', $branchIds)) : '0';
    $stmt = db()->prepare("SELECT v.id, v.sku, v.barcode, v.color_name, v.color_hex, v.pattern, v.price,
            p.code, p.name, p.material, p.width_cm, p.sell_mode, c.name AS category,
            (SELECT COALESCE(SUM(r.remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id IN ($in) AND r.status IN ('available','partial')) AS roll_stock,
            (SELECT COUNT(*) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id IN ($in) AND r.remaining_length > 0 AND r.status IN ('available','partial')) AS roll_count,
            (SELECT COALESCE(SUM(b.qty), 0) FROM inventory_balances b WHERE b.variant_id = v.id AND b.branch_id IN ($in)) AS unit_stock
        FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_categories c ON c.id = p.category_id
        WHERE v.company_id = ? ORDER BY c.name, p.name, v.color_name");
    $stmt->execute([$companyId]);
    $variants = $stmt->fetchAll();
    $appPage('catalog', $module['label'], compact('user', 'module', 'variants', 'canSeed'));
}
