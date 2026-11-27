<?php
declare(strict_types=1);

/**
 * Fase 3: Inventory, Warehouse, dan Transfers.
 * Dimuat dari routes/app.php. @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth
 */

/**
 * Konteks menu operasional. Mengembalikan [user, module, companyId, canManage, scopeIds].
 * scopeIds: lokasi terpilih, atau semua lokasi pengguna pada tampilan gabungan.
 * $needLocation: aksi yang harus dilakukan di satu lokasi ('store', 'warehouse', atau 'any').
 */
$opsContext = function (string $group, string $item, ?string $needLocation = null) use ($requireAuth, $appPage, $path): array {
    $user = $requireAuth();
    $module = Modules::find($group, $item);
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], compact('user', 'module'), 403);
    }
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($user['company_id'] === null) {
        $appPage('company-only', $module['label'], compact('user', 'module'));
    }
    if ($needLocation !== null && $user['branch'] === null) {
        $locations = array_filter($user['branches'], fn ($b) => $needLocation === 'any' || Company::kind($b['type']) === $needLocation);
        $kind = $needLocation;
        $appPage('pick-location', $module['label'], compact('user', 'module', 'locations', 'kind') + ['back' => $path]);
    }
    $scope = $user['branch'] ? [(int) $user['branch']['id']] : array_map('intval', array_keys($user['branches']));
    return [$user, $module, (int) $user['company_id'], Auth::can("$group.$item.manage"), $scope];
};

$deny = function (array $user, array $module) use ($appPage): never {
    $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
};

// ---------------------------------------------------------------- API: cari varian untuk form dokumen
if ($path === '/app/api/variants') {
    $user = Auth::user();
    if ($user === null || $user['company_id'] === null) {
        json_response(['error' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    $companyId = (int) $user['company_id'];
    $q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 60));
    $branchId = (int) ($_GET['branch'] ?? 0);
    $branchId = isset($user['branches'][$branchId]) ? $branchId : 0;
    if ($q === '') {
        json_response(['results' => []]);
    }
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $stmt = db()->prepare("SELECT v.id, v.sku, v.barcode, v.color_name, v.color_hex, v.pattern, v.price, v.cost_price, v.last_cost, p.name AS product_name, p.sell_mode,
            (SELECT COALESCE(SUM(remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id = ? AND r.status IN ('available', 'partial')) AS roll_stock,
            (SELECT COUNT(*) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id = ? AND r.status IN ('available', 'partial')) AS roll_count,
            (SELECT COALESCE(qty, 0) FROM inventory_balances b WHERE b.variant_id = v.id AND b.branch_id = ?) AS unit_stock
        FROM product_variants v JOIN products p ON p.id = v.product_id
        WHERE v.company_id = ? AND v.is_active = 1 AND p.is_active = 1
          AND (v.sku = ? OR v.barcode = ? OR v.sku LIKE ? OR p.name LIKE ? OR v.color_name LIKE ? OR p.code LIKE ?)
        ORDER BY p.name, v.color_name LIMIT 15");
    $stmt->execute([$branchId, $branchId, $branchId, $companyId, $q, $q, $like, $like, $like, $like]);
    json_response(['results' => array_map(fn ($r) => [
        'id' => (int) $r['id'], 'sku' => $r['sku'], 'color_hex' => $r['color_hex'],
        'label' => trim($r['product_name'] . ' ' . ($r['color_name'] ?? '') . ($r['pattern'] ? ' ' . $r['pattern'] : '')),
        'mode' => $r['sell_mode'], 'unit' => $r['sell_mode'] === 'length' ? 'm' : 'pcs',
        'price' => (int) $r['price'], 'cost' => (int) ($r['last_cost'] ?? $r['cost_price'] ?? 0),
        'stock' => $branchId ? ($r['sell_mode'] === 'length' ? Num::length($r['roll_stock']) . ' m · ' . $r['roll_count'] . ' roll' : Num::format($r['unit_stock'] ?? 0) . ' pcs') : '',
    ], $stmt->fetchAll())]);
}

// ================================================================ INVENTORY

// ---------------------------------------------------------------- Stock Overview
if ($path === '/app/inventory/overview') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'overview');
    if ($method === 'POST' && input('action') === 'rule') {
        if (!$canManage || $user['branch'] === null) {
            flash('error', 'Pilih satu lokasi dan pastikan Anda memiliki izin kelola untuk mengatur stok minimum.');
        } else {
            $min = Num::parse(input('min_qty') ?: '0', 3);
            $target = Num::parse(input('target_qty') ?: '0', 3);
            if ($min === null || $target === null || bccomp($target, $min, 3) < 0) {
                flash('error', 'Stok minimum dan target tidak valid. Target harus sama dengan atau lebih besar dari minimum.');
            } else {
                $stmt = db()->prepare('SELECT 1 FROM product_variants WHERE id = ? AND company_id = ?');
                $stmt->execute([(int) input('variant_id'), $companyId]);
                if ($stmt->fetchColumn()) {
                    Stock::setRule($companyId, (int) $user['branch']['id'], (int) input('variant_id'), $min, $target);
                    flash('success', 'Stok minimum dan target disimpan.');
                }
            }
        }
        redirect('/app/inventory/overview?' . http_build_query(array_filter(['q' => input('q'), 'filter' => input('filter')])));
    }
    $filter = ['q' => trim((string) ($_GET['q'] ?? '')), 'category' => (int) ($_GET['category'] ?? 0), 'filter' => (string) ($_GET['filter'] ?? '')];
    $stock = Stock::overview($companyId, $scope, $filter);
    $categories = Catalog::categoryOptions($companyId);
    $appPage('inv-overview', $module['label'], compact('user', 'module', 'filter', 'stock', 'categories', 'canManage'));
}

// ---------------------------------------------------------------- Stock Ledger / kartu stok
if ($path === '/app/inventory/ledger') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'ledger');
    if ($method === 'POST' && input('action') === 'adjust_unit') {
        try {
            if (!$canManage || $user['branch'] === null) {
                throw new PosError('Koreksi stok dilakukan di satu lokasi oleh pengguna dengan izin kelola.');
            }
            $qty = Num::parse(input('qty'), 0) ?? throw new PosError('Jumlah fisik tidak valid.');
            $msg = Stock::adjustUnit($user, (int) $user['branch']['id'], (int) input('variant_id'), $qty, input('reason'));
            Audit::log('inventory.adjustment', $companyId, (int) $user['id'], 'variant', input('variant_id'), ['branch_id' => $user['branch']['id'], 'qty' => $qty, 'reason' => input('reason')]);
            flash('success', $msg);
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/inventory/ledger?variant=' . (int) input('variant_id'));
    }
    $filter = [
        'variant' => (int) ($_GET['variant'] ?? 0), 'roll' => trim((string) ($_GET['roll'] ?? '')), 'type' => (string) ($_GET['type'] ?? ''),
        'from' => (string) ($_GET['from'] ?? ''), 'to' => (string) ($_GET['to'] ?? ''),
    ];
    $variant = null;
    if ($filter['variant'] > 0) {
        $stmt = db()->prepare('SELECT v.id, v.sku, v.color_name, v.color_hex, p.name AS product_name, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ?');
        $stmt->execute([$filter['variant'], $companyId]);
        $variant = $stmt->fetch() ?: null;
    }
    $rows = Stock::ledger($companyId, $scope, $filter);
    $current = null;
    if ($variant && $variant['sell_mode'] === 'unit' && $user['branch']) {
        $stmt = db()->prepare('SELECT COALESCE(qty, 0) FROM inventory_balances WHERE branch_id = ? AND variant_id = ?');
        $stmt->execute([$user['branch']['id'], $variant['id']]);
        $current = (string) ($stmt->fetchColumn() ?: '0');
    }
    $appPage('inv-ledger', $module['label'], compact('user', 'module', 'filter', 'rows', 'variant', 'current', 'canManage'));
}

// ---------------------------------------------------------------- Roll Management
if ($path === '/app/inventory/rolls' || preg_match('#^/app/inventory/rolls/(\d+)$#', $path, $rm)) {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'rolls');
    if (isset($rm[1])) {
        $roll = Stock::findRoll($companyId, (int) $rm[1]);
        if (!$roll || !isset($user['branches'][(int) $roll['branch_id']]) && $user['scope'] !== 'company') {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($method === 'POST') {
            try {
                if (!$canManage) {
                    throw new PosError('Anda tidak memiliki izin mengelola roll.');
                }
                $action = input('action');
                $msg = Stock::rollAction($user, (int) $roll['id'], $action, $_POST);
                Audit::log('inventory.roll_' . $action, $companyId, (int) $user['id'], 'roll', (string) $roll['id'], ['roll' => $roll['roll_code'], 'reason' => input('reason'), 'length' => input('length'), 'bin' => input('bin')]);
                flash('success', $msg);
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/inventory/rolls/' . $roll['id']);
        }
        $stmt = db()->prepare('SELECT m.*, b.code AS branch_code, u.name AS user_name FROM inventory_movements m JOIN branches b ON b.id = m.branch_id
            LEFT JOIN users u ON u.id = m.created_by WHERE m.roll_id = ? ORDER BY m.id');
        $stmt->execute([$roll['id']]);
        $moves = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT e.*, u.name AS user_name FROM roll_events e LEFT JOIN users u ON u.id = e.created_by WHERE e.roll_id = ? ORDER BY e.id DESC');
        $stmt->execute([$roll['id']]);
        $events = $stmt->fetchAll();
        $stmt = db()->prepare('SELECT COALESCE(SUM(length), 0) FROM sale_line_rolls slr JOIN sale_lines sl ON sl.id = slr.sale_line_id JOIN sales s ON s.id = sl.sale_id WHERE slr.roll_id = ? AND s.status = \'completed\'');
        $stmt->execute([$roll['id']]);
        $sold = (string) $stmt->fetchColumn();
        $reserved = Pos::reservedOnRoll((int) $roll['id']);
        $module = $module + ['crumb' => $roll['roll_code']];
        $appPage('inv-roll', $roll['roll_code'], compact('user', 'module', 'roll', 'moves', 'events', 'sold', 'reserved', 'canManage'));
    }
    $filter = ['q' => trim((string) ($_GET['q'] ?? '')), 'status' => (string) ($_GET['status'] ?? 'active'), 'bin' => (string) ($_GET['bin'] ?? '')];
    $rolls = Stock::rolls($companyId, $scope, $filter);
    $appPage('inv-rolls', $module['label'], compact('user', 'module', 'filter', 'rolls', 'canManage'));
}

// ---------------------------------------------------------------- Stock Opname
// ---------------------------------------------------------------- Mobile stock counting (Fase 6): scan dari ponsel
if (preg_match('#^/app/inventory/opname/(\d+)/scan$#', $path, $sm)) {
    [$user, $module, $companyId, $canManage] = $opsContext('inventory', 'opname');
    $opname = Stock::findOpname($companyId, (int) $sm[1], $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches'])));
    if (!$opname) {
        $method === 'POST' ? json_response(['error' => 'Opname tidak ditemukan.'], 404) : $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
    }
    $editable = $opname['status'] === 'counting' && $canManage && isset($user['branches'][(int) $opname['branch_id']]);
    $present = function (array $l) use ($opname): array {
        $len = $l['sell_mode'] === 'length';
        $hide = (bool) $opname['blind'];
        return ['id' => (int) $l['id'], 'label' => variant_label($l), 'sku' => $l['sku'], 'roll' => $l['roll_code'], 'unit' => $len ? 'm' : 'pcs',
            'color_hex' => $l['color_hex'], 'system' => $hide ? null : ($len ? Num::length($l['system_qty']) : Num::format($l['system_qty'])),
            'system_raw' => $hide ? null : $l['system_qty'], 'counted' => $l['counted_qty'] === null ? null : ($len ? Num::length($l['counted_qty']) : Num::format($l['counted_qty'])),
            'counted_raw' => $l['counted_qty'], 'reason' => (string) $l['reason']];
    };
    if ($method === 'POST') {
        if (!$editable) {
            json_response(['error' => 'Opname ini tidak sedang dalam penghitungan, atau Anda tidak memiliki izin.'], 403);
        }
        $in = json_input();
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        $lineId = (int) ($in['line_id'] ?? 0);
        $line = null;
        foreach ($opname['lines'] as $l) {
            if (($lineId && (int) $l['id'] === $lineId) || (!$lineId && $l['roll_code'] !== null && strtoupper($l['roll_code']) === $code)) {
                $line = $l;
                break;
            }
        }
        if (!$line && !$lineId && $code !== '') {
            // Barang satuan: scan SKU atau barcode varian.
            $stmt = db()->prepare('SELECT id FROM product_variants WHERE company_id = ? AND (UPPER(sku) = ? OR barcode = ?)');
            $stmt->execute([$companyId, $code, $code]);
            $vid = (int) $stmt->fetchColumn();
            foreach ($opname['lines'] as $l) {
                if ((int) $l['variant_id'] === $vid && $l['roll_id'] === null) {
                    $line = $l;
                    break;
                }
            }
            if (!$line && $vid) {
                json_response(['error' => "Barang $code dihitung per roll. Scan label roll-nya."], 422);
            }
        }
        if (!$line) {
            json_response(['error' => "Kode $code tidak ada di daftar opname ini. Bila barangnya ada secara fisik, catat di keterangan opname."], 404);
        }
        $isLen = $line['sell_mode'] === 'length';
        if (!array_key_exists('qty', $in)) {
            json_response(['line' => $present($line)]);   // hanya lookup
        }
        $qty = Num::parse(str_replace(',', '.', trim((string) $in['qty'])), $isLen ? 3 : 0);
        if ($qty === null) {
            json_response(['error' => $isLen ? 'Panjang fisik tidak valid, contoh 23,45.' : 'Jumlah harus bilangan bulat.'], 422);
        }
        if (($in['mode'] ?? 'set') === 'add' && $line['counted_qty'] !== null) {
            $qty = bcadd($line['counted_qty'], $qty, $isLen ? 3 : 0);
        }
        try {
            Stock::saveCounts($opname, [$line['id'] => $qty], [$line['id'] => mb_substr(trim((string) ($in['reason'] ?? $line['reason'] ?? '')), 0, 255)]);
        } catch (PosError $ex) {
            json_response(['error' => $ex->getMessage()], 422);
        }
        $opname = Stock::findOpname($companyId, (int) $opname['id'], null);
        foreach ($opname['lines'] as $l) {
            if ((int) $l['id'] === (int) $line['id']) {
                $line = $l;
            }
        }
        json_response(['ok' => true, 'line' => $present($line), 'progress' => ['counted' => $opname['counted'], 'total' => count($opname['lines'])]]);
    }
    $lines = array_map($present, $opname['lines']);
    $module = $module + ['crumb' => $opname['opname_no']];
    $appPage('opname-scan', 'Scan ' . $opname['opname_no'], compact('user', 'module', 'opname', 'lines', 'editable'));
}

if ($path === '/app/inventory/opname' || preg_match('#^/app/inventory/opname/(new|\d+)$#', $path, $om)) {
    $sub = $om[1] ?? null;
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'opname', $sub === 'new' ? 'any' : null);
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $old = ['scope' => 'full', 'category_id' => '', 'blind' => '', 'note' => ''];
        $error = null;
        if ($method === 'POST') {
            $old = ['scope' => input('scope'), 'category_id' => input('category_id'), 'blind' => input('blind'), 'note' => input('note')];
            try {
                $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
                $vids = is_array($_POST['variant_ids'] ?? null) ? $_POST['variant_ids'] : [];
                $id = Stock::createOpname($user, $branch, $old['scope'], (int) $old['category_id'], $vids, $old['blind'] === '1', mb_substr($old['note'], 0, 255));
                Audit::log('inventory.opname_created', $companyId, (int) $user['id'], 'opname', (string) $id, ['scope' => $old['scope']]);
                flash('success', 'Sesi opname dibuat dengan snapshot stok sistem. Isi hasil hitung fisik.');
                redirect("/app/inventory/opname/$id");
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $categories = Catalog::categoryOptions($companyId);
        $module = $module + ['crumb' => 'Opname baru'];
        $appPage('opname-new', 'Opname Baru', compact('user', 'module', 'old', 'error', 'categories'), $error ? 422 : 200);
    }
    if ($sub !== null) {
        $opname = Stock::findOpname($companyId, (int) $sub, $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches'])));
        if (!$opname) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($method === 'POST') {
            $action = input('action');
            try {
                if (!$canManage) {
                    throw new PosError('Anda tidak memiliki izin mengelola opname.');
                }
                $counts = is_array($_POST['count'] ?? null) ? $_POST['count'] : [];
                $reasons = is_array($_POST['reason'] ?? null) ? $_POST['reason'] : [];
                if ($action === 'save' || $action === 'submit') {
                    Stock::saveCounts($opname, $counts, $reasons);
                    $opname = Stock::findOpname($companyId, (int) $opname['id'], null);
                }
                if ($action === 'save') {
                    flash('success', "Hasil hitung disimpan ({$opname['counted']} dari " . count($opname['lines']) . ' baris).');
                } elseif ($action === 'submit') {
                    Stock::submitOpname($user, $opname);
                    Audit::log('inventory.opname_submitted', $companyId, (int) $user['id'], 'opname', (string) $opname['id'], ['diffs' => $opname['diffs']]);
                    flash('success', "Opname diajukan dengan {$opname['diffs']} selisih. Menunggu persetujuan kantor pusat.");
                } elseif ($action === 'post') {
                    if ($user['scope'] !== 'company') {
                        throw new PosError('Posting penyesuaian opname disetujui oleh kantor pusat.');
                    }
                    $r = Stock::postOpname($user, $opname);
                    Audit::log('inventory.opname_posted', $companyId, (int) $user['id'], 'opname', (string) $opname['id'], $r);
                    flash('success', "Opname diposting: {$r['lines']} penyesuaian stok tercatat di ledger.");
                } elseif ($action === 'reopen') {
                    if ($opname['status'] !== 'submitted') {
                        throw new PosError('Hanya opname yang diajukan yang dapat dikembalikan.');
                    }
                    db()->prepare("UPDATE stock_opnames SET status = 'counting', submitted_by = NULL, submitted_at = NULL WHERE id = ?")->execute([$opname['id']]);
                    flash('success', 'Opname dikembalikan untuk dihitung ulang.');
                } elseif ($action === 'cancel') {
                    if (!in_array($opname['status'], ['counting', 'submitted'], true)) {
                        throw new PosError('Opname yang sudah diposting tidak dapat dibatalkan.');
                    }
                    db()->prepare("UPDATE stock_opnames SET status = 'cancelled' WHERE id = ?")->execute([$opname['id']]);
                    Audit::log('inventory.opname_cancelled', $companyId, (int) $user['id'], 'opname', (string) $opname['id']);
                    flash('success', 'Opname dibatalkan. Stok tidak berubah.');
                }
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/inventory/opname/' . $opname['id']);
        }
        $module = $module + ['crumb' => $opname['opname_no']];
        $appPage('opname', $opname['opname_no'], compact('user', 'module', 'opname', 'canManage'));
    }
    $in = implode(',', array_fill(0, max(1, count($scope)), '?'));
    $stmt = db()->prepare("SELECT o.*, b.code AS branch_code, b.name AS branch_name, u.name AS created_by_name,
            (SELECT COUNT(*) FROM stock_opname_lines l WHERE l.opname_id = o.id) AS line_count,
            (SELECT COUNT(*) FROM stock_opname_lines l WHERE l.opname_id = o.id AND l.counted_qty IS NOT NULL AND l.counted_qty <> l.system_qty) AS diff_count
        FROM stock_opnames o JOIN branches b ON b.id = o.branch_id JOIN users u ON u.id = o.created_by
        WHERE o.company_id = ? AND o.branch_id IN ($in) ORDER BY o.id DESC LIMIT 200");
    $stmt->execute(array_merge([$companyId], $scope ?: [0]));
    $opnames = $stmt->fetchAll();
    $appPage('opnames', $module['label'], compact('user', 'module', 'opnames', 'canManage'));
}

// ---------------------------------------------------------------- Stock Reservation
if ($path === '/app/inventory/reservations') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('inventory', 'reservations');
    $rows = Stock::reservations($companyId, $scope);
    $appPage('reservations', $module['label'], compact('user', 'module', 'rows'));
}

// ================================================================ WAREHOUSE

// ---------------------------------------------------------------- Receiving (GRN)
if ($path === '/app/warehouse/receiving' || preg_match('#^/app/warehouse/receiving/(new|\d+)$#', $path, $gm)) {
    $sub = $gm[1] ?? null;
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('warehouse', 'receiving', $sub === 'new' ? 'warehouse' : null);
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
        $po = null;
        $poId = (int) ($_GET['po'] ?? $_POST['po_id'] ?? 0);
        if ($poId > 0) {
            $po = Purchasing::findPo($companyId, $poId, [(int) $branch['id']]);
            if (!$po || !in_array($po['status'], ['approved', 'partial'], true)) {
                flash('error', 'PO tidak ditemukan di lokasi ini atau belum disetujui.');
                redirect('/app/warehouse/receiving/new');
            }
        }
        $error = null;
        $old = $_POST;
        if ($method === 'POST') {
            $lines = [];
            foreach ((is_array($_POST['lines'] ?? null) ? $_POST['lines'] : []) as $l) {
                if (!is_array($l) || (int) ($l['variant_id'] ?? 0) <= 0) {
                    continue;
                }
                // Panjang roll: satu per baris / dipisah titik koma. Roll rusak di kolom terpisah.
                $split = fn ($s) => array_values(array_filter(array_map('trim', preg_split('/[\r\n;]+/', (string) $s) ?: []), fn ($x) => $x !== ''));
                $rolls = array_merge(
                    array_map(fn ($x) => ['length' => str_replace(',', '.', $x)], $split($l['rolls'] ?? '')),
                    array_map(fn ($x) => ['length' => str_replace(',', '.', $x), 'damaged' => 1], $split($l['damaged_rolls'] ?? ''))
                );
                $lines[] = ['variant_id' => (int) $l['variant_id'], 'po_line_id' => (int) ($l['po_line_id'] ?? 0), 'unit_cost' => (string) ($l['unit_cost'] ?? '0'),
                    'batch' => (string) ($l['batch'] ?? ''), 'rolls' => $rolls, 'qty' => (string) ($l['qty'] ?? '0'), 'damaged_qty' => (string) ($l['damaged_qty'] ?? '0')];
            }
            // Baris PO yang tidak diisi diabaikan (penerimaan parsial).
            $lines = array_values(array_filter($lines, fn ($l) => $l['rolls'] || trim($l['qty']) !== '' && $l['qty'] !== '0' || trim($l['damaged_qty']) !== '' && $l['damaged_qty'] !== '0'));
            try {
                $r = Purchasing::receive($user, $branch, ['po_id' => $poId, 'supplier_id' => (int) input('supplier_id'), 'supplier_ref' => input('supplier_ref'), 'note' => input('note'), 'lines' => $lines,
                    'landed_cost' => input('landed_cost'), 'landed_method' => input('landed_method')]);
                Audit::log('warehouse.grn_posted', $companyId, (int) $user['id'], 'grn', (string) $r['grn_id'], ['grn_no' => $r['grn_no'], 'po_id' => $poId ?: null, 'value' => $r['value']]);
                flash('success', "{$r['grn_no']} diposting" . ($r['rolls'] ? ": {$r['rolls']} roll baru masuk stok" : '') . '. Lanjutkan putaway ke lokasi simpan.');
                redirect('/app/warehouse/receiving/' . $r['grn_id']);
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $suppliers = Purchasing::suppliers($companyId, '', 'active');
        $openPos = Purchasing::pos($companyId, [(int) $branch['id']], ['status' => 'open']);
        $oldVariants = Catalog::variantsById($companyId, array_map(fn ($l) => (int) ($l['variant_id'] ?? 0), is_array($old['lines'] ?? null) ? $old['lines'] : []));
        $module = $module + ['crumb' => 'Penerimaan baru'];
        $appPage('grn-form', 'Penerimaan Barang', compact('user', 'module', 'branch', 'po', 'error', 'old', 'suppliers', 'openPos', 'oldVariants'), $error ? 422 : 200);
    }
    if ($sub !== null) {
        $grn = Purchasing::findGrn($companyId, (int) $sub, $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches'])));
        if (!$grn) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $module = $module + ['crumb' => $grn['grn_no']];
        if (isset($_GET['print'])) {
            render('app/grn-print', ['title' => $grn['grn_no']], compact('grn'), 200, 'app/doc-layout');
            exit;
        }
        $appPage('grn', $grn['grn_no'], compact('user', 'module', 'grn'));
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    $grns = Purchasing::grns($companyId, $scope, $q);
    $openPos = $user['branch'] ? Purchasing::pos($companyId, $scope, ['status' => 'open']) : [];
    $appPage('grns', $module['label'], compact('user', 'module', 'grns', 'q', 'openPos', 'canManage'));
}

// ---------------------------------------------------------------- Putaway
if ($path === '/app/warehouse/putaway') {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('warehouse', 'putaway', 'warehouse');
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin putaway.');
            }
            $code = strtoupper(trim(input('roll_code')));
            $stmt = db()->prepare('SELECT id FROM rolls WHERE company_id = ? AND roll_code = ? AND branch_id = ?');
            $stmt->execute([$companyId, $code, $user['branch']['id']]);
            $rollId = (int) $stmt->fetchColumn();
            if (!$rollId) {
                throw new PosError("Roll $code tidak ditemukan di lokasi ini.");
            }
            flash('success', Stock::rollAction($user, $rollId, 'bin', ['bin' => input('bin')]));
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/warehouse/putaway?bin=' . urlencode(strtoupper(trim(input('bin')))));
    }
    $pending = Stock::rolls($companyId, $scope, ['bin' => 'none']);
    $stmt = db()->prepare("SELECT e.*, r.roll_code, u.name AS user_name FROM roll_events e JOIN rolls r ON r.id = e.roll_id LEFT JOIN users u ON u.id = e.created_by
        WHERE e.event = 'putaway' AND r.branch_id = ? ORDER BY e.id DESC LIMIT 30");
    $stmt->execute([$user['branch']['id']]);
    $history = $stmt->fetchAll();
    $stmt = db()->prepare("SELECT bin_location, COUNT(*) AS n, SUM(remaining_length) AS len FROM rolls WHERE branch_id = ? AND bin_location IS NOT NULL AND status NOT IN ('empty', 'lost', 'in_transit') GROUP BY bin_location ORDER BY bin_location");
    $stmt->execute([$user['branch']['id']]);
    $bins = $stmt->fetchAll();
    $appPage('putaway', $module['label'], compact('user', 'module', 'pending', 'history', 'bins', 'canManage'));
}

// ---------------------------------------------------------------- Picking & Dispatch (daftar transfer per tahap)
if ($path === '/app/warehouse/picking' || $path === '/app/warehouse/dispatch') {
    $item = $path === '/app/warehouse/picking' ? 'picking' : 'dispatch';
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('warehouse', $item);
    $transfers = Transfer::list($companyId, $scope, $item);
    $mode = $item;
    $appPage('transfers', $module['label'], compact('user', 'module', 'transfers', 'mode'));
}

// ================================================================ TRANSFERS

if (preg_match('#^/app/transfers/(requests|in-transit|receiving)$#', $path, $tm)) {
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('transfers', $tm[1]);
    $mode = ['requests' => (string) ($_GET['dir'] ?? 'all'), 'in-transit' => 'transit', 'receiving' => 'receiving'][$tm[1]];
    $mode = in_array($mode, ['all', 'incoming', 'outgoing', 'transit', 'receiving'], true) ? $mode : 'all';
    $status = (string) ($_GET['status'] ?? '');
    $transfers = Transfer::list($companyId, $user['scope'] === 'company' && !$user['branch'] ? null : $scope, $mode, $status);
    $appPage('transfers', $module['label'], compact('user', 'module', 'transfers', 'mode', 'status', 'canManage'));
}

if (preg_match('#^/app/transfers/requests/(new|\d+)(/print)?$#', $path, $tm)) {
    $sub = $tm[1];
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('transfers', 'requests', $sub === 'new' ? 'any' : null);
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $error = null;
        $old = ['from' => '', 'to' => (string) $user['branch']['id'], 'note' => '', 'lines' => []];
        if ($method === 'POST') {
            $lines = array_values(array_filter(is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [], fn ($l) => is_array($l) && (int) ($l['variant_id'] ?? 0) > 0));
            $old = ['from' => input('from_branch_id'), 'to' => input('to_branch_id'), 'note' => input('note'), 'lines' => $lines];
            try {
                $id = Transfer::create($user, (int) $old['from'], (int) $old['to'], $lines, $old['note']);
                Audit::log('transfers.created', $companyId, (int) $user['id'], 'transfer', (string) $id);
                flash('success', 'Permintaan transfer dibuat dan menunggu persetujuan lokasi asal.');
                redirect("/app/transfers/requests/$id");
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $stmt = db()->prepare('SELECT id, code, name, type FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY type = \'branch\', name');
        $stmt->execute([$companyId]);
        $locations = $stmt->fetchAll();
        $module = $module + ['crumb' => 'Permintaan baru'];
        $appPage('transfer-form', 'Transfer Baru', compact('user', 'module', 'old', 'error', 'locations'), $error ? 422 : 200);
    }
    $t = Transfer::find($companyId, (int) $sub, $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches'])));
    if (!$t) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
    }
    if (!empty($tm[2])) {
        render('app/transfer-print', ['title' => $t['transfer_no']], ['t' => $t, 'doc' => (string) ($_GET['doc'] ?? 'packing')], 200, 'app/doc-layout');
        exit;
    }
    if ($method === 'POST') {
        $action = input('action');
        try {
            $receiving = $action === 'receive';
            if (!($receiving ? Auth::can('transfers.receiving.manage') : $canManage)) {
                throw new PosError('Anda tidak memiliki izin untuk aksi ini.');
            }
            $id = (int) $t['id'];
            switch ($action) {
                case 'approve': Transfer::approve($user, $id); $msg = 'Transfer disetujui. Lanjutkan picking di lokasi asal.'; break;
                case 'reject': Transfer::reject($user, $id, input('reason')); $msg = 'Transfer ditolak.'; break;
                case 'pick':
                    $r = Transfer::pick($user, $id, is_array($_POST['rolls'] ?? null) ? $_POST['rolls'] : [], is_array($_POST['pcs'] ?? null) ? $_POST['pcs'] : [],
                        is_array($_POST['cut'] ?? null) ? $_POST['cut'] : []);
                    $msg = "Picking selesai ({$r['rolls']} roll). Barang siap dikirim; roll terpilih tidak dapat dijual.";
                    break;
                case 'dispatch': Transfer::dispatch($user, $id, input('shipping_ref')); $msg = 'Barang dikirim. Stok tercatat dalam perjalanan sampai diterima lokasi tujuan.'; break;
                case 'receive':
                    $r = Transfer::receive($user, $id, is_array($_POST['roll_len'] ?? null) ? $_POST['roll_len'] : [], is_array($_POST['pcs'] ?? null) ? $_POST['pcs'] : [],
                        is_array($_POST['reason'] ?? null) ? $_POST['reason'] : [], input('note'));
                    $msg = $r['status'] === 'received' ? 'Transfer diterima lengkap. Stok lokasi tujuan bertambah.' : "Transfer diterima dengan {$r['diff']} selisih. Menunggu persetujuan kantor pusat.";
                    break;
                case 'close': Transfer::closeDiscrepancy($user, $id, input('note')); $msg = 'Selisih disetujui dan transfer ditutup.'; break;
                case 'cancel': Transfer::cancel($user, $id, input('reason')); $msg = 'Transfer dibatalkan. Roll yang dipilih kembali tersedia.'; break;
                default: throw new PosError('Aksi tidak dikenal.');
            }
            Audit::log('transfers.' . $action, $companyId, (int) $user['id'], 'transfer', (string) $id, ['transfer_no' => $t['transfer_no']]);
            flash('success', $msg);
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/transfers/requests/' . $t['id']);
    }
    // Data picking: roll yang bisa dipilih (FIFO) dan stok pcs di lokasi asal.
    $pickable = [];
    if (in_array($t['status'], ['approved', 'picked'], true) && Transfer::atSource($user, $t)) {
        foreach ($t['lines'] as $l) {
            $pickable[(int) $l['id']] = $l['sell_mode'] === 'length'
                ? Transfer::pickableRolls($companyId, (int) $t['from_branch_id'], (int) $l['variant_id'], (int) $t['id'])
                : Transfer::pickablePcs((int) $t['from_branch_id'], (int) $l['variant_id'], (int) $t['id']);
        }
    }
    $module = $module + ['crumb' => $t['transfer_no']];
    $appPage('transfer', $t['transfer_no'], compact('user', 'module', 't', 'pickable', 'canManage'));
}
