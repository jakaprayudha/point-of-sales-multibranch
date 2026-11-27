<?php
declare(strict_types=1);

/**
 * Program loyalitas: poin dari belanja pelanggan terdaftar, tingkatan member berdasarkan belanja 12 bulan,
 * penukaran poin sebagai metode bayar "Poin" di POS, kedaluwarsa poin (FIFO), dan voucher ulang tahun.
 * Saldo poin disimpan di customers.points_balance dan selalu sama dengan jumlah loyalty_ledger.
 */
final class Loyalty
{
    public const METHOD = 'points';

    public const KINDS = ['earn' => 'Belanja', 'redeem' => 'Ditukar', 'reverse' => 'Koreksi void/retur', 'expire' => 'Kedaluwarsa', 'adjust' => 'Penyesuaian', 'bonus' => 'Bonus'];

    /** Kunci pengaturan di halaman Loyalty (tidak tampil di System Settings). */
    public const SETTINGS = [
        'loyalty_enabled' => 'Program aktif',
        'loyalty_earn_per' => 'Belanja per 1 poin (Rp)',
        'loyalty_point_value' => 'Nilai 1 poin saat ditukar (Rp)',
        'loyalty_min_redeem' => 'Minimal poin ditukar',
        'loyalty_expiry_months' => 'Masa berlaku poin (bulan, 0 = selamanya)',
        'birthday_voucher_value' => 'Voucher ulang tahun (Rp, 0 = nonaktif)',
        'birthday_voucher_days' => 'Masa berlaku voucher ulang tahun (hari)',
        'birthday_min_purchase' => 'Minimal belanja voucher ulang tahun (Rp)',
    ];

    public static function enabled(int $companyId): bool
    {
        return Settings::get($companyId, 'loyalty_enabled') === '1';
    }

    /** @return array{earn_per:int, value:int, min:int, expiry:int, bday_value:int, bday_days:int, bday_min:int} */
    public static function config(int $companyId): array
    {
        $g = fn (string $k) => (int) Settings::get($companyId, $k);
        return ['earn_per' => max(1, $g('loyalty_earn_per')), 'value' => max(1, $g('loyalty_point_value')), 'min' => max(1, $g('loyalty_min_redeem')),
            'expiry' => max(0, $g('loyalty_expiry_months')), 'bday_value' => max(0, $g('birthday_voucher_value')), 'bday_days' => max(1, $g('birthday_voucher_days')),
            'bday_min' => max(0, $g('birthday_min_purchase'))];
    }

    /** @return array{0: array, 1: array} [kesalahan per kunci, kunci yang berubah] */
    public static function saveSettings(int $companyId, array $in, int $userId): array
    {
        $errors = [];
        $vals = ['loyalty_enabled' => ($in['loyalty_enabled'] ?? '') === '1' ? '1' : '0'];
        $limits = ['loyalty_earn_per' => [1, 100000000], 'loyalty_point_value' => [1, 1000000], 'loyalty_min_redeem' => [1, 1000000], 'loyalty_expiry_months' => [0, 120],
            'birthday_voucher_value' => [0, 100000000], 'birthday_voucher_days' => [1, 365], 'birthday_min_purchase' => [0, 1000000000]];
        foreach ($limits as $k => [$min, $max]) {
            $v = str_replace('.', '', trim((string) ($in[$k] ?? '')));
            if (!preg_match('/^\d{1,10}$/D', $v) || (int) $v < $min || (int) $v > $max) {
                $errors[$k] = "Isi bilangan bulat {$min}–" . Num::format((string) $max) . '.';
            } else {
                $vals[$k] = (string) (int) $v;
            }
        }
        return [$errors, $errors ? [] : Settings::save($companyId, $vals, $userId)];
    }

    // ------------------------------------------------------------------ Tingkatan member

    public static function tiers(int $companyId): array
    {
        $stmt = db()->prepare('SELECT * FROM loyalty_tiers WHERE company_id = ? ORDER BY min_spend, id');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function saveTier(int $companyId, ?int $id, string $name, string $minSpend, string $multiplier): void
    {
        $name = trim($name);
        $min = Num::parse(str_replace('.', '', trim($minSpend)), 0);
        $mul = Num::parse(trim($multiplier), 2);
        if ($name === '' || mb_strlen($name) > 40) {
            throw new PosError('Nama tingkatan 1–40 karakter.');
        }
        if ($min === null || $mul === null || bccomp($mul, '1', 2) < 0 || bccomp($mul, '10', 2) > 0) {
            throw new PosError('Isi belanja minimal (Rp) dan pengali poin 1–10 (mis. 1,5).');
        }
        if ($id) {
            db()->prepare('UPDATE loyalty_tiers SET name = ?, min_spend = ?, multiplier = ? WHERE id = ? AND company_id = ?')->execute([$name, $min, $mul, $id, $companyId]);
        } else {
            db()->prepare('INSERT INTO loyalty_tiers (company_id, name, min_spend, multiplier, created_at) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE min_spend = VALUES(min_spend), multiplier = VALUES(multiplier)')->execute([$companyId, $name, $min, $mul, now()]);
        }
    }

    public static function deleteTier(int $companyId, int $id): void
    {
        db()->prepare('DELETE FROM loyalty_tiers WHERE id = ? AND company_id = ?')->execute([$id, $companyId]);
    }

    /** Belanja bersih 12 bulan terakhir (penjualan selesai dikurangi retur). */
    public static function spend(int $customerId): string
    {
        $since = date('Y-m-d H:i:s', clock() - 365 * 86400);
        $stmt = db()->prepare("SELECT COALESCE((SELECT SUM(total) FROM sales WHERE customer_id = ? AND status = 'completed' AND created_at >= ?), 0)
            - COALESCE((SELECT SUM(r.refund_amount) FROM sales_returns r JOIN sales s ON s.id = r.sale_id WHERE s.customer_id = ? AND r.created_at >= ?), 0)");
        $stmt->execute([$customerId, $since, $customerId, $since]);
        return (string) $stmt->fetchColumn();
    }

    /** Tingkatan untuk nilai belanja; tanpa tingkatan terdefinisi semua pelanggan "Member" (pengali 1). */
    public static function tierFor(array $tiers, string $spend): array
    {
        $tier = ['id' => null, 'name' => 'Member', 'min_spend' => '0', 'multiplier' => '1.00'];
        $next = null;
        foreach ($tiers as $t) {
            if (bccomp($spend, (string) $t['min_spend'], 2) >= 0) {
                $tier = $t;
            } elseif ($next === null) {
                $next = $t;
            }
        }
        return $tier + ['next' => $next, 'to_next' => $next ? bcsub((string) $next['min_spend'], $spend, 0) : null];
    }

    /** Ringkasan untuk POS dan halaman pelanggan. */
    public static function summary(int $companyId, array $customer): array
    {
        $spend = self::spend((int) $customer['id']);
        $tier = self::tierFor(self::tiers($companyId), $spend);
        $cfg = self::config($companyId);
        $balance = (int) $customer['points_balance'];
        return ['enabled' => self::enabled($companyId), 'points' => $balance, 'value' => $balance * $cfg['value'], 'point_value' => $cfg['value'], 'min_redeem' => $cfg['min'],
            'spend' => (int) $spend, 'tier' => $tier['name'], 'multiplier' => (float) $tier['multiplier'],
            'next_tier' => $tier['next']['name'] ?? null, 'to_next' => $tier['to_next'] !== null ? (int) $tier['to_next'] : null];
    }

    // ------------------------------------------------------------------ Buku poin

    private static function post(int $companyId, int $customerId, string $kind, int $points, ?int $saleId, ?int $returnId, ?string $expires, ?string $note, ?int $userId): void
    {
        if ($points === 0) {
            return;
        }
        db()->prepare('INSERT INTO loyalty_ledger (company_id, customer_id, kind, points, sale_id, return_id, expires_on, note, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $customerId, $kind, $points, $saleId, $returnId, $expires, $note !== null ? mb_substr($note, 0, 255) : null, $userId, now()]);
        db()->prepare('UPDATE customers SET points_balance = points_balance + ? WHERE id = ? AND company_id = ?')->execute([$points, $customerId, $companyId]);
    }

    private static function expiryDate(int $companyId): ?string
    {
        $m = self::config($companyId)['expiry'];
        return $m > 0 ? date('Y-m-d', strtotime("+$m months", clock())) : null;
    }

    /**
     * Validasi penukaran poin di checkout (di dalam transaksi; baris pelanggan dikunci).
     * @return int jumlah poin yang dipakai
     */
    public static function pointsFor(int $companyId, int $customerId, string $amount): int
    {
        $cfg = self::config($companyId);
        if (!self::enabled($companyId)) {
            throw new PosError('Program poin tidak aktif.');
        }
        if (bccomp(bcmod($amount, (string) $cfg['value'], 2), '0', 2) !== 0) {
            throw new PosError('Nominal poin harus kelipatan Rp ' . Num::format((string) $cfg['value']) . ' (nilai 1 poin).');
        }
        $points = (int) bcdiv($amount, (string) $cfg['value'], 0);
        $stmt = db()->prepare('SELECT points_balance FROM customers WHERE id = ? AND company_id = ? FOR UPDATE');
        $stmt->execute([$customerId, $companyId]);
        $balance = (int) $stmt->fetchColumn();
        if ($points < $cfg['min']) {
            throw new PosError("Minimal penukaran {$cfg['min']} poin.");
        }
        if ($points > $balance) {
            throw new PosError("Poin pelanggan hanya $balance.");
        }
        return $points;
    }

    /** Catat poin ditukar dan poin didapat dari satu penjualan. @return int poin didapat */
    public static function onSale(int $companyId, array $customer, int $saleId, string $saleNo, string $total, int $redeemed, string $redeemedAmount, ?int $userId): int
    {
        if ($redeemed > 0) {
            self::post($companyId, (int) $customer['id'], 'redeem', -$redeemed, $saleId, null, null, "Ditukar di $saleNo", $userId);
        }
        if (!self::enabled($companyId)) {
            return 0;
        }
        // Poin dari nilai yang dibayar selain poin.
        $base = bcsub($total, $redeemedAmount, 2);
        $tier = self::tierFor(self::tiers($companyId), self::spend((int) $customer['id']));
        $earn = (int) floor((float) bcdiv(bcmul($base, (string) $tier['multiplier'], 4), (string) self::config($companyId)['earn_per'], 4));
        if ($earn > 0) {
            self::post($companyId, (int) $customer['id'], 'earn', $earn, $saleId, null, self::expiryDate($companyId), "$saleNo · {$tier['name']}" . ((float) $tier['multiplier'] > 1 ? " ×{$tier['multiplier']}" : ''), $userId);
        }
        return $earn;
    }

    /** Void: poin didapat dibatalkan dan poin yang ditukar dikembalikan. */
    public static function onVoid(int $companyId, array $sale, int $userId): void
    {
        // Jumlah semua mutasi poin penjualan ini dibalik, sehingga efek bersihnya nol.
        $stmt = db()->prepare('SELECT customer_id, SUM(points) AS net FROM loyalty_ledger WHERE sale_id = ? AND company_id = ? GROUP BY customer_id');
        $stmt->execute([$sale['id'], $companyId]);
        foreach ($stmt->fetchAll() as $r) {
            self::post($companyId, (int) $r['customer_id'], 'reverse', -(int) $r['net'], (int) $sale['id'], null, null, "Void {$sale['sale_no']}", $userId);
        }
    }

    /** Nilai penjualan yang dibayar dengan poin. */
    public static function paidWithPoints(int $saleId): string
    {
        $stmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE sale_id = ? AND method = ?');
        $stmt->execute([$saleId, self::METHOD]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * Pisahkan nilai retur: bagian uang (dikembalikan dengan metode pilihan) dan poin yang dikembalikan
     * (sebanding porsi pembayaran poin). @return array{0:string, 1:int} [uang, poin]
     */
    public static function returnSplit(array $sale, string $value): array
    {
        $paidPoints = self::paidWithPoints((int) $sale['id']);
        if (bccomp($paidPoints, '0', 2) <= 0 || bccomp((string) $sale['total'], '0', 2) <= 0) {
            return [$value, 0];
        }
        $pointsShare = bcdiv(bcmul($value, $paidPoints, 6), (string) $sale['total'], 6);
        $money = Num::round(bcsub($value, $pointsShare, 6), 0);
        $stmt = db()->prepare("SELECT COALESCE(-SUM(CASE WHEN kind = 'redeem' THEN points END), 0) AS used,
                COALESCE(SUM(CASE WHEN kind = 'reverse' AND return_id IS NOT NULL AND points > 0 THEN points END), 0) AS back FROM loyalty_ledger WHERE sale_id = ?");
        $stmt->execute([$sale['id']]);
        $r = $stmt->fetch();
        $back = (int) round((int) $r['used'] * (float) bcdiv($pointsShare, $paidPoints, 6));
        return [$money, max(0, min($back, (int) $r['used'] - (int) $r['back']))];
    }

    /**
     * Retur: poin didapat dikurangi sebanding nilai barang yang diretur (saldo tidak dibuat negatif),
     * dan poin yang dipakai membayar dikembalikan. @return int poin didapat yang dibatalkan
     */
    public static function onReturn(int $companyId, array $sale, int $returnId, string $value, int $pointsBack, int $userId): int
    {
        if (empty($sale['customer_id']) || bccomp((string) $sale['total'], '0', 2) <= 0) {
            return 0;
        }
        $customerId = (int) $sale['customer_id'];
        if ($pointsBack > 0) {
            self::post($companyId, $customerId, 'reverse', $pointsBack, (int) $sale['id'], $returnId, self::expiryDate($companyId), "Poin kembali, retur {$sale['sale_no']}", $userId);
        }
        $stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN kind = 'earn' THEN points END), 0) AS earned,
                COALESCE(-SUM(CASE WHEN kind = 'reverse' AND points < 0 THEN points END), 0) AS taken FROM loyalty_ledger WHERE sale_id = ?");
        $stmt->execute([$sale['id']]);
        $r = $stmt->fetch();
        $earned = (int) $r['earned'];
        if ($earned <= 0) {
            return 0;
        }
        $take = (int) ceil($earned * min(1, (float) bcdiv($value, (string) $sale['total'], 6)));
        $take = min($take, $earned - (int) $r['taken']);
        $stmt = db()->prepare('SELECT points_balance FROM customers WHERE id = ? FOR UPDATE');
        $stmt->execute([$customerId]);
        $take = max(0, min($take, (int) $stmt->fetchColumn()));
        self::post($companyId, $customerId, 'reverse', -$take, (int) $sale['id'], $returnId, null, "Retur {$sale['sale_no']}", $userId);
        return $take;
    }

    public static function adjust(array $user, int $customerId, string $points, string $note): int
    {
        $companyId = (int) $user['company_id'];
        if (!preg_match('/^-?\d{1,7}$/D', trim($points)) || (int) $points === 0) {
            throw new PosError('Isi jumlah poin, misalnya 100 atau -50.');
        }
        if (mb_strlen(trim($note)) < 5) {
            throw new PosError('Tulis alasan penyesuaian (minimal 5 karakter).');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT points_balance FROM customers WHERE id = ? AND company_id = ? FOR UPDATE');
            $stmt->execute([$customerId, $companyId]);
            $bal = $stmt->fetchColumn();
            if ($bal === false) {
                throw new PosError('Pelanggan tidak ditemukan.');
            }
            if ((int) $bal + (int) $points < 0) {
                throw new PosError("Saldo poin hanya $bal.");
            }
            self::post($companyId, $customerId, (int) $points > 0 ? 'bonus' : 'adjust', (int) $points, null, null, (int) $points > 0 ? self::expiryDate($companyId) : null, trim($note), (int) $user['id']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return (int) $bal + (int) $points;
    }

    public static function ledger(int $companyId, int $customerId, int $limit = 50): array
    {
        $stmt = db()->prepare("SELECT l.*, s.sale_no FROM loyalty_ledger l LEFT JOIN sales s ON s.id = l.sale_id WHERE l.company_id = ? AND l.customer_id = ? ORDER BY l.id DESC LIMIT $limit");
        $stmt->execute([$companyId, $customerId]);
        return $stmt->fetchAll();
    }

    /** Anggota dengan poin terbanyak / belanja tertinggi untuk halaman Loyalty. */
    public static function members(int $companyId, string $q = ''): array
    {
        $since = date('Y-m-d H:i:s', clock() - 365 * 86400);
        $where = 'c.company_id = ? AND c.is_active = 1';
        $p = [$since, $companyId];
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR c.code = ? OR c.phone LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($p, $like, strtoupper($q), $like);
        }
        $stmt = db()->prepare("SELECT c.id, c.code, c.name, c.phone, c.birth_date, c.points_balance,
                COALESCE((SELECT SUM(s.total) FROM sales s WHERE s.customer_id = c.id AND s.status = 'completed' AND s.created_at >= ?), 0) AS spend
            FROM customers c WHERE $where ORDER BY c.points_balance DESC, spend DESC LIMIT 100");
        $stmt->execute($p);
        $tiers = self::tiers($companyId);
        return array_map(fn ($r) => $r + ['tier' => self::tierFor($tiers, (string) $r['spend'])['name']], $stmt->fetchAll());
    }

    public static function stats(int $companyId): array
    {
        $stmt = db()->prepare("SELECT COALESCE(SUM(points_balance), 0) AS outstanding, SUM(points_balance > 0) AS holders FROM customers WHERE company_id = ?");
        $stmt->execute([$companyId]);
        $a = $stmt->fetch();
        $stmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN kind IN ('earn', 'bonus') THEN points END), 0) AS issued, COALESCE(-SUM(CASE WHEN kind = 'redeem' THEN points END), 0) AS redeemed,
                COALESCE(-SUM(CASE WHEN kind = 'expire' THEN points END), 0) AS expired FROM loyalty_ledger WHERE company_id = ? AND created_at >= ?");
        $stmt->execute([$companyId, date('Y-m-d', clock() - 30 * 86400)]);
        return $a + $stmt->fetch() + ['liability' => (int) $a['outstanding'] * self::config($companyId)['value']];
    }

    // ------------------------------------------------------------------ Tugas harian (cron)

    /**
     * Poin kedaluwarsa (FIFO): saldo yang melebihi jumlah poin masuk yang masih berlaku dihapus.
     * Penukaran selalu memakai poin terlama lebih dulu, sehingga sisa saldo adalah poin terbaru.
     */
    public static function expire(int $companyId): int
    {
        $today = today();
        $stmt = db()->prepare("SELECT c.id, c.points_balance,
                COALESCE((SELECT SUM(l.points) FROM loyalty_ledger l WHERE l.customer_id = c.id AND l.points > 0 AND (l.expires_on IS NULL OR l.expires_on >= ?)), 0) AS valid
            FROM customers c WHERE c.company_id = ? AND c.points_balance > 0");
        $stmt->execute([$today, $companyId]);
        $n = 0;
        foreach ($stmt->fetchAll() as $c) {
            $over = (int) $c['points_balance'] - (int) $c['valid'];
            if ($over > 0) {
                self::post($companyId, (int) $c['id'], 'expire', -$over, null, null, null, 'Poin kedaluwarsa', null);
                $n += $over;
            }
        }
        return $n;
    }

    /** Voucher ulang tahun untuk pelanggan yang berulang tahun hari ini (sekali per tahun). @return int voucher dibuat */
    public static function birthdays(int $companyId): int
    {
        $cfg = self::config($companyId);
        if (!self::enabled($companyId) || $cfg['bday_value'] <= 0) {
            return 0;
        }
        $md = date('m-d', clock());
        // 29 Februari dirayakan 28 Februari pada tahun bukan kabisat.
        $extra = $md === '02-28' && !checkdate(2, 29, (int) date('Y', clock())) ? " OR DATE_FORMAT(c.birth_date, '%m-%d') = '02-29'" : '';
        $year = date('Y', clock());
        $stmt = db()->prepare("SELECT c.id, c.name, c.email, c.phone FROM customers c WHERE c.company_id = ? AND c.is_active = 1 AND c.birth_date IS NOT NULL
            AND (DATE_FORMAT(c.birth_date, '%m-%d') = ?$extra)
            AND NOT EXISTS (SELECT 1 FROM vouchers v WHERE v.customer_id = c.id AND v.source = 'birthday' AND YEAR(v.created_at) = ?)");
        $stmt->execute([$companyId, $md, $year]);
        $n = 0;
        $stmt2 = db()->prepare('SELECT name FROM companies WHERE id = ?');
        $stmt2->execute([$companyId]);
        $company = (string) $stmt2->fetchColumn();
        foreach ($stmt->fetchAll() as $c) {
            $code = 'HBD' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
            $ends = date('Y-m-d', clock() + ($cfg['bday_days'] - 1) * 86400);
            db()->prepare("INSERT INTO vouchers (company_id, code, description, kind, value, max_discount, min_purchase, starts_on, ends_on, usage_limit, customer_id, source, used_count, is_active, created_at)
                VALUES (?, ?, ?, 'fixed', ?, NULL, ?, ?, ?, 1, ?, 'birthday', 0, 1, ?)")
                ->execute([$companyId, $code, 'Voucher ulang tahun ' . mb_substr($c['name'], 0, 100), $cfg['bday_value'], $cfg['bday_min'], today(), $ends, $c['id'], now()]);
            $n++;
            if (Messaging::wants($companyId, 'birthday') && !empty($c['phone'])) {
                Messaging::send($companyId, (string) $c['phone'], "Selamat ulang tahun, {$c['name']}! $company memberi voucher belanja Rp " . Num::format((string) $cfg['bday_value'])
                    . " dengan kode $code, berlaku sampai " . format_date($ends) . '. Tunjukkan kode ini ke kasir.', 'birthday');
            }
            if ($c['email']) {
                $html = '<p>Selamat ulang tahun, ' . e($c['name']) . '!</p><p>Sebagai hadiah, ' . e($company) . ' memberikan voucher belanja <b>Rp ' . Num::format((string) $cfg['bday_value'])
                    . '</b> dengan kode <b style="font-size:18px">' . $code . '</b>, berlaku sampai ' . e(format_date($ends)) . '. Tunjukkan kode ini ke kasir.</p>';
                Mailer::send($c['email'], "Hadiah ulang tahun dari $company", strip_tags(str_replace('</p>', "\n\n", $html)), $html);
            }
        }
        return $n;
    }

    /** Voucher aktif milik pelanggan (ditampilkan di POS dan halaman pelanggan). */
    public static function vouchersFor(int $companyId, int $customerId): array
    {
        $stmt = db()->prepare("SELECT code, value, ends_on, min_purchase FROM vouchers WHERE company_id = ? AND customer_id = ? AND is_active = 1 AND used_count < COALESCE(usage_limit, 999999)
            AND (ends_on IS NULL OR ends_on >= ?) ORDER BY ends_on");
        $stmt->execute([$companyId, $customerId, today()]);
        return $stmt->fetchAll();
    }
}
