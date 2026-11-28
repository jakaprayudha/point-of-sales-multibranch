<?php
declare(strict_types=1);

/**
 * Arsip transaksi lama: penjualan (beserta baris, roll, pembayaran, promo, dan returnya) yang lebih tua dari
 * batas minimal MIN_MONTHS dipindah ke tabel arc_* agar tabel kerja tetap ramping.
 *
 * Laporan keuangan tidak berubah: per bulan, jurnal dihitung sebelum dan sesudah pemindahan, lalu selisihnya
 * disimpan di journal_archive sebagai jurnal ringkasan per lokasi (sumber "archive").
 * Penjualan yang masih punya urusan terbuka tidak diarsip: piutang, faktur pajak, pesanan, tukar barang,
 * barang titipan yang belum ditagih, atau retur setelah batas.
 */
final class Archive
{
    public const MIN_MONTHS = 24;
    /** Tabel kerja => tabel arsip, urutan induk ke anak. */
    public const TABLES = ['sales' => 'arc_sales', 'sale_lines' => 'arc_sale_lines', 'sale_line_rolls' => 'arc_sale_line_rolls', 'payments' => 'arc_payments',
        'sale_promotions' => 'arc_sale_promotions', 'sales_returns' => 'arc_sales_returns', 'sales_return_lines' => 'arc_sales_return_lines'];

    /** Batas paling akhir yang boleh dipilih: awal bulan, MIN_MONTHS bulan lalu. */
    public static function latestCutoff(): string
    {
        return date('Y-m-01', strtotime(date('Y-m-01', clock()) . ' -' . self::MIN_MONTHS . ' months'));
    }

    /** Tanggal batas arsip yang sudah dijalankan (transaksi sebelum tanggal ini ada di arsip), atau ''. */
    public static function boundary(int $companyId): string
    {
        return Settings::get($companyId, 'archive_before');
    }

    /** Buat/selaraskan tabel arsip dengan skema tabel kerja (kolom baru ikut ditambahkan). */
    public static function ensureTables(): void
    {
        $pdo = db();
        foreach (self::TABLES as $src => $arc) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `$arc` LIKE `$src`");
            $cols = fn (string $t) => array_column($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(), null, 'Field');
            $have = $cols($arc);
            foreach ($cols($src) as $name => $c) {
                if (!isset($have[$name])) {
                    $def = $c['Type'] . ($c['Null'] === 'NO' ? ' NOT NULL' : ' NULL') . ($c['Default'] !== null ? ' DEFAULT ' . $pdo->quote($c['Default']) : '');
                    $pdo->exec("ALTER TABLE `$arc` ADD COLUMN `$name` $def");
                }
            }
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS journal_archive (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            company_id BIGINT UNSIGNED NOT NULL,
            period CHAR(7) NOT NULL,
            branch_code VARCHAR(30) NOT NULL,
            account VARCHAR(40) NOT NULL,
            debit DECIMAL(16,2) NOT NULL DEFAULT 0,
            credit DECIMAL(16,2) NOT NULL DEFAULT 0,
            documents INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY idx_journal_archive (company_id, period)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** ID penjualan yang boleh diarsip pada rentang [from, to). */
    public static function eligible(int $companyId, string $from, string $to, int $limit = 0): array
    {
        $s = db()->prepare("SELECT s.id FROM sales s WHERE s.company_id = ? AND s.created_at >= ? AND s.created_at < ? AND s.status IN ('completed', 'void')
            AND NOT EXISTS (SELECT 1 FROM receivables x WHERE x.sale_id = s.id)
            AND NOT EXISTS (SELECT 1 FROM tax_invoices x WHERE x.sale_id = s.id)
            AND NOT EXISTS (SELECT 1 FROM sales_orders x WHERE x.sale_id = s.id)
            AND NOT EXISTS (SELECT 1 FROM sales_returns x WHERE x.exchange_sale_id = s.id)
            AND NOT EXISTS (SELECT 1 FROM sales_returns x WHERE x.sale_id = s.id AND (x.created_at >= ? OR x.exchange_sale_id IS NOT NULL OR x.refund_method = ?))
            AND NOT EXISTS (SELECT 1 FROM payments x WHERE x.sale_id = s.id AND x.method = ?)
            AND NOT EXISTS (SELECT 1 FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
                WHERE l.sale_id = s.id AND p.consignment_supplier_id IS NOT NULL AND l.consignment_settlement_id IS NULL)
            AND NOT EXISTS (SELECT 1 FROM sales_returns r JOIN sales_return_lines rl ON rl.return_id = r.id JOIN sale_lines l ON l.id = rl.sale_line_id
                JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
                WHERE r.sale_id = s.id AND p.consignment_supplier_id IS NOT NULL AND rl.consignment_settlement_id IS NULL)
            ORDER BY s.id" . ($limit ? ' LIMIT ' . $limit : ''));
        $s->execute([$companyId, $from, $to, $to, Pos::EXCHANGE, Pos::EXCHANGE]);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Pratinjau: jumlah penjualan sebelum batas dan yang boleh diarsip. */
    public static function preview(int $companyId, string $before): array
    {
        $s = db()->prepare('SELECT COUNT(*), MIN(created_at) FROM sales WHERE company_id = ? AND created_at < ?');
        $s->execute([$companyId, $before]);
        [$total, $first] = $s->fetch(PDO::FETCH_NUM);
        return ['total' => (int) $total, 'first' => $first, 'eligible' => $total ? count(self::eligible($companyId, '1970-01-01', $before)) : 0];
    }

    /** Jurnal per (lokasi, akun) satu bulan: [kunci => [debit, kredit]] dan jumlah dokumen per lokasi. */
    private static function journalTotals(int $companyId, array $branchIds, string $from, string $to): array
    {
        $tot = [];
        $docs = [];
        foreach (Journal::entries($companyId, $branchIds, $from, $to) as $e) {
            if ($e['source'] === 'archive') {
                continue;
            }
            $docs[$e['branch']] = ($docs[$e['branch']] ?? 0) + 1;
            foreach ($e['lines'] as [$acct, $dr, $cr]) {
                $k = $e['branch'] . '|' . $acct;
                $tot[$k][0] = ($tot[$k][0] ?? 0) + $dr;
                $tot[$k][1] = ($tot[$k][1] ?? 0) + $cr;
            }
        }
        return [$tot, $docs];
    }

    /**
     * Arsipkan transaksi sebelum $before (awal bulan, paling lambat latestCutoff()).
     * Mengembalikan ['sales' => n, 'months' => n].
     */
    public static function run(int $companyId, string $before, int $userId): array
    {
        if (!preg_match('/^\d{4}-\d{2}-01$/D', $before) || $before > self::latestCutoff()) {
            throw new InvalidArgumentException('Batas arsip harus awal bulan dan paling lambat ' . format_date(self::latestCutoff()) . ' (' . self::MIN_MONTHS . ' bulan).');
        }
        self::ensureTables();
        $pdo = db();
        $s = $pdo->prepare('SELECT MIN(created_at) FROM sales WHERE company_id = ? AND created_at < ?');
        $s->execute([$companyId, $before]);
        $first = $s->fetchColumn();
        $branchIds = array_map('intval', $pdo->query('SELECT id FROM branches WHERE company_id = ' . $companyId)->fetchAll(PDO::FETCH_COLUMN));
        $moved = 0;
        $months = 0;
        for ($m = $first ? substr((string) $first, 0, 7) . '-01' : $before; $m < $before; $m = date('Y-m-01', strtotime("$m +1 month"))) {
            $next = date('Y-m-01', strtotime("$m +1 month"));
            $last = date('Y-m-d', strtotime("$next -1 day"));
            $ids = self::eligible($companyId, $m, $next);
            if (!$ids) {
                continue;
            }
            $pdo->beginTransaction();
            try {
                [$before0] = self::journalTotals($companyId, $branchIds, $m, $last);
                foreach (array_chunk($ids, 1000) as $chunk) {
                    self::move($chunk);
                }
                [$after, $docsAfter] = self::journalTotals($companyId, $branchIds, $m, $last);
                [, $docsBefore] = [null, null];
                $ins = $pdo->prepare('INSERT INTO journal_archive (company_id, period, branch_code, account, debit, credit, documents, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $perBranch = [];
                foreach ($before0 as $k => [$dr, $cr]) {
                    $dDr = round($dr - ($after[$k][0] ?? 0), 2);
                    $dCr = round($cr - ($after[$k][1] ?? 0), 2);
                    if ($dDr == 0.0 && $dCr == 0.0) {
                        continue;
                    }
                    [$branch, $acct] = explode('|', $k, 2);
                    $perBranch[$branch][] = [$acct, $dDr, $dCr];
                }
                $cnt = self::countByBranch($ids);
                foreach ($perBranch as $branch => $lines) {
                    foreach ($lines as [$acct, $dDr, $dCr]) {
                        $ins->execute([$companyId, substr($m, 0, 7), $branch, $acct, $dDr, $dCr, $cnt[$branch] ?? 0, now()]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            $moved += count($ids);
            $months++;
        }
        if ($before > self::boundary($companyId)) {
            Settings::save($companyId, ['archive_before' => $before], $userId);
        }
        Audit::log('company.archive_run', $companyId, $userId, 'company', (string) $companyId, ['before' => $before, 'sales' => $moved, 'months' => $months]);
        return ['sales' => $moved, 'months' => $months];
    }

    /** Pindahkan sekumpulan penjualan dan semua anaknya ke arsip (dalam transaksi pemanggil). */
    private static function move(array $saleIds): void
    {
        $pdo = db();
        [$in, $p] = Reports::in($saleIds);
        $ret = $pdo->prepare("SELECT id FROM sales_returns WHERE sale_id IN ($in)");
        $ret->execute($p);
        $retIds = array_map('intval', $ret->fetchAll(PDO::FETCH_COLUMN));
        $where = [
            'sales' => ["id IN ($in)", $p],
            'sale_lines' => ["sale_id IN ($in)", $p],
            'sale_line_rolls' => ["sale_line_id IN (SELECT id FROM sale_lines WHERE sale_id IN ($in))", $p],
            'payments' => ["sale_id IN ($in)", $p],
            'sale_promotions' => ["sale_id IN ($in)", $p],
        ];
        if ($retIds) {
            [$rin, $rp] = Reports::in($retIds);
            $where['sales_returns'] = ["id IN ($rin)", $rp];
            $where['sales_return_lines'] = ["return_id IN ($rin)", $rp];
        }
        // Salin induk lebih dulu, hapus anak lebih dulu (urutan FK).
        foreach ($where as $t => [$w, $args]) {
            $cols = '`' . implode('`, `', array_column($pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(), 'Field')) . '`';
            $pdo->prepare('INSERT INTO `' . self::TABLES[$t] . "` ($cols) SELECT $cols FROM `$t` WHERE $w")->execute($args);
        }
        foreach (['sales_return_lines', 'sales_returns', 'sale_promotions', 'payments', 'sale_line_rolls', 'sale_lines', 'sales'] as $t) {
            if (isset($where[$t])) {
                $pdo->prepare("DELETE FROM `$t` WHERE " . $where[$t][0])->execute($where[$t][1]);
            }
        }
    }

    private static function countByBranch(array $saleIds): array
    {
        $out = [];
        foreach (array_chunk($saleIds, 1000) as $chunk) {
            [$in, $p] = Reports::in($chunk);
            $s = db()->prepare("SELECT b.code, COUNT(*) FROM arc_sales s JOIN branches b ON b.id = s.branch_id WHERE s.id IN ($in) GROUP BY b.code");
            $s->execute($p);
            foreach ($s->fetchAll(PDO::FETCH_NUM) as [$code, $n]) {
                $out[$code] = ($out[$code] ?? 0) + (int) $n;
            }
        }
        return $out;
    }

    /** Jurnal ringkasan bulan yang diarsip, sebagai entri Journal. */
    public static function journalEntries(int $companyId, array $branchCodes, string $from, string $to): array
    {
        try {
            $s = db()->prepare('SELECT period, branch_code, account, SUM(debit) AS dr, SUM(credit) AS cr, MAX(documents) AS docs FROM journal_archive
                WHERE company_id = ? AND period BETWEEN ? AND ? GROUP BY period, branch_code, account ORDER BY period, branch_code, account');
            $s->execute([$companyId, substr($from, 0, 7), substr($to, 0, 7)]);
            $rows = $s->fetchAll();
        } catch (PDOException) {
            return []; // tabel arsip belum pernah dibuat
        }
        $out = [];
        foreach ($rows as $r) {
            $date = date('Y-m-t', strtotime($r['period'] . '-01'));
            if ($date < $from || $date > $to || ($branchCodes && !in_array($r['branch_code'], $branchCodes, true))) {
                continue;
            }
            $k = $r['period'] . '|' . $r['branch_code'];
            $out[$k] ??= ['date' => $date, 'source' => 'archive', 'ref' => 'ARSIP-' . $r['period'], 'branch' => $r['branch_code'],
                'memo' => 'Ringkasan transaksi diarsip (' . (int) $r['docs'] . ' penjualan)', 'lines' => []];
            $out[$k]['lines'][] = [$r['account'], (float) $r['dr'], (float) $r['cr']];
        }
        return array_values($out);
    }

    /** Cari penjualan di arsip berdasarkan nomor struk. */
    public static function find(int $companyId, string $q, ?array $branchIds, int $limit = 20): array
    {
        if ($branchIds === []) {
            return [];
        }
        try {
            [$in, $ids] = $branchIds === null ? ['', []] : Reports::in($branchIds);
            $s = db()->prepare("SELECT s.id, s.sale_no, s.created_at, s.customer_name, s.total, s.status, b.name AS branch_name FROM arc_sales s JOIN branches b ON b.id = s.branch_id
                WHERE s.company_id = ? AND (s.sale_no LIKE ? OR s.customer_name LIKE ?)" . ($in ? " AND s.branch_id IN ($in)" : '') . " ORDER BY s.id DESC LIMIT $limit");
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $s->execute(array_merge([$companyId, $like, $like], $ids));
            return $s->fetchAll();
        } catch (PDOException) {
            return [];
        }
    }

    public static function sale(int $companyId, int $id, ?array $branchIds = null): ?array
    {
        try {
            $s = db()->prepare('SELECT s.*, b.name AS branch_name, b.code AS branch_code, u.name AS cashier_name FROM arc_sales s JOIN branches b ON b.id = s.branch_id
                LEFT JOIN users u ON u.id = s.cashier_id WHERE s.company_id = ? AND s.id = ?');
            $s->execute([$companyId, $id]);
            $sale = $s->fetch();
        } catch (PDOException) {
            return null;
        }
        if (!$sale || ($branchIds !== null && !in_array((int) $sale['branch_id'], $branchIds, true))) {
            return null;
        }
        $l = db()->prepare('SELECT sku, description, uom, qty, unit_price, line_total FROM arc_sale_lines WHERE sale_id = ? ORDER BY id');
        $l->execute([$id]);
        $p = db()->prepare('SELECT method, amount, reference FROM arc_payments WHERE sale_id = ? ORDER BY id');
        $p->execute([$id]);
        $r = db()->prepare('SELECT return_no, created_at, refund_amount, refund_method FROM arc_sales_returns WHERE sale_id = ? ORDER BY id');
        $r->execute([$id]);
        return $sale + ['lines' => $l->fetchAll(), 'payments' => $p->fetchAll(), 'returns' => $r->fetchAll()];
    }
}
