<?php
declare(strict_types=1);

/**
 * Generator transaksi demo untuk mencoba laporan dan dashboard (Fase 5).
 *
 * Mensimulasikan operasional N hari terakhir memakai fungsi domain yang sama dengan aplikasi
 * (Pos::checkout, Sales::void/createReturn, Purchasing::createPo/receive, Transfer, Stock opname,
 * Finance), dengan jam aplikasi (clock_set) dimajukan hari demi hari. Akibatnya stok roll, ledger,
 * HPP rata-rata, piutang/hutang, dan nomor dokumen tetap konsisten seperti data sungguhan.
 *
 * Hanya dijalankan dari CLI: php database/seed-transactions.php --company=KODE [--days=90]
 */
final class DemoTransactions
{
    private int $companyId;
    private int $days;
    /** @var callable */
    private $log;
    private int $realNow;
    /** Waktu "sekarang" untuk generator (null = time()); uji memakai jam tetap agar data tidak tergantung jam dijalankan. */
    public static ?int $now = null;

    private array $ho;
    /** @var array<int, array> */
    private array $stores = [];
    private array $warehouse;
    private array $whUser;
    /** store_id => user (admin cabang) */
    private array $storeAdmin = [];
    /** store_id => [kasir pagi, kasir sore] */
    private array $cashiers = [];
    /** user_id => shift aktif */
    private array $shift = [];
    private array $variants = [];
    private array $weights = [];
    private array $customers = [];
    private array $suppliers = [];
    private array $categories = [];
    /** PO yang menunggu barang: po_id => [tanggal datang, partial?] */
    private array $poDue = [];
    /** Transfer yang dikirim: transfer_id => tanggal terima */
    private array $inTransit = [];
    private array $pendingPo = [];
    private array $pendingOpname = [];
    private array $pendingPr = [];
    private array $discrepancies = [];
    public array $created = [];
    public array $stats = ['sales' => 0, 'voids' => 0, 'returns' => 0, 'pos' => 0, 'grns' => 0, 'transfers' => 0, 'opnames' => 0, 'receipts' => 0, 'payments' => 0, 'skipped' => 0];

    public function __construct(int $companyId, int $days, ?callable $log = null, int $seed = 2026)
    {
        $this->companyId = $companyId;
        $this->days = max(7, min(365, $days));
        $this->log = $log ?? fn (string $m) => null;
        $this->realNow = self::$now ?? time();
        mt_srand($seed);
    }

    public static function alreadySeeded(int $companyId): bool
    {
        $stmt = db()->prepare("SELECT 1 FROM audit_logs WHERE company_id = ? AND action = 'company.demo_transactions_seeded' LIMIT 1");
        $stmt->execute([$companyId]);
        return (bool) $stmt->fetchColumn();
    }

    // ================================================================== Persiapan

    public function run(): array
    {
        $start = strtotime(date('Y-m-d', $this->realNow)) - ($this->days - 1) * 86400;
        $this->at($start - 86400, 7, 0);
        $this->prepare();
        ($this->log)('Persiapan selesai: ' . count($this->stores) . ' cabang, gudang ' . $this->warehouse['code'] . ', ' . count($this->variants) . ' varian, ' . count($this->customers) . ' pelanggan.');
        $this->openingStock($start - 86400);

        for ($day = 0; $day < $this->days; $day++) {
            $date = $start + $day * 86400;
            $this->simulateDay($date, $day);
            if ($day % 10 === 9 || $day === $this->days - 1) {
                ($this->log)(sprintf('  %s: %d penjualan, %d GRN, %d transfer sejauh ini', date('Y-m-d', $date), $this->stats['sales'], $this->stats['grns'], $this->stats['transfers']));
            }
        }
        $this->setTargets($start);
        $this->leavePendingWork();
        clock_set(null);
        Audit::log('company.demo_transactions_seeded', $this->companyId, (int) $this->ho['id'], null, null, ['days' => $this->days] + $this->stats);
        return $this->stats;
    }

    /** Atur jam aplikasi ke tanggal $day (timestamp tengah malam) jam:menit. Mengembalikan false bila sudah lewat waktu nyata. */
    private function at(int $day, int $h, int $m, int $s = 0): bool
    {
        $t = strtotime(date('Y-m-d', $day)) + $h * 3600 + $m * 60 + $s;
        if ($t > $this->realNow) {
            return false;
        }
        clock_set($t);
        return true;
    }

    private function prepare(): void
    {
        $cid = $this->companyId;
        $pdo = db();
        $stmt = $pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.company_id = ? AND r.code = 'ho_admin' AND u.is_active = 1 ORDER BY u.id LIMIT 1");
        $stmt->execute([$cid]);
        $hoId = (int) $stmt->fetchColumn();
        if (!$hoId) {
            throw new RuntimeException('Perusahaan belum memiliki Admin HO aktif.');
        }
        $this->ho = Auth::profile($hoId);

        $stmt = $pdo->prepare('SELECT * FROM branches WHERE company_id = ? AND is_active = 1 ORDER BY id');
        $stmt->execute([$cid]);
        foreach ($stmt->fetchAll() as $b) {
            if (Company::kind($b['type']) === 'store') {
                $this->stores[(int) $b['id']] = $b;
            } elseif (!isset($this->warehouse)) {
                $this->warehouse = $b;
            }
        }
        if (!$this->stores || !isset($this->warehouse)) {
            throw new RuntimeException('Perlu minimal satu cabang dan satu gudang aktif.');
        }
        if (!Demo::hasProducts($cid)) {
            Demo::seed($cid, $hoId);
            ($this->log)('Katalog kosong: data demo produk dan stok awal dibuat.');
        }
        Company::ensureSystemRoles($cid);

        // Pengguna lokasi: admin gudang, admin cabang, dan dua kasir per cabang.
        $this->whUser = $this->locationUser((int) $this->warehouse['id'], 'warehouse_admin', 'gudang', 'Admin Gudang Demo');
        foreach ($this->stores as $id => $b) {
            $this->storeAdmin[$id] = $this->locationUser($id, 'branch_admin', 'spv', 'Supervisor ' . $b['name']);
            $names = [['Sari', 'Wulandari'], ['Bayu', 'Pratama'], ['Nina', 'Kartika'], ['Fajar', 'Hidayat'], ['Lina', 'Marlina'], ['Agus', 'Saputra'], ['Maya', 'Anggraini'], ['Rudi', 'Hartono']];
            $this->cashiers[$id] = [];
            for ($k = 1; $k <= 2; $k++) {
                [$fn, $ln] = $names[(count($this->cashiers, COUNT_RECURSIVE) + $k) % count($names)];
                $this->cashiers[$id][] = $this->locationUser($id, 'cashier', "kasir$k", "$fn $ln", true);
            }
        }

        // Varian, HPP awal, dan bobot popularitas (beberapa sengaja jarang laku untuk contoh dead stock).
        $stmt = $pdo->prepare('SELECT v.*, p.sell_mode, p.category_id, p.name AS product_name FROM product_variants v JOIN products p ON p.id = v.product_id
            WHERE v.company_id = ? AND v.is_active = 1 AND p.is_active = 1 ORDER BY v.id');
        $stmt->execute([$cid]);
        $variants = $stmt->fetchAll();
        foreach ($variants as $i => $v) {
            if ($v['cost_price'] === null) {
                $cost = (string) (round((float) $v['price'] * mt_rand(55, 66) / 100 / 100) * 100);
                $pdo->prepare('UPDATE product_variants SET cost_price = ?, last_cost = ? WHERE id = ?')->execute([$cost, $cost, $v['id']]);
                $pdo->prepare('UPDATE rolls SET unit_cost = ? WHERE variant_id = ? AND unit_cost IS NULL')->execute([$cost, $v['id']]);
                $v['cost_price'] = $cost;
            }
            $this->variants[(int) $v['id']] = $v;
            $this->categories[(int) $v['category_id']] = true;
            $w = [3.0, 2.2, 1.8, 1.5, 1.2, 1.0, 0.8, 0.6][$i % 8] * (mt_rand(80, 120) / 100);
            $this->weights[(int) $v['id']] = $w;
        }
        // Dua varian kain dibuat "tidur": dead stock dan slow moving.
        $lengthIds = array_keys(array_filter($this->variants, fn ($v) => $v['sell_mode'] === 'length'));
        if (count($lengthIds) >= 6) {
            $this->weights[$lengthIds[count($lengthIds) - 1]] = 0.0;
            $this->weights[$lengthIds[count($lengthIds) - 3]] = 0.08;
        }

        // Pemakaian demo stok awal: mundurkan tanggal saldo awal ke awal simulasi.
        $openAt = now();
        $pdo->prepare("UPDATE inventory_movements SET created_at = ? WHERE company_id = ? AND ref_type = 'demo' AND created_at > ?")->execute([$openAt, $cid, $openAt]);
        $pdo->prepare("UPDATE rolls SET received_at = ? WHERE company_id = ? AND grn_id IS NULL AND received_at > ?")
            ->execute([date('Y-m-d H:i:s', clock() - 20 * 86400), $cid, $openAt]);

        $this->suppliers = $this->ensureSuppliers();
        $this->ensureCustomersAndPricing();

        // Stok minimum & target cabang agar ada sinyal stok menipis.
        foreach ($this->stores as $sid => $b) {
            foreach ($this->variants as $vid => $v) {
                $isLen = $v['sell_mode'] === 'length';
                $stmt = $pdo->prepare('SELECT 1 FROM stock_rules WHERE branch_id = ? AND variant_id = ?');
                $stmt->execute([$sid, $vid]);
                if (!$stmt->fetchColumn()) {
                    Stock::setRule($cid, $sid, $vid, $isLen ? '40' : '60', $isLen ? '140' : '200');
                }
            }
        }
    }

    /** Cari pengguna peran $roleCode di lokasi; buat bila belum ada. */
    private function locationUser(int $branchId, string $roleCode, string $prefix, string $name, bool $alwaysNew = false): array
    {
        $pdo = db();
        $roleId = Company::ensureRole($this->companyId, $roleCode);
        if (!$alwaysNew) {
            $stmt = $pdo->prepare('SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN user_branches ub ON ub.user_id = u.id
                WHERE ur.role_id = ? AND ub.branch_id = ? AND u.is_active = 1 ORDER BY u.id LIMIT 1');
            $stmt->execute([$roleId, $branchId]);
            if ($id = (int) $stmt->fetchColumn()) {
                return Auth::profile($id, $branchId);
            }
        }
        $code = strtolower(preg_replace('/[^A-Za-z0-9]+/', '', (string) $this->companyCode()) . '.' . preg_replace('/[^A-Za-z0-9]+/', '', $this->branchCode($branchId)));
        $username = substr("$prefix.$code", 0, 40);
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($id = (int) $stmt->fetchColumn()) {
            return Auth::profile($id, $branchId);
        }
        $password = 'Demo-' . bin2hex(random_bytes(4)) . '#1';
        $id = Users::create($this->companyId, ['name' => $name, 'username' => $username, 'email' => "$username@demo.invalid",
            'password' => $password, 'must_change' => '1', 'role_id' => $roleId, 'branch_ids' => [$branchId]], (int) ($this->ho['id'] ?? 0) ?: null);
        $this->created[] = [$username, $password, $name];
        return Auth::profile($id, $branchId);
    }

    private function companyCode(): string
    {
        $stmt = db()->prepare('SELECT code FROM companies WHERE id = ?');
        $stmt->execute([$this->companyId]);
        return (string) $stmt->fetchColumn();
    }

    private function branchCode(int $id): string
    {
        return $this->stores[$id]['code'] ?? $this->warehouse['code'];
    }

    private function ensureSuppliers(): array
    {
        $list = [
            ['DM-TXL', 'PT Tekstil Majalaya Jaya', 'Hendra', 30],
            ['DM-SRG', 'CV Sinar Rayon Garut', 'Yanti', 14],
            ['DM-PKL', 'UD Batik Pesisir Pekalongan', 'Pak Darto', 21],
            ['DM-AKS', 'Toko Aksesori Jahit Sentosa', 'Liem', 7],
        ];
        $out = [];
        foreach ($list as [$code, $name, $contact, $terms]) {
            $stmt = db()->prepare('SELECT id FROM suppliers WHERE company_id = ? AND code = ?');
            $stmt->execute([$this->companyId, $code]);
            $id = (int) $stmt->fetchColumn();
            if (!$id) {
                $id = Purchasing::saveSupplier($this->companyId, null, ['code' => $code, 'name' => $name, 'contact_name' => $contact, 'phone' => '0812' . mt_rand(10000000, 99999999),
                    'email' => '', 'address' => '', 'payment_terms' => (string) $terms, 'bank_name' => 'BCA', 'bank_account' => (string) mt_rand(1000000000, 9999999999),
                    'bank_holder' => $name, 'note' => 'Data demo']);
            }
            $out[$code] = ['id' => $id, 'terms' => $terms, 'late' => $code === 'DM-SRG'];
        }
        return $out;
    }

    /** Supplier untuk varian: aksesori ke toko aksesori, batik ke Pekalongan, rayon ke Garut, lainnya Majalaya. */
    private function supplierFor(array $v): string
    {
        if ($v['sell_mode'] !== 'length') {
            return 'DM-AKS';
        }
        $n = mb_strtolower($v['product_name']);
        return str_contains($n, 'batik') ? 'DM-PKL' : (str_contains($n, 'rayon') ? 'DM-SRG' : 'DM-TXL');
    }

    private function ensureCustomersAndPricing(): void
    {
        $cid = $this->companyId;
        $groups = [];
        foreach ([['Grosir', '5', 'Pembelian partai untuk konveksi dan toko'], ['Reseller', '8', 'Reseller online dan butik']] as [$name, $disc, $desc]) {
            $stmt = db()->prepare('SELECT id FROM customer_groups WHERE company_id = ? AND name = ?');
            $stmt->execute([$cid, $name]);
            $groups[$name] = (int) $stmt->fetchColumn() ?: Customers::saveGroup($cid, null, $name, $desc, $disc);
        }
        $first = ['Ibu Ratna', 'Pak Joko', 'Dewi', 'Rizky', 'Ani', 'Budi', 'Siti', 'Andre', 'Wati', 'Yusuf', 'Lestari', 'Hendro', 'Fitri', 'Dimas', 'Mega', 'Teguh', 'Nurul', 'Arif'];
        $biz = ['Konveksi Maju', 'Butik Anggun', 'Tailor Rapi', 'Konveksi Berkah', 'Seragam Sekolah Ceria', 'Gamis Syar\'i Collection', 'Batik Nusantara Shop', 'Hijab & Co', 'Distro Kota', 'Kebaya Ayu'];
        $stmt = db()->prepare("SELECT COUNT(*) FROM customers WHERE company_id = ? AND note = 'Data demo'");
        $stmt->execute([$cid]);
        if ((int) $stmt->fetchColumn() === 0) {
            foreach ($first as $i => $n) {
                Customers::save($cid, null, ['code' => '', 'name' => $n . ' ' . ['Sari', 'Wijaya', 'Hasanah', 'Putra', 'Rahayu', 'Santoso'][$i % 6], 'type' => 'retail', 'group_id' => '',
                    'phone' => '0813' . mt_rand(10000000, 99999999), 'email' => '', 'address' => '', 'tax_id' => '', 'credit_limit' => '0', 'payment_terms' => '0', 'note' => 'Data demo'], (int) $this->ho['id']);
            }
            foreach ($biz as $i => $n) {
                $isRes = $i % 3 === 1;
                Customers::save($cid, null, ['code' => '', 'name' => $n, 'type' => $isRes ? 'reseller' : 'wholesale', 'group_id' => (string) $groups[$isRes ? 'Reseller' : 'Grosir'],
                    'phone' => '0821' . mt_rand(10000000, 99999999), 'email' => '', 'address' => '', 'tax_id' => '',
                    'credit_limit' => (string) ([5, 10, 15, 25][$i % 4] * 1000000), 'payment_terms' => (string) [14, 30][$i % 2], 'note' => 'Data demo'], (int) $this->ho['id']);
            }
        }
        $stmt = db()->prepare("SELECT id, type, credit_limit, group_id FROM customers WHERE company_id = ? AND is_active = 1");
        $stmt->execute([$cid]);
        foreach ($stmt->fetchAll() as $c) {
            $this->customers[(int) $c['id']] = $c;
        }

        // Price list grosir (min. 20 m) dan voucher.
        $stmt = db()->prepare("SELECT 1 FROM price_lists WHERE company_id = ? AND name = 'Harga Partai Grosir'");
        $stmt->execute([$cid]);
        if (!$stmt->fetchColumn()) {
            $items = [];
            foreach (array_keys($this->categories) as $catId) {
                if ($catId) {
                    $items[] = ['target' => "c$catId", 'price' => '', 'discount_pct' => '7', 'min_qty' => '20'];
                }
            }
            if ($items) {
                Pricing::saveList($cid, null, ['name' => 'Harga Partai Grosir', 'branch_id' => '', 'customer_group_id' => (string) $groups['Grosir'],
                    'starts_on' => '', 'ends_on' => '', 'items' => $items], (int) $this->ho['id']);
            }
        }
        foreach ([['HEMAT25', 'amount', '25000', '', '300000', '500', 'Potongan Rp 25.000 min. belanja Rp 300.000'], ['KAIN5', 'percent', '5', '50000', '150000', '400', 'Diskon 5% maks. Rp 50.000']] as [$code, $kind, $value, $max, $min, $limit, $desc]) {
            $stmt = db()->prepare('SELECT 1 FROM vouchers WHERE company_id = ? AND code = ?');
            $stmt->execute([$cid, $code]);
            if (!$stmt->fetchColumn()) {
                Pricing::saveVoucher($cid, ['code' => $code, 'kind' => $kind, 'value' => $value, 'max_discount' => $max, 'min_purchase' => $min,
                    'usage_limit' => $limit, 'description' => $desc, 'starts_on' => '', 'ends_on' => '']);
            }
        }
    }

    /** Pembelian besar pertama ke gudang (diterima langsung), agar stok cukup untuk seluruh periode awal. */
    private function openingStock(int $day): void
    {
        $bySupplier = [];
        foreach ($this->variants as $vid => $v) {
            $bySupplier[$this->supplierFor($v)][] = $vid;
        }
        foreach ($bySupplier as $code => $vids) {
            $this->at($day, 8, 0);
            $po = $this->createPo($this->ho, $code, $vids, 1.0, 0);
            if ($po) {
                $this->at($day, 13, mt_rand(0, 59));
                $this->receivePo($po, false);
            }
        }
    }

    // ================================================================== Satu hari

    private function simulateDay(int $date, int $day): void
    {
        $dow = (int) date('w', $date);
        $dom = (int) date('j', $date);

        // Pagi: gudang menerima PO yang jatuh tempo, HO menyetujui dokumen kemarin.
        if ($this->at($date, 7, 45)) {
            foreach ($this->poDue as $poId => [$due, $partial]) {
                if ($due <= date('Y-m-d', $date)) {
                    $this->at($date, 8, mt_rand(0, 50));
                    $this->receivePo($poId, $partial);
                }
            }
        }
        if ($this->at($date, 8, 20)) {
            $this->hoApprovals($date);
        }
        // Cabang menerima transfer yang dikirim kemarin.
        foreach ($this->inTransit as $tid => $recvDate) {
            if ($recvDate <= date('Y-m-d', $date) && $this->at($date, 8, mt_rand(5, 25))) {
                $this->receiveTransfer($tid);
            }
        }
        // Senin: tagih piutang dan bayar hutang supplier.
        if ($dow === 1) {
            if ($this->at($date, 10, 0)) {
                $this->collectReceivables();
            }
            if ($this->at($date, 10, 30)) {
                $this->paySuppliers($date);
            }
        }
        // Rabu & Sabtu: gudang membuat PO untuk barang yang menipis.
        if (in_array($dow, [3, 6], true) && $this->at($date, 10, 15)) {
            $this->replenishWarehouse($date);
        }
        // Setiap 3 minggu: cabang mengajukan PR aksesori.
        if ($day % 21 === 5 && $this->at($date, 11, 30)) {
            $this->createPr($date);
        }

        foreach ($this->stores as $sid => $store) {
            $this->storeDay($sid, $date, $day, $dow);
        }

        // Tanggal 25: opname parsial di salah satu cabang.
        if ($dom === 25 && $this->at($date, 21, 15)) {
            $this->runOpname($date);
        }
    }

    private function storeDay(int $sid, int $date, int $day, int $dow): void
    {
        $store = $this->stores[$sid];
        $idx = array_search($sid, array_keys($this->stores), true);
        // Cabang pertama paling ramai; akhir pekan lebih ramai; tren naik pelan sepanjang periode.
        $base = [16, 11, 9, 7][$idx % 4];
        $factor = ($dow === 0 || $dow === 6 ? 1.45 : ($dow === 5 ? 1.15 : 1.0)) * (0.85 + 0.3 * $day / max(1, $this->days - 1)) * (mt_rand(80, 125) / 100);
        $count = max(2, (int) round($base * $factor));
        $shifts = [[8, 30, 14, 55], [15, 0, 20, 50]];
        $perShift = [(int) ceil($count * 0.45), (int) floor($count * 0.55)];

        foreach ($shifts as $k => [$oh, $om, $ch, $cm]) {
            $cashier = $this->cashiers[$sid][$k];
            if (!$this->at($date, $oh, $om)) {
                return;
            }
            $this->openShift($cashier, $sid);
            $span = ($ch * 60 + $cm) - ($oh * 60 + $om) - 10;
            $times = [];
            for ($i = 0; $i < $perShift[$k]; $i++) {
                $times[] = mt_rand(5, $span);
            }
            sort($times);
            foreach ($times as $i => $minute) {
                $t = $oh * 60 + $om + $minute;
                if (!$this->at($date, intdiv($t, 60), $t % 60, mt_rand(0, 59))) {
                    return;
                }
                $saleId = $this->makeSale($sid, $cashier);
                // Void sesekali, beberapa menit kemudian, oleh supervisor.
                if ($saleId && mt_rand(1, 1000) <= 15) {
                    $this->at($date, intdiv($t + 3, 60), ($t + 3) % 60);
                    $this->voidSale($sid, $saleId);
                }
                // Retur dari transaksi beberapa hari lalu.
                if (mt_rand(1, 1000) <= 18) {
                    $this->returnSale($sid, $cashier, $date);
                }
            }
            // Siang: cabang meminta transfer untuk stok yang menipis.
            if ($k === 0 && $this->at($date, 11, mt_rand(0, 40))) {
                $this->requestTransfer($sid, $date);
            }
            // Sabtu malam: write-off sisa potongan kecil.
            if ($k === 1 && $dow === 6 && $this->at($date, 20, 52)) {
                $this->writeOffRemnants($sid);
            }
            if ($this->at($date, $ch, $cm + mt_rand(0, 8))) {
                $this->closeShift($cashier);
            }
        }
    }

    // ================================================================== Penjualan

    private function openShift(array $cashier, int $sid): void
    {
        $opening = (string) ([300000, 500000, 500000, 1000000][mt_rand(0, 3)]);
        db()->prepare("INSERT INTO cashier_shifts (company_id, branch_id, user_id, status, opening_cash, opened_at) VALUES (?, ?, ?, 'open', ?, ?)")
            ->execute([$this->companyId, $sid, $cashier['id'], $opening, now()]);
        $this->shift[(int) $cashier['id']] = Pos::openShift($cashier, $sid);
    }

    private function closeShift(array $cashier): void
    {
        $shift = $this->shift[(int) $cashier['id']] ?? null;
        if (!$shift) {
            return;
        }
        $summary = Pos::shiftSummary($shift);
        $r = mt_rand(1, 100);
        // Sebagian kecil shift memiliki selisih kas.
        $diff = $r <= 5 ? -1 * [2000, 5000, 10000, 20000][mt_rand(0, 3)] : ($r <= 8 ? [1000, 2000, 5000][mt_rand(0, 2)] : 0);
        $counted = bcadd($summary['expected_cash'], (string) $diff, 2);
        db()->prepare("UPDATE cashier_shifts SET status = 'closed', expected_cash = ?, closing_cash = ?, difference = ?, note = ?, closed_at = ? WHERE id = ? AND status = 'open'")
            ->execute([$summary['expected_cash'], $counted, (string) $diff, $diff ? ($diff < 0 ? 'Kurang kembalian' : 'Lebih uang pas') : null, now(), $shift['id']]);
        unset($this->shift[(int) $cashier['id']]);
    }

    /** Pilih varian berbobot yang masih ada stoknya di cabang. */
    private function pickVariant(int $sid, array $exclude, bool $big): ?array
    {
        $pool = [];
        foreach ($this->variants as $vid => $v) {
            if (!isset($exclude[$vid]) && $this->weights[$vid] > 0) {
                $pool[$vid] = $this->weights[$vid] * ($big && $v['sell_mode'] === 'unit' ? 0.4 : 1);
            }
        }
        for ($try = 0; $try < 6 && $pool; $try++) {
            $sum = array_sum($pool);
            $x = mt_rand() / mt_getrandmax() * $sum;
            foreach ($pool as $vid => $w) {
                $x -= $w;
                if ($x <= 0) {
                    break;
                }
            }
            $v = $this->variants[$vid];
            $stock = $this->stockAt($sid, $vid);
            if (bccomp($stock, $v['sell_mode'] === 'length' ? '0.5' : '1', 3) >= 0) {
                return $v + ['stock' => $stock];
            }
            unset($pool[$vid]);
        }
        return null;
    }

    private function stockAt(int $branchId, int $vid): string
    {
        if ($this->variants[$vid]['sell_mode'] === 'length') {
            $stmt = db()->prepare("SELECT COALESCE(SUM(remaining_length), 0) FROM rolls WHERE branch_id = ? AND variant_id = ? AND status IN ('available', 'partial')");
        } else {
            $stmt = db()->prepare('SELECT COALESCE(qty, 0) FROM inventory_balances WHERE branch_id = ? AND variant_id = ?');
        }
        $stmt->execute([$branchId, $vid]);
        return (string) ($stmt->fetchColumn() ?: '0');
    }

    /** Alokasi roll: sisa potongan kecil dipakai dulu, lalu roll berikutnya (FIFO). */
    private function allocate(int $sid, int $vid, string $qty): ?array
    {
        $stmt = db()->prepare("SELECT id, remaining_length FROM rolls WHERE branch_id = ? AND variant_id = ? AND status IN ('available', 'partial') AND remaining_length > 0
            ORDER BY remaining_length < 5 DESC, received_at, id");
        $stmt->execute([$sid, $vid]);
        $left = $qty;
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            if (bccomp($left, '0', 3) <= 0) {
                break;
            }
            $take = bccomp($r['remaining_length'], $left, 3) >= 0 ? $left : $r['remaining_length'];
            $out[] = ['roll_id' => (int) $r['id'], 'length' => $take];
            $left = bcsub($left, $take, 3);
        }
        return Num::isZero($left) ? $out : null;
    }

    private function makeSale(int $sid, array $cashier): ?int
    {
        $shift = $this->shift[(int) $cashier['id']] ?? null;
        if (!$shift) {
            return null;
        }
        // Pelanggan: sebagian besar umum; pelanggan terdaftar (grosir/reseller) membeli partai.
        $cust = null;
        if (mt_rand(1, 100) <= 32 && $this->customers) {
            $cust = $this->customers[array_rand($this->customers)];
        }
        $big = $cust && $cust['type'] !== 'retail' && mt_rand(1, 100) <= 70;
        $nLines = $big ? mt_rand(1, 4) : [1, 1, 1, 2, 2, 3][mt_rand(0, 5)];
        $lines = [];
        $used = [];
        for ($i = 0; $i < $nLines; $i++) {
            $v = $this->pickVariant($sid, $used, $big);
            if (!$v) {
                break;
            }
            $used[(int) $v['id']] = true;
            if ($v['sell_mode'] === 'length') {
                $want = $big ? (string) (mt_rand(4, 16) * 2.5) : ['0.5', '1', '1', '1.5', '2', '2', '2.5', '3', '3', '4', '5', '1.75', '2.25'][mt_rand(0, 12)];
                $qty = bccomp($want, $v['stock'], 3) > 0 ? bcadd(bcdiv(bcmul((string) floor((float) $v['stock'] * 4), '1', 0), '4', 2), '0', 3) : bcadd($want, '0', 3);
                if (bccomp($qty, '0.5', 3) < 0) {
                    continue;
                }
                $allocs = $this->allocate($sid, (int) $v['id'], $qty);
                if (!$allocs) {
                    continue;
                }
                $lines[] = ['variant_id' => (int) $v['id'], 'uom' => 'm', 'qty' => rtrim(rtrim($qty, '0'), '.'), 'rolls' => $allocs, '_base' => $qty];
            } else {
                $want = $big ? mt_rand(20, 100) : mt_rand(1, 12);
                $qty = (string) min($want, (int) floor((float) $v['stock']));
                if ((int) $qty < 1) {
                    continue;
                }
                $lines[] = ['variant_id' => (int) $v['id'], 'uom' => 'pcs', 'qty' => $qty, '_base' => $qty];
            }
        }
        if (!$lines) {
            $this->stats['skipped']++;
            return null;
        }
        // Hitung total seperti server untuk menentukan pembayaran.
        $groupId = $cust && $cust['group_id'] !== null ? (int) $cust['group_id'] : null;
        $subtotal = '0';
        foreach ($lines as $l) {
            $price = Pricing::priceFor(Pricing::tiers($this->companyId, $sid, $groupId, $l['variant_id']), $l['_base'])['price'];
            $subtotal = bcadd($subtotal, Num::round(bcmul($price, $l['_base'], 6), 0), 2);
        }
        $discount = '0';
        if (mt_rand(1, 100) <= 9) {
            $max = (float) $subtotal * Pos::discountLimit($cashier) / 100;
            $discount = (string) (floor($max * mt_rand(30, 100) / 100 / 1000) * 1000);
        }
        $voucher = '';
        $voucherAmount = '0';
        if (mt_rand(1, 100) <= 5) {
            $code = mt_rand(0, 1) ? 'HEMAT25' : 'KAIN5';
            try {
                $voucherAmount = Pricing::voucherDiscount($this->companyId, $code, bcsub($subtotal, $discount, 2))['amount'];
                $voucher = $code;
            } catch (PosError) {
                $voucherAmount = '0';
            }
        }
        $total = bcsub(bcsub($subtotal, $discount, 2), $voucherAmount, 2);
        $payments = $this->payments($total, $cust);
        $input = ['idempotency_key' => self::uuid(), 'customer_id' => $cust ? $cust['id'] : 0, 'discount' => $discount, 'voucher_code' => $voucher,
            'lines' => array_map(fn ($l) => array_diff_key($l, ['_base' => 1]), $lines), 'payments' => $payments];
        try {
            $r = Pos::checkout($cashier, $this->stores[$sid], $shift, $input);
            $this->stats['sales']++;
            return (int) $r['sale_id'];
        } catch (PosError $ex) {
            $this->stats['skipped']++;
            return null;
        }
    }

    private function payments(string $total, ?array $cust): array
    {
        $r = mt_rand(1, 100);
        if ($cust && bccomp($cust['credit_limit'], '0', 2) > 0 && $r <= 45) {
            $full = Customers::find($this->companyId, (int) $cust['id']);
            if ($full && bccomp(bcsub($full['credit_limit'], $full['outstanding'], 2), $total, 2) >= 0) {
                return [['method' => 'tempo', 'amount' => $total]];
            }
        }
        if ($r <= 48) {
            // Tunai, sering dengan uang pecahan besar sehingga ada kembalian.
            $round = [1000, 5000, 10000, 50000, 100000][mt_rand(0, 4)];
            $paid = (string) (ceil((float) $total / $round) * $round);
            return [['method' => 'cash', 'amount' => $paid]];
        }
        if ($r <= 52 && bccomp($total, '100000', 2) > 0) {
            $part = (string) (floor((float) $total * 0.4 / 1000) * 1000);
            return [['method' => 'cash', 'amount' => $part], ['method' => 'qris', 'amount' => bcsub($total, $part, 2)]];
        }
        $method = $r <= 74 ? 'qris' : ($r <= 85 ? 'debit' : ($r <= 93 ? 'transfer' : ($r <= 97 ? 'ewallet' : 'credit')));
        return [['method' => $method, 'amount' => $total, 'reference' => $method === 'transfer' ? 'TRX' . mt_rand(100000, 999999) : '']];
    }

    private function voidSale(int $sid, int $saleId): void
    {
        $reasons = ['Salah input warna oleh kasir', 'Pelanggan batal membeli', 'Salah input panjang kain', 'Pembayaran QRIS gagal, transaksi diulang'];
        try {
            $reason = $reasons[mt_rand(0, 3)];
            Sales::void($this->storeAdmin[$sid], $saleId, $reason);
            Audit::log('sales.void', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'sale', (string) $saleId, ['reason' => $reason]);
            $this->stats['voids']++;
        } catch (PosError) {
        }
    }

    private function returnSale(int $sid, array $cashier, int $date): void
    {
        $shift = $this->shift[(int) $cashier['id']] ?? null;
        if (!$shift) {
            return;
        }
        $stmt = db()->prepare("SELECT s.id FROM sales s WHERE s.branch_id = ? AND s.status = 'completed' AND s.created_at BETWEEN ? AND ?
            AND NOT EXISTS (SELECT 1 FROM sales_returns r WHERE r.sale_id = s.id) ORDER BY RAND() LIMIT 1");
        $stmt->execute([$sid, date('Y-m-d 00:00:00', $date - 6 * 86400), date('Y-m-d 23:59:59', $date - 86400)]);
        $saleId = (int) $stmt->fetchColumn();
        if (!$saleId) {
            return;
        }
        $lines = Sales::returnableLines($saleId);
        $line = $lines[array_rand($lines)];
        if ($line['sell_mode'] === 'length') {
            $qty = min((float) $line['returnable'], [0.5, 1, 1, 1.5, 2][mt_rand(0, 4)]);
            $qty = bcadd((string) $qty, '0', 3);
        } else {
            $qty = (string) min((int) $line['returnable'], mt_rand(1, 3));
        }
        if (Num::isZero($qty)) {
            return;
        }
        $stmt = db()->prepare("SELECT 1 FROM payments WHERE sale_id = ? AND method = 'tempo'");
        $stmt->execute([$saleId]);
        $method = $stmt->fetchColumn() ? 'tempo' : 'cash';
        $reason = ['defect', 'wrong_item', 'wrong_length', 'changed_mind', 'defect'][mt_rand(0, 4)];
        $condition = $reason === 'defect' || mt_rand(1, 100) <= 15 ? 'damaged' : 'good';
        try {
            $r = Sales::createReturn($this->storeAdmin[$sid], $this->stores[$sid], $shift, $saleId, [$line['id'] => $qty], $reason, $condition, $method);
            Audit::log('sales.return', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'return', (string) ($r['return_id'] ?? ''), ['sale_id' => $saleId]);
            $this->stats['returns']++;
        } catch (PosError) {
        }
    }

    // ================================================================== Pembelian

    /** Buat PO ke supplier untuk varian $vids. $scale: pengali jumlah (1 = stok pembukaan). */
    private function createPo(array $user, string $supplierCode, array $vids, float $scale, int $leadDays): ?int
    {
        $lines = [];
        foreach ($vids as $vid) {
            $v = $this->variants[$vid];
            $isLen = $v['sell_mode'] === 'length';
            $qty = $isLen ? (string) (round(mt_rand(6, 10) * 50 * $scale / 50) * 50) : (string) (round(mt_rand(10, 20) * 100 * $scale / 100) * 100);
            if ((float) $qty <= 0) {
                continue;
            }
            $cost = (string) (round((float) $v['cost_price'] * mt_rand(95, 106) / 100 / 50) * 50);
            $lines[] = ['variant_id' => $vid, 'qty' => $qty, 'unit_cost' => $cost, 'discount_pct' => mt_rand(1, 100) <= 25 ? '2.5' : '0'];
        }
        if (!$lines) {
            return null;
        }
        $sup = $this->suppliers[$supplierCode];
        try {
            $r = Purchasing::createPo($user, ['supplier_id' => $sup['id'], 'branch_id' => $this->warehouse['id'], 'expected_date' => date('Y-m-d', clock() + $leadDays * 86400),
                'payment_terms' => (string) $sup['terms'], 'tax_pct' => '0', 'note' => '', 'lines' => $lines]);
        } catch (PosError $ex) {
            ($this->log)('  PO dilewati: ' . $ex->getMessage());
            return null;
        }
        Audit::log('purchasing.po_created', $this->companyId, (int) $user['id'], 'purchase_order', (string) $r['po_id'], ['po_no' => $r['po_no']]);
        $this->stats['pos']++;
        if ($r['needs_approval']) {
            $this->pendingPo[] = $r['po_id'];
        }
        // Supplier yang sering terlambat datang 1–3 hari setelah estimasi.
        $late = $sup['late'] && mt_rand(1, 100) <= 60 ? mt_rand(1, 3) : (mt_rand(1, 100) <= 10 ? 1 : 0);
        $this->poDue[$r['po_id']] = [date('Y-m-d', clock() + ($leadDays + $late) * 86400), mt_rand(1, 100) <= 18];
        return (int) $r['po_id'];
    }

    /** Terima PO: kain per roll dengan panjang aktual; sesekali sebagian dulu atau ada roll rusak. */
    private function receivePo(int $poId, bool $partial): void
    {
        $po = Purchasing::findPo($this->companyId, $poId, null);
        if (!$po || !in_array($po['status'], ['approved', 'partial'], true)) {
            if ($po && $po['status'] === 'pending_approval') {
                return;   // tunggu disetujui HO
            }
            unset($this->poDue[$poId]);
            return;
        }
        $lines = [];
        foreach ($po['lines'] as $i => $pl) {
            $open = bcsub($pl['qty'], $pl['received_qty'], 3);
            if (bccomp($open, '0', 3) <= 0 || ($partial && $i % 2 === 1)) {
                continue;
            }
            $v = $this->variants[(int) $pl['variant_id']];
            $batch = 'LOT-' . date('ymd', clock()) . '-' . mt_rand(10, 99);
            if ($v['sell_mode'] === 'length') {
                $rolls = [];
                $sum = '0';
                // Panjang aktual per roll berbeda; total diterima 100–103% dari pesanan.
                $cap = bcmul($open, bcadd('1', bcdiv((string) mt_rand(0, 30), '1000', 3), 3), 3);
                while (bccomp($sum, $open, 3) < 0 && count($rolls) < 60) {
                    $len = bcadd((string) (mt_rand(4200, 5800) / 100), '0', 3);
                    // Roll rusak dicatat terpisah dan tidak dihitung; supplier menyertakan pengganti.
                    if (mt_rand(1, 100) <= 3) {
                        $rolls[] = ['length' => $len, 'damaged' => '1'];
                        continue;
                    }
                    $max = bcsub($cap, $sum, 3);
                    if (bccomp($len, $max, 3) > 0) {
                        $len = $max;
                    }
                    $rolls[] = ['length' => $len, 'damaged' => ''];
                    $sum = bcadd($sum, $len, 3);
                }
                $lines[] = ['po_line_id' => $pl['id'], 'variant_id' => $pl['variant_id'], 'batch' => $batch, 'rolls' => $rolls];
            } else {
                $damaged = mt_rand(1, 100) <= 4 ? (string) mt_rand(1, 10) : '0';
                $lines[] = ['po_line_id' => $pl['id'], 'variant_id' => $pl['variant_id'], 'batch' => $batch, 'qty' => bcadd($open, '0', 0), 'damaged_qty' => $damaged];
            }
        }
        if (!$lines) {
            unset($this->poDue[$poId]);
            return;
        }
        try {
            $r = Purchasing::receive($this->whUser, $this->warehouse, ['po_id' => $poId, 'supplier_ref' => 'SJ-' . mt_rand(10000, 99999), 'note' => '', 'lines' => $lines]);
            Audit::log('warehouse.grn_posted', $this->companyId, (int) $this->whUser['id'], 'grn', (string) ($r['grn_id'] ?? ''), ['po_id' => $poId]);
            $this->stats['grns']++;
        } catch (PosError $ex) {
            ($this->log)('  GRN dilewati: ' . $ex->getMessage());
            unset($this->poDue[$poId]);
            return;
        }
        if ($partial) {
            $this->poDue[$poId] = [date('Y-m-d', clock() + mt_rand(2, 4) * 86400), false];
        } else {
            unset($this->poDue[$poId]);
        }
    }

    private function replenishWarehouse(int $date): void
    {
        $wid = (int) $this->warehouse['id'];
        $need = [];
        foreach ($this->variants as $vid => $v) {
            if ($this->weights[$vid] <= 0.1) {
                continue;
            }
            $stock = (float) $this->stockAt($wid, $vid);
            $onOrder = 0.0;
            foreach (array_keys($this->poDue) as $poId) {
                $stmt = db()->prepare('SELECT COALESCE(SUM(qty - received_qty), 0) FROM purchase_order_lines WHERE po_id = ? AND variant_id = ?');
                $stmt->execute([$poId, $vid]);
                $onOrder += (float) $stmt->fetchColumn();
            }
            $threshold = $v['sell_mode'] === 'length' ? 260 : 500;
            if ($stock + $onOrder < $threshold) {
                $need[$this->supplierFor($v)][] = $vid;
            }
        }
        foreach ($need as $code => $vids) {
            $this->createPo($this->whUser, $code, $vids, mt_rand(70, 110) / 100, mt_rand(3, 6));
        }
    }

    private function paySuppliers(int $date): void
    {
        $stmt = db()->prepare("SELECT supplier_id, SUM(amount - paid_amount) AS due FROM payables WHERE company_id = ? AND status = 'open' AND due_date <= ? GROUP BY supplier_id");
        $stmt->execute([$this->companyId, date('Y-m-d', $date + 7 * 86400)]);
        foreach ($stmt->fetchAll() as $p) {
            try {
                Purchasing::paySupplier($this->ho, (int) $p['supplier_id'], (string) (int) round((float) $p['due']), 'transfer', 'TRF-' . mt_rand(100000, 999999));
                Audit::log('finance.supplier_paid', $this->companyId, (int) $this->ho['id'], 'supplier', (string) $p['supplier_id'], ['amount' => $p['due']]);
                $this->stats['payments']++;
            } catch (PosError) {
            }
        }
    }

    private function collectReceivables(): void
    {
        $stmt = db()->prepare("SELECT customer_id, branch_id, SUM(amount - paid_amount) AS open, MIN(due_date) AS due FROM receivables
            WHERE company_id = ? AND status = 'open' GROUP BY customer_id, branch_id");
        $stmt->execute([$this->companyId]);
        foreach ($stmt->fetchAll() as $r) {
            $sid = (int) $r['branch_id'];
            if (!isset($this->storeAdmin[$sid]) || $r['due'] > date('Y-m-d', clock() + 5 * 86400) || mt_rand(1, 100) > 75) {
                continue;
            }
            // Sebagian besar lunas; sebagian membayar sebagian.
            $amount = mt_rand(1, 100) <= 70 ? (float) $r['open'] : round((float) $r['open'] * mt_rand(30, 70) / 100 / 1000) * 1000;
            try {
                Finance::receiveFromCustomer($this->storeAdmin[$sid], (int) $r['customer_id'], (string) (int) round($amount), mt_rand(0, 1) ? 'transfer' : 'cash', '');
                Audit::log('finance.receivable_paid', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'customer', (string) $r['customer_id'], ['amount' => $amount]);
                $this->stats['receipts']++;
            } catch (PosError) {
            }
        }
    }

    private function createPr(int $date): void
    {
        $sid = array_rand($this->stores);
        $units = array_keys(array_filter($this->variants, fn ($v) => $v['sell_mode'] === 'unit'));
        if (!$units) {
            return;
        }
        $lines = array_map(fn ($vid) => ['variant_id' => $vid, 'qty' => (string) (mt_rand(2, 6) * 50), 'note' => ''], array_slice($units, 0, 3));
        try {
            $id = Purchasing::createPr($this->storeAdmin[$sid], Company::findBranch($this->companyId, $sid), $lines, date('Y-m-d', $date + 10 * 86400), 'Stok aksesori untuk musim seragam sekolah');
            Audit::log('purchasing.pr_created', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'purchase_request', (string) $id);
            $this->pendingPr[] = $id;
        } catch (PosError) {
        }
    }

    /** HO menyetujui PO, PR, opname, dan menutup selisih transfer yang diajukan sebelumnya. */
    private function hoApprovals(int $date): void
    {
        foreach ($this->pendingPo as $k => $poId) {
            $po = Purchasing::findPo($this->companyId, $poId, null);
            if ($po && $po['status'] === 'pending_approval' && substr($po['created_at'], 0, 10) < date('Y-m-d', $date)) {
                Purchasing::approvePo($this->ho, $po);
                Audit::log('purchasing.po_approve', $this->companyId, (int) $this->ho['id'], 'purchase_order', (string) $poId, ['po_no' => $po['po_no']]);
                unset($this->pendingPo[$k]);
            }
        }
        foreach ($this->pendingPr as $k => $prId) {
            $pr = Purchasing::findPr($this->companyId, $prId, null);
            if ($pr && $pr['status'] === 'submitted' && substr($pr['created_at'], 0, 10) < date('Y-m-d', $date)) {
                $ok = mt_rand(1, 100) <= 80;
                Purchasing::decidePr($this->ho, $pr, $ok, $ok ? '' : 'Stok gudang masih mencukupi');
                Audit::log('purchasing.pr_' . ($ok ? 'approved' : 'rejected'), $this->companyId, (int) $this->ho['id'], 'purchase_request', (string) $prId);
                unset($this->pendingPr[$k]);
            }
        }
        foreach ($this->pendingOpname as $k => $oid) {
            $o = Stock::findOpname($this->companyId, $oid, null);
            if ($o && $o['status'] === 'submitted') {
                try {
                    Stock::postOpname($this->ho, $o);
                    Audit::log('inventory.opname_posted', $this->companyId, (int) $this->ho['id'], 'opname', (string) $oid);
                } catch (PosError $ex) {
                    ($this->log)('  Opname tidak diposting: ' . $ex->getMessage());
                }
            }
            unset($this->pendingOpname[$k]);
        }
        foreach ($this->discrepancies as $k => $tid) {
            try {
                Transfer::closeDiscrepancy($this->ho, $tid, 'Selisih wajar susut potongan, disetujui');
                Audit::log('transfers.close', $this->companyId, (int) $this->ho['id'], 'transfer', (string) $tid);
            } catch (PosError) {
            }
            unset($this->discrepancies[$k]);
        }
    }

    // ================================================================== Transfer & stok

    private function requestTransfer(int $sid, int $date): void
    {
        $wid = (int) $this->warehouse['id'];
        // Jangan minta lagi barang yang masih dalam proses transfer.
        $stmt = db()->prepare("SELECT DISTINCT tl.variant_id FROM transfer_lines tl JOIN transfers t ON t.id = tl.transfer_id
            WHERE t.to_branch_id = ? AND t.status IN ('submitted', 'approved', 'picked', 'dispatched')");
        $stmt->execute([$sid]);
        $busy = array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        $lines = [];
        foreach ($this->variants as $vid => $v) {
            if (isset($busy[$vid]) || $this->weights[$vid] <= 0.1) {
                continue;
            }
            $isLen = $v['sell_mode'] === 'length';
            $stock = (float) $this->stockAt($sid, $vid);
            if ($stock < ($isLen ? 45 : 60) && (float) $this->stockAt($wid, $vid) > ($isLen ? 40 : 100)) {
                $lines[] = ['variant_id' => $vid, 'qty' => $isLen ? (string) (mt_rand(2, 3) * 50) : (string) (mt_rand(2, 4) * 100)];
            }
        }
        if (!$lines) {
            return;
        }
        try {
            $tid = Transfer::create($this->storeAdmin[$sid], $wid, $sid, $lines, 'Isi ulang stok cabang');
            Audit::log('transfers.created', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'transfer', (string) $tid);
            $this->stats['transfers']++;
        } catch (PosError $ex) {
            return;
        }
        // Gudang memproses siang hari dan mengirim sore hari.
        if (!$this->at($date, 13, mt_rand(0, 45))) {
            return;
        }
        try {
            Transfer::approve($this->whUser, $tid);
            $t = Transfer::find($this->companyId, $tid, null);
            $rolls = [];
            $pcs = [];
            foreach ($t['lines'] as $l) {
                $v = $this->variants[(int) $l['variant_id']];
                if ($v['sell_mode'] === 'length') {
                    $sum = 0.0;
                    foreach (Transfer::pickableRolls($this->companyId, $wid, (int) $l['variant_id'], $tid) as $r) {
                        if ($sum >= (float) $l['requested_qty'] * 0.9) {
                            break;
                        }
                        $rolls[(int) $l['id']][] = (int) $r['id'];
                        $sum += (float) $r['remaining_length'];
                    }
                } else {
                    $pcs[(int) $l['id']] = (string) min((int) $l['requested_qty'], (int) floor((float) Transfer::pickablePcs($wid, (int) $l['variant_id'], $tid)));
                }
            }
            Transfer::pick($this->whUser, $tid, $rolls, $pcs);
            if ($this->at($date, 16, mt_rand(0, 40))) {
                Transfer::dispatch($this->whUser, $tid, 'Armada sendiri · ' . ['B 9123 KJT', 'D 8812 AB', 'D 1450 ZX'][mt_rand(0, 2)]);
                Audit::log('transfers.dispatch', $this->companyId, (int) $this->whUser['id'], 'transfer', (string) $tid);
                $this->inTransit[$tid] = date('Y-m-d', $date + 86400);
            }
        } catch (PosError $ex) {
            ($this->log)('  Transfer tidak diproses: ' . $ex->getMessage());
        }
    }

    private function receiveTransfer(int $tid): void
    {
        $t = Transfer::find($this->companyId, $tid, null);
        unset($this->inTransit[$tid]);
        if (!$t || $t['status'] !== 'dispatched') {
            return;
        }
        $sid = (int) $t['to_branch_id'];
        $rollLen = [];
        $reasons = [];
        // Sesekali satu roll lebih pendek dari catatan pengiriman.
        if (mt_rand(1, 100) <= 7) {
            foreach ($t['lines'] as $l) {
                foreach ($l['rolls'] ?? [] as $r) {
                    $rollLen[(int) $r['roll_id']] = bcsub($r['sent_length'], bcadd((string) (mt_rand(20, 90) / 100), '0', 3), 3);
                    $reasons[(int) $l['id']] = 'Panjang diukur ulang di cabang lebih pendek';
                    break 2;
                }
            }
        }
        try {
            $r = Transfer::receive($this->storeAdmin[$sid], $tid, $rollLen, [], $reasons, '');
            Audit::log('transfers.receive', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'transfer', (string) $tid);
            if ($rollLen) {
                $this->discrepancies[] = $tid;
            }
        } catch (PosError $ex) {
            ($this->log)('  Penerimaan transfer gagal: ' . $ex->getMessage());
        }
    }

    private function writeOffRemnants(int $sid): void
    {
        $stmt = db()->prepare("SELECT id FROM rolls WHERE branch_id = ? AND status = 'partial' AND remaining_length > 0 AND remaining_length < 0.4");
        $stmt->execute([$sid]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $rid) {
            try {
                Stock::rollAction($this->storeAdmin[$sid], (int) $rid, 'write_off', ['reason' => 'Sisa potongan terlalu pendek untuk dijual']);
                Audit::log('inventory.roll_write_off', $this->companyId, (int) $this->storeAdmin[$sid]['id'], 'roll', (string) $rid);
            } catch (PosError) {
            }
        }
    }

    private function runOpname(int $date): void
    {
        $sids = array_keys($this->stores);
        $sid = $sids[(int) date('n', $date) % count($sids)];
        $cats = array_values(array_filter(array_keys($this->categories)));
        if (!$cats) {
            return;
        }
        $cat = $cats[(int) date('n', $date) % count($cats)];
        $user = $this->storeAdmin[$sid];
        try {
            $oid = Stock::createOpname($user, Company::findBranch($this->companyId, $sid), 'partial', $cat, [], false, 'Opname bulanan per kategori');
            $o = Stock::findOpname($this->companyId, $oid, null);
            $counts = [];
            $reasons = [];
            $diffs = 0;
            foreach ($o['lines'] as $l) {
                $counts[$l['id']] = $l['sell_mode'] === 'length' ? $l['system_qty'] : (string) (int) $l['system_qty'];
                if ($diffs < 3 && mt_rand(1, 100) <= 25 && bccomp($l['system_qty'], '2', 3) > 0) {
                    $isLen = $l['sell_mode'] === 'length';
                    $counts[$l['id']] = $isLen ? bcsub($l['system_qty'], bcadd((string) (mt_rand(10, 150) / 100), '0', 3), 3) : bcsub($l['system_qty'], (string) mt_rand(1, 4), 0);
                    $reasons[$l['id']] = ['Susut saat pemotongan', 'Selisih ukur meteran', 'Barang hilang, sedang ditelusuri'][mt_rand(0, 2)];
                    $diffs++;
                }
            }
            // Opname demo selalu memiliki minimal satu selisih.
            if (!$diffs) {
                foreach ($o['lines'] as $l) {
                    if (bccomp($l['system_qty'], '2', 3) > 0) {
                        $counts[$l['id']] = $l['sell_mode'] === 'length' ? bcsub($l['system_qty'], '0.750', 3) : bcsub($l['system_qty'], '2', 0);
                        $reasons[$l['id']] = 'Susut saat pemotongan';
                        break;
                    }
                }
            }
            Stock::saveCounts($o, $counts, $reasons);
            Stock::submitOpname($user, Stock::findOpname($this->companyId, $oid, null));
            Audit::log('inventory.opname_submitted', $this->companyId, (int) $user['id'], 'opname', (string) $oid);
            $this->pendingOpname[] = $oid;
            $this->stats['opnames']++;
        } catch (PosError $ex) {
            ($this->log)('  Opname dilewati: ' . $ex->getMessage());
        }
    }

    // ================================================================== Penutup

    /** Target bulanan: bulan lalu dari realisasi ±10%; bulan berjalan dari laju 30 hari terakhir. */
    private function setTargets(int $start): void
    {
        $user = $this->ho;
        clock_set(null);
        for ($m = strtotime(date('Y-m-01', $start)); $m <= $this->realNow; $m = strtotime('+1 month', $m)) {
            $period = date('Y-m', $m);
            $existing = Reports::monthTargets($this->companyId, $period);
            $amounts = [];
            foreach (array_keys($this->stores) as $sid) {
                if (isset($existing[$sid])) {
                    continue;
                }
                $isCurrent = $period === date('Y-m', $this->realNow);
                if ($isCurrent) {
                    $from = date('Y-m-d', $this->realNow - 29 * 86400);
                    $net = (float) Reports::salesTotals($this->companyId, [$sid], $from, date('Y-m-d', $this->realNow))['net'];
                    $amount = $net / 30 * (int) date('t', $m) * 1.08;
                } else {
                    $net = (float) Reports::salesTotals($this->companyId, [$sid], date('Y-m-01', $m), date('Y-m-t', $m))['net'];
                    $days = (int) round((min(strtotime(date('Y-m-t', $m)), $this->realNow) - max($m, $start)) / 86400) + 1;
                    $amount = $days > 0 ? $net / $days * (int) date('t', $m) * mt_rand(92, 110) / 100 : 0;
                }
                if ($amount > 0) {
                    $amounts[$sid] = (string) (round($amount / 1000000) * 1000000);
                }
            }
            if ($amounts) {
                Reports::saveTargets($user, $period, $amounts);
            }
        }
    }

    /** Biarkan beberapa dokumen menunggu agar kotak persetujuan dan dashboard terisi. */
    private function leavePendingWork(): void
    {
        // Dokumen dibuat pada jam kerja terakhir: hari ini bila sudah lewat jam 10, selain itu kemarin sore.
        $base = (int) date('G', $this->realNow) >= 10 ? $this->realNow - 1800 : strtotime(date('Y-m-d', $this->realNow - 86400) . ' 17:30:00');
        clock_set($base - 3600);
        // PR, PO besar dari gudang, dan opname terbaru menunggu persetujuan kantor pusat.
        $this->createPr($base);
        clock_set($base - 2400);
        $fabric = array_keys(array_filter($this->variants, fn ($v) => $v['sell_mode'] === 'length' && $this->supplierFor($v) === 'DM-TXL'));
        if ($fabric) {
            $poId = $this->createPo($this->whUser, 'DM-TXL', array_slice($fabric, 0, 4), 1.2, 5);
            unset($this->poDue[$poId]);
        }
        clock_set($base - 1200);
        $this->runOpname($base);
    }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
