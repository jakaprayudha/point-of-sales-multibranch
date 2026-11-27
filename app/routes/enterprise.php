<?php
declare(strict_types=1);

/**
 * Fase 6: Demand Forecast, Bin Locations, Cycle Count, Wave Picking, Accounting Export, Integrations & API.
 * Dimuat dari routes/app.php setelah routes/stock.php (memakai $opsContext dan $deny).
 * @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth @var Closure $opsContext @var Closure $deny
 */

// ---------------------------------------------------------------- Demand Forecast
if ($path === '/app/inventory/forecast') {
    [$user, $module, $companyId, $canManage] = $opsContext('inventory', 'forecast', 'any');
    $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
    $isStore = Company::kind($branch['type']) === 'store';
    $horizon = in_array((int) ($_GET['horizon'] ?? 14), [7, 14, 30], true) ? (int) ($_GET['horizon'] ?? 14) : 14;
    if ($method === 'POST') {
        $pick = array_filter(is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [], fn ($q) => trim((string) $q) !== '' && (float) str_replace(',', '.', (string) $q) > 0);
        try {
            $lines = [];
            foreach ($pick as $vid => $q) {
                $lines[] = ['variant_id' => (int) $vid, 'qty' => str_replace(',', '.', trim((string) $q)), 'note' => 'Saran forecast'];
            }
            if (!$lines) {
                throw new PosError('Centang minimal satu barang dengan jumlah saran.');
            }
            if ($isStore) {
                if (!Auth::can('transfers.requests.manage')) {
                    throw new PosError('Anda tidak memiliki izin membuat permintaan transfer.');
                }
                // Gudang asal harus gudang aktif perusahaan ini; Transfer::create memeriksa sisanya.
                $stmt = db()->prepare("SELECT id FROM branches WHERE id = ? AND company_id = ? AND type <> 'branch' AND is_active = 1");
                $stmt->execute([(int) input('from_branch'), $companyId]);
                $from = (int) $stmt->fetchColumn() ?: throw new PosError('Pilih gudang asal.');
                $id = Transfer::create($user, $from, (int) $branch['id'], $lines, 'Dibuat dari saran Demand Forecast');
                Audit::log('transfers.created', $companyId, (int) $user['id'], 'transfer', (string) $id, ['source' => 'forecast']);
                flash('success', 'Permintaan transfer dibuat dari ' . count($lines) . ' saran forecast.');
                redirect("/app/transfers/requests/$id");
            }
            if (!Auth::can('purchasing.requests.manage')) {
                throw new PosError('Anda tidak memiliki izin membuat Purchase Request.');
            }
            $id = Purchasing::createPr($user, $branch, $lines, date('Y-m-d', clock() + 7 * 86400), 'Dibuat dari saran Demand Forecast');
            Audit::log('purchasing.pr_created', $companyId, (int) $user['id'], 'purchase_request', (string) $id, ['source' => 'forecast']);
            flash('success', 'Purchase Request dibuat dari ' . count($lines) . ' saran forecast dan menunggu persetujuan kantor pusat.');
            redirect("/app/purchasing/requests/$id");
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            redirect('/app/inventory/forecast?horizon=' . $horizon);
        }
    }
    $fc = Forecast::forBranch($companyId, $branch, $horizon);
    $stmt = db()->prepare("SELECT id, name, code FROM branches WHERE company_id = ? AND type <> 'branch' AND is_active = 1 ORDER BY id");
    $stmt->execute([$companyId]);
    $warehouses = $stmt->fetchAll();
    $canAct = $isStore ? Auth::can('transfers.requests.manage') : Auth::can('purchasing.requests.manage');
    $appPage('forecast', $module['label'], compact('user', 'module', 'branch', 'fc', 'horizon', 'isStore', 'warehouses', 'canAct'));
}

// ---------------------------------------------------------------- Bin Locations
if ($path === '/app/warehouse/bins') {
    [$user, $module, $companyId, $canManage] = $opsContext('warehouse', 'bins', 'warehouse');
    $branchId = (int) $user['branch']['id'];
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin mengelola lokasi rak.');
            }
            $action = input('action');
            if ($action === 'generate') {
                $cap = trim(input('capacity'));
                $n = Warehouse::generateBins($companyId, $branchId, input('zone'), (int) input('racks'), (int) input('levels'), $cap === '' ? null : (int) $cap);
                flash('success', "$n rak baru dibuat di zona " . strtoupper(input('zone')) . '.');
            } elseif ($action === 'save') {
                Warehouse::saveBin($companyId, $branchId, input('code'), input('zone'), input('capacity'), input('note'));
                flash('success', 'Rak ' . strtoupper(input('code')) . ' disimpan.');
            } elseif ($action === 'toggle') {
                db()->prepare('UPDATE warehouse_bins SET is_active = 1 - is_active, updated_at = ? WHERE id = ? AND branch_id = ?')->execute([now(), (int) input('id'), $branchId]);
                flash('success', 'Status rak diperbarui.');
            }
            Audit::log('warehouse.bins_updated', $companyId, (int) $user['id'], 'branch', (string) $branchId, ['action' => $action]);
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/warehouse/bins');
    }
    $bins = Warehouse::bins($companyId, $branchId);
    $appPage('bins', $module['label'], compact('user', 'module', 'bins', 'canManage'));
}

// ---------------------------------------------------------------- Cycle Count
if ($path === '/app/warehouse/cycle') {
    [$user, $module, $companyId, $canManage] = $opsContext('warehouse', 'cycle', 'warehouse');
    $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
    if ($method === 'POST') {
        try {
            if (input('action') === 'intervals') {
                if ($user['scope'] !== 'company' || !$canManage) {
                    throw new PosError('Interval cycle count diatur kantor pusat.');
                }
                $vals = [];
                foreach (['a', 'b', 'c'] as $c) {
                    $d = (int) input("cycle_days_$c");
                    if ($d < 7 || $d > 365) {
                        throw new PosError('Interval 7–365 hari untuk setiap kelas.');
                    }
                    $vals["cycle_days_$c"] = (string) $d;
                }
                Settings::save($companyId, $vals, (int) $user['id']);
                flash('success', 'Interval cycle count disimpan.');
            } else {
                if (!Auth::can('inventory.opname.manage')) {
                    throw new PosError('Anda tidak memiliki izin membuat opname.');
                }
                $ids = array_map('intval', is_array($_POST['variant'] ?? null) ? $_POST['variant'] : []);
                if (!$ids) {
                    throw new PosError('Pilih barang yang akan dihitung.');
                }
                $id = Stock::createOpname($user, $branch, 'cycle', 0, array_slice($ids, 0, 200), true, 'Cycle count ABC');
                Audit::log('inventory.opname_created', $companyId, (int) $user['id'], 'opname', (string) $id, ['scope' => 'cycle', 'items' => count($ids)]);
                flash('success', 'Opname siklus dibuat (blind count) untuk ' . count($ids) . ' barang. Hitung dengan Mode scan di ponsel.');
                redirect("/app/inventory/opname/$id");
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/warehouse/cycle');
    }
    $schedule = Warehouse::cycleSchedule($companyId, (int) $branch['id']);
    $intervals = ['A' => Settings::int($companyId, 'cycle_days_a'), 'B' => Settings::int($companyId, 'cycle_days_b'), 'C' => Settings::int($companyId, 'cycle_days_c')];
    $appPage('cycle', $module['label'], compact('user', 'module', 'branch', 'schedule', 'intervals', 'canManage'));
}

// ---------------------------------------------------------------- Wave Picking
if ($path === '/app/warehouse/wave') {
    [$user, $module, $companyId, $canManage] = $opsContext('warehouse', 'picking', 'warehouse');
    $branchId = (int) $user['branch']['id'];
    $ids = array_map('intval', is_array($_REQUEST['t'] ?? null) ? $_REQUEST['t'] : []);
    if ($method === 'POST') {
        $errors = [];
        if (!$canManage) {
            $deny($user, $module);
        }
        $n = Warehouse::confirmWave($user, $branchId, $ids, $errors);
        flash($errors ? 'error' : 'success', "$n transfer selesai di-picking." . ($errors ? ' Gagal: ' . implode(' ', $errors) : ' Lanjutkan ke Dispatch.'));
        redirect($n ? '/app/warehouse/dispatch' : '/app/warehouse/wave');
    }
    $wave = $ids ? Warehouse::wave($companyId, $branchId, $ids) : null;
    if ($wave && isset($_GET['print'])) {
        $transferIds = $ids;
        render('app/wave-print', ['title' => 'Wave picking ' . $user['branch']['code']], compact('wave', 'user', 'transferIds'), 200, 'app/doc-layout');
        exit;
    }
    $pickable = Warehouse::pickable($companyId, $branchId);
    $module = $module + ['crumb' => 'Wave picking'];
    $appPage('wave', 'Wave Picking', compact('user', 'module', 'pickable', 'wave', 'ids', 'canManage'));
}

// ---------------------------------------------------------------- Accounting Export
if ($path === '/app/finance/journal') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('finance', 'journal');
    $errors = [];
    if ($method === 'POST') {
        if (!$canManage || $user['scope'] !== 'company') {
            $deny($user, $module);
        }
        [$vals, $errors] = Settings::validateAccounts($_POST);
        if (!$errors) {
            $changed = Settings::save($companyId, $vals, (int) $user['id']);
            if ($changed) {
                Audit::log('company.accounts_updated', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
            }
            flash('success', $changed ? 'Pemetaan akun disimpan.' : 'Tidak ada perubahan.');
            redirect('/app/finance/journal#akun');
        }
    }
    $f = Reports::filter($_GET, $user, $scope);
    $mode = ($_GET['mode'] ?? 'summary') === 'detail' ? 'detail' : 'summary';
    $entries = Journal::entries($companyId, $f['branches'], $f['from'], $f['to']);
    $unbalanced = Journal::unbalanced($entries);
    $shown = $mode === 'summary' ? Journal::summarize($entries) : $entries;
    $spec = Journal::spec($companyId, $shown);
    $export = (string) ($_GET['export'] ?? '');
    if (in_array($export, ['csv', 'xlsx'], true)) {
        Audit::log('reports.exported', $companyId, (int) $user['id'], 'report', 'journal', ['format' => $export, 'from' => $f['from'], 'to' => $f['to'], 'mode' => $mode, 'rows' => count($spec['rows'])]);
        $name = 'joinner-jurnal-' . str_replace('-', '', $f['from']) . '-' . str_replace('-', '', $f['to']);
        $head = [$user['company_name'] . ' · Jurnal umum (' . ($mode === 'summary' ? 'ringkas harian' : 'per dokumen') . ')', 'Periode ' . format_date($f['from']) . ' – ' . format_date($f['to'])];
        $export === 'csv' ? Export::csv($spec, $name, $head) : Export::xlsx($spec, $name, 'Jurnal', $head);
    }
    // Ringkasan per sumber dan per akun.
    $bySource = [];
    foreach ($entries as $e) {
        $bySource[$e['source']]['n'] = ($bySource[$e['source']]['n'] ?? 0) + 1;
        $bySource[$e['source']]['amount'] = ($bySource[$e['source']]['amount'] ?? 0) + array_sum(array_column($e['lines'], 1));
    }
    $byAccount = [];
    foreach ($entries as $e) {
        foreach ($e['lines'] as [$a, $d, $c]) {
            $byAccount[$a] = [($byAccount[$a][0] ?? 0) + $d, ($byAccount[$a][1] ?? 0) + $c];
        }
    }
    $accounts = array_intersect_key(Settings::all($companyId), Settings::ACCOUNTS);
    if ($errors) {
        $accounts = $vals + $accounts;
    }
    $appPage('journal', $module['label'], compact('user', 'module', 'f', 'mode', 'spec', 'bySource', 'byAccount', 'unbalanced', 'accounts', 'errors', 'canManage'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Integrations & API
if ($path === '/app/admin/integrations') {
    [$user, $module, $companyId, $canManage] = $opsContext('admin', 'integrations');
    $newKey = null;
    $importResult = null;
    if ($method === 'POST') {
        if (!$canManage || $user['scope'] !== 'company') {
            $deny($user, $module);
        }
        try {
            $action = input('action');
            if ($action === 'create_key') {
                $k = Integrations::createKey($user, input('name'), (int) input('branch_id'));
                Audit::log('company.api_key_created', $companyId, (int) $user['id'], 'api_key', (string) $k['id'], ['name' => input('name')]);
                $newKey = $k['key'];
            } elseif ($action === 'revoke') {
                Integrations::revoke($companyId, (int) input('id'));
                Audit::log('company.api_key_revoked', $companyId, (int) $user['id'], 'api_key', input('id'));
                flash('success', 'Kunci API dicabut. Aplikasi yang memakainya tidak dapat mengakses lagi.');
                redirect('/app/admin/integrations');
            } elseif ($action === 'import') {
                $file = $_FILES['file'] ?? null;
                if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
                    throw new PosError('Pilih file CSV (maksimal 2 MB).');
                }
                $branch = Company::findBranch($companyId, (int) input('branch_id'));
                if (!$branch || Company::kind($branch['type']) !== 'store') {
                    throw new PosError('Pilih cabang pemenuhan pesanan.');
                }
                $importResult = Integrations::importCsv(['company_id' => $companyId, 'created_by' => $user['id'], 'branch_id' => $branch['id']], $file['tmp_name']);
                Audit::log('sales.orders_imported', $companyId, (int) $user['id'], 'branch', (string) $branch['id'],
                    ['orders' => count($importResult), 'ok' => count(array_filter($importResult, fn ($r) => $r['ok']))]);
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            redirect('/app/admin/integrations');
        }
    }
    $keys = Integrations::keys($companyId);
    $stores = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store');
    $stmt = db()->prepare("SELECT o.id, o.order_no, o.channel, o.external_ref, o.status, o.subtotal, o.created_at, b.code AS branch_code, s.sale_no
        FROM sales_orders o JOIN branches b ON b.id = o.branch_id LEFT JOIN sales s ON s.id = o.sale_id WHERE o.company_id = ? AND o.channel <> 'store' ORDER BY o.id DESC LIMIT 30");
    $stmt->execute([$companyId]);
    $orders = $stmt->fetchAll();
    $baseUrl = rtrim((string) config('base_url', ''), '/') ?: ((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $appPage('integrations', $module['label'], compact('user', 'module', 'keys', 'stores', 'orders', 'newKey', 'importResult', 'canManage', 'baseUrl'));
}

// ---------------------------------------------------------------- Purchase Returns (retur ke supplier)
if ($path === '/app/purchasing/returns' || preg_match('#^/app/purchasing/returns/(new|\d+)(/print)?$#', $path, $prm)) {
    $sub = $prm[1] ?? null;
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('purchasing', 'returns', $sub === 'new' ? 'warehouse' : null);
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
        $supplierId = (int) ($_REQUEST['supplier_id'] ?? 0);
        $error = null;
        if ($method === 'POST') {
            try {
                $r = Purchasing::createReturn($user, $branch, [
                    'supplier_id' => $supplierId, 'rolls' => is_array($_POST['rolls'] ?? null) ? $_POST['rolls'] : [],
                    'pcs' => is_array($_POST['pcs'] ?? null) ? $_POST['pcs'] : [], 'reason' => input('reason'), 'note' => input('note'),
                    'settlement' => input('settlement'), 'refund_method' => input('refund_method'),
                ]);
                Audit::log('purchasing.return_created', $companyId, (int) $user['id'], 'purchase_return', (string) $r['id'], ['return_no' => $r['return_no'], 'total' => $r['total']]);
                flash('success', "Retur {$r['return_no']} dicatat senilai " . rp($r['total']) . '. Stok sudah keluar dari gudang.');
                redirect("/app/purchasing/returns/{$r['id']}");
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $suppliers = Purchasing::suppliers($companyId, '', 'active');
        $supplier = $supplierId ? Purchasing::findSupplier($companyId, $supplierId) : null;
        $rolls = $supplier ? Purchasing::returnableRolls($companyId, (int) $branch['id'], $supplierId) : [];
        $stmt = db()->prepare("SELECT v.id, v.sku, v.color_name, v.pattern, p.name AS product_name, b.qty FROM inventory_balances b JOIN product_variants v ON v.id = b.variant_id
            JOIN products p ON p.id = v.product_id WHERE b.branch_id = ? AND b.qty > 0 AND p.sell_mode = 'unit' ORDER BY p.name");
        $stmt->execute([$branch['id']]);
        $pcsItems = $supplier ? $stmt->fetchAll() : [];
        $openPayable = '0';
        if ($supplier) {
            $stmt = db()->prepare("SELECT COALESCE(SUM(amount - paid_amount), 0) FROM payables WHERE company_id = ? AND supplier_id = ? AND status = 'open'");
            $stmt->execute([$companyId, $supplierId]);
            $openPayable = (string) $stmt->fetchColumn();
        }
        $module = $module + ['crumb' => 'Retur baru'];
        $appPage('purchase-return-form', 'Retur Pembelian Baru', compact('user', 'module', 'branch', 'suppliers', 'supplier', 'rolls', 'pcsItems', 'openPayable', 'error'), $error ? 422 : 200);
    }
    if ($sub !== null) {
        $ret = Purchasing::findReturn($companyId, (int) $sub, $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches'])));
        if (!$ret) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if (!empty($prm[2])) {
            render('app/purchase-return-print', ['title' => $ret['return_no']], ['ret' => $ret, 'cfg' => Settings::all($companyId)], 200, 'app/doc-layout');
            exit;
        }
        $module = $module + ['crumb' => $ret['return_no']];
        $appPage('purchase-return', $ret['return_no'], compact('user', 'module', 'ret'));
    }
    $returns = Purchasing::returns($companyId, $user['scope'] === 'company' && !$user['branch'] ? null : $scope);
    $appPage('purchase-returns', $module['label'], compact('user', 'module', 'returns', 'canManage'));
}

// ---------------------------------------------------------------- Expenses (biaya operasional)
if ($path === '/app/finance/expenses') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('finance', 'expenses');
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin mencatat biaya.');
            }
            $action = input('action');
            if ($action === 'create') {
                if ($user['branch'] === null) {
                    throw new PosError('Pilih lokasi di topbar untuk mencatat biaya.');
                }
                $r = Expenses::create($user, Company::findBranch($companyId, (int) $user['branch']['id']), $_POST);
                Audit::log('finance.expense_created', $companyId, (int) $user['id'], 'expense', (string) $r['id'], ['expense_no' => $r['expense_no'], 'amount' => input('amount')]);
                flash('success', "Biaya {$r['expense_no']} dicatat.");
            } elseif ($action === 'void') {
                $e = Expenses::void($user, (int) input('id'), input('reason'));
                Audit::log('finance.expense_voided', $companyId, (int) $user['id'], 'expense', (string) $e['id'], ['expense_no' => $e['expense_no'], 'reason' => input('reason')]);
                flash('success', "Biaya {$e['expense_no']} dibatalkan.");
            } elseif ($action === 'category') {
                if ($user['scope'] !== 'company') {
                    throw new PosError('Kategori biaya diatur kantor pusat.');
                }
                $name = trim(input('name'));
                $code = trim(input('account_code'));
                if ($name === '' || mb_strlen($name) > 80 || ($code !== '' && !preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]{0,19}$/D', $code))) {
                    throw new PosError('Nama kategori 1–80 karakter; kode akun huruf/angka/titik/tanda hubung.');
                }
                db()->prepare('INSERT INTO expense_categories (company_id, name, account_code, is_active, created_at) VALUES (?, ?, ?, 1, ?)
                    ON DUPLICATE KEY UPDATE account_code = VALUES(account_code), is_active = 1')->execute([$companyId, $name, $code ?: null, now()]);
                flash('success', "Kategori $name disimpan.");
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/expenses?' . http_build_query(array_filter(['range' => $_GET['range'] ?? null, 'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null])));
    }
    $f = Reports::filter($_GET, $user, $scope);
    $data_ = Expenses::list($companyId, $f['branches'], $f['from'], $f['to']);
    $categories = Expenses::categories($companyId);
    $shift = $user['branch'] ? Pos::openShift($user, (int) $user['branch']['id']) : null;
    $appPage('expenses', $module['label'], ['user' => $user, 'module' => $module, 'f' => $f, 'list' => $data_, 'categories' => $categories, 'canManage' => $canManage, 'shift' => $shift]);
}

// ---------------------------------------------------------------- Daily Closing (laporan tutup harian)
if ($path === '/app/finance/closing') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('finance', 'closing');
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_REQUEST['date'] ?? '')) ? (string) $_REQUEST['date'] : today();
    $date = min($date, today());
    $branchId = $user['branch'] ? (int) $user['branch']['id'] : (int) ($_GET['branch'] ?? 0);
    $stores = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store');
    if ($branchId && !isset($stores[$branchId])) {
        $branchId = 0;
    }
    if ($method === 'POST') {
        try {
            if (!$canManage || !$branchId) {
                throw new PosError('Pilih cabang dan pastikan Anda memiliki izin mengirim laporan tutup.');
            }
            Closing::submit($user, Company::findBranch($companyId, $branchId), $date, input('note'));
            $cid = (int) db()->lastInsertId();
            Audit::log('finance.closing_submitted', $companyId, (int) $user['id'], 'closing', (string) $cid, ['date' => $date, 'branch_id' => $branchId]);
            flash('success', 'Laporan tutup ' . format_date($date) . ' dikirim ke kantor pusat.');
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/closing?date=' . $date . ($user['branch'] ? '' : '&branch=' . $branchId));
    }
    $report = $branchId ? Closing::build($companyId, $branchId, $date) : null;
    $branch = $branchId ? Company::findBranch($companyId, $branchId) : null;
    if ($report && isset($_GET['print'])) {
        render('app/closing-print', ['title' => 'Tutup harian ' . $branch['code'] . ' ' . $date], compact('report', 'branch', 'user'), 200, 'app/doc-layout');
        exit;
    }
    $branchStatus = !$user['branch'] ? Closing::status($companyId, array_keys($stores), $date) : [];
    $appPage('closing', $module['label'], compact('user', 'module', 'date', 'branch', 'report', 'branchStatus', 'canManage'));
}

// ---------------------------------------------------------------- Data Import (Excel/CSV)
if ($path === '/app/admin/import') {
    [$user, $module, $companyId, $canManage] = $opsContext('admin', 'import');
    $type = (string) ($_REQUEST['type'] ?? 'products');
    $type = isset(Import::TYPES[$type]) ? $type : 'products';
    if (isset($_GET['template'])) {
        $cols = Import::template($type);
        $head = array_shift($cols);
        $spec = ['columns' => array_map(fn ($c) => [$c, $c, 'text'], $head), 'rows' => array_map(fn ($r) => array_combine($head, $r), $cols), 'totals' => []];
        $name = 'template-impor-' . $type;
        ($_GET['template'] === 'xlsx') ? Export::xlsx($spec, $name, Import::TYPES[$type][0], []) : Export::csv($spec, $name, []);
    }
    $result = null;
    $token = '';
    $filename = '';
    if ($method === 'POST') {
        if (!$canManage) {
            $deny($user, $module);
        }
        try {
            $action = input('action');
            $file = $_FILES['file'] ?? null;
            if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1048576) {
                    throw new PosError('Unggah file maksimal 5 MB.');
                }
                if (!in_array(strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)), ['xlsx', 'csv', 'txt'], true)) {
                    throw new PosError('Format file harus .xlsx atau .csv.');
                }
                $token = Import::stash($companyId, $file['tmp_name'], (string) $file['name']);
            } else {
                $token = input('token');
            }
            $stash = Import::stashed($companyId, $token) ?? throw new PosError('Pilih file Excel (.xlsx) atau CSV.');
            [$file, $filename] = $stash;
            $rows = Import::read($file, $filename);
            $commit = $action === 'import';
            $result = Import::run($user, $type, $rows, $filename, $commit);
            if ($commit && $result['ok']) {
                foreach ($result['audit'] as [$act, $etype, $eid, $meta]) {
                    Audit::log($act, $companyId, (int) $user['id'], $etype, $eid, $meta);
                }
                Audit::log('admin.data_imported', $companyId, (int) $user['id'], 'import', (string) $result['batch_id'],
                    ['type' => $type, 'file' => $filename, 'rows' => $result['rows'], 'created' => $result['created'], 'updated' => $result['updated']]);
                Import::forget($companyId, $token);
                flash('success', Import::TYPES[$type][0] . " diimpor: {$result['created']} baru, {$result['updated']} diperbarui dari {$result['rows']} baris.");
                redirect('/app/admin/import?type=' . $type);
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            redirect('/app/admin/import?type=' . $type);
        }
    }
    $history = Import::history($companyId);
    $appPage('import', $module['label'], compact('user', 'module', 'type', 'result', 'token', 'filename', 'history', 'canManage'));
}

// ---------------------------------------------------------------- Loyalty (poin, tingkatan, voucher ulang tahun)
if ($path === '/app/customers/loyalty') {
    [$user, $module, $companyId, $canManage] = $opsContext('customers', 'loyalty');
    $isHo = $user['scope'] === 'company';
    $errors = [];
    if ($method === 'POST') {
        if (!$canManage || !$isHo) {
            $deny($user, $module);
        }
        $action = input('action');
        try {
            if ($action === 'settings') {
                [$errors, $changed] = Loyalty::saveSettings($companyId, $_POST, (int) $user['id']);
                if (!$errors) {
                    if ($changed) {
                        Audit::log('customers.loyalty_updated', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
                    }
                    flash('success', $changed ? 'Pengaturan loyalitas disimpan.' : 'Tidak ada perubahan.');
                    redirect('/app/customers/loyalty');
                }
            } elseif ($action === 'tier') {
                Loyalty::saveTier($companyId, (int) input('id') ?: null, input('name'), input('min_spend'), input('multiplier'));
                Audit::log('customers.loyalty_updated', $companyId, (int) $user['id'], 'loyalty_tier', input('id') ?: null, ['name' => input('name'), 'min_spend' => input('min_spend'), 'multiplier' => input('multiplier')]);
                flash('success', 'Tingkatan ' . input('name') . ' disimpan.');
                redirect('/app/customers/loyalty#tingkatan');
            } elseif ($action === 'tier_delete') {
                Loyalty::deleteTier($companyId, (int) input('id'));
                Audit::log('customers.loyalty_updated', $companyId, (int) $user['id'], 'loyalty_tier', input('id'), ['deleted' => true]);
                flash('success', 'Tingkatan dihapus.');
                redirect('/app/customers/loyalty#tingkatan');
            } elseif ($action === 'birthdays') {
                $n = Loyalty::birthdays($companyId);
                flash('success', $n ? "$n voucher ulang tahun dibuat untuk hari ini." : 'Tidak ada pelanggan berulang tahun hari ini yang belum menerima voucher.');
                redirect('/app/customers/loyalty');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            redirect('/app/customers/loyalty');
        }
    }
    $cfg = Settings::all($companyId);
    $q = trim((string) ($_GET['q'] ?? ''));
    $members = Loyalty::members($companyId, $q);
    $tiers = Loyalty::tiers($companyId);
    $stats = Loyalty::stats($companyId);
    $stmt = db()->prepare("SELECT id, name, birth_date FROM customers WHERE company_id = ? AND is_active = 1 AND MONTH(birth_date) = ? ORDER BY DAY(birth_date) LIMIT 50");
    $stmt->execute([$companyId, (int) date('n', clock())]);
    $birthdays = $stmt->fetchAll();
    $appPage('loyalty', $module['label'], compact('user', 'module', 'cfg', 'errors', 'members', 'tiers', 'stats', 'birthdays', 'q', 'canManage', 'isHo'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Staff Performance (target & komisi)
if ($path === '/app/reports/staff') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('reports', 'staff');
    $period = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', (string) ($_REQUEST['month'] ?? '')) ? (string) $_REQUEST['month'] : date('Y-m', clock());
    $edit = $canManage && $user['scope'] === 'company';
    if ($method === 'POST') {
        if (!$edit) {
            $deny($user, $module);
        }
        try {
            if (input('action') === 'targets') {
                $n = Staff::saveTargets($user, $period, is_array($_POST['target'] ?? null) ? $_POST['target'] : []);
                Audit::log('reports.staff_targets_updated', $companyId, (int) $user['id'], 'staff_target', $period, ['users' => $n]);
                flash('success', "Target staf $period disimpan.");
            } elseif (input('action') === 'rates') {
                $changed = Staff::saveRates($companyId, $_POST, (int) $user['id']);
                if ($changed) {
                    Audit::log('reports.commission_updated', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed, 'base' => input('commission_pct'), 'bonus' => input('commission_bonus_pct')]);
                }
                flash('success', $changed ? 'Aturan komisi disimpan.' : 'Tidak ada perubahan.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/reports/staff?month=' . $period . (isset($_GET['branch']) ? '&branch=' . (int) $_GET['branch'] : ''));
    }
    // HO dapat memilih satu cabang; pengguna cabang mengikuti lokasi aktif.
    $stores = array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store');
    $branchId = (int) ($_GET['branch'] ?? 0);
    $ids = $user['branch'] ? [(int) $user['branch']['id']] : ($branchId && isset($stores[$branchId]) ? [$branchId] : array_map('intval', array_keys($stores)));
    $selfOnly = Staff::selfOnly($user);
    $rows = $ids ? Staff::performance($companyId, $ids, $period, $selfOnly ? (int) $user['id'] : null) : [];
    $rates = Staff::rates($companyId);
    if (($_GET['export'] ?? '') === 'csv') {
        $spec = ['columns' => [['name', 'Staf', 'text'], ['role', 'Peran', 'text'], ['branches', 'Lokasi', 'text'], ['trx', 'Transaksi', 'int'], ['gross', 'Penjualan', 'money'],
            ['returns', 'Retur', 'money'], ['net', 'Penjualan bersih', 'money'], ['target', 'Target', 'money'], ['pct', 'Capaian', 'pct'], ['commission', 'Komisi', 'money']],
            'rows' => $rows, 'totals' => []];
        Audit::log('reports.exported', $companyId, (int) $user['id'], 'report', 'staff', ['format' => 'csv', 'month' => $period, 'rows' => count($rows)]);
        Export::csv($spec, 'joinner-kinerja-staf-' . $period, [$user['company_name'] . ' · Kinerja & komisi staf · ' . $period,
            'Komisi dasar ' . $rates['base'] . '% · bonus target ' . $rates['bonus'] . '%']);
    }
    $appPage('staff', $module['label'], compact('user', 'module', 'period', 'rows', 'rates', 'stores', 'branchId', 'selfOnly', 'edit'));
}
