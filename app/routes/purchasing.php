<?php
declare(strict_types=1);

/**
 * Fase 4: Purchasing, Customers, Receivables/Payables, dan Pricing & Promotions.
 * Dimuat dari routes/app.php setelah routes/stock.php (memakai $opsContext dan $deny).
 * @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth @var Closure $opsContext @var Closure $deny
 */

/** Baris dokumen dari form (lines[i][variant_id], lines[i][qty], ...). */
$postedLines = fn (): array => array_values(array_filter(is_array($_POST['lines'] ?? null) ? $_POST['lines'] : [], fn ($l) => is_array($l) && (int) ($l['variant_id'] ?? 0) > 0));

// ================================================================ PURCHASING

// ---------------------------------------------------------------- Suppliers
if ($path === '/app/purchasing/suppliers' || preg_match('#^/app/purchasing/suppliers/(new|\d+)$#', $path, $sm)) {
    [$user, $module, $companyId, $canManage] = $opsContext('purchasing', 'suppliers');
    $sub = $sm[1] ?? null;
    if ($sub !== null) {
        $supplier = $sub === 'new' ? null : Purchasing::findSupplier($companyId, (int) $sub);
        if ($sub !== 'new' && !$supplier) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($sub === 'new' && !$canManage) {
            $deny($user, $module);
        }
        $errors = [];
        $old = $supplier ?? ['code' => '', 'name' => '', 'contact_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'payment_terms' => '30',
            'bank_name' => '', 'bank_account' => '', 'bank_holder' => '', 'note' => ''];
        $canPay = Auth::can('finance.payables.manage');
        if ($method === 'POST') {
            $action = input('action');
            if ($action === 'save' && $canManage) {
                $old = ['code' => strtoupper(input('code'))];
                foreach (['name', 'contact_name', 'phone', 'email', 'address', 'payment_terms', 'bank_name', 'bank_account', 'bank_holder', 'note'] as $k) {
                    $old[$k] = input($k);
                }
                $errors = Purchasing::validateSupplier($companyId, $old, $supplier ? (int) $supplier['id'] : null);
                if (!$errors) {
                    $id = Purchasing::saveSupplier($companyId, $supplier ? (int) $supplier['id'] : null, $old);
                    Audit::log($supplier ? 'purchasing.supplier_updated' : 'purchasing.supplier_created', $companyId, (int) $user['id'], 'supplier', (string) $id, ['code' => $old['code']]);
                    flash('success', "Supplier {$old['name']} disimpan.");
                    redirect("/app/purchasing/suppliers/$id");
                }
            }
            if ($action === 'toggle' && $supplier && $canManage) {
                db()->prepare('UPDATE suppliers SET is_active = 1 - is_active, updated_at = ? WHERE id = ?')->execute([now(), $supplier['id']]);
                flash('success', $supplier['is_active'] ? 'Supplier dinonaktifkan.' : 'Supplier diaktifkan.');
                redirect("/app/purchasing/suppliers/{$supplier['id']}");
            }
            if ($action === 'pay' && $supplier) {
                try {
                    if (!$canPay) {
                        throw new PosError('Anda tidak memiliki izin membayar hutang supplier.');
                    }
                    $r = Purchasing::paySupplier($user, (int) $supplier['id'], input('amount'), input('method'), input('reference'));
                    Audit::log('finance.supplier_paid', $companyId, (int) $user['id'], 'supplier', (string) $supplier['id'], ['amount' => $r['amount']]);
                    flash('success', 'Pembayaran Rp ' . Num::format($r['amount']) . " dicatat untuk {$r['allocated']} tagihan.");
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/purchasing/suppliers/{$supplier['id']}#hutang");
            }
        }
        $ap = $supplier ? Purchasing::supplierPayables($companyId, (int) $supplier['id']) : ['payables' => [], 'payments' => []];
        $products = [];
        if ($supplier) {
            $stmt = db()->prepare('SELECT v.id, v.sku, v.color_name, p.name AS product_name, MAX(po.order_date) AS last_order, MAX(l.unit_cost) AS last_cost, SUM(l.received_qty) AS received, p.sell_mode
                FROM purchase_order_lines l JOIN purchase_orders po ON po.id = l.po_id JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
                WHERE po.supplier_id = ? AND po.status <> \'cancelled\' GROUP BY v.id ORDER BY last_order DESC LIMIT 50');
            $stmt->execute([$supplier['id']]);
            $products = $stmt->fetchAll();
        }
        $module = $module + ['crumb' => $supplier ? $supplier['name'] : 'Supplier baru'];
        $appPage('supplier', $supplier ? $supplier['name'] : 'Supplier Baru', compact('user', 'module', 'supplier', 'old', 'errors', 'canManage', 'canPay', 'ap', 'products'), $errors ? 422 : 200);
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    $status = (string) ($_GET['status'] ?? '');
    $suppliers = Purchasing::suppliers($companyId, $q, $status);
    $appPage('suppliers', $module['label'], compact('user', 'module', 'suppliers', 'q', 'status', 'canManage'));
}

// ---------------------------------------------------------------- Purchase Request
if ($path === '/app/purchasing/requests' || preg_match('#^/app/purchasing/requests/(new|\d+)$#', $path, $pm)) {
    $sub = $pm[1] ?? null;
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('purchasing', 'requests', $sub === 'new' ? 'any' : null);
    $visible = $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches']));
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $error = null;
        $old = ['needed_by' => '', 'note' => '', 'lines' => []];
        if ($method === 'POST') {
            $old = ['needed_by' => input('needed_by'), 'note' => input('note'), 'lines' => $postedLines()];
            try {
                $branch = Company::findBranch($companyId, (int) $user['branch']['id']);
                $id = Purchasing::createPr($user, $branch, $old['lines'], $old['needed_by'], $old['note']);
                Audit::log('purchasing.pr_created', $companyId, (int) $user['id'], 'purchase_request', (string) $id);
                flash('success', 'Purchase Request diajukan. Menunggu persetujuan kantor pusat.');
                redirect("/app/purchasing/requests/$id");
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $module = $module + ['crumb' => 'PR baru'];
        $appPage('pr-form', 'Purchase Request Baru', compact('user', 'module', 'old', 'error'), $error ? 422 : 200);
    }
    if ($sub !== null) {
        $pr = Purchasing::findPr($companyId, (int) $sub, $visible);
        if (!$pr) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($method === 'POST' && in_array(input('action'), ['approve', 'reject'], true)) {
            try {
                if (!$canManage) {
                    throw new PosError('Anda tidak memiliki izin.');
                }
                Purchasing::decidePr($user, $pr, input('action') === 'approve', input('reason'));
                Audit::log('purchasing.pr_' . (input('action') === 'approve' ? 'approved' : 'rejected'), $companyId, (int) $user['id'], 'purchase_request', (string) $pr['id']);
                flash('success', input('action') === 'approve' ? 'PR disetujui. Buat PO ke supplier.' : 'PR ditolak.');
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/purchasing/requests/' . $pr['id']);
        }
        $module = $module + ['crumb' => $pr['pr_no']];
        $appPage('pr', $pr['pr_no'], compact('user', 'module', 'pr', 'canManage'));
    }
    $status = (string) ($_GET['status'] ?? '');
    $prs = Purchasing::prs($companyId, $visible === null && !$user['branch'] ? null : $scope, $status);
    $appPage('prs', $module['label'], compact('user', 'module', 'prs', 'status', 'canManage'));
}

// ---------------------------------------------------------------- Purchase Orders
if ($path === '/app/purchasing/orders' || preg_match('#^/app/purchasing/orders/(new|\d+)(/print)?$#', $path, $pm)) {
    $sub = $pm[1] ?? null;
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('purchasing', 'orders');
    $visible = $user['scope'] === 'company' ? null : array_map('intval', array_keys($user['branches']));
    if ($sub === 'new') {
        if (!$canManage) {
            $deny($user, $module);
        }
        $pr = isset($_GET['pr']) || isset($_POST['pr_id']) ? Purchasing::findPr($companyId, (int) ($_GET['pr'] ?? $_POST['pr_id']), $visible) : null;
        $error = null;
        $old = ['supplier_id' => '', 'branch_id' => $pr ? (string) $pr['branch_id'] : (string) ($user['branch']['id'] ?? ''), 'expected_date' => '', 'payment_terms' => '',
            'tax_pct' => '0', 'note' => '', 'lines' => $pr ? array_map(fn ($l) => ['variant_id' => $l['variant_id'], 'qty' => rtrim(rtrim($l['qty'], '0'), '.'),
                'unit_cost' => (string) (int) ($l['last_cost'] ?? $l['cost_price'] ?? 0), 'discount_pct' => '0', 'label' => trim($l['product_name'] . ' ' . $l['color_name']), 'sku' => $l['sku'],
                'unit' => $l['sell_mode'] === 'length' ? 'm' : 'pcs'], $pr['lines']) : []];
        if ($method === 'POST') {
            $old = ['supplier_id' => input('supplier_id'), 'branch_id' => input('branch_id'), 'expected_date' => input('expected_date'),
                'payment_terms' => input('payment_terms'), 'tax_pct' => input('tax_pct') ?: '0', 'note' => input('note'), 'lines' => $postedLines(), 'pr_id' => $pr ? $pr['id'] : 0];
            try {
                $d = $old;
                if ($d['payment_terms'] === '') {
                    unset($d['payment_terms']);
                }
                $r = Purchasing::createPo($user, $d);
                Audit::log('purchasing.po_created', $companyId, (int) $user['id'], 'purchase_order', (string) $r['po_id'], ['po_no' => $r['po_no'], 'total' => $r['total']]);
                flash('success', "{$r['po_no']} dibuat, total Rp " . Num::format($r['total']) . '. ' . ($r['needs_approval'] ? 'Nilai di atas batas: menunggu persetujuan kantor pusat.' : 'PO disetujui dan siap dikirim ke supplier.'));
                redirect('/app/purchasing/orders/' . $r['po_id']);
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $suppliers = Purchasing::suppliers($companyId, '', 'active');
        $locations = array_values($user['branches']);
        $module = $module + ['crumb' => 'PO baru'];
        $appPage('po-form', 'Purchase Order Baru', compact('user', 'module', 'old', 'error', 'suppliers', 'locations', 'pr'), $error ? 422 : 200);
    }
    if ($sub !== null) {
        $po = Purchasing::findPo($companyId, (int) $sub, $visible);
        if (!$po) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if (!empty($pm[2])) {
            render('app/po-print', ['title' => $po['po_no']], ['po' => $po, 'cfg' => Settings::all($companyId)], 200, 'app/doc-layout');
            exit;
        }
        if ($method === 'POST') {
            try {
                if (!$canManage) {
                    throw new PosError('Anda tidak memiliki izin.');
                }
                if (input('action') === 'approve') {
                    $step = Purchasing::approvePo($user, $po);
                    flash('success', $step === 'first' ? 'Persetujuan pertama dicatat. PO menunggu persetujuan kedua dari Admin HO lain.' : 'PO disetujui.');
                } elseif (input('action') === 'cancel') {
                    Purchasing::cancelPo($user, $po, input('reason'));
                    flash('success', 'PO dibatalkan.');
                }
                Audit::log('purchasing.po_' . input('action'), $companyId, (int) $user['id'], 'purchase_order', (string) $po['id'], ['po_no' => $po['po_no']]);
            } catch (PosError $ex) {
                flash('error', $ex->getMessage());
            }
            redirect('/app/purchasing/orders/' . $po['id']);
        }
        $module = $module + ['crumb' => $po['po_no']];
        $limit = Purchasing::approvalLimit($companyId);
        $appPage('po', $po['po_no'], compact('user', 'module', 'po', 'canManage', 'limit'));
    }
    $filter = ['status' => (string) ($_GET['status'] ?? ''), 'supplier' => (int) ($_GET['supplier'] ?? 0), 'q' => trim((string) ($_GET['q'] ?? ''))];
    $orders = Purchasing::pos($companyId, $visible === null && !$user['branch'] ? null : $scope, $filter);
    $suppliers = Purchasing::suppliers($companyId);
    $appPage('purchase-orders', $module['label'], compact('user', 'module', 'orders', 'filter', 'suppliers', 'canManage'));
}

// ================================================================ CUSTOMERS

// Rekening koran pelanggan (cetak / PDF) dan kirim via email.
if (preg_match('#^/app/customers/list/(\d+)/statement$#', $path, $stm)) {
    [$user, $module, $companyId] = $opsContext('customers', 'list');
    $cid = (int) $stm[1];
    if ($method === 'POST') {
        try {
            Statements::email($companyId, $cid);
            Audit::log('finance.statement_sent', $companyId, (int) $user['id'], 'customer', (string) $cid, ['channel' => 'email']);
            flash('success', 'Rekening koran dikirim ke email pelanggan.');
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect("/app/customers/list/$cid#piutang");
    }
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : date('Y-m-01', strtotime('-2 months', clock()));
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) ($_GET['to'] ?? '')) ? min((string) $_GET['to'], today()) : today();
    $st = Statements::build($companyId, $cid, $from, $to);
    if (!$st) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
    }
    render('app/statement', ['title' => 'Rekening koran ' . $st['customer']['name']], ['st' => $st, 'company' => $user['company_name'], 'public' => false], 200, 'app/doc-layout');
    exit;
}

if ($path === '/app/customers/list' || preg_match('#^/app/customers/list/(new|\d+)$#', $path, $cm)) {
    [$user, $module, $companyId, $canManage] = $opsContext('customers', 'list');
    $sub = $cm[1] ?? null;
    $groups = Customers::groups($companyId);
    if ($sub !== null) {
        $customer = $sub === 'new' ? null : Customers::find($companyId, (int) $sub);
        if ($sub !== 'new' && !$customer) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        if ($sub === 'new' && !$canManage) {
            $deny($user, $module);
        }
        $errors = [];
        $fields = ['code', 'name', 'type', 'group_id', 'phone', 'email', 'address', 'tax_id', 'credit_limit', 'payment_terms', 'note', 'birth_date'];
        $old = $customer ? array_map(fn ($v) => (string) $v, array_intersect_key($customer, array_flip($fields))) : array_fill_keys($fields, '') + ['type' => 'retail', 'credit_limit' => '0', 'payment_terms' => '0'];
        if ($customer) {
            $old['credit_limit'] = (string) (int) $customer['credit_limit'];
        }
        $canReceive = Auth::hasPermission('finance.receivables.manage');
        if ($method === 'POST') {
            $action = input('action');
            if ($action === 'save' && $canManage) {
                foreach ($fields as $k) {
                    $old[$k] = input($k);
                }
                $old['code'] = strtoupper($old['code']);
                // Limit kredit dan termin hanya boleh diubah kantor pusat.
                if ($user['scope'] !== 'company') {
                    $old['credit_limit'] = $customer ? (string) (int) $customer['credit_limit'] : '0';
                    $old['payment_terms'] = $customer ? (string) $customer['payment_terms'] : '0';
                }
                $errors = Customers::validate($companyId, $old, $customer ? (int) $customer['id'] : null);
                if (!$errors) {
                    $id = Customers::save($companyId, $customer ? (int) $customer['id'] : null, $old, (int) $user['id']);
                    Audit::log($customer ? 'customers.updated' : 'customers.created', $companyId, (int) $user['id'], 'customer', (string) $id,
                        ['credit_limit' => $old['credit_limit']] + ($customer ? ['old_credit_limit' => $customer['credit_limit']] : []));
                    flash('success', "Pelanggan {$old['name']} disimpan.");
                    redirect("/app/customers/list/$id");
                }
            }
            if ($action === 'toggle' && $customer && $canManage) {
                db()->prepare('UPDATE customers SET is_active = 1 - is_active, updated_at = ? WHERE id = ?')->execute([now(), $customer['id']]);
                flash('success', $customer['is_active'] ? 'Pelanggan dinonaktifkan.' : 'Pelanggan diaktifkan.');
                redirect("/app/customers/list/{$customer['id']}");
            }
            if (in_array($action, ['price', 'price_delete'], true) && $customer) {
                try {
                    if (!$canManage || $user['scope'] !== 'company') {
                        throw new PosError('Harga khusus pelanggan diatur kantor pusat.');
                    }
                    if ($action === 'price') {
                        $r = Pricing::saveCustomerPrice($user, (int) $customer['id'], input('price_sku'), input('price_value'));
                        Audit::log('customers.price_set', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['sku' => strtoupper(input('price_sku')), 'price' => $r['price']]);
                        flash('success', 'Harga khusus ' . strtoupper(input('price_sku')) . ' disimpan.');
                    } else {
                        db()->prepare('DELETE FROM customer_prices WHERE id = ? AND customer_id = ? AND company_id = ?')->execute([(int) input('id'), $customer['id'], $companyId]);
                        Audit::log('customers.price_removed', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['id' => input('id')]);
                        flash('success', 'Harga khusus dihapus.');
                    }
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/customers/list/{$customer['id']}#harga");
            }
            if (in_array($action, ['portal_enable', 'portal_invite', 'portal_disable'], true) && $customer) {
                try {
                    if (!$canManage || $user['scope'] !== 'company') {
                        throw new PosError('Akses portal pelanggan diatur kantor pusat.');
                    }
                    if ($action === 'portal_enable') {
                        Settings::save($companyId, ['portal_enabled' => '1', 'portal_owner' => (string) $user['id']], (int) $user['id']);
                        Audit::log('company.portal_enabled', $companyId, (int) $user['id'], 'settings', null, ['owner' => (int) $user['id']]);
                        flash('success', 'Portal pelanggan aktif. Pesanan dari portal dicatat atas nama Anda.');
                    } elseif ($action === 'portal_invite') {
                        $r = Portal::invite($user, (int) $customer['id']);
                        Audit::log('customers.portal_invited', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['login' => $r['login'], 'sent' => $r['sent']]);
                        $_SESSION['portal_link'] = $r['url'];
                        flash('success', 'Tautan aktivasi dibuat' . ($r['sent'] ? ' dan dikirim lewat WhatsApp.' : '. Salin dan kirim ke pelanggan.'));
                    } else {
                        Portal::disable($companyId, (int) $customer['id']);
                        Audit::log('customers.portal_disabled', $companyId, (int) $user['id'], 'customer', (string) $customer['id']);
                        flash('success', 'Akses portal dinonaktifkan.');
                    }
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/customers/list/{$customer['id']}#portal");
            }
            if ($action === 'topup' && $customer) {
                try {
                    $shift = $user['branch'] && Company::kind($user['branch']['type']) === 'store' ? Pos::openShift($user, (int) $user['branch']['id']) : null;
                    if (!$shift || !Auth::can('finance.cash.manage')) {
                        throw new PosError('Isi ulang saldo dilakukan kasir dengan shift berjalan di cabang.');
                    }
                    $r = StoreCredit::topup($user, $shift, (int) $customer['id'], input('topup_amount'), input('topup_method'), input('topup_note'));
                    Audit::log('customers.credit_topup', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['doc_no' => $r['doc_no'], 'amount' => $r['amount'], 'method' => input('topup_method')]);
                    flash('success', "Saldo diisi Rp " . Num::format($r['amount']) . ". Saldo sekarang Rp " . Num::format($r['balance']) . '.');
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/customers/list/{$customer['id']}#saldo");
            }
            if ($action === 'points' && $customer) {
                try {
                    if (!Auth::can('customers.loyalty.manage')) {
                        throw new PosError('Anda tidak memiliki izin mengubah poin pelanggan.');
                    }
                    $bal = Loyalty::adjust($user, (int) $customer['id'], input('points'), input('points_note'));
                    Audit::log('customers.points_adjusted', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['points' => (int) input('points'), 'note' => input('points_note'), 'balance' => $bal]);
                    flash('success', "Poin disesuaikan. Saldo sekarang $bal poin.");
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/customers/list/{$customer['id']}#poin");
            }
            if ($action === 'receive' && $customer) {
                try {
                    if (!$canReceive) {
                        throw new PosError('Anda tidak memiliki izin menerima pembayaran piutang.');
                    }
                    $r = Finance::receiveFromCustomer($user, (int) $customer['id'], input('amount'), input('method'), input('reference'));
                    Audit::log('finance.receivable_paid', $companyId, (int) $user['id'], 'customer', (string) $customer['id'], ['amount' => $r['amount']]);
                    flash('success', 'Pembayaran Rp ' . Num::format($r['amount']) . " diterima untuk {$r['allocated']} tagihan.");
                } catch (PosError $ex) {
                    flash('error', $ex->getMessage());
                }
                redirect("/app/customers/list/{$customer['id']}#piutang");
            }
        }
        $history = $customer ? Customers::history($companyId, (int) $customer['id']) : [];
        $loyalty = $customer && Loyalty::enabled($companyId) ? Loyalty::summary($companyId, $customer) + ['ledger' => Loyalty::ledger($companyId, (int) $customer['id'], 30), 'vouchers' => Loyalty::vouchersFor($companyId, (int) $customer['id'])] : null;
        $ar = $customer ? Finance::customerReceivables($companyId, (int) $customer['id']) : ['receivables' => [], 'receipts' => []];
        $module = $module + ['crumb' => $customer ? $customer['name'] : 'Pelanggan baru'];
        $appPage('customer', $customer ? $customer['name'] : 'Pelanggan Baru', compact('user', 'module', 'customer', 'old', 'errors', 'groups', 'canManage', 'canReceive', 'history', 'ar', 'loyalty') + ['credit' => $customer ? StoreCredit::ledger($companyId, (int) $customer['id']) : [], 'special' => $customer ? Pricing::customerPrices($companyId, (int) $customer['id']) : []], $errors ? 422 : 200);
    }
    $filter = ['q' => trim((string) ($_GET['q'] ?? '')), 'type' => (string) ($_GET['type'] ?? ''), 'group' => (int) ($_GET['group'] ?? 0), 'status' => (string) ($_GET['status'] ?? '')];
    $customers = Customers::list($companyId, $filter);
    $appPage('customers', $module['label'], compact('user', 'module', 'customers', 'filter', 'groups', 'canManage'));
}

if ($path === '/app/customers/groups') {
    [$user, $module, $companyId, $canManage] = $opsContext('customers', 'groups');
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin.');
            }
            if (input('action') === 'toggle') {
                db()->prepare('UPDATE customer_groups SET is_active = 1 - is_active WHERE id = ? AND company_id = ?')->execute([(int) input('id'), $companyId]);
                flash('success', 'Status kelompok diubah.');
            } else {
                $id = (int) input('id') ?: null;
                if ($id && !Customers::findGroup($companyId, $id)) {
                    throw new PosError('Kelompok tidak ditemukan.');
                }
                Customers::saveGroup($companyId, $id, input('name'), input('description'), input('discount_pct'));
                Audit::log('customers.group_saved', $companyId, (int) $user['id'], 'customer_group', (string) ($id ?? ''), ['name' => input('name'), 'discount_pct' => input('discount_pct')]);
                flash('success', 'Kelompok ' . input('name') . ' disimpan.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/customers/groups');
    }
    $groups = Customers::groups($companyId);
    $edit = isset($_GET['edit']) ? Customers::findGroup($companyId, (int) $_GET['edit']) : null;
    $appPage('customer-groups', $module['label'], compact('user', 'module', 'groups', 'edit', 'canManage'));
}

// ================================================================ FINANCE: piutang & hutang

if ($path === '/app/finance/receivables') {
    [$user, $module, $companyId] = $opsContext('finance', 'receivables');
    $scope = $user['scope'] === 'company' && !$user['branch'] ? null : ($user['branch'] ? [(int) $user['branch']['id']] : array_map('intval', array_keys($user['branches'])));
    if ($method === 'POST') {
        if ($user['scope'] !== 'company' || !Auth::can('finance.receivables.manage')) {
            $deny($user, $module);
        }
        $days = trim(input('ar_reminder_days_before'));
        if (!preg_match('/^\d{1,2}$/D', $days)) {
            flash('error', 'Isi 0–99 hari.');
        } else {
            $changed = Settings::save($companyId, ['ar_reminder_enabled' => input('ar_reminder_enabled') === '1' ? '1' : '0', 'ar_reminder_days_before' => (string) (int) $days], (int) $user['id']);
            if ($changed) {
                Audit::log('finance.reminder_settings', $companyId, (int) $user['id'], 'settings', null, ['keys' => $changed]);
            }
            flash('success', 'Pengaturan pengingat disimpan.');
        }
        redirect('/app/finance/receivables');
    }
    $rows = Finance::receivablesSummary($companyId, $scope);
    $cfg = Settings::all($companyId);
    $appPage('receivables', $module['label'], compact('user', 'module', 'rows', 'cfg'));
}

if ($path === '/app/finance/payables') {
    [$user, $module, $companyId] = $opsContext('finance', 'payables');
    $rows = Purchasing::payablesSummary($companyId);
    $appPage('payables', $module['label'], compact('user', 'module', 'rows'));
}

// ================================================================ PRICING & PROMOTIONS

if ($path === '/app/admin/pricing' || preg_match('#^/app/admin/pricing/(new|\d+)$#', $path, $am)) {
    [$user, $module, $companyId, $canManage] = $opsContext('admin', 'pricing');
    $sub = $am[1] ?? null;
    $stmt = db()->prepare('SELECT id, code, name FROM branches WHERE company_id = ? AND type = \'branch\' AND is_active = 1 ORDER BY name');
    $stmt->execute([$companyId]);
    $stores = $stmt->fetchAll();
    $groups = Customers::groups($companyId);
    if ($sub !== null) {
        $list = $sub === 'new' ? null : Pricing::findList($companyId, (int) $sub);
        if ($sub !== 'new' && !$list) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $error = null;
        $old = $list ?? ['name' => '', 'branch_id' => '', 'customer_group_id' => '', 'starts_on' => '', 'ends_on' => '', 'is_active' => 1, 'items' => []];
        if ($method === 'POST') {
            if (!$canManage) {
                $deny($user, $module);
            }
            $items = array_values(is_array($_POST['items'] ?? null) ? $_POST['items'] : []);
            $old = ['name' => input('name'), 'branch_id' => input('branch_id'), 'customer_group_id' => input('customer_group_id'), 'starts_on' => input('starts_on'),
                'ends_on' => input('ends_on'), 'is_active' => input('is_active') === '1' ? 1 : 0, 'items' => $items];
            try {
                $id = Pricing::saveList($companyId, $list ? (int) $list['id'] : null, $old, (int) $user['id']);
                Audit::log($list ? 'pricing.list_updated' : 'pricing.list_created', $companyId, (int) $user['id'], 'price_list', (string) $id,
                    ['name' => $old['name'], 'items' => $items] + ($list ? ['old_items' => $list['items']] : []));
                flash('success', "Price list {$old['name']} disimpan. Berlaku di POS untuk transaksi berikutnya.");
                redirect('/app/admin/pricing');
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
        $categories = Catalog::categoryOptions($companyId);
        $module = $module + ['crumb' => $list ? $list['name'] : 'Price list baru'];
        $appPage('price-list', $list ? $list['name'] : 'Price List Baru', compact('user', 'module', 'list', 'old', 'error', 'stores', 'groups', 'categories', 'canManage'), $error ? 422 : 200);
    }
    if ($method === 'POST') {
        try {
            if (!$canManage) {
                throw new PosError('Anda tidak memiliki izin.');
            }
            $action = input('action');
            if ($action === 'voucher') {
                $id = Pricing::saveVoucher($companyId, $_POST);
                Audit::log('pricing.voucher_created', $companyId, (int) $user['id'], 'voucher', (string) $id, ['code' => strtoupper(input('code'))]);
                flash('success', 'Voucher ' . strtoupper(input('code')) . ' dibuat.');
            } elseif ($action === 'toggle_voucher') {
                db()->prepare('UPDATE vouchers SET is_active = 1 - is_active WHERE id = ? AND company_id = ?')->execute([(int) input('id'), $companyId]);
                flash('success', 'Status voucher diubah.');
            } elseif ($action === 'promo') {
                $id = Promotions::save($user, (int) input('id') ?: null, $_POST);
                Audit::log('pricing.promo_saved', $companyId, (int) $user['id'], 'promotion', (string) $id, ['name' => input('name'), 'kind' => input('kind')]);
                flash('success', 'Promo ' . input('name') . ' disimpan. Berlaku otomatis di POS.');
            } elseif ($action === 'toggle_promo') {
                db()->prepare('UPDATE promotions SET is_active = 1 - is_active, updated_at = ? WHERE id = ? AND company_id = ?')->execute([now(), (int) input('id'), $companyId]);
                Audit::log('pricing.promo_toggled', $companyId, (int) $user['id'], 'promotion', input('id'));
                flash('success', 'Status promo diubah.');
            } elseif ($action === 'toggle_list') {
                db()->prepare('UPDATE price_lists SET is_active = 1 - is_active, updated_at = ? WHERE id = ? AND company_id = ?')->execute([now(), (int) input('id'), $companyId]);
                Audit::log('pricing.list_toggled', $companyId, (int) $user['id'], 'price_list', input('id'));
                flash('success', 'Status price list diubah.');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        $back = ['voucher' => 'vouchers', 'toggle_voucher' => 'vouchers', 'promo' => 'promos', 'toggle_promo' => 'promos'][input('action')] ?? '';
        redirect('/app/admin/pricing' . ($back ? "?tab=$back" : ''));
    }
    $tab = in_array($_GET['tab'] ?? '', ['vouchers', 'promos'], true) ? (string) $_GET['tab'] : 'lists';
    $promos = $tab === 'promos' ? Promotions::all($companyId) : [];
    $categories = Catalog::categoryOptions($companyId);
    $lists = Pricing::lists($companyId);
    $vouchers = Pricing::vouchers($companyId);
    $stmt = db()->prepare('SELECT a.action, a.meta, a.created_at, u.name AS user_name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
        WHERE a.company_id = ? AND a.action IN (\'products.price_changed\', \'pricing.list_created\', \'pricing.list_updated\', \'pricing.list_toggled\') ORDER BY a.id DESC LIMIT 30');
    $stmt->execute([$companyId]);
    $priceHistory = $stmt->fetchAll();
    $appPage('pricing', $module['label'], compact('user', 'module', 'tab', 'lists', 'vouchers', 'stores', 'groups', 'canManage', 'priceHistory', 'promos', 'categories'));
}
