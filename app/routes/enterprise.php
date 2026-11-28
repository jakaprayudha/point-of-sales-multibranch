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
    if ($method === 'POST' && input('action') === 'auto_pr') {
        if ($user['scope'] !== 'company' || !Auth::can('purchasing.requests.manage')) {
            $deny($user, $module);
        }
        $day = (int) input('auto_pr_weekday');
        $changed = Settings::save($companyId, ['auto_pr_enabled' => input('auto_pr_enabled') === '1' ? '1' : '0', 'auto_pr_weekday' => (string) ($day >= 1 && $day <= 7 ? $day : 1)], (int) $user['id']);
        if ($changed) {
            Audit::log('purchasing.auto_pr_settings', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
        }
        flash('success', 'Pengaturan saran pembelian otomatis disimpan.');
        redirect('/app/inventory/forecast?horizon=' . $horizon);
    }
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
            } elseif (in_array($action, ['mp_add', 'mp_sync', 'mp_toggle', 'mp_delete'], true)) {
                if ($action === 'mp_add') {
                    $id = Marketplace::save($user, $_POST);
                    Audit::log('company.marketplace_added', $companyId, (int) $user['id'], 'marketplace', (string) $id, ['driver' => input('driver'), 'shop_id' => input('shop_id')]);
                    $r = Marketplace::sync(Marketplace::find($companyId, $id), true);
                    flash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Koneksi marketplace tersimpan dan tersinkron.' : 'Koneksi tersimpan, tetapi sinkron gagal: ' . $r['error']);
                } else {
                    $conn = Marketplace::find($companyId, (int) input('id')) ?? throw new PosError('Koneksi tidak ditemukan.');
                    if ($action === 'mp_sync') {
                        $r = Marketplace::sync($conn, true);
                        flash($r['ok'] ? 'success' : 'error', $r['ok'] ? "Sinkron selesai: {$r['orders']} pesanan baru, {$r['cancelled']} dibatalkan, {$r['stock']} SKU diperbarui stoknya." : 'Sinkron gagal: ' . $r['error']);
                    } elseif ($action === 'mp_toggle') {
                        db()->prepare('UPDATE marketplace_connections SET is_active = 1 - is_active WHERE id = ?')->execute([$conn['id']]);
                        flash('success', $conn['is_active'] ? 'Koneksi dijeda.' : 'Koneksi diaktifkan.');
                    } else {
                        db()->prepare('DELETE FROM marketplace_connections WHERE id = ?')->execute([$conn['id']]);
                        Audit::log('company.marketplace_removed', $companyId, (int) $user['id'], 'marketplace', (string) $conn['id'], ['label' => $conn['label']]);
                        flash('success', 'Koneksi dihapus. Pesanan yang sudah masuk tetap ada.');
                    }
                }
                redirect('/app/admin/integrations#marketplace');
            } elseif ($action === 'revoke') {
                Integrations::revoke($companyId, (int) input('id'));
                Audit::log('company.api_key_revoked', $companyId, (int) $user['id'], 'api_key', input('id'));
                flash('success', 'Kunci API dicabut. Aplikasi yang memakainya tidak dapat mengakses lagi.');
                redirect('/app/admin/integrations');
            } elseif ($action === 'whatsapp') {
                $vals = [];
                foreach (array_keys(Messaging::KINDS) as $k) {
                    $vals["wa_$k"] = in_array($k, (array) ($_POST['wa'] ?? []), true) ? '1' : '0';
                }
                $changed = Settings::save($companyId, $vals, (int) $user['id']);
                if ($changed) {
                    Audit::log('admin.whatsapp_updated', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
                }
                flash('success', 'Pengaturan WhatsApp disimpan.');
                redirect('/app/admin/integrations#whatsapp');
            } elseif ($action === 'catalog') {
                $mode = input('catalog_show_stock');
                $wa = trim(input('catalog_whatsapp'));
                if (!isset(PublicCatalog::STOCK_MODES[$mode])) {
                    throw new PosError('Pilih tampilan stok.');
                }
                if ($wa !== '' && !Messaging::normalize($wa)) {
                    throw new PosError('Nomor WhatsApp katalog tidak valid.');
                }
                $expiry = (int) input('collect_expiry_min');
                if (input('collect_enabled') === '1' && ($expiry < 10 || $expiry > 1440)) {
                    throw new PosError('Batas bayar click & collect 10–1440 menit.');
                }
                $collectOn = input('collect_enabled') === '1';
                $changed = Settings::save($companyId, ['catalog_enabled' => input('catalog_enabled') === '1' ? '1' : '0', 'catalog_show_prices' => input('catalog_show_prices') === '1' ? '1' : '0',
                    'catalog_show_stock' => $mode, 'catalog_whatsapp' => $wa, 'catalog_indexable' => input('catalog_indexable') === '1' ? '1' : '0',
                    'collect_enabled' => $collectOn ? '1' : '0', 'collect_pay' => input('collect_pay') === '1' ? '1' : '0', 'collect_expiry_min' => (string) max(10, $expiry ?: 60)]
                    + ($collectOn && Settings::get($companyId, 'collect_owner') === '' ? ['collect_owner' => (string) $user['id']] : []), (int) $user['id']);
                if ($changed) {
                    Audit::log('admin.catalog_updated', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
                }
                flash('success', 'Pengaturan katalog publik disimpan.');
                redirect('/app/admin/integrations#katalog');
            } elseif ($action === 'devices') {
                $baud = (int) input('meter_baud');
                if (!in_array($baud, [1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200], true)) {
                    throw new PosError('Pilih kecepatan port meteran.');
                }
                Settings::save($companyId, ['meter_baud' => (string) $baud], (int) $user['id']);
                flash('success', 'Pengaturan perangkat kasir disimpan.');
                redirect('/app/admin/integrations#perangkat');
            } elseif ($action === 'whatsapp_test') {
                if (!Messaging::send($companyId, input('phone'), 'Tes WhatsApp dari ' . $user['company_name'] . ' (Joinner POS).', 'test')) {
                    throw new PosError('Gateway belum diatur atau nomor tidak valid.');
                }
                Messaging::flush(5);
                flash('success', 'Pesan uji diproses. Lihat status di riwayat.');
                redirect('/app/admin/integrations#whatsapp');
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
    $waLog = Messaging::recent($companyId);
    $waCfg = Settings::all($companyId);
    $marketplaces = Marketplace::connections($companyId);
    $appPage('integrations', $module['label'], compact('user', 'module', 'keys', 'stores', 'orders', 'newKey', 'importResult', 'canManage', 'baseUrl', 'waLog', 'waCfg', 'marketplaces'));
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

// ---------------------------------------------------------------- Setoran bank
if ($path === '/app/finance/deposits') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('finance', 'deposits');
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin mengelola setoran.');
            }
            $action = input('action');
            if ($action === 'create') {
                if (!$user['branch'] || Company::kind($user['branch']['type']) !== 'store') {
                    throw new PosError('Pilih cabang di topbar untuk mencatat setoran.');
                }
                $r = Deposits::create($user, Company::findBranch($companyId, (int) $user['branch']['id']), $_POST);
                Audit::log('finance.deposit_created', $companyId, (int) $user['id'], 'deposit', (string) $r['id'], ['deposit_no' => $r['deposit_no'], 'amount' => $r['amount']]);
                flash('success', "Setoran {$r['deposit_no']} dicatat. Menunggu verifikasi kantor pusat.");
            } else {
                $d = Deposits::decide($user, (int) input('id'), $action, input('verify_note'));
                Audit::log($d['new_status'] === 'verified' ? 'finance.deposit_verified' : 'finance.deposit_voided', $companyId, (int) $user['id'], 'deposit', (string) $d['id'],
                    ['deposit_no' => $d['deposit_no'], 'note' => input('verify_note')]);
                flash('success', "Setoran {$d['deposit_no']} " . ($d['new_status'] === 'verified' ? 'diverifikasi.' : 'dibatalkan.'));
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/deposits' . (isset($_GET['status']) ? '?status=' . urlencode((string) $_GET['status']) : ''));
    }
    $f = Reports::filter($_GET + ['range' => '30d'], $user, $scope, 'store');
    $status = (string) ($_GET['status'] ?? '');
    $rows = Deposits::list($companyId, $f['branches'], $f['from'], $f['to'], $status);
    $balances = [];
    foreach ($f['branches'] as $bid) {
        $b = $user['branches'][$bid] ?? null;
        if ($b && Company::kind($b['type']) === 'store') {
            $balances[] = ['name' => $b['name'], 'code' => $b['code'], 'amount' => Deposits::undeposited($companyId, (int) $bid)];
        }
    }
    $appPage('deposits', $module['label'], compact('user', 'module', 'f', 'status', 'rows', 'balances', 'canManage'));
}

// ---------------------------------------------------------------- Kain sisa & susut potong
if ($path === '/app/inventory/remnants') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'remnants');
    $edit = $canManage && $user['scope'] === 'company';
    if ($method === 'POST') {
        if (!$edit) {
            $deny($user, $module);
        }
        try {
            $changed = Remnants::saveConfig($companyId, $_POST, (int) $user['id']);
            if ($changed) {
                Audit::log('inventory.remnant_settings', $companyId, (int) $user['id'], 'settings', null, ['max' => input('remnant_max_length'), 'pct' => input('remnant_discount_pct')]);
            }
            flash('success', $changed ? 'Pengaturan kain sisa disimpan.' : 'Tidak ada perubahan.');
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/inventory/remnants');
    }
    $f = Reports::filter($_GET + ['range' => '30d'], $user, $scope);
    $cfg = Remnants::config($companyId);
    $rows = Remnants::list($companyId, $f['branches']);
    $shrink = Remnants::shrinkage($companyId, $f['branches'], $f['from'], $f['to']);
    $appPage('remnants', $module['label'], compact('user', 'module', 'f', 'cfg', 'rows', 'shrink', 'edit'));
}

// ---------------------------------------------------------------- Pindai kode (QR label roll/rak, barcode varian)
if (preg_match('#^/app/scan/([A-Za-z0-9_.-]{1,60})$#', $path, $scm) || $path === '/app/scan') {
    $user = $requireAuth();
    $companyId = (int) $user['company_id'];
    $code = strtoupper(trim((string) ($scm[1] ?? ($_GET['c'] ?? ''))));
    $locIds = array_map('intval', array_keys($user['branches']));
    $inLoc = $locIds ? implode(',', $locIds) : '0';
    $bin = null;
    $rolls = [];
    if ($code !== '' && $companyId) {
        $stmt = db()->prepare("SELECT id FROM rolls WHERE company_id = ? AND roll_code = ? AND branch_id IN ($inLoc)");
        $stmt->execute([$companyId, $code]);
        if ($rid = (int) $stmt->fetchColumn()) {
            if (Auth::can('inventory.rolls.view')) {
                redirect("/app/inventory/rolls/$rid");
            }
            if (Auth::can('sales.pos.view')) {
                redirect('/app/sales/pos?q=' . rawurlencode($code));
            }
        }
        $stmt = db()->prepare("SELECT wb.*, b.name AS branch_name FROM warehouse_bins wb JOIN branches b ON b.id = wb.branch_id
            WHERE wb.company_id = ? AND wb.code = ? AND wb.branch_id IN ($inLoc) ORDER BY wb.branch_id = ? DESC LIMIT 1");
        $stmt->execute([$companyId, $code, (int) ($user['branch']['id'] ?? 0)]);
        if ($bin = $stmt->fetch() ?: null) {
            $stmt = db()->prepare("SELECT r.id, r.roll_code, r.remaining_length, r.status, v.sku, v.color_name, p.name FROM rolls r JOIN product_variants v ON v.id = r.variant_id
                JOIN products p ON p.id = v.product_id WHERE r.branch_id = ? AND r.bin_location = ? AND r.remaining_length > 0 AND r.status NOT IN ('empty', 'lost') ORDER BY p.name, r.roll_code");
            $stmt->execute([$bin['branch_id'], $bin['code']]);
            $rolls = $stmt->fetchAll();
        } else {
            $stmt = db()->prepare('SELECT id FROM product_variants WHERE company_id = ? AND (sku = ? OR barcode = ?) LIMIT 1');
            $stmt->execute([$companyId, $code, $code]);
            if (($vid = (int) $stmt->fetchColumn()) && Auth::can('inventory.ledger.view')) {
                redirect("/app/inventory/ledger?variant=$vid");
            }
        }
    }
    $appPage('scan', 'Pindai Kode', ['user' => $user, 'module' => null, 'code' => $code, 'bin' => $bin, 'rolls' => $rolls], $code !== '' && !$bin ? 404 : 200);
}

// ---------------------------------------------------------------- Gabung data ganda (pelanggan, varian)
if ($path === '/app/customers/merge' || $path === '/app/products/merge') {
    $kind = $path === '/app/customers/merge' ? 'customer' : 'variant';
    [$user, $module, $companyId, $canManage] = $kind === 'customer' ? $opsContext('customers', 'list') : $opsContext('products', 'variants');
    if (!$canManage || $user['scope'] !== 'company') {
        $deny($user, $module);
    }
    if ($method === 'POST') {
        try {
            $find = function (string $code) use ($kind, $companyId): int {
                $code = strtoupper(trim($code));
                $s = db()->prepare($kind === 'customer' ? 'SELECT id FROM customers WHERE company_id = ? AND code = ?' : 'SELECT id FROM product_variants WHERE company_id = ? AND sku = ?');
                $s->execute([$companyId, $code]);
                return (int) $s->fetchColumn() ?: throw new PosError(($kind === 'customer' ? 'Kode pelanggan ' : 'SKU ') . "$code tidak ditemukan.");
            };
            $src = (int) input('source_id') ?: $find(input('source'));
            $dst = (int) input('target_id') ?: $find(input('target'));
            if ($kind === 'customer') {
                $r = Merge::customers($user, $src, $dst);
                Audit::log('customers.merged', $companyId, (int) $user['id'], 'customer', (string) $dst, ['source' => $r['source']['code'], 'target' => $r['target']['code'], 'moved' => $r['moved']]);
                flash('success', "Pelanggan {$r['source']['code']} digabung ke {$r['target']['code']} {$r['target']['name']}.");
            } else {
                $r = Merge::variants($user, $src, $dst);
                Audit::log('products.variants_merged', $companyId, (int) $user['id'], 'variant', (string) $dst, ['source' => $r['source']['sku'], 'target' => $r['target']['sku'], 'moved' => $r['moved']]);
                flash('success', "Varian {$r['source']['sku']} digabung ke {$r['target']['sku']}.");
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect($path);
    }
    $groups = $kind === 'customer' ? Merge::customerDuplicates($companyId) : Merge::variantDuplicates($companyId);
    $appPage('merge', $kind === 'customer' ? 'Gabung Pelanggan' : 'Gabung Varian', compact('user', 'module', 'kind', 'groups'));
}

// ---------------------------------------------------------------- PPN & faktur pajak
if ($path === '/app/finance/tax' || preg_match('#^/app/finance/tax/(\d+)$#', $path, $txm)) {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('finance', 'tax');
    $edit = $canManage && $user['scope'] === 'company';
    if (isset($txm[1])) {
        $inv = Tax::find($companyId, (int) $txm[1]) ?? $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        render('app/tax-invoice', ['title' => 'Faktur pajak ' . $inv['sale_no']], ['inv' => $inv, 'cfg' => Settings::all($companyId), 'company' => $user['company_name']], 200, 'app/doc-layout');
        exit;
    }
    $f = Reports::filter($_GET + ['range' => 'mtd'], $user, $scope);
    if ($method === 'POST') {
        if (!$edit) {
            $deny($user, $module);
        }
        try {
            $action = input('action');
            if ($action === 'settings') {
                $rate = Num::parse(input('vat_rate'), 2);
                if ($rate === null || bccomp($rate, '50', 2) > 0) {
                    throw new PosError('Tarif PPN 0–50%.');
                }
                foreach (['vat_unit_m', 'vat_unit_pcs'] as $k) {
                    if (!preg_match('/^[A-Za-z0-9.]{1,20}$/D', input($k))) {
                        throw new PosError('Kode satuan Coretax tidak valid (mis. UM.0013).');
                    }
                }
                $changed = Settings::save($companyId, ['vat_pkp' => input('vat_pkp') === '1' ? '1' : '0', 'vat_rate' => rtrim(rtrim($rate, '0'), '.') ?: '0',
                    'vat_dpp_other' => input('vat_dpp_other') === '1' ? '1' : '0', 'vat_price_includes' => input('vat_price_includes') === '1' ? '1' : '0',
                    'vat_unit_m' => input('vat_unit_m'), 'vat_unit_pcs' => input('vat_unit_pcs')], (int) $user['id']);
                if ($changed) {
                    Audit::log('finance.tax_settings', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
                }
                flash('success', 'Pengaturan PPN disimpan.');
            } elseif ($action === 'create') {
                $n = Tax::create($user, is_array($_POST['sale'] ?? null) ? $_POST['sale'] : []);
                Audit::log('finance.tax_invoices_created', $companyId, (int) $user['id'], 'tax_invoice', null, ['count' => $n]);
                flash($n ? 'success' : 'info', $n ? "$n draf faktur dibuat." : 'Tidak ada penjualan baru yang dipilih.');
            } elseif ($action === 'export') {
                $ids = array_map('intval', is_array($_POST['inv'] ?? null) ? $_POST['inv'] : []);
                if (!$ids) {
                    throw new PosError('Pilih faktur yang akan diekspor.');
                }
                $xml = Tax::coretaxXml($companyId, $ids);
                $in = implode(',', array_fill(0, count($ids), '?'));
                db()->prepare("UPDATE tax_invoices SET status = 'exported', exported_at = ?, updated_at = ? WHERE company_id = ? AND status = 'draft' AND id IN ($in)")
                    ->execute(array_merge([now(), now(), $companyId], $ids));
                Audit::log('finance.tax_exported', $companyId, (int) $user['id'], 'tax_invoice', null, ['ids' => $ids]);
                header('Content-Type: application/xml; charset=utf-8');
                header('Content-Disposition: attachment; filename="coretax-faktur-' . date('Ymd-His', clock()) . '.xml"');
                echo $xml;
                exit;
            } elseif ($action === 'nsfp') {
                Tax::setNsfp($user, (int) input('id'), input('nsfp'));
                Audit::log('finance.tax_nsfp', $companyId, (int) $user['id'], 'tax_invoice', input('id'), ['nsfp' => input('nsfp')]);
                flash('success', 'NSFP dicatat.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/tax?' . http_build_query(array_filter(['range' => $_GET['range'] ?? null, 'from' => $_GET['from'] ?? null, 'to' => $_GET['to'] ?? null])));
    }
    $cfg = Settings::all($companyId);
    $pkp = Tax::pkp($companyId);
    $summary = $pkp ? Tax::summary($companyId, $f['from'], $f['to']) : null;
    $eligible = $pkp ? Tax::eligible($companyId, $f['from'], $f['to']) : [];
    $invoices = Tax::list($companyId, $f['from'], $f['to']);
    $appPage('tax', $module['label'], compact('user', 'module', 'f', 'cfg', 'pkp', 'summary', 'eligible', 'invoices', 'edit'));
}

// ---------------------------------------------------------------- Laba rugi & neraca
if ($path === '/app/reports/financials') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('reports', 'financials');
    $f = Reports::filter($_GET + ['range' => 'ytd'], $user, $scope);
    $view = ($_GET['view'] ?? '') === 'balance' ? 'balance' : 'pl';
    if ($view === 'pl') {
        // Maksimal 12 bulan per tampilan.
        $from = max($f['from'], date('Y-m-01', strtotime($f['to'] . ' -11 months')));
        $pl = Financials::profitLoss($companyId, $f['branches'], $from, $f['to']);
        if (($_GET['export'] ?? '') === 'csv') {
            $cols = [['code', 'Kode', 'text'], ['name', 'Akun', 'text']];
            foreach ($pl['months'] as $m) {
                $cols[] = [$m, $m, 'money'];
            }
            $rows = [];
            foreach ($pl['rows'] as $code => $r) {
                $rows[] = ['code' => $code, 'name' => Financials::CLASSES[$r['class']] . ' · ' . $r['name']] + $r['m'];
            }
            foreach (['4' => 'Total pendapatan', '5' => 'Total harga pokok', 'gross' => 'Laba kotor', '6' => 'Total beban', 'net' => 'Laba bersih'] as $k => $label) {
                $rows[] = ['code' => '', 'name' => $label] + $pl['totals'][$k];
            }
            Audit::log('reports.exported', $companyId, (int) $user['id'], 'report', 'profit_loss', ['format' => 'csv', 'from' => $from, 'to' => $f['to']]);
            Export::csv(['columns' => $cols, 'rows' => $rows, 'totals' => []], 'joinner-laba-rugi-' . str_replace('-', '', $from) . '-' . str_replace('-', '', $f['to']),
                [$user['company_name'] . ' · Laba rugi', 'Periode ' . format_date($from) . ' – ' . format_date($f['to'])]);
        }
        $data = compact('pl', 'from');
    } else {
        $data = ['bs' => Financials::balanceSheet($companyId, $f['branches'], $f['to'])];
    }
    $appPage('financials', $module['label'], compact('user', 'module', 'f', 'view') + $data);
}

// ---------------------------------------------------------------- Konsinyasi (barang titipan)
if ($path === '/app/purchasing/consignment') {
    [$user, $module, $companyId, $canManage] = $opsContext('purchasing', 'consignment');
    $edit = $canManage && $user['scope'] === 'company';
    $sid = (int) ($_REQUEST['supplier'] ?? 0);
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_REQUEST['to'] ?? '')) ? min((string) $_REQUEST['to'], today()) : today();
    if ($method === 'POST') {
        try {
            if (!$edit) {
                throw new PosError('Tagihan konsinyasi dibuat kantor pusat.');
            }
            $r = Consignment::settle($user, $sid, $to);
            Audit::log('purchasing.consignment_settled', $companyId, (int) $user['id'], 'consignment', (string) $r['id'], ['no' => $r['no'], 'amount' => $r['amount'], 'supplier' => $r['supplier']['code']]);
            flash('success', "Tagihan konsinyasi {$r['no']} Rp " . Num::format($r['amount']) . " dibuat dan menjadi hutang {$r['supplier']['name']}.");
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/purchasing/consignment?supplier=' . $sid);
    }
    $suppliers = Consignment::suppliers($companyId);
    $sel = null;
    $pending = null;
    foreach ($suppliers as $s) {
        if ((int) $s['id'] === $sid) {
            $sel = $s;
            $pending = Consignment::pending($companyId, $sid, $to);
        }
    }
    $history = Consignment::settlements($companyId);
    $aging = Consignment::aging($companyId);
    $appPage('consignment', $module['label'], compact('user', 'module', 'suppliers', 'sel', 'pending', 'to', 'history', 'edit', 'aging'));
}

// ---------------------------------------------------------------- Perangkat & sesi login, pembatasan IP kantor pusat
if ($path === '/app/account/sessions') {
    $user = $requireAuth();
    $companyId = $user['company_id'] !== null ? (int) $user['company_id'] : null;
    $canIp = $companyId !== null && $user['scope'] === 'company' && Auth::can('admin.users.manage');
    if ($method === 'POST') {
        $action = input('action');
        if ($action === 'revoke' || $action === 'revoke_all') {
            $n = Sessions::revoke((int) $user['id'], $action === 'revoke' ? (int) input('id') : null);
            Audit::log('auth.sessions_revoked', $companyId, (int) $user['id'], 'user', (string) $user['id'], ['count' => $n]);
            flash('success', $n ? "$n sesi di perangkat lain diakhiri." : 'Tidak ada sesi lain.');
        } elseif ($action === 'wa_phone') {
            $ph = trim(input('wa_phone'));
            if ($ph !== '' && !Messaging::normalize($ph)) {
                flash('error', 'Nomor WhatsApp tidak valid.');
            } else {
                db()->prepare('UPDATE users SET wa_phone = ? WHERE id = ?')->execute([$ph ?: null, $user['id']]);
                flash('success', 'Nomor WhatsApp disimpan.');
            }
        } elseif ($action === 'ip' && $canIp) {
            $raw = trim(input('security_ip_allowlist'));
            if ($err = Sessions::validateAllowlist($raw)) {
                flash('error', $err);
            } elseif ($raw !== '' && !array_filter(array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: [])), fn ($r) => Sessions::ipMatches((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $r))) {
                // Jangan sampai admin mengunci dirinya sendiri.
                flash('error', 'IP Anda saat ini (' . ($_SERVER['REMOTE_ADDR'] ?? '?') . ') tidak termasuk daftar. Tambahkan dulu agar Anda tidak terkunci.');
            } else {
                Settings::save($companyId, ['security_ip_allowlist' => implode("\n", array_filter(array_map('trim', preg_split('/[\s,]+/', $raw) ?: [])))], (int) $user['id']);
                Audit::log('company.ip_allowlist_updated', $companyId, (int) $user['id'], 'settings', null, ['rules' => $raw]);
                flash('success', $raw === '' ? 'Pembatasan IP dimatikan.' : 'Pembatasan IP kantor pusat disimpan.');
            }
        }
        redirect('/app/account/sessions');
    }
    $sessions = Sessions::active((int) $user['id']);
    $allow = $companyId !== null ? Settings::get($companyId, 'security_ip_allowlist') : '';
    $wa = db()->prepare('SELECT wa_phone FROM users WHERE id = ?');
    $wa->execute([$user['id']]);
    $appPage('sessions', 'Perangkat & Sesi', ['user' => $user, 'module' => null, 'sessions' => $sessions, 'canIp' => $canIp, 'allow' => $allow, 'myIp' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'waPhone' => (string) $wa->fetchColumn()]);
}

// ---------------------------------------------------------------- Ringkasan harian pemilik
if ($path === '/app/reports/digest') {
    [$user, $module, $companyId, $canManage] = $opsContext('reports', 'branches');
    $edit = $canManage && $user['scope'] === 'company';
    if ($method === 'POST') {
        if (!$edit) {
            $deny($user, $module);
        }
        try {
            $emails = array_filter(array_map('trim', explode(',', input('digest_emails'))));
            foreach ($emails as $em) {
                if (!filter_var($em, FILTER_VALIDATE_EMAIL)) {
                    throw new PosError("Email tidak valid: $em");
                }
            }
            $phones = array_filter(array_map('trim', explode(',', input('digest_whatsapp'))));
            foreach ($phones as $ph) {
                if (!Messaging::normalize($ph)) {
                    throw new PosError("Nomor WhatsApp tidak valid: $ph");
                }
            }
            $changed = Settings::save($companyId, ['digest_enabled' => input('digest_enabled') === '1' ? '1' : '0', 'digest_emails' => implode(', ', $emails), 'digest_whatsapp' => implode(', ', $phones)], (int) $user['id']);
            if ($changed) {
                Audit::log('reports.digest_settings', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
            }
            if (input('send_now') === '1') {
                $n = Digest::send($companyId, true);
                flash('success', "Ringkasan dikirim ke $n penerima.");
            } else {
                flash('success', 'Pengaturan ringkasan harian disimpan.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/reports/digest');
    }
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_GET['date'] ?? '')) ? min((string) $_GET['date'], today()) : date('Y-m-d', clock() - 86400);
    $d = Digest::build($companyId, $date);
    $cfg = Settings::all($companyId);
    $appPage('digest', 'Ringkasan Harian', compact('user', 'module', 'd', 'cfg', 'edit') + ['text' => Digest::text($d, $user['company_name'])]);
}

// ---------------------------------------------------------------- Risiko kasir
if ($path === '/app/reports/risk') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('reports', 'risk');
    $f = Reports::filter($_GET + ['range' => '30d'], $user, $scope, 'store');
    $rows = Risk::cashiers($companyId, $f['branches'], $f['from'], $f['to']);
    $uid = (int) ($_GET['user'] ?? 0);
    $bid = (int) ($_GET['branch_id'] ?? 0);
    $detail = null;
    $who = null;
    foreach ($rows as $r) {
        if ((int) $r['uid'] === $uid && (int) $r['branch_id'] === $bid) {
            $who = $r;
            $detail = Risk::detail($companyId, $uid, $bid, $f['from'], $f['to']);
        }
    }
    $appPage('risk', $module['label'], compact('user', 'module', 'f', 'rows', 'who', 'detail'));
}

// ---------------------------------------------------------------- PPh Final UMKM
if ($path === '/app/finance/pph') {
    [$user, $module, $companyId, $canManage] = $opsContext('finance', 'pph');
    $edit = $canManage && $user['scope'] === 'company';
    $year = (int) ($_GET['year'] ?? date('Y', clock()));
    $year = $year >= 2018 && $year <= (int) date('Y', clock()) ? $year : (int) date('Y', clock());
    if ($method === 'POST') {
        if (!$edit) {
            $deny($user, $module);
        }
        try {
            if (input('action') === 'settings') {
                $rate = Num::parse(input('pph_rate'), 2);
                if ($rate === null || bccomp($rate, '5', 2) > 0 || !isset(PphFinal::TAXPAYERS[input('pph_taxpayer')])) {
                    throw new PosError('Tarif 0–5% dan pilih jenis wajib pajak.');
                }
                $changed = Settings::save($companyId, ['pph_enabled' => input('pph_enabled') === '1' ? '1' : '0', 'pph_taxpayer' => input('pph_taxpayer'), 'pph_rate' => rtrim(rtrim($rate, '0'), '.')], (int) $user['id']);
                if ($changed) {
                    Audit::log('finance.pph_settings', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
                }
                flash('success', 'Pengaturan PPh Final disimpan.');
            } else {
                PphFinal::pay($user, input('period'), input('amount'), input('paid_on'), input('ntpn'));
                Audit::log('finance.pph_paid', $companyId, (int) $user['id'], 'pph', input('period'), ['amount' => input('amount'), 'ntpn' => input('ntpn')]);
                flash('success', 'Setoran PPh Final masa ' . input('period') . ' dicatat.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/pph?year=' . $year);
    }
    $cfg = Settings::all($companyId);
    $y = PphFinal::year($companyId, $year);
    $appPage('pph', $module['label'], compact('user', 'module', 'cfg', 'y', 'edit', 'year'));
}

// ---------------------------------------------------------------- Layar antrean (mode TV)
if ($path === '/app/board') {
    [$user, $module, $companyId] = $opsContext('transfers', 'requests', 'any');
    $branch = $user['branch'];
    $board = Board::build($companyId, (int) $branch['id']);
    render('app/board', ['title' => 'Antrean ' . $branch['name']], compact('board', 'branch', 'user'), 200, 'app/board-layout');
    exit;
}

// ---------------------------------------------------------------- Wizard awal perusahaan
if ($path === '/app/setup') {
    [$user, $module, $companyId, $canManage] = $adminContext('settings');
    if (!$canManage) {
        $deny($user, $module);
    }
    $errors = [];
    $values = Settings::all($companyId) + ['company_name' => (string) $user['company_name']];
    if ($method === 'POST') {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'profile') {
            [$changed, $errors, $values] = Onboarding::saveProfile($companyId, $_POST, (int) $user['id']);
            if (!$errors) {
                if ($changed) {
                    Audit::log('company.settings_updated', $companyId, (int) $user['id'], 'company', (string) $companyId, ['changed' => $changed, 'via' => 'setup']);
                }
                flash('success', 'Profil perusahaan disimpan.');
                redirect('/app/setup');
            }
        } elseif ($action === 'dismiss' || $action === 'resume') {
            Settings::save($companyId, ['onboarding_dismissed' => $action === 'dismiss' ? '1' : '0'], (int) $user['id']);
            flash('success', $action === 'dismiss' ? 'Panduan awal disembunyikan dari dashboard. Buka lagi dari System Settings.' : 'Panduan awal ditampilkan lagi di dashboard.');
            redirect($action === 'dismiss' ? '/app/dashboard' : '/app/setup');
        }
    }
    $steps = Onboarding::steps($companyId);
    $current = (string) ($_GET['step'] ?? '');
    if (!isset($steps[$current])) {
        $current = (string) (array_key_first(array_filter($steps, fn ($s) => !$s['done'])) ?? 'profile');
    }
    $dismissed = Settings::get($companyId, 'onboarding_dismissed') === '1';
    $appPage('setup', 'Panduan Awal', compact('user', 'module', 'steps', 'current', 'values', 'errors', 'dismissed'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Pusat bantuan
if ($path === '/app/help') {
    $user = $requireAuth();
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
    $topics = $user['company_id'] === null ? [] : Help::search($q);
    $appPage('help', 'Pusat Bantuan', compact('user', 'topics', 'q'));
}

// ---------------------------------------------------------------- Arsip transaksi lama
if ($path === '/app/admin/archive') {
    [$user, $module, $companyId, $canManage] = $adminContext('archive');
    $latest = Archive::latestCutoff();
    $before = (string) ($_REQUEST['before'] ?? $latest);
    if (!preg_match('/^\d{4}-\d{2}$/D', substr($before, 0, 7))) {
        $before = $latest;
    }
    $before = substr($before, 0, 7) . '-01';
    if ($method === 'POST' && $canManage && ($_POST['action'] ?? '') === 'run') {
        if (($_POST['confirm'] ?? '') !== 'ARSIP') {
            flash('error', 'Ketik ARSIP untuk mengonfirmasi.');
            redirect('/app/admin/archive?before=' . substr($before, 0, 7));
        }
        @set_time_limit(0);
        try {
            $r = Archive::run($companyId, $before, (int) $user['id']);
            flash('success', $r['sales'] ? Num::format((string) $r['sales']) . ' penjualan dari ' . $r['months'] . ' bulan dipindah ke arsip. Laporan keuangan tetap utuh.' : 'Tidak ada penjualan yang bisa diarsip sebelum tanggal itu.');
        } catch (InvalidArgumentException $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/admin/archive');
    }
    $preview = Archive::preview($companyId, min($before, $latest));
    $boundary = Archive::boundary($companyId);
    $archivedCount = 0;
    try {
        $s = db()->prepare('SELECT COUNT(*) FROM arc_sales WHERE company_id = ?');
        $s->execute([$companyId]);
        $archivedCount = (int) $s->fetchColumn();
    } catch (PDOException) {
    }
    $appPage('archive', $module['label'], compact('user', 'module', 'canManage', 'latest', 'before', 'preview', 'boundary', 'archivedCount'));
}

// ---------------------------------------------------------------- Bahasa tampilan
if ($path === '/app/account/locale' && $method === 'POST') {
    $user = $requireAuth();
    $lang = (string) ($_POST['locale'] ?? 'id');
    $lang = isset(Lang::LANGS[$lang]) ? $lang : 'id';
    db()->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([$lang, (int) $user['id']]);
    Lang::set($lang);
    $back = (string) ($_POST['back'] ?? '/app/dashboard');
    redirect(preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#D', $back) ? $back : '/app/dashboard');
}

// ---------------------------------------------------------------- Rekonsiliasi mutasi bank (HO)
if ($path === '/app/finance/bank') {
    [$user, $module, $companyId, $canManage] = $opsContext('finance', 'bank');
    if ($user['scope'] !== 'company') {
        $deny($user, $module);
    }
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda hanya dapat melihat rekonsiliasi bank.');
            }
            $action = (string) input('action');
            if ($action === 'import') {
                $f = $_FILES['file'] ?? null;
                if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024) {
                    throw new PosError('Pilih file CSV mutasi (maksimal 5 MB).');
                }
                $r = BankRecon::import($companyId, (int) $user['id'], (string) input('account'), (string) $f['name'], (string) file_get_contents($f['tmp_name']), (int) (input('year') ?: date('Y', clock())));
                Audit::log('finance.bank_imported', $companyId, (int) $user['id'], 'bank_statement', (string) $r['id'], ['lines' => $r['lines'], 'skipped' => $r['skipped'], 'matched' => $r['matched']]);
                flash('success', "{$r['lines']} baris mutasi diimpor" . ($r['skipped'] ? ", {$r['skipped']} sudah ada sebelumnya" : '') . ", {$r['matched']} cocok otomatis." . ($r['errors'] ? ' ' . count($r['errors']) . ' baris tidak terbaca.' : ''));
            } elseif ($action === 'auto') {
                $n = BankRecon::autoMatch($companyId, (int) $user['id']);
                flash('success', "$n baris cocok otomatis.");
            } elseif ($action === 'mdr') {
                $v = str_replace(',', '.', trim((string) input('bank_mdr_pct')));
                if (!is_numeric($v) || (float) $v < 0 || (float) $v > 10) {
                    throw new PosError('Toleransi MDR 0–10%.');
                }
                Settings::save($companyId, ['bank_mdr_pct' => (string) (float) $v], (int) $user['id']);
                flash('success', 'Toleransi MDR disimpan.');
            } else {
                $l = BankRecon::decide($user, (int) input('id'), $action, $_POST);
                Audit::log('finance.bank_' . $action, $companyId, (int) $user['id'], 'bank_line', (string) $l['id'], ['key' => $l['match_key'], 'category' => $l['category'], 'amount' => $l['amount']]);
                flash('success', ['match' => 'Mutasi dicocokkan.', 'ignore' => 'Mutasi ditandai.', 'unmatch' => 'Pencocokan dibatalkan.'][$action]);
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/finance/bank?' . http_build_query(array_intersect_key($_GET, array_flip(['status', 'account', 'range', 'from', 'to']))));
    }
    $f = Reports::filter($_GET + ['range' => '30d'], $user, array_map('intval', array_keys($user['branches'])));
    $status = (string) ($_GET['status'] ?? 'unmatched');
    $account = (string) ($_GET['account'] ?? '');
    $lines = BankRecon::lines($companyId, $f['from'], $f['to'], $status, $account);
    $summary = BankRecon::summary($companyId, $f['from'], $f['to']);
    $candidates = BankRecon::candidatesFor($companyId, $lines);
    $accounts = BankRecon::accounts($companyId);
    $mdr = BankRecon::mdr($companyId);
    $appPage('bank', $module['label'], compact('user', 'module', 'canManage', 'f', 'status', 'account', 'lines', 'summary', 'candidates', 'accounts', 'mdr'));
}

// ---------------------------------------------------------------- Penyeimbangan stok antarcabang (HO)
if ($path === '/app/inventory/rebalance') {
    [$user, $module, $companyId, $canManage] = $opsContext('inventory', 'rebalance');
    // Admin lokasi: hanya melihat saran yang melibatkan lokasinya; membuat transfer dan mengubah aturan oleh kantor pusat.
    $isHo = $user['scope'] === 'company';
    $canManage = $canManage && $isHo;
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda hanya dapat melihat saran.');
            }
            if (input('action') === 'params') {
                $vals = [];
                foreach (['rebalance_min_days', 'rebalance_target_days', 'rebalance_over_days'] as $k) {
                    $v = (int) input($k);
                    if ($v < 1 || $v > 365) {
                        throw new PosError('Isi jumlah hari 1–365.');
                    }
                    $vals[$k] = (string) $v;
                }
                if (!((int) $vals['rebalance_min_days'] < (int) $vals['rebalance_target_days'] && (int) $vals['rebalance_target_days'] < (int) $vals['rebalance_over_days'])) {
                    throw new PosError('Urutan hari harus: kurang < target < lebih.');
                }
                Settings::save($companyId, $vals, (int) $user['id']);
                flash('success', 'Aturan penyeimbangan disimpan.');
            } else {
                $picked = [];
                foreach ((array) ($_POST['pick'] ?? []) as $key => $on) {
                    $picked[(string) $key] = (string) (($_POST['qty'] ?? [])[$key] ?? '');
                }
                $made = Rebalance::create($user, $picked);
                flash('success', count($made) . ' permintaan transfer dibuat dan menunggu persetujuan lokasi asal.');
                redirect('/app/transfers/requests');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/inventory/rebalance');
    }
    $rows = Rebalance::suggestions($companyId);
    if (!$isHo) {
        $rows = array_values(array_filter($rows, fn ($r) => isset($user['branches'][$r['from']]) || isset($user['branches'][$r['to']])));
    }
    $params = Rebalance::params($companyId);
    $names = array_column(Portal::stores($companyId), 'name', 'id');
    $appPage('rebalance', $module['label'], compact('user', 'module', 'canManage', 'rows', 'params', 'names'));
}

// ---------------------------------------------------------------- Order jahit / konveksi ringan
if ($path === '/app/sales/tailoring' || preg_match('#^/app/sales/tailoring/(new|\d+)(/print)?$#', $path, $tm)) {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('sales', 'tailoring', 'store');
    $id = isset($tm[1]) && ctype_digit($tm[1]) ? (int) $tm[1] : null;
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda hanya dapat melihat order jahit.');
            }
            $branch = $user['branch'] ? Company::findBranch($companyId, (int) $user['branch']['id']) : null;
            if (($tm[1] ?? '') === 'new') {
                if (!$branch || Company::kind($branch['type']) !== 'store') {
                    throw new PosError('Pilih cabang di topbar.');
                }
                $newId = Tailor::create($user, $branch, $_POST);
                $t = Tailor::find($companyId, $newId, null);
                Audit::log('sales.tailor_created', $companyId, (int) $user['id'], 'tailor_order', (string) $newId, ['order_no' => $t['order_no']]);
                flash('success', "Order jahit {$t['order_no']} dibuat.");
                redirect("/app/sales/tailoring/$newId");
            }
            $t = $id ? Tailor::find($companyId, $id, $scope) : null;
            if (!$t) {
                throw new PosError('Order tidak ditemukan.');
            }
            if (input('action') === 'advance') {
                Tailor::advance($user, $t, input('to'), input('note'), input('tailor'));
                Audit::log('sales.tailor_status', $companyId, (int) $user['id'], 'tailor_order', (string) $id, ['order_no' => $t['order_no'], 'from' => $t['status'], 'to' => input('to')]);
                flash('success', 'Status: ' . Tailor::STATUS[input('to')] . '.');
            } elseif (input('action') === 'link') {
                Tailor::linkSale($companyId, $id, input('sale_no'), (int) $t['branch_id']);
                flash('success', 'Struk ditautkan.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            if (($tm[1] ?? '') === 'new') {
                $_SESSION['tailor_old'] = $_POST;
                redirect('/app/sales/tailoring/new');
            }
        }
        redirect($id ? "/app/sales/tailoring/$id" : '/app/sales/tailoring');
    }
    if (($tm[1] ?? '') === 'new') {
        $old = $_SESSION['tailor_old'] ?? [];
        unset($_SESSION['tailor_old']);
        $module['crumb'] = 'Order baru';
        $appPage('tailor-form', 'Order Jahit Baru', compact('user', 'module', 'canManage', 'old'));
    }
    if ($id) {
        $t = Tailor::find($companyId, $id, $scope);
        if (!$t) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if (!empty($tm[2])) {
            render('app/tailor-print', ['title' => 'Order jahit ' . $t['order_no']], compact('t'), 200, 'app/doc-layout');
            exit;
        }
        $module['crumb'] = $t['order_no'];
        $appPage('tailor', $t['order_no'], compact('user', 'module', 'canManage', 't'));
    }
    $status = (string) ($_GET['status'] ?? 'open');
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
    $rows = Tailor::list($companyId, $scope, $status, $q);
    $counts = Tailor::counts($companyId, $scope);
    $appPage('tailoring', $module['label'], compact('user', 'module', 'canManage', 'rows', 'status', 'q', 'counts'));
}

// ---------------------------------------------------------------- Absensi & jadwal
if ($path === '/app/attendance' || $path === '/app/attendance/kiosk' || $path === '/app/attendance/kiosk/code' || $path === '/app/attendance/scan') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('overview', 'attendance');
    if ($path === '/app/attendance/scan') {
        $result = null;
        $error = null;
        $b = (int) ($_GET['b'] ?? 0);
        $c = (string) ($_GET['c'] ?? '');
        if ($method === 'POST') {
            try {
                $result = Attendance::scan($user, $b, $c);
                Audit::log($result['action'] === 'in' ? 'staff.clock_in' : 'staff.clock_out', $companyId, (int) $user['id'], 'branch', (string) $b, ['late' => $result['late']]);
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $branchName = $user['branches'][$b]['name'] ?? null;
        $appPage('attendance-scan', 'Absensi', compact('user', 'module', 'result', 'error', 'b', 'c', 'branchName'));
    }
    $branch = $user['branch'];
    if ($path === '/app/attendance/kiosk' || $path === '/app/attendance/kiosk/code') {
        if (!$canManage || !$branch) {
            $deny($user, $module);
        }
        if ($path === '/app/attendance/kiosk/code') {
            json_response(['url' => Attendance::scanUrl((int) $branch['id']), 'code' => Attendance::code((int) $branch['id']), 'ttl' => Attendance::WINDOW - clock() % Attendance::WINDOW,
                'board' => array_map(fn ($r) => ['name' => $r['name'], 'in' => $r['att'] ? date('H.i', strtotime($r['att']['clock_in'])) : null, 'out' => $r['att'] && $r['att']['clock_out'] ? date('H.i', strtotime($r['att']['clock_out'])) : null,
                    'late' => (int) ($r['att']['late_minutes'] ?? 0)], Attendance::board($companyId, (int) $branch['id'], today()))]);
        }
        render('app/attendance-kiosk', ['title' => 'Absensi ' . $branch['name']], ['branch' => $branch, 'url' => Attendance::scanUrl((int) $branch['id'])], 200, 'app/display-layout');
        exit;
    }
    if ($method === 'POST') {
        try {
            $action = input('action');
            if (!$canManage || (!$branch && !in_array($action, ['wage', 'rules'], true))) {
                throw new PosError('Pilih lokasi di topbar. Jadwal dan koreksi dikelola admin lokasi.');
            }
            if ($action === 'schedule') {
                $n = Attendance::saveWeek($user, (int) $branch['id'], (array) ($_POST['sch'] ?? []));
                flash('success', "Jadwal disimpan ($n hari kerja).");
            } elseif ($action === 'manual') {
                Attendance::manual($user, (int) input('user_id'), (int) $branch['id'], input('date'), input('in'), input('out'), input('note'));
                Audit::log('staff.attendance_corrected', $companyId, (int) $user['id'], 'user', input('user_id'), ['date' => input('date'), 'in' => input('in'), 'out' => input('out'), 'note' => input('note')]);
                flash('success', 'Absensi dikoreksi.');
            } elseif ($action === 'wage') {
                if ($user['scope'] !== 'company') {
                    throw new PosError('Upah diatur kantor pusat.');
                }
                Attendance::saveWage($user, (int) input('user_id'), input('daily_rate'), input('penalty'));
                flash('success', 'Upah disimpan.');
            } elseif ($action === 'rules') {
                if ($user['scope'] !== 'company') {
                    throw new PosError('Aturan absensi diatur kantor pusat.');
                }
                $g = (int) input('attendance_grace_min');
                if ($g < 0 || $g > 120) {
                    throw new PosError('Toleransi terlambat 0–120 menit.');
                }
                Settings::save($companyId, ['attendance_require_shift' => input('attendance_require_shift') === '1' ? '1' : '0', 'attendance_grace_min' => (string) $g], (int) $user['id']);
                flash('success', 'Aturan absensi disimpan.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/attendance?' . http_build_query(array_intersect_key($_GET, array_flip(['week', 'period', 'tab']))));
    }
    $tab = (string) ($_GET['tab'] ?? 'today');
    $monday = date('Y-m-d', strtotime('monday this week', strtotime((string) ($_GET['week'] ?? today()))));
    $period = preg_match('/^\d{4}-\d{2}$/D', (string) ($_GET['period'] ?? '')) ? (string) $_GET['period'] : date('Y-m', clock());
    $me = Attendance::today((int) $user['id']);
    $data = compact('user', 'module', 'canManage', 'tab', 'monday', 'period', 'me');
    if ($canManage && $branch) {
        $data['board'] = Attendance::board($companyId, (int) $branch['id'], today());
        $data['staff'] = Attendance::staff($companyId, (int) $branch['id']);
        $data['week'] = Attendance::week((int) $branch['id'], $monday);
        $data['recap'] = Attendance::recap($companyId, (int) $branch['id'], $period);
        if (($_GET['export'] ?? '') === 'csv') {
            $spec = ['columns' => [['name', 'Nama', 'text'], ['roles', 'Peran', 'text'], ['days', 'Hari hadir', 'int'], ['hours', 'Jam kerja', 'text'], ['late', 'Menit terlambat', 'int'],
                ['absent', 'Tidak hadir', 'int'], ['wage', 'Upah', 'money'], ['penalty', 'Potongan', 'money'], ['commission', 'Komisi', 'money'], ['total', 'Total', 'money']], 'rows' => $data['recap']];
            Export::csv($spec, 'rekap-absensi-' . $branch['code'] . '-' . $period, []);
        }
    }
    $appPage('attendance', $module['label'], $data);
}
