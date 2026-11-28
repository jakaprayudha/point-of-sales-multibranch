<?php
declare(strict_types=1);

/**
 * Fase 5: Reports (penjualan, persediaan, margin, kinerja cabang) beserta ekspor XLSX/CSV/PDF.
 * Dimuat dari routes/app.php setelah routes/stock.php (memakai $opsContext dan $deny).
 * @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth @var Closure $opsContext @var Closure $deny
 */

if (preg_match('#^/app/reports/(sales|inventory|margin|branches)$#', $path, $rm)) {
    $item = $rm[1];
    [$user, $module, $companyId, $canManage, $scope] = $opsContext('reports', $item);
    $kind = in_array($item, ['sales', 'margin', 'branches'], true) ? 'store' : null;
    $f = Reports::filter($_GET, $user, $scope, $kind);

    $tabs = match ($item) {
        'sales' => Reports::SALES_TABS,
        'inventory' => Reports::INVENTORY_TABS,
        'margin' => Reports::MARGIN_TABS,
        default => [],
    };
    $tab = (string) ($_GET['tab'] ?? '');
    $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs ?: ['' => '']);
    $export = (string) ($_GET['export'] ?? '');
    $limit = in_array($export, ['csv', 'xlsx', 'pdf'], true) ? Reports::EXPORT_LIMIT : Reports::SCREEN_LIMIT;

    // Target penjualan bulanan (Branch Performance, kantor pusat).
    $targetMonth = preg_match('/^\d{4}-\d{2}$/D', (string) ($_REQUEST['month'] ?? '')) ? (string) $_REQUEST['month'] : date('Y-m', clock());
    if ($item === 'branches' && $method === 'POST' && input('action') === 'targets') {
        if (!$canManage || $user['scope'] !== 'company') {
            $deny($user, $module);
        }
        try {
            $n = Reports::saveTargets($user, $targetMonth, is_array($_POST['target'] ?? null) ? $_POST['target'] : []);
            if ($n) {
                Audit::log('company.targets_updated', $companyId, (int) $user['id'], 'sales_target', $targetMonth, ['branches' => $n]);
            }
            flash('success', $n ? "Target $targetMonth disimpan untuk $n cabang." : 'Tidak ada perubahan target.');
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
        }
        redirect('/app/reports/branches?' . http_build_query(['month' => $targetMonth, 'from' => $f['from'], 'to' => $f['to'], 'region' => $f['region']]));
    }

    $spec = match ($item) {
        'sales' => Reports::sales($tab, $f, $limit),
        'inventory' => Reports::inventory($tab, $f, $limit),
        'margin' => Reports::margin($tab, $f),
        default => Reports::branchPerformance($f),
    };
    $title = $module['label'] . ($tabs ? ' · ' . $tabs[$tab] : '');
    $isSnapshot = $item === 'inventory' && !in_array($tab, Reports::INVENTORY_PERIOD_TABS, true);

    // Keterangan filter untuk ekspor dan cetak.
    $where = $f['branch'] ? $f['locations'][$f['branch']]['name'] : ($f['region'] !== '' ? 'Wilayah ' . $f['region'] : ($user['branch'] ? $user['branch']['name'] : 'Semua lokasi'));
    $period = $isSnapshot ? 'Posisi per ' . format_datetime(now()) : 'Periode ' . format_date($f['from']) . ' – ' . format_date($f['to']);
    $head = [$user['company_name'] . ' · ' . $title, $period . ' · ' . $where . ($f['category'] ? ' · Kategori ' . $f['categories'][$f['category']] : ''),
        'Dicetak ' . format_datetime(now()) . ' oleh ' . $user['name']];

    if (in_array($export, ['csv', 'xlsx', 'pdf'], true)) {
        Audit::log('reports.exported', $companyId, (int) $user['id'], 'report', "$item.$tab", ['format' => $export, 'from' => $f['from'], 'to' => $f['to'], 'rows' => count($spec['rows'])]);
        $filename = 'joinner-' . $item . ($tab ? "-$tab" : '') . '-' . ($isSnapshot ? date('Ymd', clock()) : str_replace('-', '', $f['from']) . '-' . str_replace('-', '', $f['to']));
        if ($export === 'csv') {
            Export::csv($spec, $filename, $head);
        }
        if ($export === 'xlsx') {
            Export::xlsx($spec, $filename, $tabs[$tab] ?? $module['label'], $head);
        }
        render('app/report-print', ['title' => $title], compact('spec', 'head', 'title'), 200, 'app/report-layout');
        exit;
    }

    // Kasir untuk filter laporan penjualan.
    $cashiers = [];
    if ($item === 'sales') {
        [$in, $ids] = Reports::in(array_keys($f['locations']));
        $stmt = db()->prepare("SELECT DISTINCT u.id, u.name FROM cashier_shifts sh JOIN users u ON u.id = sh.user_id WHERE sh.company_id = ? AND sh.branch_id IN ($in) ORDER BY u.name");
        $stmt->execute(array_merge([$companyId], $ids));
        $cashiers = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $targets = $item === 'branches' ? Reports::monthTargets($companyId, $targetMonth) : [];
    $canTarget = $item === 'branches' && $canManage && $user['scope'] === 'company';
    $appPage('reports', $title, compact('user', 'module', 'item', 'tabs', 'tab', 'f', 'spec', 'isSnapshot', 'cashiers', 'targets', 'targetMonth', 'canTarget', 'period', 'where'));
}

// ---------------------------------------------------------------- Laporan kustom & terjadwal
if ($path === '/app/reports/custom' || preg_match('#^/app/reports/custom/(new|\d+)$#', $path, $cm)) {
    [$user, $module, $companyId, $canManage] = $opsContext('reports', 'custom');
    $id = isset($cm[1]) && ctype_digit($cm[1]) ? (int) $cm[1] : null;
    $saved = $id ? CustomReports::find($companyId, $id) : null;
    if ($id && (!$saved || ((int) $saved['user_id'] !== (int) $user['id'] && $user['scope'] !== 'company'))) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
    }
    $mine = !$saved || (int) $saved['user_id'] === (int) $user['id'];
    if ($method === 'POST') {
        try {
            $action = input('action');
            if (!$canManage && $action !== 'preview') {
                throw new PosError('Anda hanya dapat melihat laporan kustom.');
            }
            if ($action === 'save') {
                if (!$mine) {
                    throw new PosError('Hanya pemilik yang dapat mengubah laporan ini.');
                }
                $newId = CustomReports::save($user, $id, $_POST);
                Audit::log('reports.custom_saved', $companyId, (int) $user['id'], 'saved_report', (string) $newId, ['name' => input('name'), 'schedule' => input('schedule')]);
                flash('success', 'Laporan disimpan.');
                redirect("/app/reports/custom/$newId");
            } elseif ($action === 'send' && $saved) {
                $r = CustomReports::send($saved);
                Audit::log('reports.custom_sent', $companyId, (int) $user['id'], 'saved_report', (string) $id, $r);
                flash('success', "Laporan dikirim ke {$r['emails']} email dan {$r['phones']} nomor WhatsApp.");
            } elseif ($action === 'delete' && $saved && $mine) {
                db()->prepare('DELETE FROM saved_reports WHERE id = ?')->execute([$id]);
                Audit::log('reports.custom_deleted', $companyId, (int) $user['id'], 'saved_report', (string) $id, ['name' => $saved['name']]);
                flash('success', 'Laporan dihapus.');
                redirect('/app/reports/custom');
            }
        } catch (PosError $ex) {
            flash('error', $ex->getMessage());
            $_SESSION['custom_old'] = $_POST;
        }
        redirect($id ? "/app/reports/custom/$id" . (isset($_POST['action']) && $_POST['action'] === 'save' ? '?edit=1' : '') : '/app/reports/custom/new');
    }
    if ($path === '/app/reports/custom') {
        $rows = CustomReports::list($companyId, (int) $user['id'], $user['scope'] === 'company');
        $appPage('custom-reports', $module['label'], compact('user', 'module', 'canManage', 'rows'));
    }
    // Builder (baru/ubah) dan tampilan hasil.
    $old = $_SESSION['custom_old'] ?? null;
    unset($_SESSION['custom_old']);
    $form = $old ?? ($saved ? $saved['def'] + ['name' => $saved['name'], 'schedule' => $saved['schedule'], 'schedule_day' => $saved['schedule_day'], 'schedule_hour' => $saved['schedule_hour'],
        'emails' => $saved['emails'], 'phones' => $saved['phones']] : array_intersect_key($_GET, array_flip(['base', 'range'])) + ['base' => 'sales:product', 'range' => 'mtd', 'schedule' => 'none', 'schedule_hour' => 7]);
    $result = null;
    $error = null;
    try {
        $def = CustomReports::clean($user, $form);
        $result = CustomReports::run(Auth::profile((int) $user['id']), $def);
    } catch (PosError $ex) {
        $error = $ex->getMessage();
    }
    if ($saved && $result && in_array($_GET['export'] ?? '', ['csv', 'xlsx'], true)) {
        $head = [$user['company_name'] . ' · ' . $saved['name'], 'Periode ' . format_date($result['f']['from']) . ' – ' . format_date($result['f']['to'])];
        $fn = 'joinner-laporan-' . preg_replace('/[^a-z0-9]+/', '-', strtolower($saved['name']));
        $_GET['export'] === 'csv' ? Export::csv($result['spec'], $fn, $head) : Export::xlsx($result['spec'], $fn, mb_substr($saved['name'], 0, 30), $head);
    }
    $module['crumb'] = $saved ? $saved['name'] : 'Laporan baru';
    $edit = !$saved || isset($_GET['edit']);
    $locations = array_filter($user['branches'], fn ($b) => true);
    $categories = Catalog::categoryOptions($companyId);
    $appPage('custom-report', $module['crumb'], compact('user', 'module', 'canManage', 'saved', 'form', 'result', 'error', 'edit', 'mine', 'locations', 'categories'));
}
