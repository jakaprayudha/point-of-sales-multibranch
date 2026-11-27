<?php
declare(strict_types=1);

/**
 * Promo otomatis yang dihitung server di POS (pratinjau dan checkout memakai mesin yang sama):
 *  - bxgy       : beli X (meter/pcs) dapat Y gratis atau diskon %, untuk produk/kategori tertentu.
 *  - bundle     : paket dua komponen (mis. kain ≥ 3 m + 1 pcs aksesoris) diskon % atau potongan Rp per paket.
 *  - happy_hour : diskon % pada jam dan hari tertentu, per cabang.
 * Satu baris belanja hanya mendapat satu promo (paket diproses lebih dulu, lalu beli X dapat Y, lalu happy hour).
 * Promo tidak berlaku untuk transaksi offline (dihitung ulang di server tidak mungkin sama).
 */
final class Promotions
{
    public const KINDS = ['bundle' => 'Paket (kain + aksesoris)', 'bxgy' => 'Beli X dapat Y', 'happy_hour' => 'Happy hour'];
    public const DAYS = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
    private const ORDER = ['bundle' => 0, 'bxgy' => 1, 'happy_hour' => 2];

    public static function all(int $companyId): array
    {
        $stmt = db()->prepare("SELECT p.*, b.name AS branch_name, (SELECT COUNT(*) FROM sale_promotions sp WHERE sp.promotion_id = p.id) AS used,
                (SELECT COALESCE(SUM(sp.amount), 0) FROM sale_promotions sp WHERE sp.promotion_id = p.id) AS given
            FROM promotions p LEFT JOIN branches b ON b.id = p.branch_id WHERE p.company_id = ? ORDER BY p.is_active DESC, p.id DESC");
        $stmt->execute([$companyId]);
        return array_map(fn ($p) => ['rules' => json_decode($p['rules'], true) ?: []] + $p, $stmt->fetchAll());
    }

    /** Ringkasan aturan untuk tampilan. */
    public static function describe(array $p, array $categories): string
    {
        $r = $p['rules'];
        $t = fn (array $x) => ($x['product_code'] ?? '') !== '' ? $x['product_code'] : (($x['category_id'] ?? 0) ? ($categories[$x['category_id']] ?? 'kategori') : 'semua barang');
        $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        return match ($p['kind']) {
            'bxgy' => 'Beli ' . $q($r['buy']) . ' ' . $t($r['target']) . ', ' . $q($r['get']) . ' berikutnya ' . ((float) $r['pct'] >= 100 ? 'gratis' : 'diskon ' . $q($r['pct']) . '%'),
            'bundle' => $q($r['a']['qty']) . ' ' . $t($r['a']) . ' + ' . $q($r['b']['qty']) . ' ' . $t($r['b']) . ': ' . ((float) ($r['pct'] ?? 0) > 0 ? 'diskon ' . $q($r['pct']) . '%' : 'potongan Rp ' . Num::format((string) $r['amount'])) . ' per paket',
            'happy_hour' => 'Diskon ' . $q($r['pct']) . '% ' . $t($r['target']),
            default => '',
        };
    }

    /** Validasi dan simpan dari form admin. */
    public static function save(array $user, ?int $id, array $in): int
    {
        $companyId = (int) $user['company_id'];
        $name = trim((string) ($in['name'] ?? ''));
        $kind = (string) ($in['kind'] ?? '');
        if ($name === '' || mb_strlen($name) > 80) {
            throw new PosError('Nama promo 1–80 karakter.');
        }
        if (!isset(self::KINDS[$kind])) {
            throw new PosError('Pilih jenis promo.');
        }
        $target = function (string $prefix) use ($in, $companyId): array {
            $code = strtoupper(trim((string) ($in[$prefix . 'product_code'] ?? '')));
            $cat = (int) ($in[$prefix . 'category_id'] ?? 0);
            if ($code !== '') {
                $s = db()->prepare('SELECT id FROM products WHERE company_id = ? AND code = ?');
                $s->execute([$companyId, $code]);
                $pid = (int) $s->fetchColumn() ?: throw new PosError("Kode produk $code tidak ditemukan.");
                return ['product_id' => $pid, 'product_code' => $code, 'category_id' => 0];
            }
            if ($cat && !isset(Catalog::categoryOptions($companyId, false)[$cat])) {
                throw new PosError('Kategori tidak ditemukan.');
            }
            return ['product_id' => 0, 'product_code' => '', 'category_id' => $cat];
        };
        $num = function (string $k, string $label, string $min, string $max, int $dec = 3) use ($in): string {
            $v = Num::parse(trim((string) ($in[$k] ?? '')), $dec);
            if ($v === null || bccomp($v, $min, 3) < 0 || bccomp($v, $max, 3) > 0) {
                throw new PosError("$label harus $min–$max.");
            }
            return $v;
        };
        $rules = match ($kind) {
            'bxgy' => ['target' => $target(''), 'buy' => $num('buy', 'Jumlah beli (X)', '0.001', '9999'), 'get' => $num('get', 'Jumlah dapat (Y)', '0.001', '9999'),
                'pct' => $num('pct', 'Diskon Y (%)', '1', '100', 2)],
            'bundle' => (function () use ($target, $num, $in) {
                $r = ['a' => $target('') + ['qty' => $num('buy', 'Jumlah komponen 1', '0.001', '9999')],
                    'b' => $target('b_') + ['qty' => $num('get', 'Jumlah komponen 2', '0.001', '9999')]];
                $pct = trim((string) ($in['pct'] ?? ''));
                $amt = str_replace('.', '', trim((string) ($in['amount'] ?? '')));
                if ($pct !== '' && $pct !== '0') {
                    $r['pct'] = $num('pct', 'Diskon paket (%)', '1', '100', 2);
                } elseif (preg_match('/^\d{1,9}$/D', $amt) && (int) $amt > 0) {
                    $r['amount'] = $amt;
                } else {
                    throw new PosError('Isi diskon paket (%) atau potongan per paket (Rp).');
                }
                return $r;
            })(),
            'happy_hour' => ['target' => $target(''), 'pct' => $num('pct', 'Diskon (%)', '1', '90', 2)],
        };
        $branchId = (int) ($in['branch_id'] ?? 0) ?: null;
        if ($branchId) {
            $s = db()->prepare("SELECT 1 FROM branches WHERE id = ? AND company_id = ? AND type = 'branch'");
            $s->execute([$branchId, $companyId]);
            if (!$s->fetchColumn()) {
                throw new PosError('Cabang tidak ditemukan.');
            }
        }
        $days = array_values(array_intersect(array_map('intval', (array) ($in['days'] ?? [])), array_keys(self::DAYS)));
        $tf = trim((string) ($in['time_from'] ?? ''));
        $tt = trim((string) ($in['time_to'] ?? ''));
        foreach ([$tf, $tt] as $t) {
            if ($t !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $t)) {
                throw new PosError('Jam harus format JJ:MM.');
            }
        }
        if ($kind === 'happy_hour' && ($tf === '' || $tt === '' || $tf >= $tt)) {
            throw new PosError('Happy hour memerlukan jam mulai dan jam selesai (selesai setelah mulai).');
        }
        if (($tf === '') !== ($tt === '')) {
            throw new PosError('Isi jam mulai dan jam selesai, atau kosongkan keduanya.');
        }
        $from = trim((string) ($in['starts_on'] ?? '')) ?: null;
        $to = trim((string) ($in['ends_on'] ?? '')) ?: null;
        foreach ([$from, $to] as $d) {
            if ($d !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d)) {
                throw new PosError('Tanggal tidak valid.');
            }
        }
        if ($from && $to && $from > $to) {
            throw new PosError('Tanggal selesai harus setelah tanggal mulai.');
        }
        $vals = [$name, $kind, json_encode($rules), $branchId, $days ? implode(',', $days) : null, $tf ?: null, $tt ?: null, $from, $to, ($in['is_active'] ?? '1') === '1' ? 1 : 0];
        if ($id) {
            db()->prepare('UPDATE promotions SET name = ?, kind = ?, rules = ?, branch_id = ?, days = ?, time_from = ?, time_to = ?, starts_on = ?, ends_on = ?, is_active = ?, updated_at = ?
                WHERE id = ? AND company_id = ?')->execute(array_merge($vals, [now(), $id, $companyId]));
            return $id;
        }
        db()->prepare('INSERT INTO promotions (name, kind, rules, branch_id, days, time_from, time_to, starts_on, ends_on, is_active, company_id, created_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge($vals, [$companyId, $user['id'], now(), now()]));
        return (int) db()->lastInsertId();
    }

    /** Promo yang berlaku di cabang pada waktu tertentu (tanggal, hari, jam). */
    public static function active(int $companyId, int $branchId, ?int $at = null): array
    {
        $at ??= clock();
        $date = date('Y-m-d', $at);
        $time = date('H:i:s', $at);
        $dow = (int) date('N', $at);
        $stmt = db()->prepare('SELECT * FROM promotions WHERE company_id = ? AND is_active = 1 AND (branch_id IS NULL OR branch_id = ?)
            AND (starts_on IS NULL OR starts_on <= ?) AND (ends_on IS NULL OR ends_on >= ?) ORDER BY id');
        $stmt->execute([$companyId, $branchId, $date, $date]);
        $out = [];
        foreach ($stmt->fetchAll() as $p) {
            if ($p['days'] !== null && !in_array($dow, array_map('intval', explode(',', $p['days'])), true)) {
                continue;
            }
            if ($p['time_from'] !== null && ($time < $p['time_from'] || $time >= $p['time_to'])) {
                continue;
            }
            $out[] = ['rules' => json_decode($p['rules'], true) ?: []] + $p;
        }
        usort($out, fn ($a, $b) => [self::ORDER[$a['kind']] ?? 9, $a['id']] <=> [self::ORDER[$b['kind']] ?? 9, $b['id']]);
        return $out;
    }

    private static function matches(array $target, array $line): bool
    {
        if (!empty($target['product_id'])) {
            return (int) $target['product_id'] === (int) $line['product_id'];
        }
        if (!empty($target['category_id'])) {
            return in_array((int) $target['category_id'], [(int) $line['category_id'], (int) $line['category_parent']], true);
        }
        return true;
    }

    /**
     * Hitung promo untuk baris belanja.
     * $lines: list of [product_id, category_id, category_parent, base (meter/pcs), total (Rp)].
     * @return array{total:string, applied:list<array{id:int, name:string, amount:string}>, lines:array<int,int>} lines = indeks baris => id promo
     */
    public static function apply(int $companyId, int $branchId, array $lines, ?int $at = null): array
    {
        $claimed = [];
        $applied = [];
        $unit = fn (array $l) => bccomp((string) $l['base'], '0', 3) > 0 ? bcdiv((string) $l['total'], (string) $l['base'], 6) : '0';
        foreach (self::active($companyId, $branchId, $at) as $p) {
            $r = $p['rules'];
            $amount = '0';
            $use = [];
            if ($p['kind'] === 'bxgy') {
                $pool = [];
                foreach ($lines as $i => $l) {
                    if (!isset($claimed[$i]) && self::matches($r['target'], $l)) {
                        $pool[$i] = $l;
                    }
                }
                $units = array_reduce($pool, fn ($c, $l) => bcadd($c, (string) $l['base'], 3), '0');
                $sets = (int) floor((float) bcdiv($units, bcadd($r['buy'], $r['get'], 3), 6));
                if ($sets > 0) {
                    // Unit yang didiskon diambil dari harga termurah.
                    uasort($pool, fn ($a, $b) => bccomp($unit($a), $unit($b), 6));
                    $free = bcmul((string) $sets, $r['get'], 3);
                    foreach ($pool as $i => $l) {
                        if (bccomp($free, '0', 3) <= 0) {
                            break;
                        }
                        $take = bccomp((string) $l['base'], $free, 3) < 0 ? (string) $l['base'] : $free;
                        $amount = bcadd($amount, bcdiv(bcmul(bcmul($take, $unit($l), 6), (string) $r['pct'], 6), '100', 6), 6);
                        $free = bcsub($free, $take, 3);
                    }
                    $use = array_keys($pool);
                }
            } elseif ($p['kind'] === 'bundle') {
                $parts = ['a' => [], 'b' => []];
                foreach ($lines as $i => $l) {
                    if (isset($claimed[$i])) {
                        continue;
                    }
                    if (self::matches($r['a'], $l)) {
                        $parts['a'][$i] = $l;
                    } elseif (self::matches($r['b'], $l)) {
                        $parts['b'][$i] = $l;
                    }
                }
                $sum = fn (array $ls, string $k) => array_reduce($ls, fn ($c, $l) => bcadd($c, (string) $l[$k], 6), '0');
                $sets = PHP_INT_MAX;
                foreach (['a', 'b'] as $k) {
                    $sets = min($sets, (int) floor((float) bcdiv($sum($parts[$k], 'base'), (string) $r[$k]['qty'], 6)));
                }
                if ($sets > 0 && $sets < PHP_INT_MAX) {
                    if (!empty($r['pct'])) {
                        // Nilai paket = jumlah komponen × harga rata-rata komponen.
                        $value = '0';
                        foreach (['a', 'b'] as $k) {
                            $avg = bcdiv($sum($parts[$k], 'total'), $sum($parts[$k], 'base'), 6);
                            $value = bcadd($value, bcmul(bcmul((string) $sets, (string) $r[$k]['qty'], 6), $avg, 6), 6);
                        }
                        $amount = bcdiv(bcmul($value, (string) $r['pct'], 6), '100', 6);
                    } else {
                        $amount = bcmul((string) $sets, (string) $r['amount'], 2);
                    }
                    $use = array_merge(array_keys($parts['a']), array_keys($parts['b']));
                }
            } elseif ($p['kind'] === 'happy_hour') {
                foreach ($lines as $i => $l) {
                    if (!isset($claimed[$i]) && self::matches($r['target'], $l)) {
                        $amount = bcadd($amount, bcdiv(bcmul((string) $l['total'], (string) $r['pct'], 6), '100', 6), 6);
                        $use[] = $i;
                    }
                }
            }
            $amount = Num::round($amount, 0);
            if (bccomp($amount, '0', 2) > 0) {
                foreach ($use as $i) {
                    $claimed[$i] = (int) $p['id'];
                }
                $applied[] = ['id' => (int) $p['id'], 'name' => $p['name'], 'amount' => $amount];
            }
        }
        $total = array_reduce($applied, fn ($c, $a) => bcadd($c, $a['amount'], 2), '0');
        $subtotal = array_reduce($lines, fn ($c, $l) => bcadd($c, (string) $l['total'], 2), '0');
        if (bccomp($total, $subtotal, 2) > 0) {
            $total = $subtotal;
        }
        return ['total' => bcadd($total, '0', 2), 'applied' => $applied, 'lines' => $claimed];
    }

    /** Laporan singkat pemakaian promo. */
    public static function usage(int $companyId, string $from, string $to): array
    {
        $stmt = db()->prepare("SELECT sp.promotion_id, sp.name, COUNT(*) AS trx, SUM(sp.amount) AS amount FROM sale_promotions sp JOIN sales s ON s.id = sp.sale_id
            WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? GROUP BY sp.promotion_id, sp.name ORDER BY amount DESC");
        $stmt->execute([$companyId, $from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00']);
        return $stmt->fetchAll();
    }
}
