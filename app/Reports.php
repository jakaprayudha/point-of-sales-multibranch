<?php
declare(strict_types=1);

/**
 * Fase 5: laporan operasional (PRD 13.3) dan KPI dashboard.
 *
 * Setiap laporan mengembalikan "spec" tabel yang sama untuk layar, CSV, XLSX, dan cetak PDF:
 *   ['columns' => [[key, label, type, sum?], ...], 'rows' => [...], 'totals' => [...]|null,
 *    'chart' => ['label' => key, 'value' => key, 'title' => ...]|null, 'note' => string]
 * Tipe kolom: text, mono, int, money, m (meter), qty (meter/pcs menurut kolom _mode), pct, date, datetime, badge.
 * Baris dapat membawa '_link' => [key => url] dan '_group' => true (baris subtotal).
 *
 * Konvensi angka:
 * - Penjualan bersih baris = nilai baris × (total struk / subtotal), sehingga diskon kasir dan voucher terbagi proporsional.
 * - Retur mengurangi penjualan dari baris asalnya. HPP retur dikembalikan hanya bila barang kembali ke stok (kondisi baik).
 * - HPP memakai unit_cost yang dicatat saat transaksi (rata-rata bergerak). Baris tanpa HPP dilaporkan sebagai cakupan HPP.
 */
final class Reports
{
    public const RANGES = [
        'today' => 'Hari ini',
        'yesterday' => 'Kemarin',
        '7d' => '7 hari terakhir',
        'mtd' => 'Bulan ini',
        'last_month' => 'Bulan lalu',
        '30d' => '30 hari terakhir',
        '90d' => '90 hari terakhir',
        'ytd' => 'Tahun ini',
    ];

    public const SALES_TABS = [
        'summary' => 'Ringkasan harian',
        'branch' => 'Per cabang',
        'cashier' => 'Per kasir',
        'product' => 'Per produk',
        'category' => 'Per kategori',
        'payment' => 'Metode bayar',
        'detail' => 'Detail transaksi',
        'returns' => 'Retur',
        'shifts' => 'Shift kasir',
        'customers' => 'Pelanggan',
    ];

    public const INVENTORY_TABS = [
        'onhand' => 'Stock on hand',
        'valuation' => 'Valuasi',
        'rolls' => 'Roll & batch',
        'aging' => 'Umur stok',
        'slow' => 'Slow moving & dead stock',
        'opname' => 'Selisih opname',
        'transfers' => 'Transfer',
        'purchases' => 'Pembelian',
        'suppliers' => 'Kinerja supplier',
    ];

    /** Tab laporan persediaan yang memakai periode (sisanya posisi saat ini). */
    public const INVENTORY_PERIOD_TABS = ['slow', 'opname', 'transfers', 'purchases', 'suppliers'];

    public const MARGIN_TABS = [
        'category' => 'Per kategori',
        'product' => 'Per produk',
        'branch' => 'Per cabang',
        'day' => 'Per hari',
    ];

    /** Batas baris di layar; ekspor memuat semuanya hingga EXPORT_LIMIT. */
    public const SCREEN_LIMIT = 500;
    public const EXPORT_LIMIT = 20000;

    // ================================================================== Filter

    /**
     * Filter dari query string: periode, lokasi (dalam cakupan pengguna), wilayah, kategori, kasir.
     * $scope: ID lokasi yang boleh dilihat (lokasi terpilih atau semua lokasi pengguna).
     */
    public static function filter(array $get, array $user, array $scope, ?string $kind = null): array
    {
        $companyId = (int) $user['company_id'];
        $range = (string) ($get['range'] ?? '');
        [$from, $to] = self::rangeDates($range);
        if (!isset(self::RANGES[$range])) {
            $range = '';
            $from = self::date($get['from'] ?? null) ?? date('Y-m-01', clock());
            $to = self::date($get['to'] ?? null) ?? today();
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            // Maksimal tiga tahun agar query tetap ringan di shared hosting.
            if (strtotime($to) - strtotime($from) > 366 * 3 * 86400) {
                $from = date('Y-m-d', strtotime($to) - 366 * 3 * 86400);
            }
        }

        // Lokasi yang tersedia di filter: dalam cakupan, dan sesuai jenis laporan (cabang untuk penjualan).
        $locations = [];
        foreach ($user['branches'] as $id => $b) {
            if (in_array((int) $id, $scope, true) && ($kind === null || Company::kind($b['type']) === $kind)) {
                $locations[(int) $id] = $b;
            }
        }
        $regions = self::regions($companyId, array_keys($locations));
        $region = (string) ($get['region'] ?? '');
        $region = isset($regions[$region]) ? $region : '';
        $branch = (int) ($get['branch'] ?? 0);
        $branch = isset($locations[$branch]) ? $branch : 0;

        $ids = array_keys($locations);
        if ($region !== '') {
            $ids = array_values(array_filter($ids, fn ($id) => in_array($id, $regions[$region], true)));
        }
        if ($branch) {
            $ids = [$branch];
        }
        $category = (int) ($get['category'] ?? 0);
        $cats = Catalog::categoryOptions($companyId, false);
        $category = isset($cats[$category]) ? $category : 0;

        return [
            'company' => $companyId,
            'range' => $range,
            'from' => $from,
            'to' => $to,
            'days' => (int) round((strtotime($to) - strtotime($from)) / 86400) + 1,
            'branch' => $branch,
            'region' => $region,
            'category' => $category,
            'category_ids' => $category ? self::categoryTree($companyId, $category) : [],
            'cashier' => max(0, (int) ($get['cashier'] ?? 0)),
            'q' => mb_substr(trim((string) ($get['q'] ?? '')), 0, 60),
            'branches' => $ids ?: [0],
            'locations' => $locations,
            'regions' => $regions,
            'categories' => $cats,
        ];
    }

    /** @return array{0:string,1:string} [dari, sampai] untuk preset periode */
    public static function rangeDates(string $range): array
    {
        $t = clock();
        $today = date('Y-m-d', $t);
        return match ($range) {
            'today' => [$today, $today],
            'yesterday' => [date('Y-m-d', $t - 86400), date('Y-m-d', $t - 86400)],
            '7d' => [date('Y-m-d', $t - 6 * 86400), $today],
            '30d' => [date('Y-m-d', $t - 29 * 86400), $today],
            '90d' => [date('Y-m-d', $t - 89 * 86400), $today],
            'last_month' => [date('Y-m-01', strtotime('first day of last month', $t)), date('Y-m-t', strtotime('last day of last month', $t))],
            'ytd' => [date('Y-01-01', $t), $today],
            default => [date('Y-m-01', $t), $today],
        };
    }

    private static function date(mixed $v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $y) && $y >= 2000 && $y <= 2100 ? $v : null;
    }

    /** @return array<string, int[]> wilayah => ID lokasi */
    public static function regions(int $companyId, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        [$in, $p] = self::in($ids);
        $stmt = db()->prepare("SELECT id, region FROM branches WHERE company_id = ? AND id IN ($in) AND region IS NOT NULL AND region <> ''");
        $stmt->execute(array_merge([$companyId], $p));
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[$r['region']][] = (int) $r['id'];
        }
        ksort($out);
        return $out;
    }

    /** Kategori beserta subkategorinya. */
    private static function categoryTree(int $companyId, int $id): array
    {
        $stmt = db()->prepare('SELECT id FROM product_categories WHERE company_id = ? AND (id = ? OR parent_id = ?)');
        $stmt->execute([$companyId, $id, $id]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) ?: [0];
    }

    /** @return array{0:string,1:array} placeholder IN (?, ?, ...) dan nilainya */
    public static function in(array $ids): array
    {
        $ids = array_values(array_map('intval', $ids)) ?: [0];
        return [implode(',', array_fill(0, count($ids), '?')), $ids];
    }

    /** [awal, akhir) periode. 'until' (Y-m-d H:i:s) memotong akhir periode, misalnya "kemarin sampai jam ini". */
    private static function bounds(array $f): array
    {
        return [$f['from'] . ' 00:00:00', $f['until'] ?? date('Y-m-d', strtotime($f['to']) + 86400) . ' 00:00:00'];
    }

    /** WHERE penjualan selesai dalam periode dan lokasi filter. */
    private static function salesWhere(array $f, string $a = 's'): array
    {
        [$in, $ids] = self::in($f['branches']);
        $w = "$a.company_id = ? AND $a.status = 'completed' AND $a.created_at >= ? AND $a.created_at < ? AND $a.branch_id IN ($in)";
        $p = array_merge([$f['company']], self::bounds($f), $ids);
        if ($f['cashier']) {
            $w .= " AND $a.cashier_id = ?";
            $p[] = $f['cashier'];
        }
        return [$w, $p];
    }

    private static function categoryWhere(array $f, string $a = 'p'): array
    {
        if (!$f['category_ids']) {
            return ['', []];
        }
        [$in, $ids] = self::in($f['category_ids']);
        return [" AND $a.category_id IN ($in)", $ids];
    }

    /** Pengurang retur per baris penjualan (nilai, qty, dan qty yang kembali ke stok). */
    private const RETURNS_BY_LINE = "LEFT JOIN (SELECT rl.sale_line_id, SUM(rl.amount) AS amt, SUM(rl.base_qty) AS qty,
            SUM(CASE WHEN rr.item_condition = 'good' THEN rl.base_qty ELSE 0 END) AS good_qty
        FROM sales_return_lines rl JOIN sales_returns rr ON rr.id = rl.return_id GROUP BY rl.sale_line_id) rt ON rt.sale_line_id = l.id";

    /** Penjualan bersih baris setelah diskon struk dan voucher dibagi proporsional. */
    private const LINE_NET = '(l.line_total * s.total / NULLIF(s.subtotal, 0))';

    private static function totals(array $columns, array $rows): array
    {
        $t = [];
        foreach ($columns as $c) {
            if (!empty($c[3])) {
                $t[$c[0]] = '0';
                foreach ($rows as $r) {
                    if (empty($r['_group'])) {
                        $t[$c[0]] = bcadd($t[$c[0]], (string) ($r[$c[0]] ?? '0'), 3);
                    }
                }
            }
        }
        return $t;
    }

    private static function pct(string|float|int|null $part, string|float|int|null $whole): ?string
    {
        if ($whole === null || (float) $whole == 0.0) {
            return null;
        }
        return number_format((float) $part / (float) $whole * 100, 1, '.', '');
    }

    private static function spec(array $columns, array $rows, array $extra = []): array
    {
        $totals = array_key_exists('totals', $extra) ? $extra['totals'] : self::totals($columns, $rows);
        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals ?: null, 'chart' => $extra['chart'] ?? null,
            'note' => $extra['note'] ?? '', 'truncated' => $extra['truncated'] ?? 0];
    }

    // ================================================================== Sales Reports

    public static function sales(string $tab, array $f, int $limit): array
    {
        return match ($tab) {
            'branch' => self::salesByBranch($f),
            'cashier' => self::salesByCashier($f),
            'product' => self::salesByProduct($f),
            'category' => self::salesByCategory($f),
            'payment' => self::salesByPayment($f),
            'detail' => self::salesDetail($f, $limit),
            'returns' => self::returns($f, $limit),
            'shifts' => self::shifts($f, $limit),
            'customers' => self::customers($f),
            default => self::salesSummary($f),
        };
    }

    /** Retur per kunci (tanggal/cabang/kasir) berdasarkan tanggal retur. */
    private static function returnsBy(array $f, string $keyExpr): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT $keyExpr AS k, COUNT(*) AS n, SUM(r.refund_amount) AS amount FROM sales_returns r
            WHERE r.company_id = ? AND r.created_at >= ? AND r.created_at < ? AND r.branch_id IN ($in) GROUP BY k");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(string) $r['k']] = $r;
        }
        return $out;
    }

    private static function salesSummary(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT DATE(s.created_at) AS d, COUNT(*) AS trx, SUM(s.subtotal) AS gross,
                SUM(s.discount_total + s.promo_total + s.voucher_amount) AS discount, SUM(s.total) AS net
            FROM sales s WHERE $w GROUP BY d ORDER BY d");
        $stmt->execute($p);
        $byDay = [];
        foreach ($stmt->fetchAll() as $r) {
            $byDay[$r['d']] = $r;
        }
        $ret = self::returnsBy($f, 'DATE(r.created_at)');
        $rows = [];
        // Semua tanggal ditampilkan, termasuk hari tanpa transaksi.
        for ($t = strtotime($f['from']); $t <= strtotime($f['to']); $t += 86400) {
            $d = date('Y-m-d', $t);
            $r = $byDay[$d] ?? ['trx' => 0, 'gross' => '0', 'discount' => '0', 'net' => '0'];
            $refund = $ret[$d]['amount'] ?? '0';
            $rows[] = ['date' => $d, 'trx' => (int) $r['trx'], 'gross' => $r['gross'], 'discount' => $r['discount'], 'net' => $r['net'],
                'returns' => $refund, 'net_after' => bcsub((string) $r['net'], (string) $refund, 2),
                'avg' => $r['trx'] ? bcdiv((string) $r['net'], (string) $r['trx'], 0) : null];
        }
        $cols = [['date', 'Tanggal', 'date'], ['trx', 'Transaksi', 'int', true], ['gross', 'Penjualan kotor', 'money', true],
            ['discount', 'Diskon & voucher', 'money', true], ['net', 'Penjualan bersih', 'money', true], ['returns', 'Retur', 'money', true],
            ['net_after', 'Setelah retur', 'money', true], ['avg', 'Rata-rata struk', 'money']];
        $totals = self::totals($cols, $rows);
        $totals['avg'] = $totals['trx'] > 0 ? bcdiv($totals['net'], $totals['trx'], 0) : null;
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => ['label' => 'date', 'value' => 'net_after', 'title' => 'Penjualan bersih setelah retur per hari', 'type' => 'columns'],
            'note' => 'Retur dihitung pada tanggal retur. Transaksi void tidak termasuk.']);
    }

    private static function salesByBranch(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT b.id, MAX(b.code) AS code, MAX(b.name) AS name, MAX(b.region) AS region, COUNT(*) AS trx, SUM(s.subtotal) AS gross,
                SUM(s.discount_total + s.promo_total + s.voucher_amount) AS discount, SUM(s.total) AS net
            FROM sales s JOIN branches b ON b.id = s.branch_id WHERE $w GROUP BY b.id ORDER BY net DESC");
        $stmt->execute($p);
        $ret = self::returnsBy($f, 'r.branch_id');
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $refund = $ret[(string) $r['id']]['amount'] ?? '0';
            $rows[] = ['branch' => $r['name'], 'code' => $r['code'], 'region' => $r['region'] ?: '—', 'trx' => (int) $r['trx'],
                'gross' => $r['gross'], 'discount' => $r['discount'], 'net' => $r['net'], 'returns' => $refund,
                'net_after' => bcsub($r['net'], (string) $refund, 2), 'avg' => bcdiv($r['net'], (string) $r['trx'], 0)];
        }
        $total = array_reduce($rows, fn ($c, $r) => bcadd($c, $r['net_after'], 2), '0');
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['net_after'], $total);
        }
        unset($r);
        $cols = [['branch', 'Cabang', 'text'], ['code', 'Kode', 'mono'], ['region', 'Wilayah', 'text'], ['trx', 'Transaksi', 'int', true],
            ['gross', 'Kotor', 'money', true], ['discount', 'Diskon & voucher', 'money', true], ['net', 'Bersih', 'money', true],
            ['returns', 'Retur', 'money', true], ['net_after', 'Setelah retur', 'money', true], ['avg', 'Rata-rata struk', 'money'], ['share', 'Kontribusi', 'pct']];
        $totals = self::totals($cols, $rows);
        $totals['avg'] = $totals['trx'] > 0 ? bcdiv($totals['net'], $totals['trx'], 0) : null;
        $totals['share'] = $rows ? '100.0' : null;
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => ['label' => 'branch', 'value' => 'net_after', 'title' => 'Penjualan setelah retur per cabang', 'type' => 'bars']]);
    }

    private static function salesByCashier(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT u.id, MAX(u.name) AS name, GROUP_CONCAT(DISTINCT b.code ORDER BY b.code SEPARATOR ', ') AS branches,
                COUNT(*) AS trx, SUM(s.total) AS net, SUM(s.discount_total + s.promo_total) AS discount
            FROM sales s JOIN users u ON u.id = s.cashier_id JOIN branches b ON b.id = s.branch_id WHERE $w GROUP BY u.id ORDER BY net DESC");
        $stmt->execute($p);
        [$in, $ids] = self::in($f['branches']);
        $voids = db()->prepare("SELECT cashier_id, COUNT(*) FROM sales WHERE company_id = ? AND status = 'void' AND created_at >= ? AND created_at < ? AND branch_id IN ($in) GROUP BY cashier_id");
        $voids->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $voidMap = $voids->fetchAll(PDO::FETCH_KEY_PAIR);
        $ret = self::returnsBy($f, 'r.created_by');
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['cashier' => $r['name'], 'branches' => $r['branches'], 'trx' => (int) $r['trx'], 'net' => $r['net'],
                'avg' => bcdiv($r['net'], (string) $r['trx'], 0), 'discount' => $r['discount'],
                'voids' => (int) ($voidMap[$r['id']] ?? 0), 'returns' => (int) ($ret[(string) $r['id']]['n'] ?? 0)];
        }
        $cols = [['cashier', 'Kasir', 'text'], ['branches', 'Cabang', 'mono'], ['trx', 'Transaksi', 'int', true], ['net', 'Penjualan bersih', 'money', true],
            ['avg', 'Rata-rata struk', 'money'], ['discount', 'Diskon kasir', 'money', true], ['voids', 'Void', 'int', true], ['returns', 'Retur diproses', 'int', true]];
        $totals = self::totals($cols, $rows);
        $totals['avg'] = $totals['trx'] > 0 ? bcdiv($totals['net'], $totals['trx'], 0) : null;
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => ['label' => 'cashier', 'value' => 'net', 'title' => 'Penjualan bersih per kasir', 'type' => 'bars'],
            'note' => 'Void dihitung pada tanggal transaksi asal; retur dihitung per pengguna yang memprosesnya.']);
    }

    private static function salesByProduct(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        [$cw, $cp] = self::categoryWhere($f);
        $qw = '';
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $qw = ' AND (v.sku LIKE ? OR pr.name LIKE ? OR v.color_name LIKE ?)';
            $cp = array_merge($cp, [$like, $like, $like]);
        }
        // Dikelompokkan per ID saja (kolom label lewat MAX): jauh lebih cepat daripada mengurutkan banyak kolom teks.
        $stmt = db()->prepare('SELECT v.id, MAX(v.sku) AS sku, MAX(pr.name) AS product_name, MAX(v.color_name) AS color_name, MAX(v.pattern) AS pattern, MAX(pr.sell_mode) AS sell_mode, COALESCE(MAX(pc.name), \'Tanpa kategori\') AS category,
                COUNT(DISTINCT s.id) AS trx, SUM(l.base_qty) AS qty, SUM(' . self::LINE_NET . ') AS net,
                SUM(COALESCE(rt.qty, 0)) AS ret_qty, SUM(COALESCE(rt.amt, 0)) AS ret_amt
            FROM sale_lines l JOIN sales s ON s.id = l.sale_id JOIN product_variants v ON v.id = l.variant_id
            JOIN products pr ON pr.id = v.product_id LEFT JOIN product_categories pc ON pc.id = pr.category_id ' . self::RETURNS_BY_LINE . "
            WHERE $w" . str_replace('p.', 'pr.', $cw) . "$qw GROUP BY v.id ORDER BY net DESC");
        $stmt->execute(array_merge($p, $cp));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $net = bcsub((string) $r['net'], $r['ret_amt'], 2);
            $rows[] = ['sku' => $r['sku'], 'item' => variant_label($r), 'category' => $r['category'], '_mode' => $r['sell_mode'],
                'trx' => (int) $r['trx'], 'qty' => bcsub($r['qty'], $r['ret_qty'], 3), 'net' => $net,
                'avg_price' => bccomp(bcsub($r['qty'], $r['ret_qty'], 3), '0', 3) > 0 ? bcdiv($net, bcsub($r['qty'], $r['ret_qty'], 3), 0) : null,
                '_link' => ['item' => '/app/inventory/ledger?variant=' . (int) $r['id']]];
        }
        $total = array_reduce($rows, fn ($c, $r) => bcadd($c, $r['net'], 2), '0');
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['net'], $total);
        }
        unset($r);
        $cols = [['sku', 'SKU', 'mono'], ['item', 'Barang', 'text'], ['category', 'Kategori', 'text'], ['trx', 'Transaksi', 'int'],
            ['qty', 'Terjual (bersih)', 'qty'], ['avg_price', 'Harga rata-rata', 'money'], ['net', 'Penjualan bersih', 'money', true], ['share', 'Kontribusi', 'pct']];
        return self::spec($cols, $rows, ['chart' => ['label' => 'item', 'value' => 'net', 'title' => '10 produk teratas', 'type' => 'bars', 'top' => 10],
            'note' => 'Kuantitas dan nilai sudah dikurangi retur. Kain dalam meter, aksesori dalam pcs.']);
    }

    private static function salesByCategory(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        [$cw, $cp] = self::categoryWhere($f);
        $stmt = db()->prepare("SELECT COALESCE(MAX(pc.name), 'Tanpa kategori') AS category,
                SUM(CASE WHEN pr.sell_mode = 'length' THEN l.base_qty - COALESCE(rt.qty, 0) ELSE 0 END) AS meters,
                SUM(CASE WHEN pr.sell_mode <> 'length' THEN l.base_qty - COALESCE(rt.qty, 0) ELSE 0 END) AS pcs,
                COUNT(DISTINCT s.id) AS trx, SUM(" . self::LINE_NET . ' - COALESCE(rt.amt, 0)) AS net
            FROM sale_lines l JOIN sales s ON s.id = l.sale_id JOIN product_variants v ON v.id = l.variant_id
            JOIN products pr ON pr.id = v.product_id LEFT JOIN product_categories pc ON pc.id = pr.category_id ' . self::RETURNS_BY_LINE . "
            WHERE $w" . str_replace('p.', 'pr.', $cw) . ' GROUP BY pc.id ORDER BY net DESC');
        $stmt->execute(array_merge($p, $cp));
        $rows = array_map(fn ($r) => ['category' => $r['category'], 'trx' => (int) $r['trx'], 'meters' => $r['meters'], 'pcs' => $r['pcs'],
            'net' => number_format((float) $r['net'], 2, '.', '')], $stmt->fetchAll());
        $total = array_reduce($rows, fn ($c, $r) => bcadd($c, $r['net'], 2), '0');
        foreach ($rows as &$r) {
            $r['share'] = self::pct($r['net'], $total);
        }
        unset($r);
        $cols = [['category', 'Kategori', 'text'], ['trx', 'Transaksi', 'int'], ['meters', 'Kain (m)', 'm', true], ['pcs', 'Aksesori (pcs)', 'int', true],
            ['net', 'Penjualan bersih', 'money', true], ['share', 'Kontribusi', 'pct']];
        $totals = self::totals($cols, $rows);
        $totals['share'] = $rows ? '100.0' : null;
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => ['label' => 'category', 'value' => 'net', 'title' => 'Penjualan bersih per kategori', 'type' => 'bars']]);
    }

    private static function salesByPayment(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT pm.method, COUNT(DISTINCT s.id) AS trx, SUM(pm.amount) AS amount
            FROM payments pm JOIN sales s ON s.id = pm.sale_id WHERE $w GROUP BY pm.method ORDER BY amount DESC");
        $stmt->execute($p);
        $rows = $stmt->fetchAll();
        // Kembalian dikurangkan dari tunai agar total sama dengan penjualan bersih.
        $chg = db()->prepare("SELECT COALESCE(SUM(s.change_amount), 0) FROM sales s WHERE $w");
        $chg->execute($p);
        $change = (string) $chg->fetchColumn();
        $out = [];
        foreach ($rows as $r) {
            $amount = $r['method'] === 'cash' ? bcsub($r['amount'], $change, 2) : $r['amount'];
            $out[] = ['method' => Pos::PAYMENT_LABELS[$r['method']] ?? $r['method'], 'trx' => (int) $r['trx'], 'amount' => $amount];
        }
        $total = array_reduce($out, fn ($c, $r) => bcadd($c, $r['amount'], 2), '0');
        foreach ($out as &$r) {
            $r['share'] = self::pct($r['amount'], $total);
        }
        unset($r);
        $cols = [['method', 'Metode', 'text'], ['trx', 'Transaksi', 'int'], ['amount', 'Nilai', 'money', true], ['share', 'Porsi', 'pct']];
        $totals = self::totals($cols, $out);
        $totals['share'] = $out ? '100.0' : null;
        return self::spec($cols, $out, ['totals' => $totals, 'chart' => ['label' => 'method', 'value' => 'amount', 'title' => 'Pembayaran per metode', 'type' => 'bars'],
            'note' => 'Satu transaksi split payment dihitung di setiap metodenya. Tunai sudah dikurangi kembalian.']);
    }

    private static function salesDetail(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $w = "s.company_id = ? AND s.created_at >= ? AND s.created_at < ? AND s.branch_id IN ($in)";
        $p = array_merge([$f['company']], self::bounds($f), $ids);
        if ($f['cashier']) {
            $w .= ' AND s.cashier_id = ?';
            $p[] = $f['cashier'];
        }
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $w .= ' AND (s.sale_no LIKE ? OR s.customer_name LIKE ?)';
            array_push($p, $like, $like);
        }
        $cnt = db()->prepare("SELECT COUNT(*) FROM sales s WHERE $w");
        $cnt->execute($p);
        $count = (int) $cnt->fetchColumn();
        $stmt = db()->prepare("SELECT s.id, s.sale_no, s.created_at, s.customer_name, s.subtotal, s.discount_total, s.promo_total, s.voucher_amount, s.total, s.status,
                b.code AS branch_code, u.name AS cashier, (SELECT COUNT(*) FROM sale_lines l WHERE l.sale_id = s.id) AS items,
                (SELECT GROUP_CONCAT(DISTINCT pm.method ORDER BY pm.method SEPARATOR ',') FROM payments pm WHERE pm.sale_id = s.id) AS methods
            FROM sales s JOIN branches b ON b.id = s.branch_id JOIN users u ON u.id = s.cashier_id WHERE $w ORDER BY s.created_at DESC, s.id DESC LIMIT $limit");
        $stmt->execute($p);
        $rows = [];
        $totals = ['subtotal' => '0', 'discount' => '0', 'total' => '0', 'items' => '0'];
        foreach ($stmt->fetchAll() as $r) {
            $void = $r['status'] === 'void';
            $methods = implode(', ', array_map(fn ($m) => Pos::PAYMENT_LABELS[$m] ?? $m, explode(',', (string) $r['methods'])));
            $rows[] = ['time' => $r['created_at'], 'sale_no' => $r['sale_no'], 'branch' => $r['branch_code'], 'cashier' => $r['cashier'],
                'customer' => $r['customer_name'] ?: 'Umum', 'items' => (int) $r['items'], 'subtotal' => $r['subtotal'],
                'discount' => bcadd(bcadd($r['discount_total'], $r['promo_total'], 2), $r['voucher_amount'], 2), 'total' => $r['total'], 'methods' => $methods,
                'status' => $void ? ['Void', 'off'] : ['Selesai', 'ok'], '_link' => ['sale_no' => '/app/sales/history/' . (int) $r['id']]];
        }
        // Total di layar hanya transaksi selesai; void ditampilkan untuk jejak audit.
        $tot = db()->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(subtotal), 0) AS subtotal, COALESCE(SUM(discount_total + promo_total + voucher_amount), 0) AS discount, COALESCE(SUM(total), 0) AS total
            FROM sales s WHERE $w AND s.status = 'completed'");
        $tot->execute($p);
        $t = $tot->fetch();
        $cols = [['time', 'Waktu', 'datetime'], ['sale_no', 'No. struk', 'mono'], ['branch', 'Cabang', 'mono'], ['cashier', 'Kasir', 'text'],
            ['customer', 'Pelanggan', 'text'], ['items', 'Baris', 'int'], ['subtotal', 'Subtotal', 'money'], ['discount', 'Diskon & voucher', 'money'],
            ['total', 'Total', 'money'], ['methods', 'Pembayaran', 'text'], ['status', 'Status', 'badge']];
        return self::spec($cols, $rows, ['totals' => ['subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'total' => $t['total'], 'items' => null],
            'truncated' => max(0, $count - count($rows)), 'note' => 'Total hanya transaksi selesai (' . Num::format($t['n']) . ' struk). Transaksi void tetap ditampilkan untuk jejak audit.']);
    }

    private static function returns(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT r.id, r.return_no, r.created_at, r.reason, r.item_condition, r.gross_amount, r.refund_amount, r.refund_method,
                s.sale_no, s.id AS sale_id, b.code AS branch_code, u.name AS user_name
            FROM sales_returns r JOIN sales s ON s.id = r.sale_id JOIN branches b ON b.id = r.branch_id JOIN users u ON u.id = r.created_by
            WHERE r.company_id = ? AND r.created_at >= ? AND r.created_at < ? AND r.branch_id IN ($in) ORDER BY r.created_at DESC LIMIT $limit");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['time' => $r['created_at'], 'return_no' => $r['return_no'], 'sale_no' => $r['sale_no'], 'branch' => $r['branch_code'],
                'reason' => Sales::RETURN_REASONS[$r['reason']] ?? $r['reason'],
                'condition' => $r['item_condition'] === 'good' ? ['Baik · masuk stok', 'ok'] : ['Rusak', 'warn'],
                'gross' => $r['gross_amount'], 'refund' => $r['refund_amount'], 'method' => Pos::PAYMENT_LABELS[$r['refund_method']] ?? $r['refund_method'],
                'user' => $r['user_name'], '_link' => ['return_no' => '/app/sales/returns/' . (int) $r['id'], 'sale_no' => '/app/sales/history/' . (int) $r['sale_id']]];
        }
        $cols = [['time', 'Waktu', 'datetime'], ['return_no', 'No. retur', 'mono'], ['sale_no', 'Struk asal', 'mono'], ['branch', 'Cabang', 'mono'],
            ['reason', 'Alasan', 'text'], ['condition', 'Kondisi', 'badge'], ['gross', 'Nilai barang', 'money', true], ['refund', 'Refund', 'money', true],
            ['method', 'Metode refund', 'text'], ['user', 'Diproses', 'text']];
        // Rekap alasan sebagai grafik.
        $byReason = [];
        foreach ($rows as $r) {
            $byReason[$r['reason']] = bcadd($byReason[$r['reason']] ?? '0', $r['refund'], 2);
        }
        arsort($byReason);
        $chartRows = [];
        foreach ($byReason as $reason => $amount) {
            $chartRows[] = ['reason' => $reason, 'refund' => $amount];
        }
        return self::spec($cols, $rows, ['chart' => $chartRows ? ['label' => 'reason', 'value' => 'refund', 'title' => 'Refund per alasan retur', 'type' => 'bars', 'rows' => $chartRows] : null,
            'note' => 'Refund sudah memperhitungkan diskon transaksi asal secara proporsional.']);
    }

    private static function shifts(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT sh.*, b.code AS branch_code, u.name AS cashier,
                (SELECT COUNT(*) FROM sales s WHERE s.shift_id = sh.id AND s.status = 'completed') AS trx,
                (SELECT COALESCE(SUM(total), 0) FROM sales s WHERE s.shift_id = sh.id AND s.status = 'completed') AS sales
            FROM cashier_shifts sh JOIN branches b ON b.id = sh.branch_id JOIN users u ON u.id = sh.user_id
            WHERE sh.company_id = ? AND sh.opened_at >= ? AND sh.opened_at < ? AND sh.branch_id IN ($in)" . ($f['cashier'] ? ' AND sh.user_id = ' . (int) $f['cashier'] : '') . "
            ORDER BY sh.opened_at DESC LIMIT $limit");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $open = $r['status'] === 'open';
            $expected = $open ? Pos::shiftSummary($r)['expected_cash'] : $r['expected_cash'];
            $diff = $open ? null : $r['difference'];
            $rows[] = ['opened' => $r['opened_at'], 'closed' => $r['closed_at'], 'branch' => $r['branch_code'], 'cashier' => $r['cashier'],
                'trx' => (int) $r['trx'], 'sales' => $r['sales'], 'opening' => $r['opening_cash'], 'expected' => $expected,
                'counted' => $open ? null : $r['closing_cash'], 'diff' => $diff,
                'status' => $open ? ['Berjalan', 'info'] : (bccomp((string) $diff, '0', 2) === 0 ? ['Sesuai', 'ok'] : [bccomp((string) $diff, '0', 2) > 0 ? 'Lebih' : 'Kurang', 'warn'])];
        }
        $cols = [['opened', 'Dibuka', 'datetime'], ['closed', 'Ditutup', 'datetime'], ['branch', 'Cabang', 'mono'], ['cashier', 'Kasir', 'text'],
            ['trx', 'Transaksi', 'int', true], ['sales', 'Penjualan', 'money', true], ['opening', 'Kas awal', 'money'], ['expected', 'Kas seharusnya', 'money'],
            ['counted', 'Kas dihitung', 'money'], ['diff', 'Selisih', 'money', true], ['status', 'Status', 'badge']];
        return self::spec($cols, $rows, ['note' => 'Selisih positif berarti kas lebih, negatif berarti kas kurang.']);
    }

    private static function customers(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT c.id, c.code, c.name, c.type, g.name AS group_name, c.credit_limit, COUNT(*) AS trx, SUM(s.total) AS net,
                (SELECT MAX(x.created_at) FROM sales x WHERE x.customer_id = c.id AND x.status = 'completed') AS last_at,
                (SELECT COALESCE(SUM(rc.amount - rc.paid_amount), 0) FROM receivables rc WHERE rc.customer_id = c.id AND rc.status = 'open') AS outstanding
            FROM sales s JOIN customers c ON c.id = s.customer_id LEFT JOIN customer_groups g ON g.id = c.group_id
            WHERE $w GROUP BY c.id, c.code, c.name, c.type, g.name, c.credit_limit ORDER BY net DESC");
        $stmt->execute($p);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['code' => $r['code'], 'name' => $r['name'], 'type' => Customers::TYPES[$r['type']] ?? $r['type'], 'group' => $r['group_name'] ?: '—',
                'trx' => (int) $r['trx'], 'net' => $r['net'], 'avg' => bcdiv($r['net'], (string) $r['trx'], 0), 'last' => $r['last_at'],
                'outstanding' => $r['outstanding'], 'limit' => $r['credit_limit'], '_link' => ['name' => '/app/customers/list/' . (int) $r['id']]];
        }
        $walkin = db()->prepare("SELECT COUNT(*) AS trx, COALESCE(SUM(s.total), 0) AS net FROM sales s WHERE $w AND s.customer_id IS NULL");
        $walkin->execute($p);
        $wk = $walkin->fetch();
        $cols = [['code', 'Kode', 'mono'], ['name', 'Pelanggan', 'text'], ['type', 'Tipe', 'text'], ['group', 'Kelompok', 'text'],
            ['trx', 'Transaksi', 'int', true], ['net', 'Pembelian', 'money', true], ['avg', 'Rata-rata', 'money'], ['last', 'Terakhir beli', 'datetime'],
            ['outstanding', 'Piutang berjalan', 'money', true], ['limit', 'Limit kredit', 'money']];
        return self::spec($cols, $rows, ['chart' => ['label' => 'name', 'value' => 'net', 'title' => '10 pelanggan teratas', 'type' => 'bars', 'top' => 10],
            'note' => 'Hanya pelanggan terdaftar. Pelanggan umum (tanpa data): ' . Num::format($wk['trx']) . ' transaksi senilai ' . rp($wk['net']) . '.']);
    }

    // ================================================================== Inventory Reports

    public static function inventory(string $tab, array $f, int $limit): array
    {
        return match ($tab) {
            'valuation' => self::valuation($f),
            'rolls' => self::rollsReport($f, $limit),
            'aging' => self::aging($f),
            'slow' => self::slowMoving($f),
            'opname' => self::opnameVariance($f, $limit),
            'transfers' => self::transfersReport($f, $limit),
            'purchases' => self::purchases($f, $limit),
            'suppliers' => self::suppliers($f),
            default => self::onHand($f),
        };
    }

    /** Stok fisik per varian per lokasi (kain: roll di lokasi selain dalam perjalanan/habis/hilang). */
    private static function stockMatrix(array $f): array
    {
        [$in, $ids] = self::in($f['branches']);
        [$cw, $cp] = self::categoryWhere($f);
        $qw = '';
        $qp = [];
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $qw = ' AND (v.sku LIKE ? OR p.name LIKE ? OR v.color_name LIKE ?)';
            $qp = [$like, $like, $like];
        }
        $stmt = db()->prepare("SELECT v.id, v.sku, v.color_name, v.pattern, v.cost_price, p.name AS product_name, p.sell_mode, COALESCE(pc.name, 'Tanpa kategori') AS category
            FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_categories pc ON pc.id = p.category_id
            WHERE v.company_id = ?$cw$qw ORDER BY p.name, v.color_name");
        $stmt->execute(array_merge([$f['company']], $cp, $qp));
        $variants = [];
        foreach ($stmt->fetchAll() as $v) {
            $variants[(int) $v['id']] = $v + ['qty' => []];
        }
        $q = db()->prepare("SELECT variant_id, branch_id, SUM(remaining_length) AS qty, COUNT(*) AS rolls FROM rolls
            WHERE company_id = ? AND branch_id IN ($in) AND status IN ('available', 'partial', 'reserved', 'damaged', 'quarantine') AND remaining_length > 0
            GROUP BY variant_id, branch_id");
        $q->execute(array_merge([$f['company']], $ids));
        foreach ($q->fetchAll() as $r) {
            if (isset($variants[(int) $r['variant_id']])) {
                $variants[(int) $r['variant_id']]['qty'][(int) $r['branch_id']] = $r['qty'];
                $variants[(int) $r['variant_id']]['rolls'] = ($variants[(int) $r['variant_id']]['rolls'] ?? 0) + (int) $r['rolls'];
            }
        }
        $q = db()->prepare("SELECT variant_id, branch_id, qty FROM inventory_balances WHERE company_id = ? AND branch_id IN ($in) AND qty <> 0");
        $q->execute(array_merge([$f['company']], $ids));
        foreach ($q->fetchAll() as $r) {
            if (isset($variants[(int) $r['variant_id']]) && $variants[(int) $r['variant_id']]['sell_mode'] !== 'length') {
                $variants[(int) $r['variant_id']]['qty'][(int) $r['branch_id']] = $r['qty'];
            }
        }
        return $variants;
    }

    private static function onHand(array $f): array
    {
        $variants = self::stockMatrix($f);
        $locs = array_intersect_key($f['locations'], array_flip($f['branches']));
        $cols = [['sku', 'SKU', 'mono'], ['item', 'Barang', 'text'], ['category', 'Kategori', 'text']];
        foreach ($locs as $id => $b) {
            $cols[] = ["loc_$id", $b['code'], 'qty'];
        }
        $cols[] = ['total', 'Total', 'qty'];
        $cols[] = ['rolls', 'Roll', 'int', true];
        $rows = [];
        $sumM = '0';
        $sumP = '0';
        foreach ($variants as $id => $v) {
            $total = array_reduce($v['qty'], fn ($c, $q) => bcadd($c, (string) $q, 3), '0');
            if (Num::isZero($total)) {
                continue;
            }
            $row = ['sku' => $v['sku'], 'item' => variant_label($v), 'category' => $v['category'], '_mode' => $v['sell_mode'], 'total' => $total,
                'rolls' => $v['sell_mode'] === 'length' ? (int) ($v['rolls'] ?? 0) : null, '_link' => ['item' => '/app/inventory/ledger?variant=' . $id]];
            foreach ($locs as $lid => $b) {
                $row["loc_$lid"] = $v['qty'][$lid] ?? null;
            }
            $rows[] = $row;
            if ($v['sell_mode'] === 'length') {
                $sumM = bcadd($sumM, $total, 3);
            } else {
                $sumP = bcadd($sumP, $total, 3);
            }
        }
        return self::spec($cols, $rows, ['totals' => ['rolls' => (string) array_sum(array_column($rows, 'rolls'))],
            'note' => 'Stok fisik di lokasi: tersedia, reserved, rusak, dan karantina. Barang dalam perjalanan tidak termasuk. Total kain ' . Num::length($sumM) . ' m, aksesori ' . Num::format($sumP) . ' pcs.']);
    }

    private static function valuation(array $f): array
    {
        $variants = self::stockMatrix($f);
        $rows = [];
        $byCat = [];
        $noCost = 0;
        foreach ($variants as $id => $v) {
            $qty = array_reduce($v['qty'], fn ($c, $q) => bcadd($c, (string) $q, 3), '0');
            if (Num::isZero($qty)) {
                continue;
            }
            $cost = $v['cost_price'];
            $value = $cost !== null ? bcmul($qty, $cost, 2) : null;
            $noCost += $cost === null ? 1 : 0;
            $rows[] = ['sku' => $v['sku'], 'item' => variant_label($v), 'category' => $v['category'], '_mode' => $v['sell_mode'], 'qty' => $qty,
                'cost' => $cost, 'value' => $value, '_link' => ['item' => '/app/inventory/ledger?variant=' . $id]];
            $byCat[$v['category']] = bcadd($byCat[$v['category']] ?? '0', (string) ($value ?? '0'), 2);
        }
        usort($rows, fn ($a, $b) => (float) $b['value'] <=> (float) $a['value']);
        $total = array_reduce($rows, fn ($c, $r) => bcadd($c, (string) ($r['value'] ?? '0'), 2), '0');
        foreach ($rows as &$r) {
            $r['share'] = $r['value'] !== null ? self::pct($r['value'], $total) : null;
        }
        unset($r);
        arsort($byCat);
        $cols = [['sku', 'SKU', 'mono'], ['item', 'Barang', 'text'], ['category', 'Kategori', 'text'], ['qty', 'Stok fisik', 'qty'],
            ['cost', 'HPP rata-rata', 'money'], ['value', 'Nilai persediaan', 'money', true], ['share', 'Porsi', 'pct']];
        $chartRows = [];
        foreach ($byCat as $cat => $val) {
            $chartRows[] = ['category' => $cat, 'value' => $val];
        }
        return self::spec($cols, $rows, ['totals' => ['value' => $total, 'share' => $rows ? '100.0' : null],
            'chart' => ['label' => 'category', 'value' => 'value', 'title' => 'Nilai persediaan per kategori', 'type' => 'bars', 'rows' => $chartRows],
            'note' => 'Metode moving average: HPP diperbarui setiap penerimaan barang (GRN).' . ($noCost ? " $noCost barang belum memiliki HPP dan tidak dinilai." : '')]);
    }

    private static function rollsReport(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        [$cw, $cp] = self::categoryWhere($f);
        $qw = '';
        $qp = [];
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $qw = ' AND (r.roll_code LIKE ? OR r.batch LIKE ? OR v.sku LIKE ? OR p.name LIKE ?)';
            $qp = [$like, $like, $like, $like];
        }
        $stmt = db()->prepare("SELECT r.id, r.roll_code, r.batch, r.initial_length, r.remaining_length, r.status, r.received_at, r.bin_location,
                v.sku, v.color_name, v.pattern, p.name AS product_name, b.code AS branch_code, s.name AS supplier
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id JOIN branches b ON b.id = r.branch_id
            LEFT JOIN suppliers s ON s.id = r.supplier_id
            WHERE r.company_id = ? AND r.branch_id IN ($in) AND r.status NOT IN ('empty', 'lost')$cw$qw ORDER BY b.code, p.name, v.color_name, r.received_at LIMIT $limit");
        $stmt->execute(array_merge([$f['company']], $ids, $cp, $qp));
        $rows = [];
        $now = clock();
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['roll' => $r['roll_code'], 'item' => variant_label($r), 'sku' => $r['sku'], 'branch' => $r['branch_code'], 'bin' => $r['bin_location'] ?: '—',
                'batch' => $r['batch'] ?: '—', 'supplier' => $r['supplier'] ?: '—', 'received' => $r['received_at'],
                'age' => (int) floor(($now - strtotime((string) $r['received_at'])) / 86400), 'initial' => $r['initial_length'], 'remaining' => $r['remaining_length'],
                'used' => self::pct(bcsub($r['initial_length'], $r['remaining_length'], 3), $r['initial_length']),
                'status' => Stock::ROLL_STATUS[$r['status']] ?? [$r['status'], 'off'], '_link' => ['roll' => '/app/inventory/rolls/' . (int) $r['id']]];
        }
        $cols = [['roll', 'Roll', 'mono'], ['item', 'Barang', 'text'], ['sku', 'SKU', 'mono'], ['branch', 'Lokasi', 'mono'], ['bin', 'Rak', 'mono'],
            ['batch', 'Batch', 'mono'], ['supplier', 'Supplier', 'text'], ['received', 'Diterima', 'date'], ['age', 'Umur (hari)', 'int'],
            ['initial', 'Panjang awal', 'm', true], ['remaining', 'Sisa', 'm', true], ['used', 'Terpakai', 'pct'], ['status', 'Status', 'badge']];
        return self::spec($cols, $rows, ['note' => 'Semua roll yang masih ada (termasuk dalam perjalanan). Roll habis dan hilang tidak ditampilkan.']);
    }

    private static function aging(array $f): array
    {
        [$in, $ids] = self::in($f['branches']);
        [$cw, $cp] = self::categoryWhere($f);
        $t = date('Y-m-d H:i:s', clock());
        $stmt = db()->prepare("SELECT v.id, v.sku, v.color_name, v.pattern, v.cost_price, p.name AS product_name, COALESCE(pc.name, 'Tanpa kategori') AS category,
                SUM(CASE WHEN DATEDIFF(?, r.received_at) <= 30 THEN r.remaining_length ELSE 0 END) AS b30,
                SUM(CASE WHEN DATEDIFF(?, r.received_at) BETWEEN 31 AND 60 THEN r.remaining_length ELSE 0 END) AS b60,
                SUM(CASE WHEN DATEDIFF(?, r.received_at) BETWEEN 61 AND 90 THEN r.remaining_length ELSE 0 END) AS b90,
                SUM(CASE WHEN DATEDIFF(?, r.received_at) > 90 THEN r.remaining_length ELSE 0 END) AS b91,
                SUM(r.remaining_length) AS total, AVG(DATEDIFF(?, r.received_at)) AS avg_age
            FROM rolls r JOIN product_variants v ON v.id = r.variant_id JOIN products p ON p.id = v.product_id LEFT JOIN product_categories pc ON pc.id = p.category_id
            WHERE r.company_id = ? AND r.branch_id IN ($in) AND r.status IN ('available', 'partial', 'reserved', 'damaged', 'quarantine') AND r.remaining_length > 0$cw
            GROUP BY v.id, v.sku, v.color_name, v.pattern, v.cost_price, p.name, pc.name ORDER BY b91 DESC, b90 DESC, total DESC");
        $stmt->execute(array_merge([$t, $t, $t, $t, $t, $f['company']], $ids, $cp));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['sku' => $r['sku'], 'item' => variant_label($r), 'category' => $r['category'], 'b30' => $r['b30'], 'b60' => $r['b60'],
                'b90' => $r['b90'], 'b91' => $r['b91'], 'total' => $r['total'], 'avg_age' => (int) round((float) $r['avg_age']),
                'old_value' => $r['cost_price'] !== null ? bcmul(bcadd($r['b90'], $r['b91'], 3), $r['cost_price'], 2) : null,
                '_link' => ['item' => '/app/inventory/ledger?variant=' . (int) $r['id']]];
        }
        $cols = [['sku', 'SKU', 'mono'], ['item', 'Barang', 'text'], ['category', 'Kategori', 'text'], ['b30', '0–30 hari', 'm', true],
            ['b60', '31–60 hari', 'm', true], ['b90', '61–90 hari', 'm', true], ['b91', '> 90 hari', 'm', true], ['total', 'Total', 'm', true],
            ['avg_age', 'Umur rata-rata', 'int'], ['old_value', 'Nilai > 60 hari', 'money', true]];
        $totals = self::totals($cols, $rows);
        $chartRows = [['bucket' => '0–30 hari', 'm' => $totals['b30'] ?? '0'], ['bucket' => '31–60 hari', 'm' => $totals['b60'] ?? '0'],
            ['bucket' => '61–90 hari', 'm' => $totals['b90'] ?? '0'], ['bucket' => '> 90 hari', 'm' => $totals['b91'] ?? '0']];
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => ['label' => 'bucket', 'value' => 'm', 'title' => 'Panjang kain per umur roll (m)', 'type' => 'bars', 'rows' => $chartRows, 'unit' => 'm'],
            'note' => 'Umur dihitung dari tanggal roll diterima. Hanya kain (per roll); aksesori dilihat di tab Slow moving.']);
    }

    private static function slowMoving(array $f): array
    {
        $variants = self::stockMatrix($f);
        [$in, $ids] = self::in($f['branches']);
        // Terjual dalam periode (ledger penjualan) dan penjualan terakhir sepanjang waktu.
        $stmt = db()->prepare("SELECT variant_id, -SUM(qty) AS sold FROM inventory_movements
            WHERE company_id = ? AND type = 'sales_issue' AND created_at >= ? AND created_at < ? AND branch_id IN ($in) GROUP BY variant_id");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $sold = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $stmt = db()->prepare("SELECT variant_id, MAX(t) FROM (SELECT branch_id, variant_id, MAX(created_at) AS t FROM inventory_movements
            WHERE type = 'sales_issue' AND branch_id IN ($in) GROUP BY branch_id, variant_id) x GROUP BY variant_id");
        $stmt->execute($ids);
        $last = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $now = clock();
        $rows = [];
        $count = ['dead' => 0, 'slow' => 0, 'normal' => 0];
        foreach ($variants as $id => $v) {
            $onHand = array_reduce($v['qty'], fn ($c, $q) => bcadd($c, (string) $q, 3), '0');
            if (Num::isZero($onHand)) {
                continue;
            }
            $s = (string) ($sold[$id] ?? '0');
            $daily = (float) $s / max(1, $f['days']);
            $cover = $daily > 0 ? (int) round((float) $onHand / $daily) : null;
            $lastAt = $last[$id] ?? null;
            $since = $lastAt ? (int) floor(($now - strtotime($lastAt)) / 86400) : null;
            $class = ($since === null || $since >= Stock::DEAD_DAYS) ? 'dead' : (($cover === null || $cover > 90) ? 'slow' : 'normal');
            $count[$class]++;
            $rows[] = ['sku' => $v['sku'], 'item' => variant_label($v), 'category' => $v['category'], '_mode' => $v['sell_mode'], 'on_hand' => $onHand,
                'sold' => $s, 'last' => $lastAt, 'since' => $since, 'cover' => $cover,
                'value' => $v['cost_price'] !== null ? bcmul($onHand, $v['cost_price'], 2) : null,
                'class' => ['dead' => ['Dead stock', 'off'], 'slow' => ['Slow moving', 'warn'], 'normal' => ['Normal', 'ok']][$class],
                '_class' => $class, '_link' => ['item' => '/app/inventory/ledger?variant=' . $id]];
        }
        $order = ['dead' => 0, 'slow' => 1, 'normal' => 2];
        usort($rows, fn ($a, $b) => [$order[$a['_class']], -(float) $a['value']] <=> [$order[$b['_class']], -(float) $b['value']]);
        $cols = [['sku', 'SKU', 'mono'], ['item', 'Barang', 'text'], ['category', 'Kategori', 'text'], ['on_hand', 'Stok', 'qty'],
            ['sold', 'Terjual periode', 'qty'], ['last', 'Terakhir terjual', 'datetime'], ['since', 'Hari sejak terjual', 'int'],
            ['cover', 'Cukup untuk (hari)', 'int'], ['value', 'Nilai stok', 'money', true], ['class', 'Klasifikasi', 'badge']];
        return self::spec($cols, $rows, ['note' => "Dead stock: tidak terjual " . Stock::DEAD_DAYS . "+ hari. Slow moving: stok cukup untuk lebih dari 90 hari pada laju penjualan periode ini. "
            . "Hasil: {$count['dead']} dead stock, {$count['slow']} slow moving, {$count['normal']} normal."]);
    }

    private static function opnameVariance(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT o.id, o.opname_no, o.posted_at, b.code AS branch_code, l.system_qty, l.counted_qty, l.posted_diff, l.reason,
                v.sku, v.color_name, v.pattern, v.cost_price, p.name AS product_name, p.sell_mode, r.roll_code
            FROM stock_opname_lines l JOIN stock_opnames o ON o.id = l.opname_id JOIN branches b ON b.id = o.branch_id
            JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id LEFT JOIN rolls r ON r.id = l.roll_id
            WHERE o.company_id = ? AND o.status = 'posted' AND o.posted_at >= ? AND o.posted_at < ? AND o.branch_id IN ($in) AND l.posted_diff <> 0
            ORDER BY o.posted_at DESC LIMIT $limit");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = ['posted' => $r['posted_at'], 'opname' => $r['opname_no'], 'branch' => $r['branch_code'], 'item' => variant_label($r), 'roll' => $r['roll_code'] ?: '—',
                '_mode' => $r['sell_mode'], 'system' => $r['system_qty'], 'counted' => $r['counted_qty'], 'diff' => $r['posted_diff'],
                'value' => $r['cost_price'] !== null ? bcmul($r['posted_diff'], $r['cost_price'], 2) : null, 'reason' => $r['reason'] ?: '—',
                '_link' => ['opname' => '/app/inventory/opname/' . (int) $r['id']]];
        }
        $cols = [['posted', 'Diposting', 'datetime'], ['opname', 'No. opname', 'mono'], ['branch', 'Lokasi', 'mono'], ['item', 'Barang', 'text'],
            ['roll', 'Roll', 'mono'], ['system', 'Sistem', 'qty'], ['counted', 'Fisik', 'qty'], ['diff', 'Selisih', 'qty'],
            ['value', 'Nilai selisih', 'money', true], ['reason', 'Alasan', 'text']];
        return self::spec($cols, $rows, ['note' => 'Hanya baris dengan selisih dari opname yang sudah diposting. Nilai negatif = kehilangan stok.']);
    }

    private static function transfersReport(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT t.id, t.transfer_no, t.status, t.created_at, t.dispatched_at, t.received_at, fb.code AS from_code, tb.code AS to_code,
                COUNT(DISTINCT tl.id) AS line_count,
                SUM(CASE WHEN p.sell_mode = 'length' THEN tl.sent_qty ELSE 0 END) AS sent_m,
                SUM(CASE WHEN p.sell_mode = 'length' THEN COALESCE(tl.received_qty, 0) ELSE 0 END) AS recv_m,
                SUM(CASE WHEN p.sell_mode <> 'length' THEN tl.sent_qty ELSE 0 END) AS sent_pcs,
                SUM(CASE WHEN p.sell_mode <> 'length' THEN COALESCE(tl.received_qty, 0) ELSE 0 END) AS recv_pcs,
                (SELECT COUNT(*) FROM transfer_line_rolls x JOIN transfer_lines y ON y.id = x.transfer_line_id WHERE y.transfer_id = t.id) AS rolls
            FROM transfers t JOIN branches fb ON fb.id = t.from_branch_id JOIN branches tb ON tb.id = t.to_branch_id
            JOIN transfer_lines tl ON tl.transfer_id = t.id JOIN product_variants v ON v.id = tl.variant_id JOIN products p ON p.id = v.product_id
            WHERE t.company_id = ? AND t.created_at >= ? AND t.created_at < ? AND (t.from_branch_id IN ($in) OR t.to_branch_id IN ($in))
            GROUP BY t.id ORDER BY t.created_at DESC LIMIT $limit");
        $stmt->execute(array_merge([$f['company']], self::bounds($f), $ids, $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $done = in_array($r['status'], ['received', 'discrepancy'], true);
            $lead = $done && $r['dispatched_at'] ? round((strtotime($r['received_at']) - strtotime($r['created_at'])) / 86400, 1) : null;
            $rows[] = ['transfer' => $r['transfer_no'], 'from' => $r['from_code'], 'to' => $r['to_code'], 'created' => $r['created_at'],
                'received' => $r['received_at'], 'lead' => $lead !== null ? number_format($lead, 1, '.', '') : null, 'lines' => (int) $r['line_count'], 'rolls' => (int) $r['rolls'],
                'sent_m' => $r['sent_m'], 'recv_m' => $done ? $r['recv_m'] : null, 'diff_m' => $done ? bcsub($r['recv_m'], $r['sent_m'], 3) : null,
                'sent_pcs' => $r['sent_pcs'], 'recv_pcs' => $done ? $r['recv_pcs'] : null,
                'status' => Transfer::STATUS[$r['status']] ?? [$r['status'], 'off'], '_link' => ['transfer' => '/app/transfers/requests/' . (int) $r['id']]];
        }
        $cols = [['transfer', 'No. transfer', 'mono'], ['from', 'Dari', 'mono'], ['to', 'Ke', 'mono'], ['created', 'Dibuat', 'datetime'],
            ['received', 'Diterima', 'datetime'], ['lead', 'Lead time (hari)', 'pct'], ['lines', 'Baris', 'int'], ['rolls', 'Roll', 'int', true],
            ['sent_m', 'Kirim (m)', 'm', true], ['recv_m', 'Terima (m)', 'm', true], ['diff_m', 'Selisih (m)', 'm', true],
            ['sent_pcs', 'Kirim (pcs)', 'int', true], ['recv_pcs', 'Terima (pcs)', 'int', true], ['status', 'Status', 'badge']];
        return self::spec($cols, $rows, ['note' => 'Lead time dihitung dari permintaan dibuat sampai diterima.']);
    }

    private static function purchases(array $f, int $limit): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT po.id, po.po_no, po.order_date, po.expected_date, po.status, po.total, s.name AS supplier, b.code AS branch_code,
                SUM(l.qty) AS qty, SUM(LEAST(l.received_qty, l.qty)) AS recv,
                (SELECT COUNT(*) FROM goods_receipts g WHERE g.po_id = po.id) AS grns,
                (SELECT MIN(g.created_at) FROM goods_receipts g WHERE g.po_id = po.id) AS first_grn
            FROM purchase_orders po JOIN suppliers s ON s.id = po.supplier_id JOIN branches b ON b.id = po.branch_id
            JOIN purchase_order_lines l ON l.po_id = po.id
            WHERE po.company_id = ? AND po.order_date BETWEEN ? AND ? AND po.branch_id IN ($in)
            GROUP BY po.id ORDER BY po.order_date DESC, po.id DESC LIMIT $limit");
        $stmt->execute(array_merge([$f['company'], $f['from'], $f['to']], $ids));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $cancel = $r['status'] === 'cancelled';
            $rows[] = ['po' => $r['po_no'], 'date' => $r['order_date'], 'supplier' => $r['supplier'], 'branch' => $r['branch_code'],
                'expected' => $r['expected_date'], 'first_grn' => $r['first_grn'], 'total' => $cancel ? null : $r['total'],
                'fill' => self::pct($r['recv'], $r['qty']), 'grns' => (int) $r['grns'],
                'status' => Purchasing::PO_STATUS[$r['status']] ?? [$r['status'], 'off'], '_link' => ['po' => '/app/purchasing/orders/' . (int) $r['id']]];
        }
        $cols = [['po', 'No. PO', 'mono'], ['date', 'Tanggal', 'date'], ['supplier', 'Supplier', 'text'], ['branch', 'Gudang', 'mono'],
            ['expected', 'Estimasi tiba', 'date'], ['first_grn', 'GRN pertama', 'datetime'], ['grns', 'GRN', 'int', true],
            ['total', 'Nilai PO', 'money', true], ['fill', 'Terpenuhi', 'pct'], ['status', 'Status', 'badge']];
        return self::spec($cols, $rows, ['note' => 'Nilai PO yang dibatalkan tidak dijumlahkan. Terpenuhi = kuantitas diterima dibanding dipesan.']);
    }

    private static function suppliers(array $f): array
    {
        [$in, $ids] = self::in($f['branches']);
        $stmt = db()->prepare("SELECT s.id, s.code, s.name, s.payment_terms,
                COUNT(DISTINCT po.id) AS pos, SUM(CASE WHEN po.status <> 'cancelled' THEN po.total ELSE 0 END) AS po_value
            FROM suppliers s JOIN purchase_orders po ON po.supplier_id = s.id
            WHERE s.company_id = ? AND po.order_date BETWEEN ? AND ? AND po.branch_id IN ($in) GROUP BY s.id, s.code, s.name, s.payment_terms ORDER BY po_value DESC");
        $stmt->execute(array_merge([$f['company'], $f['from'], $f['to']], $ids));
        $suppliers = $stmt->fetchAll();
        $rows = [];
        foreach ($suppliers as $s) {
            $sid = (int) $s['id'];
            // Ketepatan waktu dan fill rate dari PO periode ini yang sudah memiliki penerimaan.
            $q = db()->prepare("SELECT po.id, po.expected_date, (SELECT MIN(g.created_at) FROM goods_receipts g WHERE g.po_id = po.id) AS first_grn,
                    (SELECT SUM(qty) FROM purchase_order_lines WHERE po_id = po.id) AS qty, (SELECT SUM(LEAST(received_qty, qty)) FROM purchase_order_lines WHERE po_id = po.id) AS recv
                FROM purchase_orders po WHERE po.supplier_id = ? AND po.order_date BETWEEN ? AND ? AND po.status <> 'cancelled' AND po.branch_id IN ($in)");
            $q->execute(array_merge([$sid, $f['from'], $f['to']], $ids));
            $onTime = 0;
            $timed = 0;
            $qty = '0';
            $recv = '0';
            foreach ($q->fetchAll() as $po) {
                $qty = bcadd($qty, (string) $po['qty'], 3);
                $recv = bcadd($recv, (string) $po['recv'], 3);
                if ($po['first_grn'] && $po['expected_date']) {
                    $timed++;
                    $onTime += substr($po['first_grn'], 0, 10) <= $po['expected_date'] ? 1 : 0;
                }
            }
            $g = db()->prepare("SELECT COUNT(DISTINCT g.id) AS grns, COALESCE(SUM(gl.qty), 0) AS qty, COALESCE(SUM(gl.damaged_qty), 0) AS damaged, COALESCE(SUM(gl.line_total), 0) AS value
                FROM goods_receipts g JOIN goods_receipt_lines gl ON gl.grn_id = g.id
                WHERE g.supplier_id = ? AND g.created_at >= ? AND g.created_at < ? AND g.branch_id IN ($in)");
            $g->execute(array_merge([$sid], self::bounds($f), $ids));
            $gr = $g->fetch();
            $ap = db()->prepare("SELECT COALESCE(SUM(amount - paid_amount), 0) AS open, COALESCE(SUM(CASE WHEN due_date < ? THEN amount - paid_amount ELSE 0 END), 0) AS overdue
                FROM payables WHERE supplier_id = ? AND status = 'open'");
            $ap->execute([today(), $sid]);
            $pay = $ap->fetch();
            $rows[] = ['supplier' => $s['name'], 'code' => $s['code'], 'pos' => (int) $s['pos'], 'po_value' => $s['po_value'],
                'grns' => (int) $gr['grns'], 'grn_value' => $gr['value'], 'on_time' => $timed ? self::pct($onTime, $timed) : null,
                'fill' => self::pct($recv, $qty), 'damaged' => self::pct($gr['damaged'], bcadd((string) $gr['qty'], (string) $gr['damaged'], 3)),
                'payable' => $pay['open'], 'overdue' => $pay['overdue'], '_link' => ['supplier' => '/app/purchasing/suppliers/' . $sid]];
        }
        $cols = [['supplier', 'Supplier', 'text'], ['code', 'Kode', 'mono'], ['pos', 'PO', 'int', true], ['po_value', 'Nilai PO', 'money', true],
            ['grns', 'GRN', 'int', true], ['grn_value', 'Nilai diterima', 'money', true], ['on_time', 'Tepat waktu', 'pct'], ['fill', 'Fill rate', 'pct'],
            ['damaged', 'Rusak saat terima', 'pct'], ['payable', 'Hutang berjalan', 'money', true], ['overdue', 'Lewat jatuh tempo', 'money', true]];
        return self::spec($cols, $rows, ['note' => 'Tepat waktu: GRN pertama tidak melewati estimasi tiba di PO. Fill rate: kuantitas diterima dibanding dipesan. Hutang dihitung per hari ini.']);
    }

    // ================================================================== Margin Reports

    /** Margin per dimensi: category, product, branch, day. */
    public static function margin(string $tab, array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        [$cw, $cp] = self::categoryWhere($f);
        $cw = str_replace('p.', 'pr.', $cw);
        [$key, $label, $group] = match ($tab) {
            'product' => ['v.id', "MAX(v.sku) AS sku, MAX(pr.name) AS product_name, MAX(v.color_name) AS color_name, MAX(v.pattern) AS pattern, COALESCE(MAX(pc.name), 'Tanpa kategori') AS category", 'v.id'],
            'branch' => ['b.id', 'MAX(b.code) AS code, MAX(b.name) AS branch_name, MAX(b.region) AS region', 'b.id'],
            'day' => ['DATE(s.created_at)', 'DATE(s.created_at) AS d', 'DATE(s.created_at)'],
            default => ['pc.id', "COALESCE(MAX(pc.name), 'Tanpa kategori') AS category", 'pc.id'],
        };
        $net = self::LINE_NET;
        $stmt = db()->prepare("SELECT $key AS k, $label,
                SUM($net - COALESCE(rt.amt, 0)) AS net,
                SUM(CASE WHEN l.unit_cost IS NOT NULL THEN $net - COALESCE(rt.amt, 0) ELSE 0 END) AS net_costed,
                SUM(CASE WHEN l.unit_cost IS NOT NULL THEN (l.base_qty - COALESCE(rt.good_qty, 0)) * l.unit_cost ELSE 0 END) AS cogs
            FROM sale_lines l JOIN sales s ON s.id = l.sale_id JOIN branches b ON b.id = s.branch_id JOIN product_variants v ON v.id = l.variant_id
            JOIN products pr ON pr.id = v.product_id LEFT JOIN product_categories pc ON pc.id = pr.category_id " . self::RETURNS_BY_LINE . "
            WHERE $w$cw GROUP BY $group ORDER BY " . ($tab === 'day' ? 'k' : 'net DESC'));
        $stmt->execute(array_merge($p, $cp));
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $gp = (float) $r['net_costed'] - (float) $r['cogs'];
            $row = match ($tab) {
                'product' => ['sku' => $r['sku'], 'name' => variant_label($r), 'category' => $r['category']],
                'branch' => ['name' => $r['branch_name'], 'code' => $r['code'], 'region' => $r['region'] ?: '—'],
                'day' => ['date' => $r['d']],
                default => ['name' => $r['category']],
            };
            $rows[] = $row + ['net' => self::money($r['net']), 'cogs' => self::money($r['cogs']), 'gp' => self::money($gp),
                'margin' => self::pct($gp, $r['net_costed']), 'coverage' => self::pct($r['net_costed'], $r['net'])];
        }
        $first = match ($tab) {
            'product' => [['sku', 'SKU', 'mono'], ['name', 'Barang', 'text'], ['category', 'Kategori', 'text']],
            'branch' => [['name', 'Cabang', 'text'], ['code', 'Kode', 'mono'], ['region', 'Wilayah', 'text']],
            'day' => [['date', 'Tanggal', 'date']],
            default => [['name', 'Kategori', 'text']],
        };
        $cols = array_merge($first, [['net', 'Penjualan bersih', 'money', true], ['cogs', 'HPP', 'money', true], ['gp', 'Gross profit', 'money', true],
            ['margin', 'Margin', 'pct'], ['coverage', 'Cakupan HPP', 'pct']]);
        $totals = self::totals($cols, $rows);
        $costed = array_sum(array_map(fn ($r) => (float) $r['net'] * (float) ($r['coverage'] ?? 0) / 100, $rows));
        $totals['margin'] = self::pct($totals['gp'] ?? 0, $costed);
        $totals['coverage'] = self::pct($costed, $totals['net'] ?? 0);
        $chart = $tab === 'day'
            ? ['label' => 'date', 'value' => 'gp', 'title' => 'Gross profit per hari', 'type' => 'columns']
            : ['label' => 'name', 'value' => 'gp', 'title' => 'Gross profit' . ($tab === 'product' ? ' · 10 produk teratas' : ''), 'type' => 'bars', 'top' => 10];
        return self::spec($cols, $rows, ['totals' => $totals, 'chart' => $chart,
            'note' => 'Margin = gross profit ÷ penjualan bersih dari baris yang memiliki HPP. Cakupan HPP di bawah 100% berarti sebagian barang (misalnya stok awal tanpa harga beli) belum memiliki HPP dan tidak dihitung dalam margin.']);
    }

    private static function money(string|float|null $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    // ================================================================== Branch Performance

    public static function branchPerformance(array $f): array
    {
        [$w, $p] = self::salesWhere($f);
        $locs = array_filter($f['locations'], fn ($b, $id) => in_array($id, $f['branches'], true) && Company::kind($b['type']) === 'store', ARRAY_FILTER_USE_BOTH);
        if (!$locs) {
            return self::spec([], []);
        }
        $stmt = db()->prepare("SELECT s.branch_id, COUNT(*) AS trx, SUM(s.total) AS net FROM sales s WHERE $w GROUP BY s.branch_id");
        $stmt->execute($p);
        $cur = [];
        foreach ($stmt->fetchAll() as $r) {
            $cur[(int) $r['branch_id']] = $r;
        }
        // Periode sebelumnya dengan panjang yang sama.
        $len = $f['days'];
        $prev = $f;
        $prev['to'] = date('Y-m-d', strtotime($f['from']) - 86400);
        $prev['from'] = date('Y-m-d', strtotime($f['from']) - $len * 86400);
        [$pw, $pp] = self::salesWhere($prev);
        $stmt = db()->prepare("SELECT s.branch_id, SUM(s.total) AS net FROM sales s WHERE $pw GROUP BY s.branch_id");
        $stmt->execute($pp);
        $prevNet = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $ret = self::returnsBy($f, 'r.branch_id');
        $margin = [];
        $marginSpec = self::margin('branch', $f);
        foreach ($marginSpec['rows'] as $m) {
            $margin[$m['code']] = $m;
        }
        $targets = self::targetsFor($f['company'], $f['from'], $f['to']);
        $expenses = Expenses::totalsByBranch($f['company'], array_keys($locs), $f['from'], $f['to']);
        $regions = [];
        $stmt = db()->prepare('SELECT id, region FROM branches WHERE company_id = ?');
        $stmt->execute([$f['company']]);
        $regionOf = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($locs as $id => $b) {
            $c = $cur[$id] ?? ['trx' => 0, 'net' => '0'];
            $refund = (string) ($ret[(string) $id]['amount'] ?? '0');
            $after = bcsub((string) $c['net'], $refund, 2);
            $m = $margin[$b['code']] ?? null;
            $target = $targets[$id] ?? null;
            $prevVal = (string) ($prevNet[$id] ?? '0');
            $regions[$regionOf[$id] ?: 'Tanpa wilayah'][] = [
                'branch' => $b['name'], 'code' => $b['code'], 'trx' => (int) $c['trx'], 'net' => $c['net'], 'returns' => $refund, 'net_after' => $after,
                'avg' => $c['trx'] ? bcdiv((string) $c['net'], (string) $c['trx'], 0) : null,
                'gp' => $m['gp'] ?? '0', 'margin' => $m['margin'] ?? null,
                'expenses' => $expenses[$id] ?? '0', 'profit' => bcsub((string) ($m['gp'] ?? '0'), (string) ($expenses[$id] ?? '0'), 2),
                'target' => $target, 'achieve' => $target ? self::pct($c['net'], $target) : null,
                'prev' => $prevVal, 'growth' => bccomp($prevVal, '0', 2) > 0 ? self::pct(bcsub((string) $c['net'], $prevVal, 2), $prevVal) : null,
            ];
        }
        ksort($regions);
        $rows = [];
        $multi = count($regions) > 1;
        foreach ($regions as $region => $list) {
            usort($list, fn ($a, $b) => (float) $b['net'] <=> (float) $a['net']);
            foreach ($list as $r) {
                $rows[] = $r + ['region' => $region];
            }
            if ($multi && count($list) > 1) {
                $sum = ['branch' => "Subtotal $region", 'code' => '', 'region' => $region, '_group' => true];
                foreach (['trx', 'net', 'returns', 'net_after', 'gp', 'expenses', 'profit', 'prev'] as $k) {
                    $sum[$k] = array_reduce($list, fn ($c, $r) => bcadd($c, (string) $r[$k], 2), '0');
                }
                $tg = array_reduce($list, fn ($c, $r) => bcadd($c, (string) ($r['target'] ?? '0'), 2), '0');
                $sum['target'] = bccomp($tg, '0', 2) > 0 ? $tg : null;
                $sum['achieve'] = $sum['target'] ? self::pct($sum['net'], $tg) : null;
                $sum['avg'] = (int) $sum['trx'] ? bcdiv($sum['net'], $sum['trx'], 0) : null;
                $sum['growth'] = bccomp($sum['prev'], '0', 2) > 0 ? self::pct(bcsub($sum['net'], $sum['prev'], 2), $sum['prev']) : null;
                $sum['margin'] = null;
                $rows[] = $sum;
            }
        }
        $cols = [['branch', 'Cabang', 'text'], ['code', 'Kode', 'mono'], ['region', 'Wilayah', 'text'], ['trx', 'Transaksi', 'int', true],
            ['net', 'Penjualan bersih', 'money', true], ['avg', 'Rata-rata struk', 'money'], ['returns', 'Retur', 'money', true], ['gp', 'Gross profit', 'money', true],
            ['margin', 'Margin', 'pct'], ['expenses', 'Biaya operasional', 'money', true], ['profit', 'Laba bersih', 'money', true], ['target', 'Target', 'money', true], ['achieve', 'Capaian', 'pct'], ['prev', 'Periode sebelumnya', 'money', true], ['growth', 'Pertumbuhan', 'pct']];
        $totals = self::totals($cols, $rows);
        $totals['avg'] = ($totals['trx'] ?? 0) > 0 ? bcdiv($totals['net'], $totals['trx'], 0) : null;
        $totals['achieve'] = !empty($totals['target']) && bccomp($totals['target'], '0', 2) > 0 ? self::pct($totals['net'], $totals['target']) : null;
        $totals['growth'] = !empty($totals['prev']) && bccomp($totals['prev'], '0', 2) > 0 ? self::pct(bcsub($totals['net'], $totals['prev'], 2), $totals['prev']) : null;
        $totals['target'] = !empty($totals['target']) && bccomp($totals['target'], '0', 2) > 0 ? $totals['target'] : null;
        $gpAll = array_sum(array_map(fn ($r) => empty($r['_group']) ? (float) $r['gp'] : 0, $rows));
        $marginRows = $marginSpec['totals'];
        $totals['margin'] = $marginRows['margin'] ?? null;
        $chartRows = array_values(array_filter($rows, fn ($r) => empty($r['_group'])));
        return self::spec($cols, $rows, ['totals' => $totals,
            'chart' => ['label' => 'branch', 'value' => 'net', 'title' => 'Penjualan bersih per cabang', 'type' => 'bars', 'rows' => $chartRows, 'target' => 'target'],
            'note' => 'Periode sebelumnya: ' . format_date($prev['from']) . ' – ' . format_date($prev['to']) . '. Target dijumlahkan secara proporsional untuk hari dalam periode. Capaian dan pertumbuhan dihitung dari penjualan bersih sebelum retur.'])
            + ['prev_period' => [$prev['from'], $prev['to']], 'gp_total' => $gpAll];
    }

    /**
     * Target cabang untuk periode: target bulanan dibagi rata per hari, dijumlahkan sesuai hari yang tercakup.
     * @return array<int,string> branch_id => target
     */
    public static function targetsFor(int $companyId, string $from, string $to): array
    {
        $stmt = db()->prepare('SELECT branch_id, period, amount FROM sales_targets WHERE company_id = ? AND period BETWEEN ? AND ?');
        $stmt->execute([$companyId, substr($from, 0, 7), substr($to, 0, 7)]);
        $out = [];
        foreach ($stmt->fetchAll() as $t) {
            $monthStart = $t['period'] . '-01';
            $monthEnd = date('Y-m-t', strtotime($monthStart));
            $days = (int) date('t', strtotime($monthStart));
            $a = max($from, $monthStart);
            $b = min($to, $monthEnd);
            $covered = (int) round((strtotime($b) - strtotime($a)) / 86400) + 1;
            if ($covered <= 0) {
                continue;
            }
            $part = bcdiv(bcmul($t['amount'], (string) $covered, 4), (string) $days, 2);
            $out[(int) $t['branch_id']] = bcadd($out[(int) $t['branch_id']] ?? '0', $part, 2);
        }
        return $out;
    }

    /** @return array<int,string> branch_id => target bulan (YYYY-MM) */
    public static function monthTargets(int $companyId, string $period): array
    {
        $stmt = db()->prepare('SELECT branch_id, amount FROM sales_targets WHERE company_id = ? AND period = ?');
        $stmt->execute([$companyId, $period]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** Simpan target bulanan. Kosong = hapus target. @return int jumlah cabang yang berubah */
    public static function saveTargets(array $user, string $period, array $amounts): int
    {
        $companyId = (int) $user['company_id'];
        $old = self::monthTargets($companyId, $period);
        $changed = 0;
        foreach ($amounts as $branchId => $raw) {
            $branchId = (int) $branchId;
            if (!isset($user['branches'][$branchId]) || Company::kind($user['branches'][$branchId]['type']) !== 'store') {
                continue;
            }
            $raw = str_replace('.', '', trim((string) $raw));
            if ($raw === '') {
                if (isset($old[$branchId])) {
                    db()->prepare('DELETE FROM sales_targets WHERE branch_id = ? AND period = ?')->execute([$branchId, $period]);
                    $changed++;
                }
                continue;
            }
            if (!preg_match('/^\d{1,13}$/D', $raw)) {
                throw new PosError('Target harus berupa nominal rupiah, misalnya 150000000.');
            }
            if (isset($old[$branchId]) && bccomp($old[$branchId], $raw, 2) === 0) {
                continue;
            }
            db()->prepare('INSERT INTO sales_targets (company_id, branch_id, period, amount, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE amount = VALUES(amount), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)')
                ->execute([$companyId, $branchId, $period, $raw, $user['id'], now()]);
            $changed++;
        }
        return $changed;
    }

    // ================================================================== Dashboard KPI

    /** Penjualan bersih, transaksi, dan rata-rata struk untuk rentang tanggal. */
    public static function salesTotals(int $companyId, array $branchIds, string $from, string $to, ?string $until = null): array
    {
        $f = ['company' => $companyId, 'branches' => $branchIds ?: [0], 'from' => $from, 'to' => $to, 'cashier' => 0] + ($until ? ['until' => $until] : []);
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT COUNT(*) AS trx, COALESCE(SUM(s.total), 0) AS net FROM sales s WHERE $w");
        $stmt->execute($p);
        $r = $stmt->fetch();
        [$in, $ids] = self::in($f['branches']);
        $ret = db()->prepare("SELECT COALESCE(SUM(refund_amount), 0) FROM sales_returns WHERE company_id = ? AND created_at >= ? AND created_at < ? AND branch_id IN ($in)");
        $ret->execute(array_merge([$companyId], self::bounds($f), $ids));
        $refund = (string) $ret->fetchColumn();
        return ['trx' => (int) $r['trx'], 'net' => $r['net'], 'returns' => $refund, 'net_after' => bcsub($r['net'], $refund, 2),
            'avg' => $r['trx'] ? bcdiv($r['net'], (string) $r['trx'], 0) : '0'];
    }

    /** Gross profit untuk rentang tanggal (hanya baris dengan HPP). */
    public static function grossProfit(int $companyId, array $branchIds, string $from, string $to): array
    {
        $f = ['company' => $companyId, 'branches' => $branchIds ?: [0], 'from' => $from, 'to' => $to, 'cashier' => 0, 'category_ids' => []];
        $t = self::margin('branch', $f)['totals'] ?? [];
        return ['gp' => $t['gp'] ?? '0', 'margin' => $t['margin'] ?? null, 'coverage' => $t['coverage'] ?? null];
    }

    /** Penjualan bersih per hari (untuk grafik tren). @return array<string,string> tanggal => nilai */
    public static function dailyNet(int $companyId, array $branchIds, string $from, string $to): array
    {
        $f = ['company' => $companyId, 'branches' => $branchIds ?: [0], 'from' => $from, 'to' => $to, 'cashier' => 0];
        [$w, $p] = self::salesWhere($f);
        $stmt = db()->prepare("SELECT DATE(s.created_at) AS d, SUM(s.total) AS net FROM sales s WHERE $w GROUP BY d");
        $stmt->execute($p);
        $map = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = [];
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
            $d = date('Y-m-d', $t);
            $out[$d] = (string) ($map[$d] ?? '0');
        }
        return $out;
    }

    /** Penjualan per kategori dan per cabang untuk dashboard. */
    public static function topBreakdown(int $companyId, array $branchIds, string $from, string $to, string $by, int $limit = 6): array
    {
        $f = ['company' => $companyId, 'branches' => $branchIds ?: [0], 'from' => $from, 'to' => $to, 'cashier' => 0, 'category_ids' => [], 'q' => '',
            'locations' => [], 'days' => 1];
        $spec = $by === 'category' ? self::salesByCategory($f) : self::salesByBranch($f);
        $key = $by === 'category' ? 'category' : 'branch';
        $val = $by === 'category' ? 'net' : 'net_after';
        return array_slice(array_map(fn ($r) => ['label' => $r[$key], 'value' => $r[$val], 'share' => $r['share']], $spec['rows']), 0, $limit);
    }
}
