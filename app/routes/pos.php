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
    $module = Modules::find('sales', 'pos');
    if (!Auth::can('sales.pos.manage')) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $shift = Pos::openShift($user, (int) $branch['id']);
    $hasProducts = Demo::hasProducts((int) $user['company_id']);
    $order = null;
    if (isset($_GET['order'])) {
        $order = Sales::findOrder((int) $user['company_id'], (int) $_GET['order'], [(int) $branch['id']]);
        if (!$order || $order['status'] !== 'open') {
            flash('error', 'Pesanan tidak ditemukan di cabang ini atau sudah tidak aktif.');
            redirect('/app/sales/orders');
        }
        // Data untuk keranjang POS: baris pesanan dengan roll yang sudah direservasi (dalam milimeter).
        $stmt = db()->prepare('SELECT l.*, p.sell_mode FROM sales_order_lines l JOIN product_variants v ON v.id = l.variant_id
            JOIN products p ON p.id = v.product_id WHERE l.order_id = ? ORDER BY l.id');
        $stmt->execute([$order['id']]);
        $res = db()->prepare('SELECT sr.roll_id, sr.qty, r.roll_code FROM stock_reservations sr JOIN rolls r ON r.id = sr.roll_id WHERE sr.order_line_id = ?');
        $order['cart'] = [];
        foreach ($stmt->fetchAll() as $l) {
            $res->execute([$l['id']]);
            $isLen = $l['sell_mode'] === 'length';
            $order['cart'][] = [
                'variant_id' => (int) $l['variant_id'], 'label' => $l['description'], 'sku' => $l['sku'],
                'sell_mode' => $isLen ? 'length' : 'unit', 'uom' => $l['uom'], 'qty' => $l['qty'],
                'mm' => (int) bcmul($l['base_qty'], '1000', 0), 'pcs' => $isLen ? 0 : (int) $l['base_qty'],
                'price' => (int) $l['unit_price'], 'total' => (int) $l['line_total'],
                'allocs' => array_map(fn ($a) => ['roll_id' => (int) $a['roll_id'], 'code' => $a['roll_code'], 'mm' => (int) bcmul($a['qty'], '1000', 0)], $res->fetchAll()),
                'text' => ($isLen ? Num::length($l['qty']) . ' ' . $l['uom'] . ' × Rp ' . Num::format($l['unit_price']) . '/m' : Num::format($l['qty']) . ' pcs × Rp ' . Num::format($l['unit_price'])),
                'locked' => true,
            ];
        }
    }
    $appPage('pos', 'POS', compact('user', 'module', 'branch', 'shift', 'hasProducts', 'order') + [
        'discountLimit' => Pos::discountLimit($user),
    ]);
}

// ---------------------------------------------------------------- POS offline (Fase 6)
// Service worker: halaman POS dan asetnya tetap terbuka saat koneksi putus. Scope /app/sales/ (mencakup /app/sales/pos).
if ($path === '/app/sales/pos-sw.js') {
    header('Content-Type: application/javascript; charset=UTF-8');
    header('Cache-Control: no-cache');
    readfile(__DIR__ . '/../../public_html/assets/js/pos-sw.js');
    exit;
}
if (in_array($path, ['/app/sales/pos/offline-pack', '/app/sales/pos/token', '/app/sales/pos/sync'], true)) {
    $user = Auth::user();
    if ($user === null) {
        json_response(['error' => 'Sesi berakhir. Login kembali untuk sinkronisasi.'], 401);
    }
    if ($user['branch'] === null || $user['must_change_password'] || !Auth::can('sales.pos.manage')) {
        json_response(['error' => 'Fitur ini hanya dapat dipakai kasir di cabang yang dipilih.'], 403);
    }
    $companyId = (int) $user['company_id'];
    $branchId = (int) $user['branch']['id'];
    if ($path === '/app/sales/pos/token') {
        json_response(['csrf' => csrf_token(), 'branch_id' => $branchId]);
    }
    if ($path === '/app/sales/pos/offline-pack') {
        json_response(['branch_id' => $branchId, 'branch_code' => $user['branch']['code']] + Pos::offlinePack($companyId, $branchId));
    }
    if ($method !== 'POST') {
        json_response(['error' => 'Metode tidak didukung.'], 405);
    }
    // Sinkronisasi satu transaksi offline. Gagal karena data bisnis → antrean rekonsiliasi (dianggap selesai oleh perangkat).
    $input = json_input();
    $offlineNo = (string) ($input['offline_no'] ?? '');
    if (!preg_match('/^OFF-[A-Z0-9-]{3,30}$/D', $offlineNo)) {
        json_response(['error' => 'Nomor transaksi offline tidak valid.'], 422);
    }
    $stmt = db()->prepare('SELECT id, sale_no, total FROM sales WHERE company_id = ? AND offline_no = ?');
    $stmt->execute([$companyId, $offlineNo]);
    if ($sale = $stmt->fetch()) {
        json_response(['ok' => true, 'sale_id' => (int) $sale['id'], 'sale_no' => $sale['sale_no'], 'duplicate' => true]);
    }
    $stmt = db()->prepare('SELECT id FROM pos_offline_conflicts WHERE company_id = ? AND offline_no = ?');
    $stmt->execute([$companyId, $offlineNo]);
    if ($stmt->fetchColumn()) {
        json_response(['ok' => false, 'conflict' => true, 'error' => 'Transaksi sudah ada di antrean rekonsiliasi.']);
    }
    $conflict = function (string $error) use ($companyId, $branchId, $user, $offlineNo, $input): never {
        $at = strtotime((string) ($input['offline_at'] ?? '')) ?: clock();
        $total = array_reduce(is_array($input['payments'] ?? null) ? $input['payments'] : [], fn ($c, $p) => $c + (float) ($p['amount'] ?? 0), 0.0);
        db()->prepare('INSERT INTO pos_offline_conflicts (company_id, branch_id, user_id, offline_no, offline_at, total, payload, error, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'open\', ?)')
            ->execute([$companyId, $branchId, $user['id'], $offlineNo, date('Y-m-d H:i:s', $at), $total,
                json_encode($input, JSON_UNESCAPED_UNICODE), mb_substr($error, 0, 255), now()]);
        Audit::log('sales.offline_conflict', $companyId, (int) $user['id'], 'offline', $offlineNo, ['error' => $error]);
        Notifications::offlineConflict($companyId, $branchId, $offlineNo, $error);
        json_response(['ok' => false, 'conflict' => true, 'error' => $error]);
    };
    $shift = Pos::openShift($user, $branchId);
    if (!$shift) {
        $conflict('Shift kasir sudah ditutup saat transaksi offline disinkronkan.');
    }
    try {
        $result = Pos::checkout($user, Company::findBranch($companyId, $branchId), $shift, $input);
        Audit::log('sales.offline_synced', $companyId, (int) $user['id'], 'sale', (string) $result['sale_id'], ['offline_no' => $offlineNo]);
        json_response(['ok' => true] + $result);
    } catch (PosError $ex) {
        $conflict($ex->getMessage());
    }
}

// ---------------------------------------------------------------- Offline Sync (antrean rekonsiliasi)
if ($path === '/app/sales/sync') {
    [$user, $branch] = $storeContext('sales', 'sync');
    $module = Modules::find('sales', 'sync');
    $companyId = (int) $user['company_id'];
    $branchId = (int) $branch['id'];
    $canManage = Auth::can('sales.sync.manage');
    if ($method === 'POST') {
        $stmt = db()->prepare("SELECT * FROM pos_offline_conflicts WHERE id = ? AND company_id = ? AND branch_id = ? AND status = 'open'");
        $stmt->execute([(int) input('id'), $companyId, $branchId]);
        $c = $stmt->fetch();
        try {
            if (!$canManage) {
                throw new PosError('Rekonsiliasi dilakukan Admin Cabang.');
            }
            if (!$c) {
                throw new PosError('Antrean tidak ditemukan atau sudah diselesaikan.');
            }
            if (input('action') === 'retry') {
                // Proses ulang dengan roll FIFO yang masih tersedia, di shift Admin Cabang yang sedang berjalan.
                $shift = Pos::openShift($user, $branchId) ?? throw new PosError('Buka shift kasir Anda terlebih dahulu untuk memproses ulang transaksi.');
                $payload = json_decode($c['payload'], true);
                $payload = Pos::reallocate($companyId, $branchId, $payload);
                $result = Pos::checkout($user, Company::findBranch($companyId, $branchId), $shift, $payload);
                db()->prepare("UPDATE pos_offline_conflicts SET status = 'synced', sale_id = ?, resolution = ?, resolved_by = ?, resolved_at = ? WHERE id = ?")
                    ->execute([$result['sale_id'], 'Diproses ulang dengan alokasi roll baru', $user['id'], now(), $c['id']]);
                Audit::log('sales.offline_resolved', $companyId, (int) $user['id'], 'sale', (string) $result['sale_id'], ['offline_no' => $c['offline_no'], 'action' => 'retry']);
                flash('success', "Transaksi {$c['offline_no']} tercatat sebagai {$result['sale_no']}.");
            } elseif (input('action') === 'close') {
                $note = trim(input('note'));
                if (mb_strlen($note) < 5) {
                    throw new PosError('Tulis penyelesaian (minimal 5 karakter), misalnya "uang dikembalikan ke pelanggan".');
                }
                db()->prepare("UPDATE pos_offline_conflicts SET status = 'closed', resolution = ?, resolved_by = ?, resolved_at = ? WHERE id = ?")
                    ->execute([mb_substr($note, 0, 255), $user['id'], now(), $c['id']]);
                Audit::log('sales.offline_resolved', $companyId, (int) $user['id'], 'offline', $c['offline_no'], ['action' => 'close', 'note' => $note]);
                flash('success', "Antrean {$c['offline_no']} ditutup.");
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/sales/sync');
    }
    $stmt = db()->prepare('SELECT c.*, u.name AS user_name, ru.name AS resolved_by_name, s.sale_no FROM pos_offline_conflicts c JOIN users u ON u.id = c.user_id
        LEFT JOIN users ru ON ru.id = c.resolved_by LEFT JOIN sales s ON s.id = c.sale_id WHERE c.company_id = ? AND c.branch_id = ? ORDER BY c.status = \'open\' DESC, c.id DESC LIMIT 100');
    $stmt->execute([$companyId, $branchId]);
    $conflicts = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT s.id, s.sale_no, s.offline_no, s.offline_at, s.created_at, s.total, u.name AS cashier FROM sales s JOIN users u ON u.id = s.cashier_id
        WHERE s.company_id = ? AND s.branch_id = ? AND s.offline_no IS NOT NULL ORDER BY s.id DESC LIMIT 50');
    $stmt->execute([$companyId, $branchId]);
    $synced = $stmt->fetchAll();
    $appPage('offline-sync', $module['label'], compact('user', 'module', 'branch', 'conflicts', 'synced', 'canManage'));
}

// ---------------------------------------------------------------- QRIS dinamis (payment gateway)
if ($path === '/app/sales/pos/qris' || preg_match('#^/app/sales/pos/qris/(\d+)(/simulate)?$#', $path, $qm)) {
    $user = Auth::user();
    if ($user === null) {
        json_response(['error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    if ($user['branch'] === null || !Auth::can('sales.pos.manage')) {
        json_response(['error' => 'Fitur ini hanya untuk kasir di cabang.'], 403);
    }
    $companyId = (int) $user['company_id'];
    $present = fn (array $i) => ['id' => (int) $i['id'], 'ref' => $i['ref'], 'amount' => (int) $i['amount'], 'status' => $i['status'], 'qr' => $i['qr_string'],
        'expires_at' => date('c', strtotime($i['expires_at'])), 'provider' => $i['provider']];
    try {
        if ($path === '/app/sales/pos/qris') {
            if ($method !== 'POST') {
                json_response(['error' => 'Metode tidak didukung.'], 405);
            }
            $i = Payments::createQris($user, (int) $user['branch']['id'], (string) (json_input()['amount'] ?? ''));
            json_response(['ok' => true, 'intent' => $present($i)]);
        }
        $i = Payments::find($companyId, (int) $qm[1]);
        if (!$i || (int) $i['branch_id'] !== (int) $user['branch']['id']) {
            json_response(['error' => 'Tagihan QRIS tidak ditemukan.'], 404);
        }
        if (!empty($qm[2])) {
            if ($method !== 'POST') {
                json_response(['error' => 'Metode tidak didukung.'], 405);
            }
            Payments::simulatePaid($i);
            $i = Payments::find($companyId, (int) $i['id']);
        }
        json_response(['ok' => true, 'intent' => $present(Payments::refresh($i))]);
    } catch (PosError $ex) {
        json_response(['error' => $ex->getMessage()], 422);
    }
}

// Layar pelanggan: POS mengirim keadaan keranjang untuk tablet terpisah (monitor kedua memakai BroadcastChannel).
if ($path === '/app/sales/pos/display' && $method === 'POST') {
    $user = Auth::user();
    if ($user === null || $user['branch'] === null || !Auth::can('sales.pos.view')) {
        json_response(['error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 40000) {
        json_response(['error' => 'Data terlalu besar.'], 413);
    }
    CustomerDisplay::save(CustomerDisplay::token(), $user, json_input());
    json_response(['ok' => true]);
}

if ($path === '/app/sales/pos/search' || preg_match('#^/app/sales/pos/variant/(\d+)$#', $path, $vm) || $path === '/app/sales/pos/checkout'
    || $path === '/app/sales/pos/customers' || $path === '/app/sales/pos/voucher' || $path === '/app/sales/pos/promotions' || preg_match('#^/app/sales/pos/exchange/\d+$#', $path)) {
    $user = Auth::user();
    if ($user === null) {
        json_response(['error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    $canPick = Auth::can('sales.pos.view') || Auth::can('sales.orders.view');
    if (!$canPick || $user['branch'] === null || $user['must_change_password'] || ($path === '/app/sales/pos/checkout' && !Auth::can('sales.pos.manage'))) {
        json_response(['error' => 'Fitur ini hanya dapat dipakai di cabang yang dipilih.'], 403);
    }
    $companyId = (int) $user['company_id'];
    $branchId = (int) $user['branch']['id'];

    // Saat memproses pesanan, reservasi pesanan itu sendiri tidak mengurangi stok yang tampil.
    $exceptOrder = (int) ($_GET['order'] ?? 0);
    if ($path === '/app/sales/pos/search') {
        json_response(['results' => Pos::search($companyId, $branchId, mb_substr((string) ($_GET['q'] ?? ''), 0, 80), $exceptOrder)]);
    }
    if (isset($vm[1])) {
        // Harga bertingkat sesuai kelompok pelanggan terpilih (divalidasi milik perusahaan ini).
        $groupId = (int) ($_GET['group'] ?? 0);
        $groupId = $groupId > 0 && Customers::findGroup($companyId, $groupId) ? $groupId : null;
        $variant = Pos::variantDetail($companyId, $branchId, (int) $vm[1], $exceptOrder);
        if ($variant) {
            $variant['tiers'] = array_map(fn ($t) => ['min' => (int) bcmul($t['min'], '1000', 0), 'price' => (int) $t['price'], 'source' => $t['source']],
                Pricing::tiers($companyId, $branchId, $groupId, (int) $variant['id'], (int) ($_GET['customer'] ?? 0) ?: null));
        }
        $variant ? json_response(['variant' => $variant]) : json_response(['error' => 'Barang tidak ditemukan.'], 404);
    }
    if ($path === '/app/sales/pos/customers') {
        json_response(['results' => Customers::search($companyId, mb_substr((string) ($_GET['q'] ?? ''), 0, 60))]);
    }
    if ($path === '/app/sales/pos/voucher') {
        $subtotal = Num::parse((string) ($_GET['subtotal'] ?? '0'), 2) ?? '0';
        try {
            $vd = Pricing::voucherDiscount($companyId, mb_substr((string) ($_GET['code'] ?? ''), 0, 30), $subtotal, false, (int) ($_GET['customer'] ?? 0) ?: null);
            json_response(['ok' => true, 'code' => $vd['voucher']['code'], 'amount' => (int) $vd['amount'], 'description' => $vd['voucher']['description']]);
        } catch (PosError $ex) {
            json_response(['error' => $ex->getMessage()], 422);
        }
    }
    if (preg_match('#^/app/sales/pos/exchange/(\d+)$#', $path, $exm)) {
        $stmt = db()->prepare("SELECT r.id, r.return_no, r.refund_amount, s.customer_id, s.customer_name FROM sales_returns r JOIN sales s ON s.id = r.sale_id
            WHERE r.id = ? AND r.company_id = ? AND r.branch_id = ? AND r.refund_method = 'exchange' AND r.exchange_sale_id IS NULL AND r.exchange_closed_at IS NULL");
        $stmt->execute([(int) $exm[1], $companyId, $branchId]);
        $ex = $stmt->fetch();
        $ex ? json_response(['id' => (int) $ex['id'], 'return_no' => $ex['return_no'], 'amount' => (int) $ex['refund_amount'], 'customer_id' => $ex['customer_id'] ? (int) $ex['customer_id'] : null])
            : json_response(['error' => 'Kredit tukar tidak ditemukan atau sudah dipakai.'], 404);
    }
    if ($path === '/app/sales/pos/promotions') {
        // Pratinjau promo otomatis untuk keranjang: [{v: variant_id, q: jumlah dalam meter/pcs}].
        $groupId = (int) ($_GET['group'] ?? 0);
        $groupId = $groupId > 0 && Customers::findGroup($companyId, $groupId) ? $groupId : null;
        $in = json_decode((string) ($_GET['lines'] ?? '[]'), true);
        json_response(Pos::promoPreview($companyId, $branchId, $groupId, is_array($in) ? array_slice($in, 0, 100) : [], (int) ($_GET['customer'] ?? 0) ?: null));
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
        // Struk via WhatsApp untuk pelanggan terdaftar (dikirim setelah respons).
        if (!$result['duplicate'] && Messaging::wants($companyId, 'receipt')) {
            $ph = db()->prepare('SELECT c.name, c.phone FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?');
            $ph->execute([$result['sale_id']]);
            if (($pc = $ph->fetch()) && $pc['phone']) {
                Messaging::send($companyId, (string) $pc['phone'], "Terima kasih telah berbelanja di {$branch['name']}, {$pc['name']}.\nTransaksi {$result['sale_no']}: Rp "
                    . Num::format($result['total']) . (!empty($result['points_earned']) ? " (+{$result['points_earned']} poin)" : '') . "\nStruk: " . Receipt::publicUrl((int) $result['sale_id']), 'receipt');
            }
        }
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

    if ($method === 'POST' && !Auth::can('finance.cash.manage')) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($method === 'POST') {
        $action = input('action');
        if ($action === 'open' && !$shift) {
            $opening = Num::parse(str_replace('.', '', input('opening_cash')), 2);
            $att = Settings::get((int) $user['company_id'], 'attendance_require_shift') === '1' ? Attendance::today((int) $user['id']) : true;
            if ($opening === null) {
                $errors['opening_cash'] = 'Masukkan saldo awal kas, misalnya 500000.';
            } elseif (!$att || (is_array($att) && ((int) $att['branch_id'] !== $branchId || $att['clock_out']))) {
                $errors['opening_cash'] = 'Absen masuk dulu: pindai QR absensi di lokasi ini, lalu buka shift.';
            } else {
                db()->prepare("INSERT INTO cashier_shifts (company_id, branch_id, user_id, status, opening_cash, opened_at) VALUES (?, ?, ?, 'open', ?, ?)")
                    ->execute([$user['company_id'], $branchId, $user['id'], $opening, now()]);
                flash('success', 'Shift dibuka dengan saldo awal Rp ' . Num::format($opening) . '.');
                redirect(input('back') === '/app/sales/pos' ? '/app/sales/pos' : '/app/finance/cash');
            }
        }
        if ($action === 'close' && $shift) {
            $counted = Num::parse(str_replace('.', '', input('closing_cash')), 2);
            // Hitung per pecahan (opsional): totalnya menjadi kas yang dihitung.
            try {
                [$denoms, $denomTotal] = Deposits::parseDenoms(is_array($_POST['denom'] ?? null) ? $_POST['denom'] : []);
            } catch (PosError $ex) {
                [$denoms, $denomTotal] = [null, '0'];
                $errors['closing_cash'] = $ex->getMessage();
            }
            if ($denoms !== null) {
                if ($counted !== null && bccomp($counted, $denomTotal, 2) !== 0) {
                    $errors['closing_cash'] = 'Jumlah tidak sama dengan total pecahan (Rp ' . Num::format($denomTotal) . ').';
                }
                $counted = $denomTotal;
            }
            if (!$errors && $counted === null) {
                $errors['closing_cash'] = 'Masukkan jumlah kas yang dihitung.';
            }
            if (!$errors) {
                $summary = Pos::shiftSummary($shift);
                $diff = bcsub($counted, $summary['expected_cash'], 2);
                db()->prepare("UPDATE cashier_shifts SET status = 'closed', expected_cash = ?, closing_cash = ?, denominations = ?, difference = ?, note = ?, closed_at = ?
                    WHERE id = ? AND status = 'open'")
                    ->execute([$summary['expected_cash'], $counted, $denoms ? json_encode($denoms) : null, $diff, mb_substr(input('note'), 0, 255) ?: null, now(), $shift['id']]);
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
    $undeposited = Deposits::undeposited((int) $user['company_id'], $branchId);
    $appPage('cash', $module['label'], compact('user', 'module', 'branch', 'shift', 'summary', 'history', 'errors', 'undeposited'), $errors ? 422 : 200);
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

    if (isset($hm[1]) && isset($_GET['arsip'])) {
        $sale = Archive::sale($companyId, (int) $hm[1], $scope);
        if (!$sale) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $module['crumb'] = $sale['sale_no'];
        $appPage('archived-sale', $sale['sale_no'], compact('user', 'module', 'sale'));
    }
    if (isset($hm[1])) {
        $sale = Pos::findSale($companyId, (int) $hm[1], $scope);
        if (!$sale) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($method === 'POST' && input('action') === 'email_receipt') {
            $to = mb_strtolower(input('email'));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
                flash('error', 'Alamat email tidak valid.');
            } elseif ($sale['status'] !== 'completed') {
                flash('error', 'Struk transaksi void tidak dapat dikirim.');
            } elseif (RateLimit::tooMany('receipt_mail', (string) $user['id'], 30, 3600)) {
                flash('error', 'Terlalu banyak pengiriman struk. Coba lagi nanti.');
            } else {
                RateLimit::hit('receipt_mail', (string) $user['id']);
                $text = Receipt::text($sale, 40) . "\n\nLihat struk: " . Receipt::publicUrl((int) $sale['id']);
                $html = '<pre style="font:13px/1.45 ui-monospace,Menlo,monospace">' . e(Receipt::text($sale, 40)) . '</pre><p><a href="' . e(Receipt::publicUrl((int) $sale['id'])) . '">Lihat struk</a></p>';
                $sent = Mailer::send($to, "Struk {$sale['sale_no']} · {$sale['company_name']}", $text, $html);
                Audit::log('sales.receipt_emailed', $companyId, (int) $user['id'], 'sale', (string) $sale['id'], ['to' => $to, 'sent' => $sent]);
                flash($sent ? 'success' : 'error', $sent ? "Struk dikirim ke $to." : 'Email gagal dikirim. Periksa pengaturan SMTP.');
            }
            redirect('/app/sales/history/' . $sale['id']);
        }
        if ($method === 'POST' && in_array(input('action'), ['void', 'void_approve', 'void_reject'], true)) {
            $action = input('action');
            try {
                if (!Auth::can('sales.history.manage')) {
                    throw new PosError('Anda tidak memiliki izin untuk void transaksi. Minta Admin Cabang atau kepala cabang.');
                }
                if ($action === 'void' && Sales::voidNeedsApproval($user, $sale)) {
                    // Di atas batas Approval Settings: ajukan ke kantor pusat.
                    Sales::requestVoid($user, $sale, input('reason'));
                    Audit::log('sales.void_requested', $companyId, (int) $user['id'], 'sale', (string) $sale['id'], ['sale_no' => $sale['sale_no'], 'reason' => input('reason')]);
                    flash('info', "Permintaan void {$sale['sale_no']} diajukan ke kantor pusat. Jangan tutup shift sebelum disetujui.");
                } elseif ($action === 'void') {
                    Sales::void($user, (int) $sale['id'], input('reason'));
                    Audit::log('sales.void', $companyId, (int) $user['id'], 'sale', (string) $sale['id'], ['sale_no' => $sale['sale_no'], 'reason' => input('reason')]);
                    flash('success', "Transaksi {$sale['sale_no']} dibatalkan. Stok sudah dikembalikan.");
                } else {
                    if ($user['scope'] !== 'company') {
                        throw new PosError('Persetujuan void hanya oleh kantor pusat.');
                    }
                    if (empty($sale['void_requested_at'])) {
                        throw new PosError('Tidak ada permintaan void yang menunggu.');
                    }
                    if ($action === 'void_approve') {
                        Sales::void($user, (int) $sale['id'], (string) $sale['void_request_reason']);
                        Audit::log('sales.void', $companyId, (int) $user['id'], 'sale', (string) $sale['id'], ['sale_no' => $sale['sale_no'], 'reason' => $sale['void_request_reason'], 'approved_request' => true]);
                        flash('success', "Void {$sale['sale_no']} disetujui. Stok sudah dikembalikan.");
                    } else {
                        Sales::rejectVoid($sale);
                        Audit::log('sales.void_rejected', $companyId, (int) $user['id'], 'sale', (string) $sale['id'], ['sale_no' => $sale['sale_no'], 'note' => input('note')]);
                        flash('info', "Permintaan void {$sale['sale_no']} ditolak. Transaksi tetap berlaku.");
                    }
                }
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect(input('back') === 'approvals' ? '/app/admin/approvals' : '/app/sales/history/' . $sale['id']);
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
    $done = array_filter($sales, fn ($s) => $s['status'] === 'completed');
    $totals = ['count' => count($done), 'void' => count($sales) - count($done),
        'amount' => array_reduce($done, fn ($c, $s) => bcadd($c, $s['total'], 2), '0')];
    // Transaksi lama yang sudah diarsip: dicari hanya bila ada kata kunci.
    $archived = $filter['q'] !== '' && Archive::boundary($companyId) !== '' ? Archive::find($companyId, $filter['q'], $scope) : [];
    $archiveBefore = Archive::boundary($companyId);
    $appPage('sales-history', $module['label'], compact('user', 'module', 'sales', 'filter', 'totals', 'archived', 'archiveBefore'));
}

// ---------------------------------------------------------------- Struk (cetak 58/80 mm, ESC/POS)
if (preg_match('#^/app/sales/receipt/(\d+)(/escpos)?$#', $path, $rm)) {
    $user = $requireAuth();
    if (!Auth::hasPermission('sales.history.view') && !Auth::hasPermission('sales.pos.view')) {
        $appPage('forbidden', 'Akses Ditolak', ['user' => $user, 'module' => null], 403);
    }
    $sale = $user['company_id'] !== null ? Pos::findSale((int) $user['company_id'], (int) $rm[1], $saleScope($user)) : null;
    if (!$sale) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => null], 404);
    }
    if (!empty($rm[2])) {
        json_response(['escpos' => base64_encode(Receipt::escpos($sale)), 'columns' => Receipt::columns((int) $sale['company_id'])]);
    }
    render('app/receipt', ['title' => 'Struk ' . $sale['sale_no'], 'paper' => Settings::get((int) $sale['company_id'], 'receipt_paper')], compact('sale'), 200, 'app/receipt-layout');
    exit;
}

// ---------------------------------------------------------------- Retur penjualan
if ($path === '/app/sales/returns' || preg_match('#^/app/sales/returns/(new|\d+)(/print)?$#', $path, $tm)) {
    $sub = $tm[1] ?? null;
    if ($sub === 'new') {
        [$user, $branch] = $storeContext('sales', 'returns');
    } else {
        $user = $requireAuth();
    }
    $module = Modules::find('sales', 'returns');
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], compact('user', 'module'), 403);
    }
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $companyId = (int) $user['company_id'];
    $scope = $saleScope($user);

    // Form retur dari transaksi asal.
    if ($sub === 'new' && !Auth::can('sales.returns.manage')) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($sub === 'new') {
        $shift = Pos::openShift($user, (int) $branch['id']);
        $sale = Pos::findSale($companyId, (int) ($_GET['sale'] ?? $_POST['sale_id'] ?? 0), [(int) $branch['id']]);
        $errors = null;
        if ($sale && $method === 'POST') {
            try {
                if (!$shift) {
                    throw new PosError('Buka shift kasir terlebih dahulu untuk memproses retur.');
                }
                $qtys = is_array($_POST['qty'] ?? null) ? array_map(fn ($v) => is_string($v) ? trim($v) : '', $_POST['qty']) : [];
                $r = Sales::createReturn($user, $branch, $shift, (int) $sale['id'], $qtys, input('reason'), input('condition'), input('refund_method'));
                Audit::log('sales.return', $companyId, (int) $user['id'], 'sales_return', (string) $r['return_id'], ['return_no' => $r['return_no'], 'sale_no' => $sale['sale_no']]);
                if (input('refund_method') === Pos::EXCHANGE) {
                    flash('success', "Retur {$r['return_no']} tersimpan. Kredit tukar Rp " . Num::format($r['refund']) . ' siap dipakai untuk barang pengganti.');
                    redirect('/app/sales/pos?exchange=' . $r['return_id']);
                }
                flash('success', "Retur {$r['return_no']} tersimpan. Kembalikan dana Rp " . Num::format($r['refund']) . ' ke pelanggan.');
                redirect('/app/sales/returns/' . $r['return_id']);
            } catch (PosError $ex) {
                $errors = $ex->getMessage();
            }
        }
        $lines = $sale ? Sales::returnableLines((int) $sale['id']) : [];
        $blocker = $sale ? Sales::returnBlocker($user, $sale) : null;
        // Cari transaksi lewat nomor bila belum dipilih.
        $found = [];
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 40);
        if (!$sale && $q !== '') {
            $stmt = db()->prepare("SELECT id, sale_no, customer_name, total, created_at FROM sales WHERE company_id = ? AND branch_id = ?
                AND status = 'completed' AND (sale_no LIKE ? OR customer_name LIKE ?) ORDER BY id DESC LIMIT 20");
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $stmt->execute([$companyId, $branch['id'], $like, $like]);
            $found = $stmt->fetchAll();
        }
        $module = $module + ['crumb' => 'Retur baru'];
        $appPage('return-form', 'Retur Baru', compact('user', 'module', 'branch', 'shift', 'sale', 'lines', 'blocker', 'errors', 'found', 'q'), $errors ? 422 : 200);
    }

    if ($sub !== null) {
        $ret = Sales::findReturn($companyId, (int) $sub, $scope);
        if (!$ret) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if (!empty($tm[2])) {
            render('app/return-receipt', ['title' => 'Retur ' . $ret['return_no']], compact('ret'), 200, 'app/receipt-layout');
            exit;
        }
        if ($method === 'POST' && input('action') === 'exchange_cash') {
            try {
                $shift = $user['branch'] ? Pos::openShift($user, (int) $user['branch']['id']) : null;
                if (!$shift || !Auth::can('sales.returns.manage')) {
                    throw new PosError('Buka shift kasir di cabang retur ini untuk mencairkan kredit tukar.');
                }
                Sales::cashOutExchange($user, $shift, (int) $ret['id']);
                Audit::log('sales.exchange_cashed', $companyId, (int) $user['id'], 'sales_return', (string) $ret['id'], ['return_no' => $ret['return_no'], 'amount' => $ret['refund_amount']]);
                flash('success', 'Kredit tukar dicairkan. Serahkan Rp ' . Num::format((string) $ret['refund_amount']) . ' tunai ke pelanggan.');
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/sales/returns/' . $ret['id']);
        }
        $module = $module + ['crumb' => $ret['return_no']];
        $appPage('return-detail', $ret['return_no'], compact('user', 'module', 'ret'));
    }

    $filter = ['from' => (string) ($_GET['from'] ?? date('Y-m-01')), 'to' => (string) ($_GET['to'] ?? date('Y-m-d'))];
    $where = ['r.company_id = ?'];
    $params = [$companyId];
    if ($scope !== null) {
        $where[] = 'r.branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($params, ...$scope);
    }
    foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
        $d = DateTime::createFromFormat('!Y-m-d', $filter[$k]);
        if ($d && $d->format('Y-m-d') === $filter[$k]) {
            if ($k === 'to') {
                $d->modify('+1 day');
            }
            $where[] = "r.created_at $op ?";
            $params[] = $d->format('Y-m-d H:i:s');
        } else {
            $filter[$k] = '';
        }
    }
    $stmt = db()->prepare('SELECT r.*, s.sale_no, s.customer_name, b.name AS branch_name, u.name AS created_by_name
        FROM sales_returns r JOIN sales s ON s.id = r.sale_id JOIN branches b ON b.id = r.branch_id JOIN users u ON u.id = r.created_by
        WHERE ' . implode(' AND ', $where) . ' ORDER BY r.id DESC LIMIT 200');
    $stmt->execute($params);
    $returns = $stmt->fetchAll();
    $appPage('returns', $module['label'], compact('user', 'module', 'returns', 'filter'));
}

// ---------------------------------------------------------------- Sales order
if ($path === '/app/sales/orders' || preg_match('#^/app/sales/orders/(new|\d+)$#', $path, $om)) {
    $sub = $om[1] ?? null;
    if ($sub === 'new') {
        [$user, $branch] = $storeContext('sales', 'orders');
    } else {
        $user = $requireAuth();
    }
    $module = Modules::find('sales', 'orders');
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], compact('user', 'module'), 403);
    }
    if (!Auth::can($module['permission']) || $user['company_id'] === null) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $companyId = (int) $user['company_id'];
    $scope = $saleScope($user);

    if ($sub === 'new' && !Auth::can('sales.orders.manage')) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($sub === 'new') {
        $shift = Pos::openShift($user, (int) $branch['id']);
        if ($method === 'POST') {
            try {
                $r = Sales::createOrder($user, $branch, $shift, json_input());
                Audit::log('sales.order_created', $companyId, (int) $user['id'], 'sales_order', (string) $r['order_id'], ['order_no' => $r['order_no']]);
                flash('success', "Pesanan {$r['order_no']} tersimpan. Stok sudah direservasi.");
                json_response(['ok' => true, 'url' => '/app/sales/orders/' . $r['order_id']]);
            } catch (PosError $ex) {
                json_response(['error' => $ex->getMessage()], 422);
            }
        }
        $module = $module + ['crumb' => 'Pesanan baru'];
        $appPage('order-form', 'Pesanan Baru', compact('user', 'module', 'branch', 'shift'));
    }

    if ($sub !== null) {
        $order = Sales::findOrder($companyId, (int) $sub, $scope);
        if (!$order) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $inBranch = $user['branch'] && (int) $user['branch']['id'] === (int) $order['branch_id'];
        $shift = $inBranch ? Pos::openShift($user, (int) $order['branch_id']) : null;
        if ($method === 'POST' && input('action') === 'ready') {
            try {
                if (!Auth::can('sales.orders.manage') || !$inBranch) {
                    throw new PosError('Masuk ke cabang pesanan ini untuk menandai siap diambil.');
                }
                if ($order['status'] !== 'open') {
                    throw new PosError('Pesanan sudah tidak aktif.');
                }
                db()->prepare('UPDATE sales_orders SET ready_at = ? WHERE id = ?')->execute([now(), $order['id']]);
                $sent = Messaging::wants($companyId, 'order_ready') && $order['customer_phone'] && Messaging::send($companyId, (string) $order['customer_phone'],
                    "Halo {$order['customer_name']}, pesanan {$order['order_no']} di {$order['branch_name']} sudah siap diambil."
                    . ((float) $order['dp_amount'] > 0 ? ' Sisa pembayaran: Rp ' . Num::format(bcsub($order['subtotal'], $order['dp_amount'], 2)) . '.' : '')
                    . ($order['due_date'] ? ' Mohon diambil sebelum ' . format_date($order['due_date']) . '.' : '') . ' Terima kasih.', 'order_ready');
                Audit::log('sales.order_ready', $companyId, (int) $user['id'], 'sales_order', (string) $order['id'], ['order_no' => $order['order_no'], 'whatsapp' => $sent]);
                flash('success', 'Pesanan ditandai siap diambil' . ($sent ? ' dan pelanggan diberi tahu lewat WhatsApp.' : '.'));
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/sales/orders/' . $order['id']);
        }
        if ($method === 'POST' && input('action') === 'cancel') {
            try {
                if (!Auth::can('sales.orders.manage')) {
                    throw new PosError('Anda tidak memiliki izin untuk membatalkan pesanan.');
                }
                if (!$inBranch) {
                    throw new PosError('Masuk ke cabang pesanan ini untuk membatalkannya.');
                }
                Sales::cancelOrder($user, $user['branch'], $shift, (int) $order['id'], input('reason'), input('refund_method'));
                Audit::log('sales.order_cancelled', $companyId, (int) $user['id'], 'sales_order', (string) $order['id'], ['order_no' => $order['order_no']]);
                flash('success', "Pesanan {$order['order_no']} dibatalkan dan reservasi stok dilepas.");
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/sales/orders/' . $order['id']);
        }
        $module = $module + ['crumb' => $order['order_no']];
        $appPage('order-detail', $order['order_no'], compact('user', 'module', 'order', 'inBranch', 'shift'));
    }

    $filter = ['status' => (string) ($_GET['status'] ?? 'open'), 'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 40)];
    $where = ['o.company_id = ?'];
    $params = [$companyId];
    if ($scope !== null) {
        $where[] = 'o.branch_id IN (' . implode(',', array_fill(0, count($scope), '?')) . ')';
        array_push($params, ...$scope);
    }
    if (in_array($filter['status'], ['open', 'completed', 'cancelled'], true)) {
        $where[] = 'o.status = ?';
        $params[] = $filter['status'];
    } else {
        $filter['status'] = '';
    }
    if ($filter['q'] !== '') {
        $where[] = '(o.order_no LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    $stmt = db()->prepare('SELECT o.*, b.name AS branch_name, (SELECT COUNT(*) FROM sales_order_lines l WHERE l.order_id = o.id) AS items
        FROM sales_orders o JOIN branches b ON b.id = o.branch_id WHERE ' . implode(' AND ', $where) . ' ORDER BY o.id DESC LIMIT 200');
    $stmt->execute($params);
    $orders = $stmt->fetchAll();
    $appPage('orders', $module['label'], compact('user', 'module', 'orders', 'filter'));
}
