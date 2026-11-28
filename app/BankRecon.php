<?php
declare(strict_types=1);

/**
 * Rekonsiliasi mutasi bank (HO): impor CSV mutasi rekening (BCA, Mandiri, BRI, BNI, atau format umum),
 * cocokkan otomatis dengan dokumen di sistem, lalu sisanya dicocokkan manual atau ditandai (biaya admin, bunga, lainnya).
 *
 * Kunci dokumen (match_key) unik per perusahaan sehingga satu dokumen hanya bisa dipasangkan ke satu baris mutasi:
 *   dep:{id} setoran kas · rcp:{id} terima piutang · pay:{id} pembayaran transfer di POS · odp:{id} uang muka pesanan
 *   agg:{metode}:{tanggal} setelmen harian QRIS/kartu/e-wallet (boleh terpotong MDR) · sup:{id} bayar supplier
 *   exp:{id} biaya · pph:{id} setoran PPh
 */
final class BankRecon
{
    public const STATUS = ['unmatched' => 'Belum cocok', 'matched' => 'Cocok', 'ignored' => 'Ditandai'];
    public const CATEGORIES = ['fee' => 'Biaya admin bank', 'interest' => 'Bunga / jasa giro', 'other' => 'Lainnya (tidak dijurnal)'];
    /** Metode yang disetor bank sebagai total harian (setelmen). */
    public const SETTLED = ['qris' => 'QRIS', 'debit' => 'Kartu debit', 'credit' => 'Kartu kredit', 'ewallet' => 'E-wallet'];
    public const TYPES = ['dep' => 'Setoran kas', 'rcp' => 'Terima piutang', 'pay' => 'Transfer di kasir', 'odp' => 'Uang muka pesanan', 'agg' => 'Setelmen harian',
        'sup' => 'Bayar supplier', 'exp' => 'Biaya', 'pph' => 'Setoran PPh'];

    // ------------------------------------------------------------------ Impor CSV

    /** Angka gaya Indonesia atau internasional: "1.234.567,00", "1,234,567.00", "(15.000)", "-15000", "1.500.000,00 CR". */
    public static function amount(string $raw): ?float
    {
        $s = strtoupper(trim(str_replace(["\xc2\xa0", ' ', 'RP'], '', strtoupper($raw))));
        if ($s === '') {
            return null;
        }
        $sign = 1;
        if (preg_match('/(CR|DB|D|K|C)$/', $s, $m)) {
            $sign = in_array($m[1], ['DB', 'D'], true) ? -1 : 1;
            $s = substr($s, 0, -strlen($m[1]));
        }
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $sign = -$sign;
            $s = $m[1];
        }
        if (str_starts_with($s, '-')) {
            $sign = -$sign;
            $s = substr($s, 1);
        }
        if (!preg_match('/^[0-9.,]+$/', $s)) {
            return null;
        }
        $lastDot = strrpos($s, '.');
        $lastComma = strrpos($s, ',');
        if ($lastDot !== false && $lastComma !== false) {
            $dec = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastComma !== false) {
            $dec = strlen($s) - $lastComma - 1 === 3 && substr_count($s, ',') >= 1 && !preg_match('/,\d{1,2}$/', $s) ? '' : ',';
        } elseif ($lastDot !== false) {
            $dec = preg_match('/\.\d{3}$/', $s) && (substr_count($s, '.') > 1 || strlen($s) > 4) ? '' : '.';
        } else {
            $dec = '';
        }
        $int = $dec === '' ? str_replace(['.', ','], '', $s) : str_replace($dec === '.' ? ',' : '.', '', $s);
        if ($dec === ',') {
            $int = str_replace(',', '.', $int);
        }
        return $sign * (float) $int;
    }

    /** Tanggal mutasi: dd/mm/yyyy, dd-mm-yyyy, yyyy-mm-dd, dd/mm (tahun dari $year), "27 Nov 2026", "27-NOV-26". */
    public static function date(string $raw, int $year): ?string
    {
        $s = trim(preg_replace('/\s+\d{1,2}[:.]\d{2}([:.]\d{2})?$/', '', trim($raw)));
        $mon = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'MEI' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'AGU' => 8, 'AGS' => 8, 'SEP' => 9, 'OCT' => 10, 'OKT' => 10, 'NOV' => 11, 'DEC' => 12, 'DES' => 12];
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})$#', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})$#', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], $year];
        } elseif (preg_match('/^(\d{1,2})[\s-]([A-Za-z]{3})[A-Za-z]*[\s-](\d{2,4})$/', $s, $m) && isset($mon[strtoupper($m[2])])) {
            [$d, $mo, $y] = [(int) $m[1], $mon[strtoupper($m[2])], (int) $m[3]];
        } else {
            return null;
        }
        if ($y < 100) {
            $y += 2000;
        }
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /**
     * Baca CSV mutasi: deteksi pemisah, baris judul, dan kolom (tanggal, keterangan, debit/kredit atau jumlah+CR/DB, saldo).
     * @return array{lines: list<array{date:string, desc:string, amount:float, balance:?float}>, errors: list<string>}
     */
    public static function parse(string $csv, int $year): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $rows = preg_split('/\r\n|\r|\n/', $csv);
        $first = implode("\n", array_slice($rows, 0, 15));
        $delim = ',';
        foreach ([';', "\t", '|'] as $d) {
            if (substr_count($first, $d) > substr_count($first, $delim)) {
                $delim = $d;
            }
        }
        $map = null;
        $lines = [];
        $errors = [];
        foreach ($rows as $no => $row) {
            if (trim($row) === '') {
                continue;
            }
            $cells = array_map('trim', str_getcsv($row, $delim, '"', ''));
            if ($map === null) {
                $map = self::headerMap($cells);
                continue;
            }
            $get = fn (?int $i) => $i === null ? '' : (string) ($cells[$i] ?? '');
            $date = self::date($get($map['date']), $year);
            if ($date === null) {
                // Baris ringkasan (Saldo Awal, Mutasi Debet, dll.) dilewati.
                continue;
            }
            if ($map['debit'] !== null || $map['credit'] !== null) {
                $cr = self::amount($get($map['credit'])) ?? 0.0;
                $db = self::amount($get($map['debit'])) ?? 0.0;
                $amt = abs($cr) - abs($db);
            } else {
                $amt = self::amount($get($map['amount']) . ($map['dc'] !== null ? strtoupper(trim($get($map['dc']))) : ''));
            }
            if ($amt === null || round($amt, 2) == 0.0) {
                $errors[] = 'Baris ' . ($no + 1) . ': jumlah tidak terbaca.';
                continue;
            }
            $lines[] = ['date' => $date, 'desc' => mb_substr(preg_replace('/\s+/', ' ', $get($map['desc'])), 0, 255) ?: '-', 'amount' => round($amt, 2),
                'balance' => $map['balance'] !== null ? self::amount($get($map['balance'])) : null];
        }
        if ($map === null || $map['date'] === null || ($map['amount'] === null && $map['debit'] === null && $map['credit'] === null)) {
            return ['lines' => [], 'errors' => ['Kolom tanggal dan jumlah (atau debit/kredit) tidak ditemukan di baris judul CSV.']];
        }
        return ['lines' => $lines, 'errors' => $errors];
    }

    /** Peta kolom dari baris judul; null bila baris ini bukan judul. */
    private static function headerMap(array $cells): ?array
    {
        $find = function (array $patterns) use ($cells): ?int {
            foreach ($cells as $i => $c) {
                $c = strtolower(trim(str_replace(['_', '.'], [' ', ''], $c)));
                foreach ($patterns as $p) {
                    if (preg_match($p, $c)) {
                        return $i;
                    }
                }
            }
            return null;
        };
        $date = $find(['/^(tanggal|tgl|date)/', '/(posting|transaction|value) date/', '/tanggal transaksi/']);
        if ($date === null) {
            return null;
        }
        $amount = $find(['/^(jumlah|amount|mutasi|nominal|nilai)$/']);
        $dc = $find(['/^(db\/cr|d\/k|cr\/db|dk|type|jenis)$/']);
        // BCA: kolom CR/DB tanpa judul tepat setelah "Jumlah".
        if ($dc === null && $amount !== null && isset($cells[$amount + 1]) && trim($cells[$amount + 1]) === '') {
            $dc = $amount + 1;
        }
        return [
            'date' => $date,
            'desc' => $find(['/keterangan|description|uraian|remark|narasi|berita|^desk/']),
            'debit' => $find(['/^(debit|debet|db|mutasi deb[ei]t|pengeluaran|withdrawal|keluar)$/']),
            'credit' => $find(['/^(credit|kredit|cr|mutasi kredit|pemasukan|deposit|masuk)$/']),
            'amount' => $amount,
            'dc' => $dc,
            'balance' => $find(['/saldo|balance/']),
        ];
    }

    /** Impor satu file mutasi. Baris yang sudah pernah diimpor (tanggal, keterangan, jumlah, saldo sama) dilewati. */
    public static function import(int $companyId, int $userId, string $account, string $fileName, string $csv, int $year): array
    {
        $account = mb_substr(trim($account), 0, 60);
        if ($account === '') {
            throw new PosError('Isi nama rekening, misalnya "BCA 1234567890".');
        }
        $p = self::parse($csv, $year);
        if (!$p['lines']) {
            throw new PosError($p['errors'][0] ?? 'Tidak ada baris mutasi yang terbaca.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $dates = array_column($p['lines'], 'date');
            $pdo->prepare('INSERT INTO bank_statements (company_id, account, file_name, period_from, period_to, imported_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $account, mb_substr($fileName, 0, 160), min($dates), max($dates), $userId, now()]);
            $sid = (int) $pdo->lastInsertId();
            $ins = $pdo->prepare('INSERT IGNORE INTO bank_lines (company_id, statement_id, account, txn_date, description, amount, balance, line_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $seen = [];
            $n = 0;
            foreach ($p['lines'] as $l) {
                // Baris identik dalam satu file (mis. dua transfer sama di hari yang sama tanpa saldo) dibedakan dengan urutannya.
                $base = $account . '|' . $l['date'] . '|' . $l['desc'] . '|' . $l['amount'] . '|' . ($l['balance'] ?? '');
                $seen[$base] = ($seen[$base] ?? 0) + 1;
                $ins->execute([$companyId, $sid, $account, $l['date'], $l['desc'], $l['amount'], $l['balance'], sha1($base . '#' . $seen[$base])]);
                $n += $ins->rowCount();
            }
            $skipped = count($p['lines']) - $n;
            $pdo->prepare('UPDATE bank_statements SET line_count = ?, skipped = ? WHERE id = ?')->execute([$n, $skipped, $sid]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return ['id' => $sid, 'lines' => $n, 'skipped' => $skipped, 'errors' => $p['errors'], 'matched' => self::autoMatch($companyId, $userId)];
    }

    // ------------------------------------------------------------------ Dokumen sistem

    /**
     * Dokumen sistem yang seharusnya muncul di rekening pada rentang tanggal: [key, type, date, amount (bertanda), ref, label].
     * Setelmen harian dijumlah per metode per tanggal.
     */
    public static function documents(int $companyId, string $from, string $to): array
    {
        $q = function (string $sql, array $p): array {
            $s = db()->prepare($sql);
            $s->execute($p);
            return $s->fetchAll();
        };
        $end = date('Y-m-d', strtotime($to) + 86400);
        $docs = [];
        $add = function (string $key, string $date, float $amount, string $ref, string $label) use (&$docs): void {
            $docs[$key] = ['key' => $key, 'type' => explode(':', $key)[0], 'date' => substr($date, 0, 10), 'amount' => round($amount, 2), 'ref' => $ref, 'label' => $label];
        };
        foreach ($q("SELECT d.id, d.deposit_no, d.deposit_date, d.amount, b.code FROM cash_deposits d JOIN branches b ON b.id = d.branch_id
            WHERE d.company_id = ? AND d.status <> 'void' AND d.deposit_date BETWEEN ? AND ?", [$companyId, $from, $to]) as $r) {
            $add('dep:' . $r['id'], $r['deposit_date'], (float) $r['amount'], $r['deposit_no'], 'Setoran kas ' . $r['code']);
        }
        foreach ($q("SELECT cr.id, cr.receipt_no, cr.created_at, cr.amount, c.name FROM customer_receipts cr JOIN customers c ON c.id = cr.customer_id
            WHERE cr.company_id = ? AND cr.method IN ('transfer', 'giro', 'qris', 'debit') AND cr.created_at >= ? AND cr.created_at < ?", [$companyId, $from, $end]) as $r) {
            $add('rcp:' . $r['id'], $r['created_at'], (float) $r['amount'], $r['receipt_no'], 'Terima piutang ' . $r['name']);
        }
        foreach ($q("SELECT p.id, p.amount, s.sale_no, s.created_at, s.customer_name FROM payments p JOIN sales s ON s.id = p.sale_id
            WHERE s.company_id = ? AND s.status = 'completed' AND p.method = 'transfer' AND s.created_at >= ? AND s.created_at < ?", [$companyId, $from, $end]) as $r) {
            $add('pay:' . $r['id'], $r['created_at'], (float) $r['amount'], $r['sale_no'], 'Transfer ' . ($r['customer_name'] ?: 'pelanggan umum'));
        }
        foreach ($q("SELECT op.id, op.kind, op.amount, op.created_at, o.order_no FROM order_payments op JOIN sales_orders o ON o.id = op.order_id
            WHERE o.company_id = ? AND op.method = 'transfer' AND op.created_at >= ? AND op.created_at < ?", [$companyId, $from, $end]) as $r) {
            $add('odp:' . $r['id'], $r['created_at'], ($r['kind'] === 'dp_refund' ? -1 : 1) * (float) $r['amount'], $r['order_no'], $r['kind'] === 'dp_refund' ? 'Refund uang muka' : 'Uang muka pesanan');
        }
        $sm = array_keys(self::SETTLED);
        $sin = implode(',', array_fill(0, count($sm), '?')); // teks, bukan Reports::in (yang khusus angka)
        foreach ($q("SELECT p.method, DATE(s.created_at) AS d, SUM(p.amount) AS amount, COUNT(*) AS n FROM payments p JOIN sales s ON s.id = p.sale_id
            WHERE s.company_id = ? AND s.status = 'completed' AND p.method IN ($sin) AND s.created_at >= ? AND s.created_at < ? GROUP BY p.method, DATE(s.created_at)",
            array_merge([$companyId], $sm, [$from, $end])) as $r) {
            $add('agg:' . $r['method'] . ':' . $r['d'], $r['d'], (float) $r['amount'], (int) $r['n'] . ' transaksi', 'Setelmen ' . self::SETTLED[$r['method']] . ' ' . format_date($r['d']));
        }
        foreach ($q("SELECT sp.id, sp.payment_no, sp.created_at, sp.amount, s.name FROM supplier_payments sp JOIN suppliers s ON s.id = sp.supplier_id
            WHERE sp.company_id = ? AND sp.method IN ('transfer', 'giro') AND sp.created_at >= ? AND sp.created_at < ?", [$companyId, $from, $end]) as $r) {
            $add('sup:' . $r['id'], $r['created_at'], -(float) $r['amount'], $r['payment_no'], 'Bayar ' . $r['name']);
        }
        foreach ($q("SELECT e.id, e.expense_no, e.expense_date, e.amount, e.description FROM expenses e
            WHERE e.company_id = ? AND e.voided_at IS NULL AND e.method IN ('transfer', 'qris', 'debit') AND e.expense_date BETWEEN ? AND ?", [$companyId, $from, $to]) as $r) {
            $add('exp:' . $r['id'], $r['expense_date'], -(float) $r['amount'], $r['expense_no'], 'Biaya: ' . $r['description']);
        }
        foreach ($q('SELECT id, period, paid_on, amount FROM pph_payments WHERE company_id = ? AND paid_on BETWEEN ? AND ?', [$companyId, $from, $to]) as $r) {
            $add('pph:' . $r['id'], $r['paid_on'], -(float) $r['amount'], 'PPh ' . $r['period'], 'Setoran PPh Final');
        }
        return $docs;
    }

    private static function matchedKeys(int $companyId): array
    {
        $s = db()->prepare('SELECT match_key FROM bank_lines WHERE company_id = ? AND match_key IS NOT NULL');
        $s->execute([$companyId]);
        return array_flip($s->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Selisih hari yang diterima: bank mencatat di hari yang sama sampai beberapa hari sesudahnya (setelmen T+1/T+2). */
    private static function window(string $type): array
    {
        return match ($type) {
            'agg' => [0, 3],
            'dep' => [-1, 3],
            default => [-1, 3],
        };
    }

    /** Toleransi MDR (persen) untuk setelmen harian. */
    public static function mdr(int $companyId): float
    {
        return max(0.0, min(10.0, (float) str_replace(',', '.', Settings::get($companyId, 'bank_mdr_pct'))));
    }

    /** Apakah baris mutasi cocok dengan dokumen; mengembalikan potongan MDR atau null. */
    private static function fits(array $line, array $doc, float $mdr): ?float
    {
        $days = (int) round((strtotime($line['txn_date']) - strtotime($doc['date'])) / 86400);
        [$lo, $hi] = self::window($doc['type']);
        if ($days < $lo || $days > $hi) {
            return null;
        }
        $a = (float) $line['amount'];
        $d = $doc['amount'];
        if (abs($a - $d) < 0.005) {
            return 0.0;
        }
        // Setelmen QRIS/kartu: diterima bersih setelah MDR (0 < potongan ≤ mdr%).
        if ($doc['type'] === 'agg' && $d > 0 && $a > 0 && $a < $d && ($d - $a) <= $d * $mdr / 100 + 0.5) {
            return round($d - $a, 2);
        }
        return null;
    }

    /** Pasangkan otomatis semua baris yang belum cocok. Satu kandidat dengan selisih hari terkecil; seri dilewati (manual). */
    public static function autoMatch(int $companyId, int $userId): int
    {
        $s = db()->prepare("SELECT * FROM bank_lines WHERE company_id = ? AND status = 'unmatched' ORDER BY txn_date, id");
        $s->execute([$companyId]);
        $lines = $s->fetchAll();
        if (!$lines) {
            return 0;
        }
        $from = date('Y-m-d', strtotime(min(array_column($lines, 'txn_date'))) - 7 * 86400);
        $to = max(array_column($lines, 'txn_date'));
        $docs = array_diff_key(self::documents($companyId, $from, $to), self::matchedKeys($companyId));
        $mdr = self::mdr($companyId);
        $n = 0;
        foreach ($lines as $l) {
            $best = [];
            foreach ($docs as $k => $d) {
                $fee = self::fits($l, $d, $mdr);
                if ($fee !== null) {
                    $gap = abs(strtotime($l['txn_date']) - strtotime($d['date'])) + ($fee > 0 ? 1 : 0);
                    $best[] = [$gap, $k, $fee];
                }
            }
            if (!$best) {
                continue;
            }
            usort($best, fn ($a, $b) => $a[0] <=> $b[0]);
            if (count($best) > 1 && $best[0][0] === $best[1][0]) {
                continue; // dua kandidat sama baiknya: biarkan pengguna memilih
            }
            [, $key, $fee] = $best[0];
            self::apply($companyId, $userId, (int) $l['id'], $key, $fee, 'Otomatis');
            unset($docs[$key]);
            $n++;
        }
        return $n;
    }

    /** Kandidat dokumen untuk satu baris (pencocokan manual): jumlah sama/MDR dalam ±7 hari, belum dipasangkan. */
    public static function candidates(int $companyId, array $line, ?array $docs = null): array
    {
        if ($docs === null) {
            $from = date('Y-m-d', strtotime($line['txn_date']) - 7 * 86400);
            $to = date('Y-m-d', strtotime($line['txn_date']) + 7 * 86400);
            $docs = array_diff_key(self::documents($companyId, $from, $to), self::matchedKeys($companyId));
        }
        $mdr = self::mdr($companyId);
        $out = [];
        foreach ($docs as $d) {
            if (abs(strtotime($d['date']) - strtotime($line['txn_date'])) > 7 * 86400) {
                continue;
            }
            $a = (float) $line['amount'];
            if (($a > 0) !== ($d['amount'] > 0)) {
                continue;
            }
            $close = abs($a - $d['amount']) < 0.005 || ($d['type'] === 'agg' && $a < $d['amount'] && $d['amount'] - $a <= $d['amount'] * max($mdr, 3.0) / 100);
            if ($close) {
                $out[] = $d;
            }
        }
        usort($out, fn ($x, $y) => abs(strtotime($x['date']) - strtotime($line['txn_date'])) <=> abs(strtotime($y['date']) - strtotime($line['txn_date'])));
        return array_slice($out, 0, 10);
    }

    /** Kandidat untuk banyak baris sekaligus (satu kali ambil dokumen). @return array<int, list<array>> */
    public static function candidatesFor(int $companyId, array $lines): array
    {
        $open = array_filter($lines, fn ($l) => $l['status'] === 'unmatched');
        if (!$open) {
            return [];
        }
        $from = date('Y-m-d', strtotime(min(array_column($open, 'txn_date'))) - 7 * 86400);
        $to = date('Y-m-d', strtotime(max(array_column($open, 'txn_date'))) + 7 * 86400);
        $docs = array_diff_key(self::documents($companyId, $from, $to), self::matchedKeys($companyId));
        $out = [];
        foreach ($open as $l) {
            $out[(int) $l['id']] = self::candidates($companyId, $l, $docs);
        }
        return $out;
    }

    private static function apply(int $companyId, int $userId, int $lineId, string $key, float $fee, string $note): void
    {
        $pdo = db();
        $pdo->prepare("UPDATE bank_lines SET status = 'matched', match_key = ?, fee = ?, match_note = ?, category = NULL, matched_by = ?, matched_at = ?
            WHERE id = ? AND company_id = ? AND status = 'unmatched'")->execute([$key, $fee, $note, $userId, now(), $lineId, $companyId]);
        // Setoran kas yang cocok dengan mutasi otomatis terverifikasi.
        if (str_starts_with($key, 'dep:')) {
            $pdo->prepare("UPDATE cash_deposits SET status = 'verified', verified_by = ?, verified_at = ?, verify_note = 'Cocok dengan mutasi bank'
                WHERE id = ? AND company_id = ? AND status = 'pending'")->execute([$userId, now(), (int) substr($key, 4), $companyId]);
        }
    }

    public static function line(int $companyId, int $id): ?array
    {
        $s = db()->prepare('SELECT * FROM bank_lines WHERE id = ? AND company_id = ?');
        $s->execute([$id, $companyId]);
        return $s->fetch() ?: null;
    }

    /** Aksi manual: match (dengan kunci kandidat), ignore (kategori + catatan), unmatch. */
    public static function decide(array $user, int $lineId, string $action, array $in): array
    {
        $companyId = (int) $user['company_id'];
        $l = self::line($companyId, $lineId);
        if (!$l) {
            throw new PosError('Baris mutasi tidak ditemukan.');
        }
        if ($action === 'match') {
            if ($l['status'] !== 'unmatched') {
                throw new PosError('Baris ini sudah diproses.');
            }
            $key = (string) ($in['key'] ?? '');
            $cand = array_column(self::candidates($companyId, $l), null, 'key');
            if (!isset($cand[$key])) {
                throw new PosError('Pilih dokumen dari daftar kandidat.');
            }
            $fee = max(0.0, round($cand[$key]['amount'] - (float) $l['amount'], 2));
            self::apply($companyId, (int) $user['id'], $lineId, $key, $cand[$key]['type'] === 'agg' ? $fee : 0.0, 'Manual');
        } elseif ($action === 'ignore') {
            if ($l['status'] !== 'unmatched') {
                throw new PosError('Baris ini sudah diproses.');
            }
            $cat = (string) ($in['category'] ?? '');
            $note = trim((string) ($in['note'] ?? ''));
            if (!isset(self::CATEGORIES[$cat])) {
                throw new PosError('Pilih jenis mutasi.');
            }
            if ($cat === 'other' && mb_strlen($note) < 5) {
                throw new PosError('Tulis keterangan untuk mutasi lainnya (minimal 5 karakter).');
            }
            if ($cat === 'fee' && (float) $l['amount'] > 0 || $cat === 'interest' && (float) $l['amount'] < 0) {
                throw new PosError($cat === 'fee' ? 'Biaya admin harus mutasi keluar (debit).' : 'Bunga harus mutasi masuk (kredit).');
            }
            db()->prepare("UPDATE bank_lines SET status = 'ignored', category = ?, match_note = ?, matched_by = ?, matched_at = ? WHERE id = ?")
                ->execute([$cat, mb_substr($note, 0, 255) ?: null, $user['id'], now(), $lineId]);
        } elseif ($action === 'unmatch') {
            if ($l['status'] === 'unmatched') {
                throw new PosError('Baris ini belum diproses.');
            }
            db()->prepare("UPDATE bank_lines SET status = 'unmatched', match_key = NULL, fee = 0, category = NULL, match_note = NULL, matched_by = NULL, matched_at = NULL WHERE id = ?")
                ->execute([$lineId]);
        } else {
            throw new PosError('Aksi tidak dikenal.');
        }
        return self::line($companyId, $lineId);
    }

    // ------------------------------------------------------------------ Tampilan

    public static function lines(int $companyId, string $from, string $to, string $status, string $account): array
    {
        $w = 'company_id = ? AND txn_date BETWEEN ? AND ?';
        $p = [$companyId, $from, $to];
        if (isset(self::STATUS[$status])) {
            $w .= ' AND status = ?';
            $p[] = $status;
        }
        if ($account !== '') {
            $w .= ' AND account = ?';
            $p[] = $account;
        }
        $s = db()->prepare("SELECT * FROM bank_lines WHERE $w ORDER BY txn_date DESC, id DESC LIMIT 500");
        $s->execute($p);
        return $s->fetchAll();
    }

    public static function accounts(int $companyId): array
    {
        $s = db()->prepare('SELECT DISTINCT account FROM bank_lines WHERE company_id = ? ORDER BY account');
        $s->execute([$companyId]);
        return $s->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Ringkasan + dokumen sistem yang belum muncul di bank (lebih dari 3 hari, dalam periode yang sudah ada mutasinya). */
    public static function summary(int $companyId, string $from, string $to): array
    {
        $s = db()->prepare('SELECT status, COUNT(*) AS n, COALESCE(SUM(ABS(amount)), 0) AS amt, COALESCE(SUM(fee), 0) AS fee, MIN(txn_date) AS first, MAX(txn_date) AS last
            FROM bank_lines WHERE company_id = ? AND txn_date BETWEEN ? AND ? GROUP BY status');
        $s->execute([$companyId, $from, $to]);
        $by = array_column($s->fetchAll(), null, 'status');
        $first = min(array_filter(array_column($by, 'first')) ?: [null]);
        $last = max(array_filter(array_column($by, 'last')) ?: [null]);
        $missing = [];
        if ($first && $last) {
            $cut = date('Y-m-d', min(strtotime($last), clock() - 3 * 86400));
            $docs = array_diff_key(self::documents($companyId, $first, $cut), self::matchedKeys($companyId));
            $missing = array_values(array_filter($docs, fn ($d) => $d['date'] <= $cut && $d['date'] >= $first));
            usort($missing, fn ($a, $b) => strcmp($a['date'], $b['date']));
        }
        return ['by' => $by, 'first' => $first, 'last' => $last, 'missing' => $missing];
    }

    public static function docLabel(int $companyId, ?string $key): string
    {
        if (!$key) {
            return '';
        }
        $type = explode(':', $key)[0];
        if ($type === 'agg') {
            [, $m, $d] = explode(':', $key);
            return 'Setelmen ' . (self::SETTLED[$m] ?? $m) . ' ' . format_date($d);
        }
        return (self::TYPES[$type] ?? $type) . ' #' . substr($key, strlen($type) + 1);
    }
}
