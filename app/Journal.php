<?php
declare(strict_types=1);

/**
 * Fase 6: Accounting integration lewat ekspor jurnal umum (double entry) untuk diimpor ke
 * Accurate, Jurnal.id, Zahir, atau spreadsheet akuntan. Kode akun diatur di halaman ini (company_settings acct_*).
 *
 * Sumber jurnal per periode:
 *   Penjualan      Dr Kas/Bank/Piutang/Uang muka + Dr Potongan penjualan   Cr Penjualan (subtotal)
 *   HPP            Dr HPP                                                  Cr Persediaan
 *   Retur          Dr Retur penjualan  Cr Kas/Bank/Piutang;  barang baik kembali: Dr Persediaan Cr HPP
 *   Uang muka SO   Dr Kas/Bank  Cr Uang muka pelanggan (refund: kebalikannya)
 *   Terima piutang Dr Kas/Bank  Cr Piutang
 *   GRN            Dr Persediaan  Cr Hutang usaha
 *   Bayar hutang   Dr Hutang usaha  Cr Kas/Bank
 *   Penyesuaian    koreksi/opname/write-off dan selisih transfer: Persediaan ↔ Selisih persediaan (nilai HPP rata-rata saat ini)
 *   Selisih kas    shift kasir ditutup dengan selisih: Kas ↔ Selisih kas
 * Penjualan void tidak dijurnal (void hanya boleh selama shift masih berjalan).
 */
final class Journal
{
    public const SOURCES = [
        'sale' => 'Penjualan', 'return' => 'Retur penjualan', 'deposit' => 'Uang muka pesanan', 'receipt' => 'Penerimaan piutang',
        'grn' => 'Pembelian (GRN)', 'purchase_return' => 'Retur pembelian', 'payment' => 'Pembayaran hutang', 'adjustment' => 'Penyesuaian persediaan', 'expense' => 'Biaya operasional', 'deposit' => 'Setoran bank', 'consignment' => 'Tagihan konsinyasi', 'topup' => 'Isi ulang saldo pelanggan', 'pph' => 'Setoran PPh Final', 'cash_diff' => 'Selisih kas', 'archive' => 'Ringkasan arsip', 'bank' => 'Mutasi bank',
    ];

    private static function methodAccount(string $method): string
    {
        return match ($method) {
            'cash' => 'acct_cash',
            'tempo' => 'acct_receivable',
            'dp' => 'acct_customer_deposit',
            Loyalty::METHOD => 'acct_loyalty',
            Pos::EXCHANGE => 'acct_exchange',
            StoreCredit::METHOD => 'acct_store_credit',
            default => 'acct_bank',
        };
    }

    /**
     * Semua entri jurnal periode. $branchIds membatasi transaksi lokasi; pembayaran piutang/hutang dan GRN selalu ikut
     * bila lokasinya termasuk (GRN) atau bersifat perusahaan (pembayaran).
     * @return list<array{date:string, source:string, ref:string, branch:string, memo:string, lines:list<array{0:string,1:float,2:float}>}>
     */
    public static function entries(int $companyId, array $branchIds, string $from, string $to): array
    {
        [$in, $ids] = Reports::in($branchIds);
        $b = [$from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00'];
        $pdo = db();
        $q = function (string $sql, array $p) use ($pdo): array {
            $s = $pdo->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        $out = [];
        $add = function (string $date, string $source, string $ref, string $branch, string $memo, array $lines) use (&$out): void {
            $lines = array_values(array_filter($lines, fn ($l) => round($l[1], 2) != 0.0 || round($l[2], 2) != 0.0));
            if ($lines) {
                $out[] = ['date' => substr($date, 0, 10), 'source' => $source, 'ref' => $ref, 'branch' => $branch, 'memo' => $memo, 'lines' => $lines];
            }
        };

        $pkp = Tax::pkp($companyId);
        // ---- Penjualan dan HPP
        $sales = $q("SELECT s.id, s.sale_no, s.created_at, s.subtotal, s.discount_total, s.promo_total, s.voucher_amount, s.change_amount, s.customer_name, b.code AS branch,
                (SELECT COALESCE(SUM(l.base_qty * l.unit_cost), 0) FROM sale_lines l WHERE l.sale_id = s.id AND l.unit_cost IS NOT NULL) AS cogs,
                (SELECT COALESCE(SUM(l.base_qty * l.unit_cost), 0) FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id JOIN products p ON p.id = v.product_id
                    WHERE l.sale_id = s.id AND l.unit_cost IS NOT NULL AND p.consignment_supplier_id IS NOT NULL) AS cogs_cons
            FROM sales s JOIN branches b ON b.id = s.branch_id WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? AND s.branch_id IN ($in)",
            array_merge([$companyId], $b, $ids));
        $pay = [];
        if ($sales) {
            // Join dengan rentang yang sama (bukan IN daftar ID): daftar ID bisa melewati batas 65.535 placeholder.
            foreach ($q("SELECT pm.sale_id, pm.method, SUM(pm.amount) AS amount FROM sales s JOIN payments pm ON pm.sale_id = s.id
                WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? AND s.branch_id IN ($in) GROUP BY pm.sale_id, pm.method",
                array_merge([$companyId], $b, $ids)) as $p) {
                $pay[(int) $p['sale_id']][$p['method']] = (float) $p['amount'];
            }
        }
        foreach ($sales as $s) {
            $lines = [];
            foreach ($pay[(int) $s['id']] ?? [] as $m => $amt) {
                $lines[] = [self::methodAccount($m), $m === 'cash' ? $amt - (float) $s['change_amount'] : $amt, 0.0];
            }
            $lines[] = ['acct_sales_discount', (float) $s['discount_total'] + (float) $s['promo_total'] + (float) $s['voucher_amount'], 0.0];
            // PKP: PPN keluaran dipisah dari pendapatan penjualan.
            $vat = $pkp ? (float) Tax::split($companyId, (string) ((float) $s['subtotal'] - (float) $s['discount_total'] - (float) $s['promo_total'] - (float) $s['voucher_amount']))['ppn'] : 0.0;
            $lines[] = ['acct_sales', 0.0, (float) $s['subtotal'] - $vat];
            if ($vat) {
                $lines[] = ['acct_vat_out', 0.0, $vat];
            }
            $lines[] = ['acct_cogs', round((float) $s['cogs'], 2), 0.0];
            // Barang titipan: pokoknya menjadi hutang konsinyasi, bukan pengurang persediaan sendiri.
            $lines[] = ['acct_inventory', 0.0, round((float) $s['cogs'] - (float) $s['cogs_cons'], 2)];
            $lines[] = ['acct_consignment', 0.0, round((float) $s['cogs_cons'], 2)];
            $add($s['created_at'], 'sale', $s['sale_no'], $s['branch'], 'Penjualan ' . ($s['customer_name'] ?: 'umum'), $lines);
        }

        // ---- Retur
        foreach ($q("SELECT r.return_no, r.created_at, r.refund_amount, r.refund_method, r.item_condition, b.code AS branch, s.sale_no,
                (SELECT COALESCE(SUM(rl.base_qty * l.unit_cost), 0) FROM sales_return_lines rl JOIN sale_lines l ON l.id = rl.sale_line_id WHERE rl.return_id = r.id AND l.unit_cost IS NOT NULL) AS cost,
                (SELECT COALESCE(SUM(rl.base_qty * l.unit_cost), 0) FROM sales_return_lines rl JOIN sale_lines l ON l.id = rl.sale_line_id JOIN product_variants v ON v.id = l.variant_id
                    JOIN products p ON p.id = v.product_id WHERE rl.return_id = r.id AND l.unit_cost IS NOT NULL AND p.consignment_supplier_id IS NOT NULL) AS cost_cons
            FROM sales_returns r JOIN branches b ON b.id = r.branch_id JOIN sales s ON s.id = r.sale_id
            WHERE r.company_id = ? AND r.created_at >= ? AND r.created_at < ? AND r.branch_id IN ($in)", array_merge([$companyId], $b, $ids)) as $r) {
            $rvat = $pkp ? (float) Tax::split($companyId, (string) $r['refund_amount'])['ppn'] : 0.0;
            $lines = [['acct_sales_return', (float) $r['refund_amount'] - $rvat, 0.0], [self::methodAccount($r['refund_method']), 0.0, (float) $r['refund_amount']]];
            if ($rvat) {
                $lines[] = ['acct_vat_out', $rvat, 0.0];
            }
            if ($r['item_condition'] === 'good') {
                $lines[] = ['acct_inventory', round((float) $r['cost'] - (float) $r['cost_cons'], 2), 0.0];
                $lines[] = ['acct_consignment', round((float) $r['cost_cons'], 2), 0.0];
                $lines[] = ['acct_cogs', 0.0, round((float) $r['cost'], 2)];
            }
            $add($r['created_at'], 'return', $r['return_no'], $r['branch'], 'Retur atas ' . $r['sale_no'], $lines);
        }

        // ---- Uang muka pesanan
        foreach ($q("SELECT op.kind, op.method, op.amount, op.created_at, o.order_no, b.code AS branch FROM order_payments op JOIN sales_orders o ON o.id = op.order_id
            JOIN branches b ON b.id = o.branch_id WHERE o.company_id = ? AND op.created_at >= ? AND op.created_at < ? AND o.branch_id IN ($in)", array_merge([$companyId], $b, $ids)) as $p) {
            $amt = (float) $p['amount'];
            $isDp = $p['kind'] === 'dp';
            $add($p['created_at'], 'deposit', $p['order_no'], $p['branch'], $isDp ? 'Uang muka pesanan' : 'Pengembalian uang muka',
                [[self::methodAccount($p['method']), $isDp ? $amt : 0.0, $isDp ? 0.0 : $amt], ['acct_customer_deposit', $isDp ? 0.0 : $amt, $isDp ? $amt : 0.0]]);
        }

        // ---- Penerimaan piutang (tingkat perusahaan)
        foreach ($q("SELECT cr.receipt_no, cr.amount, cr.method, cr.created_at, c.name FROM customer_receipts cr JOIN customers c ON c.id = cr.customer_id
            WHERE cr.company_id = ? AND cr.created_at >= ? AND cr.created_at < ?", array_merge([$companyId], $b)) as $r) {
            $add($r['created_at'], 'receipt', $r['receipt_no'], 'HO', 'Pembayaran piutang ' . $r['name'],
                [[self::methodAccount($r['method']), (float) $r['amount'], 0.0], ['acct_receivable', 0.0, (float) $r['amount']]]);
        }

        // ---- GRN
        foreach ($q("SELECT g.grn_no, g.total_cost, g.landed_cost, g.landed_method, g.created_at, b.code AS branch, s.name AS supplier FROM goods_receipts g JOIN branches b ON b.id = g.branch_id
            LEFT JOIN suppliers s ON s.id = g.supplier_id WHERE g.company_id = ? AND g.created_at >= ? AND g.created_at < ? AND g.branch_id IN ($in)", array_merge([$companyId], $b, $ids)) as $g) {
            // Biaya pendaratan masuk persediaan dan dibayar tunai/bank, bukan hutang supplier.
            $landed = (float) $g['landed_cost'];
            $add($g['created_at'], 'grn', $g['grn_no'], $g['branch'], 'Pembelian ' . ($g['supplier'] ?: 'tanpa supplier') . ($landed ? ' + biaya tambahan' : ''),
                [['acct_inventory', (float) $g['total_cost'] + $landed, 0.0], ['acct_payable', 0.0, (float) $g['total_cost']],
                    [self::methodAccount((string) $g['landed_method']), 0.0, $landed]]);
        }

        // ---- Retur pembelian: Dr Hutang usaha (potong hutang) atau Kas/Bank (uang kembali), Cr Persediaan
        foreach ($q("SELECT pr.return_no, pr.total, pr.settlement, pr.refund_method, pr.created_at, b.code AS branch, s.name AS supplier FROM purchase_returns pr
            JOIN branches b ON b.id = pr.branch_id JOIN suppliers s ON s.id = pr.supplier_id
            WHERE pr.company_id = ? AND pr.created_at >= ? AND pr.created_at < ? AND pr.branch_id IN ($in) AND pr.settlement <> 'consignment'", array_merge([$companyId], $b, $ids)) as $r) {
            $acct = $r['settlement'] === 'payable' ? 'acct_payable' : self::methodAccount((string) $r['refund_method']);
            $add($r['created_at'], 'purchase_return', $r['return_no'], $r['branch'], 'Retur ke ' . $r['supplier'],
                [[$acct, (float) $r['total'], 0.0], ['acct_inventory', 0.0, (float) $r['total']]]);
        }

        // ---- Pembayaran hutang (tingkat perusahaan)
        foreach ($q("SELECT sp.payment_no, sp.amount, sp.method, sp.created_at, s.name FROM supplier_payments sp JOIN suppliers s ON s.id = sp.supplier_id
            WHERE sp.company_id = ? AND sp.method <> 'return' AND sp.created_at >= ? AND sp.created_at < ?", array_merge([$companyId], $b)) as $p) {
            $add($p['created_at'], 'payment', $p['payment_no'], 'HO', 'Pembayaran ke ' . $p['name'],
                [['acct_payable', (float) $p['amount'], 0.0], [self::methodAccount($p['method']), 0.0, (float) $p['amount']]]);
        }

        // ---- Penyesuaian persediaan (koreksi, opname, write-off) per dokumen
        foreach ($q("SELECT m.type, m.ref_type, m.ref_id, DATE(m.created_at) AS d, MIN(m.created_at) AS at, b.code AS branch,
                SUM(m.qty * COALESCE(v.cost_price, 0)) AS value, GROUP_CONCAT(DISTINCT m.note SEPARATOR '; ') AS note
            FROM inventory_movements m JOIN branches b ON b.id = m.branch_id JOIN product_variants v ON v.id = m.variant_id
            WHERE m.company_id = ? AND m.type IN ('adjustment', 'opname_adjustment', 'write_off') AND m.created_at >= ? AND m.created_at < ? AND m.branch_id IN ($in)
            GROUP BY m.type, m.ref_type, m.ref_id, d, b.code", array_merge([$companyId], $b, $ids)) as $m) {
            $v = round((float) $m['value'], 2);
            $ref = strtoupper(substr($m['type'], 0, 3)) . '-' . ($m['ref_type'] ?? '') . '-' . ($m['ref_id'] ?? '0');
            $add($m['at'], 'adjustment', $ref, $m['branch'], (Stock::MOVEMENT_TYPES[$m['type']] ?? $m['type']) . ($m['note'] ? ': ' . mb_substr($m['note'], 0, 80) : ''),
                $v >= 0 ? [['acct_inventory', $v, 0.0], ['acct_inventory_adjustment', 0.0, $v]] : [['acct_inventory_adjustment', -$v, 0.0], ['acct_inventory', 0.0, -$v]]);
        }
        // Selisih transfer (dikirim lebih banyak daripada diterima).
        foreach ($q("SELECT t.transfer_no, t.received_at, tb.code AS branch,
                SUM((tl.sent_qty - COALESCE(tl.received_qty, tl.sent_qty)) * COALESCE(v.cost_price, 0)) AS loss
            FROM transfers t JOIN branches tb ON tb.id = t.to_branch_id JOIN transfer_lines tl ON tl.transfer_id = t.id JOIN product_variants v ON v.id = tl.variant_id
            WHERE t.company_id = ? AND t.received_at >= ? AND t.received_at < ? AND t.to_branch_id IN ($in) GROUP BY t.id HAVING loss <> 0", array_merge([$companyId], $b, $ids)) as $t) {
            $v = round((float) $t['loss'], 2);
            $add($t['received_at'], 'adjustment', $t['transfer_no'], $t['branch'], 'Selisih penerimaan transfer',
                $v > 0 ? [['acct_inventory_adjustment', $v, 0.0], ['acct_inventory', 0.0, $v]] : [['acct_inventory', -$v, 0.0], ['acct_inventory_adjustment', 0.0, -$v]]);
        }

        // ---- Biaya operasional: Dr akun biaya (kode akun kategori), Cr Kas/Bank
        foreach ($q("SELECT e.expense_no, e.expense_date, e.amount, e.method, e.description, c.name AS category, c.account_code, b.code AS branch
            FROM expenses e JOIN expense_categories c ON c.id = e.category_id JOIN branches b ON b.id = e.branch_id
            WHERE e.company_id = ? AND e.voided_at IS NULL AND e.expense_date BETWEEN ? AND ? AND e.branch_id IN ($in)", array_merge([$companyId, $from, $to], $ids)) as $e) {
            $acct = $e['account_code'] ? 'raw:' . $e['account_code'] . ':' . $e['category'] : 'acct_expense';
            $add($e['expense_date'] . ' 12:00:00', 'expense', $e['expense_no'], $e['branch'], $e['category'] . ': ' . $e['description'],
                [[$acct, (float) $e['amount'], 0.0], [in_array($e['method'], ['drawer', 'cash'], true) ? 'acct_cash' : 'acct_bank', 0.0, (float) $e['amount']]]);
        }

        // ---- Tagihan konsinyasi: Dr Hutang konsinyasi, Cr Hutang usaha (perusahaan, lokasi "HO")
        foreach ($q("SELECT settlement_no, created_at, amount FROM consignment_settlements WHERE company_id = ? AND created_at >= ? AND created_at < ?", array_merge([$companyId], $b)) as $cs) {
            $add($cs['created_at'], 'consignment', $cs['settlement_no'], 'HO', 'Tagihan konsinyasi', [['acct_consignment', (float) $cs['amount'], 0.0], ['acct_payable', 0.0, (float) $cs['amount']]]);
        }

        // ---- Isi ulang saldo pelanggan: Dr Kas/Bank, Cr Saldo pelanggan (kewajiban)
        foreach ($q("SELECT l.doc_no, l.created_at, l.amount, l.method, b.code AS branch FROM customer_credit_ledger l JOIN branches b ON b.id = l.branch_id
            WHERE l.company_id = ? AND l.kind = 'topup' AND l.created_at >= ? AND l.created_at < ? AND l.branch_id IN ($in)", array_merge([$companyId], $b, $ids)) as $t) {
            $add($t['created_at'], 'topup', (string) $t['doc_no'], $t['branch'], 'Isi ulang saldo pelanggan', [[self::methodAccount((string) $t['method']), (float) $t['amount'], 0.0], ['acct_store_credit', 0.0, (float) $t['amount']]]);
        }

        // ---- Setoran PPh Final: Dr Beban PPh final, Cr Bank (perusahaan, lokasi "HO")
        foreach ($q("SELECT period, amount, paid_on, ntpn FROM pph_payments WHERE company_id = ? AND paid_on BETWEEN ? AND ?", [$companyId, $from, $to]) as $pp) {
            $add($pp['paid_on'] . ' 12:00:00', 'pph', 'PPH-' . $pp['period'], 'HO', 'PPh Final masa ' . $pp['period'] . ($pp['ntpn'] ? ' NTPN ' . $pp['ntpn'] : ''),
                [['acct_pph_final', (float) $pp['amount'], 0.0], ['acct_bank', 0.0, (float) $pp['amount']]]);
        }

        // ---- Setoran kas ke bank: Dr Bank, Cr Kas
        foreach ($q("SELECT d.deposit_no, d.deposit_date, d.amount, d.bank_account, b.code AS branch FROM cash_deposits d JOIN branches b ON b.id = d.branch_id
            WHERE d.company_id = ? AND d.status <> 'void' AND d.deposit_date BETWEEN ? AND ? AND d.branch_id IN ($in)", array_merge([$companyId, $from, $to], $ids)) as $d) {
            $add($d['deposit_date'] . ' 17:00:00', 'deposit', $d['deposit_no'], $d['branch'], 'Setoran ke ' . $d['bank_account'],
                [['acct_bank', (float) $d['amount'], 0.0], ['acct_cash', 0.0, (float) $d['amount']]]);
        }

        // ---- Selisih kas shift
        foreach ($q("SELECT sh.id, sh.closed_at, sh.difference, b.code AS branch, u.name FROM cashier_shifts sh JOIN branches b ON b.id = sh.branch_id JOIN users u ON u.id = sh.user_id
            WHERE sh.company_id = ? AND sh.status = 'closed' AND sh.difference <> 0 AND sh.closed_at >= ? AND sh.closed_at < ? AND sh.branch_id IN ($in)", array_merge([$companyId], $b, $ids)) as $sh) {
            $d = (float) $sh['difference'];
            $add($sh['closed_at'], 'cash_diff', 'SHIFT-' . $sh['id'], $sh['branch'], 'Selisih kas shift ' . $sh['name'],
                $d < 0 ? [['acct_cash_difference', -$d, 0.0], ['acct_cash', 0.0, -$d]] : [['acct_cash', $d, 0.0], ['acct_cash_difference', 0.0, $d]]);
        }
        // ---- Mutasi bank (rekonsiliasi): potongan MDR setelmen, biaya admin, dan bunga. Perusahaan, lokasi "HO".
        try {
            $bank = $q("SELECT id, txn_date, description, amount, fee, status, category FROM bank_lines
                WHERE company_id = ? AND txn_date BETWEEN ? AND ? AND ((status = 'matched' AND fee > 0) OR (status = 'ignored' AND category IN ('fee', 'interest')))", [$companyId, $from, $to]);
        } catch (PDOException) {
            $bank = [];
        }
        foreach ($bank as $bl) {
            $amt = $bl['status'] === 'matched' ? (float) $bl['fee'] : abs((float) $bl['amount']);
            $add($bl['txn_date'] . ' 12:00:00', 'bank', 'BANK-' . $bl['id'], 'HO', mb_substr(($bl['status'] === 'matched' ? 'MDR ' : '') . $bl['description'], 0, 120),
                $bl['category'] === 'interest' ? [['acct_bank', $amt, 0.0], ['acct_other_income', 0.0, $amt]] : [['acct_bank_fee', $amt, 0.0], ['acct_bank', 0.0, $amt]]);
        }

        // ---- Bulan yang transaksinya sudah diarsip: jurnal ringkasan per lokasi.
        if (Archive::boundary($companyId) !== '' && $from < Archive::boundary($companyId)) {
            $codes = $q("SELECT code FROM branches WHERE company_id = ? AND id IN ($in)", array_merge([$companyId], $ids));
            array_push($out, ...Archive::journalEntries($companyId, array_column($codes, 'code'), $from, $to));
        }
        usort($out, fn ($a, $b) => [$a['date'], $a['source'], $a['ref']] <=> [$b['date'], $b['source'], $b['ref']]);
        return $out;
    }

    /** Ringkas: satu jurnal per tanggal, lokasi, dan jenis sumber; baris akun yang sama dijumlahkan. */
    public static function summarize(array $entries): array
    {
        $groups = [];
        foreach ($entries as $e) {
            $k = $e['date'] . '|' . $e['branch'] . '|' . $e['source'];
            $g = &$groups[$k];
            $g ??= ['date' => $e['date'], 'source' => $e['source'], 'ref' => '', 'branch' => $e['branch'], 'memo' => '', 'lines' => [], 'count' => 0];
            $g['count']++;
            foreach ($e['lines'] as [$acct, $dr, $cr]) {
                $g['lines'][$acct][0] = ($g['lines'][$acct][0] ?? 0) + $dr;
                $g['lines'][$acct][1] = ($g['lines'][$acct][1] ?? 0) + $cr;
            }
            unset($g);
        }
        $out = [];
        foreach ($groups as $g) {
            $lines = [];
            foreach ($g['lines'] as $acct => [$dr, $cr]) {
                // Akun yang muncul di kedua sisi ditampilkan neto.
                $net = round($dr - $cr, 2);
                if ($net != 0.0) {
                    $lines[] = [$acct, max(0, $net), max(0, -$net)];
                }
            }
            $g['lines'] = $lines;
            $g['ref'] = self::SOURCES[$g['source']] . ' ' . $g['branch'] . ' ' . $g['date'];
            $g['memo'] = $g['count'] . ' dokumen';
            $out[] = $g;
        }
        return $out;
    }

    /** Spec tabel (format Reports/Export): satu baris per baris akun. */
    public static function spec(int $companyId, array $entries): array
    {
        $cfg = Settings::all($companyId);
        $rows = [];
        $dr = 0.0;
        $cr = 0.0;
        foreach ($entries as $i => $e) {
            $no = sprintf('JV-%s-%04d', str_replace('-', '', $e['date']), $i + 1);
            foreach ($e['lines'] as [$acct, $d, $c]) {
                // Akun langsung dari kategori biaya: "raw:KODE:NAMA".
                [$code, $name] = str_starts_with($acct, 'raw:') ? array_slice(explode(':', $acct, 3), 1) : [$cfg[$acct] ?? $acct, Settings::ACCOUNTS[$acct] ?? $acct];
                $rows[] = ['date' => $e['date'], 'no' => $no, 'ref' => $e['ref'], 'branch' => $e['branch'], 'account' => $code,
                    'account_name' => $name, 'debit' => round($d, 2), 'credit' => round($c, 2), 'memo' => $e['memo']];
                $dr += $d;
                $cr += $c;
            }
        }
        return ['columns' => [['date', 'Tanggal', 'date'], ['no', 'No. jurnal', 'mono'], ['ref', 'Referensi', 'mono'], ['branch', 'Lokasi', 'mono'],
            ['account', 'Kode akun', 'mono'], ['account_name', 'Nama akun', 'text'], ['debit', 'Debit', 'money', true], ['credit', 'Kredit', 'money', true], ['memo', 'Keterangan', 'text']],
            'rows' => $rows, 'totals' => ['debit' => (string) round($dr, 2), 'credit' => (string) round($cr, 2)], 'chart' => null, 'note' => '', 'truncated' => 0];
    }

    /** Entri yang tidak seimbang (seharusnya kosong). */
    public static function unbalanced(array $entries): array
    {
        return array_values(array_filter($entries, function ($e) {
            $d = array_sum(array_column($e['lines'], 1));
            $c = array_sum(array_column($e['lines'], 2));
            return abs($d - $c) > 0.5;
        }));
    }
}
