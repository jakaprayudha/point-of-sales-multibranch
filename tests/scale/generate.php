<?php
declare(strict_types=1);

/**
 * Isi database skala dengan transaksi sintetis (default 1.000.000 penjualan, 36 bulan ke belakang).
 * HANYA untuk database skala (lihat tests/scale/run.sh) — menolak berjalan pada database lain.
 *
 *   JOINNER_CONFIG=config/config.scale.php php tests/scale/generate.php [jumlah] [bulan]
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';

$pdo = db();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
if (!str_ends_with($dbName, '_scale')) {
    fwrite(STDERR, "Menolak: database '$dbName' bukan database skala (*_scale).\n");
    exit(2);
}
$target = (int) ($argv[1] ?? 1000000);
$months = (int) ($argv[2] ?? 36);

$company = $pdo->query("SELECT id FROM companies WHERE code = 'KAIN-NUSA'")->fetchColumn();
$companyId = (int) $company;
$stores = $pdo->query("SELECT id, code FROM branches WHERE company_id = $companyId AND type = 'branch' AND is_active = 1")->fetchAll();
$cashiers = [];
foreach ($stores as $b) {
    $ids = $pdo->query('SELECT user_id FROM user_branches WHERE branch_id = ' . (int) $b['id'])->fetchAll(PDO::FETCH_COLUMN);
    $cashiers[(int) $b['id']] = $ids ?: [(int) $pdo->query("SELECT id FROM users WHERE company_id = $companyId LIMIT 1")->fetchColumn()];
}
$variants = $pdo->query("SELECT v.id, v.sku, v.price, COALESCE(NULLIF(v.cost_price, 0), v.price * 0.6) AS cost, p.name, p.sell_mode, p.base_uom
    FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.company_id = $companyId AND v.is_active = 1 AND v.price > 0")->fetchAll();
$customers = $pdo->query("SELECT id, name FROM customers WHERE company_id = $companyId LIMIT 500")->fetchAll();
if (!$stores || !$variants) {
    fwrite(STDERR, "Data demo belum ada (cabang/varian).\n");
    exit(1);
}

$pdo->exec('SET foreign_key_checks = 0, unique_checks = 0');
$sid = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM sales')->fetchColumn();
$lid = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM sale_lines')->fetchColumn();
$start = time() - $months * 30 * 86400;
$span = time() - 86400 * 2 - $start;
$batch = 2000;
$t0 = microtime(true);
mt_srand(42);

for ($done = 0; $done < $target; $done += $batch) {
    $n = min($batch, $target - $done);
    $S = $L = $P = $M = [];
    for ($i = 0; $i < $n; $i++) {
        $sid++;
        $b = $stores[$sid % count($stores)];
        $bid = (int) $b['id'];
        $at = date('Y-m-d H:i:s', $start + (int) (($done + $i) / $target * $span) + mt_rand(0, 3600));
        $cashier = $cashiers[$bid][mt_rand(0, count($cashiers[$bid]) - 1)];
        $cust = $customers && mt_rand(1, 100) <= 30 ? $customers[mt_rand(0, count($customers) - 1)] : null;
        $subtotal = 0;
        $lines = mt_rand(1, 3);
        for ($k = 0; $k < $lines; $k++) {
            $lid++;
            $v = $variants[mt_rand(0, count($variants) - 1)];
            $qty = $v['sell_mode'] === 'length' ? mt_rand(5, 300) / 10 : mt_rand(1, 5);
            $total = round($qty * (float) $v['price']);
            $subtotal += $total;
            $L[] = sprintf("(%d,%d,%d,%s,%s,%s,%.3F,%.3F,%.2F,%.2F,%.2F)", $lid, $sid, $v['id'], $pdo->quote($v['sku']), $pdo->quote($v['name']),
                $pdo->quote($v['base_uom'] ?: 'pcs'), $qty, $qty, $v['price'], $v['cost'], $total);
            $M[] = sprintf("(%d,%d,%d,'sales_issue',%.3F,%s,'sale',%d,%d,'%s')", $companyId, $bid, $v['id'], -$qty, $pdo->quote($v['base_uom'] ?: 'pcs'), $sid, $cashier, $at);
        }
        $void = mt_rand(1, 100) <= 2;
        $r = mt_rand(1, 100);
        $method = $r <= 60 ? 'cash' : ($r <= 85 ? 'transfer' : 'qris');
        $S[] = sprintf("(%d,%d,%d,'SCL/%s/%d','%s',%s,%s,%.2F,%.2F,%.2F,'%s',%d,'%s')", $sid, $companyId, $bid, $b['code'], $sid, sprintf('%08x-0000-4000-8000-%012x', $sid, $sid),
            $cust ? $pdo->quote($cust['name']) : 'NULL', $cust ? (int) $cust['id'] : 'NULL', $subtotal, $subtotal, $subtotal, $void ? 'void' : 'completed', $cashier, $at);
        $P[] = sprintf("(%d,'%s',%.2F,'%s')", $sid, $method, $subtotal, $at);
    }
    $pdo->beginTransaction();
    $pdo->exec('INSERT INTO sales (id, company_id, branch_id, sale_no, idempotency_key, customer_name, customer_id, subtotal, total, paid_total, status, cashier_id, created_at) VALUES ' . implode(',', $S));
    $pdo->exec('INSERT INTO sale_lines (id, sale_id, variant_id, sku, description, uom, qty, base_qty, unit_price, unit_cost, line_total) VALUES ' . implode(',', $L));
    $pdo->exec('INSERT INTO payments (sale_id, method, amount, created_at) VALUES ' . implode(',', $P));
    $pdo->exec('INSERT INTO inventory_movements (company_id, branch_id, variant_id, type, qty, uom, ref_type, ref_id, created_by, created_at) VALUES ' . implode(',', $M));
    $pdo->commit();
    if (($done / $batch) % 50 === 0) {
        printf("%d / %d  (%.0f s)\n", $done + $n, $target, microtime(true) - $t0);
    }
}
$pdo->exec('SET foreign_key_checks = 1, unique_checks = 1');
foreach (['sales', 'sale_lines', 'payments', 'inventory_movements'] as $t) {
    $pdo->query("ANALYZE TABLE $t")->fetchAll();
}
printf("Selesai: %d penjualan dalam %.0f detik.\n", $target, microtime(true) - $t0);
