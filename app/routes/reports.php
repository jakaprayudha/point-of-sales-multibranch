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
