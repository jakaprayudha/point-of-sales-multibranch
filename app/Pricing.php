<?php
declare(strict_types=1);

/**
 * Pricing engine (PRD 5.4, 12.2): harga dasar varian, diskon kelompok pelanggan, dan price list
 * (harga khusus per varian atau diskon persen per kategori) yang dapat dibatasi cabang, kelompok pelanggan,
 * periode, dan minimum kuantitas. Harga terendah yang berlaku dipakai. Voucher memotong total transaksi.
 */
final class Pricing
{
    public const VOUCHER_KINDS = ['percent' => 'Persen', 'amount' => 'Nominal'];

    /**
     * Tingkatan harga untuk satu varian: [{min, price, source}] dengan min dalam satuan dasar (meter/pcs).
     * Harga dalam rupiah bulat, sama dengan perhitungan POS.
     */
    public static function tiers(int $companyId, int $branchId, ?int $groupId, int $variantId, ?int $customerId = null): array
    {
        $stmt = db()->prepare('SELECT v.price, p.category_id, c.parent_id FROM product_variants v JOIN products p ON p.id = v.product_id
            LEFT JOIN product_categories c ON c.id = p.category_id WHERE v.id = ? AND v.company_id = ?');
        $stmt->execute([$variantId, $companyId]);
        $v = $stmt->fetch();
        if (!$v) {
            return [];
        }
        $base = Num::round($v['price'], 0);
        $pct = fn (string $p) => Num::round(bcdiv(bcmul($v['price'], bcsub('100', $p, 2), 6), '100', 6), 0);
        $tiers = [['min' => '0', 'price' => $base, 'source' => 'Harga dasar']];
        if ($groupId) {
            $g = Customers::findGroup($companyId, $groupId);
            if ($g && $g['is_active'] && bccomp($g['discount_pct'], '0', 2) > 0) {
                $tiers[] = ['min' => '0', 'price' => $pct($g['discount_pct']), 'source' => 'Kelompok ' . $g['name']];
            }
        }
        // Harga khusus pelanggan untuk varian ini.
        if ($customerId) {
            $cp = db()->prepare('SELECT price FROM customer_prices WHERE company_id = ? AND customer_id = ? AND variant_id = ?');
            $cp->execute([$companyId, $customerId, $variantId]);
            if (($special = $cp->fetchColumn()) !== false) {
                $tiers[] = ['min' => '0', 'price' => Num::round((string) $special, 0), 'source' => 'Harga khusus pelanggan'];
            }
        }
        $cats = array_values(array_filter([(int) $v['category_id'], (int) $v['parent_id']]));
        $catIn = $cats ? implode(',', array_fill(0, count($cats), '?')) : '0';
        $today = today();
        $stmt = db()->prepare("SELECT i.*, pl.name AS list_name FROM price_list_items i JOIN price_lists pl ON pl.id = i.price_list_id
            WHERE pl.company_id = ? AND pl.is_active = 1
              AND (pl.starts_on IS NULL OR pl.starts_on <= ?) AND (pl.ends_on IS NULL OR pl.ends_on >= ?)
              AND (pl.branch_id IS NULL OR pl.branch_id = ?)
              AND (pl.customer_group_id IS NULL OR pl.customer_group_id = ?)
              AND (i.variant_id = ? OR i.category_id IN ($catIn))");
        $stmt->execute(array_merge([$companyId, $today, $today, $branchId, $groupId ?? 0, $variantId], $cats));
        foreach ($stmt->fetchAll() as $i) {
            $price = $i['price'] !== null ? Num::round($i['price'], 0) : $pct($i['discount_pct']);
            $tiers[] = ['min' => $i['min_qty'], 'price' => $price, 'source' => $i['list_name']];
        }
        usort($tiers, fn ($a, $b) => bccomp($a['min'], $b['min'], 3) ?: bccomp($a['price'], $b['price'], 0));
        return $tiers;
    }

    /** Harga satuan terendah yang berlaku untuk kuantitas dasar $qty. */
    public static function priceFor(array $tiers, string $qty): array
    {
        $best = null;
        foreach ($tiers as $t) {
            if (bccomp($t['min'], $qty, 3) <= 0 && ($best === null || bccomp($t['price'], $best['price'], 0) < 0)) {
                $best = $t;
            }
        }
        return $best ?? ['price' => '0', 'source' => ''];
    }

    // ------------------------------------------------------------------ Price list

    public static function lists(int $companyId): array
    {
        $stmt = db()->prepare('SELECT pl.*, b.name AS branch_name, g.name AS group_name, (SELECT COUNT(*) FROM price_list_items i WHERE i.price_list_id = pl.id) AS items
            FROM price_lists pl LEFT JOIN branches b ON b.id = pl.branch_id LEFT JOIN customer_groups g ON g.id = pl.customer_group_id
            WHERE pl.company_id = ? ORDER BY pl.is_active DESC, pl.id DESC');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function findList(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM price_lists WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        $pl = $stmt->fetch();
        if (!$pl) {
            return null;
        }
        $stmt = db()->prepare('SELECT i.*, v.sku, v.price AS base_price, v.color_name, p.name AS product_name, p.sell_mode, c.name AS category_name
            FROM price_list_items i LEFT JOIN product_variants v ON v.id = i.variant_id LEFT JOIN products p ON p.id = v.product_id
            LEFT JOIN product_categories c ON c.id = i.category_id WHERE i.price_list_id = ? ORDER BY c.name, p.name, v.sku, i.min_qty');
        $stmt->execute([$id]);
        $pl['items'] = $stmt->fetchAll();
        return $pl;
    }

    /**
     * Simpan price list beserta itemnya (item lama diganti).
     * $d: name, branch_id, customer_group_id, starts_on, ends_on, is_active,
     *     items [{target: v{ID}|c{ID}, min_qty, price, discount_pct}]
     */
    public static function saveList(int $companyId, ?int $id, array $d, int $userId): int
    {
        $name = trim((string) ($d['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new PosError('Nama price list wajib diisi, maksimal 120 karakter.');
        }
        $branchId = (int) ($d['branch_id'] ?? 0);
        if ($branchId && !Company::findBranch($companyId, $branchId)) {
            throw new PosError('Cabang tidak ditemukan.');
        }
        $groupId = (int) ($d['customer_group_id'] ?? 0);
        if ($groupId && !Customers::findGroup($companyId, $groupId)) {
            throw new PosError('Kelompok pelanggan tidak ditemukan.');
        }
        $dates = [];
        foreach (['starts_on', 'ends_on'] as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v !== '' && (!($dt = DateTime::createFromFormat('!Y-m-d', $v)) || $dt->format('Y-m-d') !== $v)) {
                throw new PosError('Tanggal periode tidak valid.');
            }
            $dates[$k] = $v ?: null;
        }
        if ($dates['starts_on'] && $dates['ends_on'] && $dates['ends_on'] < $dates['starts_on']) {
            throw new PosError('Tanggal selesai harus setelah tanggal mulai.');
        }
        $items = [];
        foreach (array_values(is_array($d['items'] ?? null) ? $d['items'] : []) as $i => $it) {
            $target = (string) ($it['target'] ?? '');
            $price = trim((string) ($it['price'] ?? ''));
            $disc = trim((string) ($it['discount_pct'] ?? ''));
            if ($target === '' && $price === '' && $disc === '') {
                continue;
            }
            $n = $i + 1;
            if (!preg_match('/^([vc])(\d+)$/D', $target, $m)) {
                throw new PosError("Baris $n: pilih varian atau kategori.");
            }
            $isVariant = $m[1] === 'v';
            $tbl = $isVariant ? 'product_variants' : 'product_categories';
            $s = db()->prepare("SELECT 1 FROM $tbl WHERE id = ? AND company_id = ?");
            $s->execute([(int) $m[2], $companyId]);
            if (!$s->fetchColumn()) {
                throw new PosError("Baris $n: barang atau kategori tidak ditemukan.");
            }
            $min = Num::parse(str_replace(',', '.', (string) ($it['min_qty'] ?? '0')) ?: '0', 3);
            if ($min === null) {
                throw new PosError("Baris $n: minimum kuantitas tidak valid.");
            }
            $p = $price !== '' ? Num::parse(str_replace('.', '', $price), 2) : null;
            $pc = $disc !== '' ? Num::parse(str_replace(',', '.', $disc), 2) : null;
            if ($isVariant ? (($p === null || Num::isZero($p)) && ($pc === null || Num::isZero($pc))) : ($pc === null || Num::isZero($pc))) {
                throw new PosError("Baris $n: " . ($isVariant ? 'isi harga khusus atau diskon %.' : 'isi diskon % untuk kategori.'));
            }
            if ($pc !== null && bccomp($pc, '100', 2) >= 0) {
                throw new PosError("Baris $n: diskon 0–99%.");
            }
            $items[] = [$isVariant ? (int) $m[2] : null, $isVariant ? null : (int) $m[2], $min, $isVariant && $p !== null && !Num::isZero($p) ? $p : null,
                ($isVariant && $p !== null && !Num::isZero($p)) ? null : $pc];
        }
        if (!$items) {
            throw new PosError('Tambahkan minimal satu harga khusus atau diskon kategori.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $vals = [$name, $branchId ?: null, $groupId ?: null, $dates['starts_on'], $dates['ends_on'], !empty($d['is_active']) ? 1 : 0];
            if ($id === null) {
                $pdo->prepare('INSERT INTO price_lists (company_id, name, branch_id, customer_group_id, starts_on, ends_on, is_active, created_by, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$companyId], $vals, [$userId, now(), now()]));
                $id = (int) $pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE price_lists SET name = ?, branch_id = ?, customer_group_id = ?, starts_on = ?, ends_on = ?, is_active = ?, updated_at = ? WHERE id = ? AND company_id = ?')
                    ->execute(array_merge($vals, [now(), $id, $companyId]));
                $pdo->prepare('DELETE FROM price_list_items WHERE price_list_id = ?')->execute([$id]);
            }
            $ins = $pdo->prepare('INSERT INTO price_list_items (price_list_id, variant_id, category_id, min_qty, price, discount_pct) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($items as $it) {
                $ins->execute(array_merge([$id], $it));
            }
            $pdo->commit();
            return $id;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    // ------------------------------------------------------------------ Voucher

    public static function vouchers(int $companyId): array
    {
        $stmt = db()->prepare('SELECT * FROM vouchers WHERE company_id = ? ORDER BY is_active DESC, id DESC');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function saveVoucher(int $companyId, array $d): int
    {
        $code = strtoupper(trim((string) ($d['code'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{2,29}$/D', $code)) {
            throw new PosError('Kode voucher 3–30 karakter: huruf besar, angka, atau tanda hubung.');
        }
        $s = db()->prepare('SELECT 1 FROM vouchers WHERE company_id = ? AND code = ?');
        $s->execute([$companyId, $code]);
        if ($s->fetchColumn()) {
            throw new PosError('Kode voucher sudah dipakai.');
        }
        $kind = (string) ($d['kind'] ?? '');
        if (!isset(self::VOUCHER_KINDS[$kind])) {
            throw new PosError('Pilih jenis potongan.');
        }
        $value = Num::parse(str_replace($kind === 'amount' ? '.' : ',', $kind === 'amount' ? '' : '.', (string) ($d['value'] ?? '')), 2);
        if ($value === null || Num::isZero($value) || ($kind === 'percent' && bccomp($value, '100', 2) > 0)) {
            throw new PosError($kind === 'percent' ? 'Potongan 1–100%.' : 'Isi nominal potongan.');
        }
        $max = trim((string) ($d['max_discount'] ?? '')) !== '' ? Num::parse(str_replace('.', '', (string) $d['max_discount']), 2) : null;
        $min = Num::parse(str_replace('.', '', (string) ($d['min_purchase'] ?? '0')) ?: '0', 2);
        $limit = trim((string) ($d['usage_limit'] ?? ''));
        if ($min === null || ($limit !== '' && !preg_match('/^\d{1,6}$/D', $limit))) {
            throw new PosError('Minimum belanja atau batas pemakaian tidak valid.');
        }
        foreach (['starts_on', 'ends_on'] as $k) {
            $v = trim((string) ($d[$k] ?? ''));
            if ($v !== '' && !DateTime::createFromFormat('!Y-m-d', $v)) {
                throw new PosError('Tanggal periode tidak valid.');
            }
        }
        db()->prepare('INSERT INTO vouchers (company_id, code, description, kind, value, max_discount, min_purchase, starts_on, ends_on, usage_limit, is_active, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)')
            ->execute([$companyId, $code, mb_substr(trim((string) ($d['description'] ?? '')), 0, 160) ?: null, $kind, $value, $max, $min,
                trim((string) ($d['starts_on'] ?? '')) ?: null, trim((string) ($d['ends_on'] ?? '')) ?: null, $limit !== '' ? (int) $limit : null, now()]);
        return (int) db()->lastInsertId();
    }

    /**
     * Potongan voucher untuk subtotal. $lock: kunci baris voucher (saat checkout).
     * @return array{voucher: array, amount: string}
     * @throws PosError bila voucher tidak berlaku
     */
    public static function voucherDiscount(int $companyId, string $code, string $subtotal, bool $lock = false, ?int $customerId = null): array
    {
        $code = strtoupper(trim($code));
        $stmt = db()->prepare('SELECT * FROM vouchers WHERE company_id = ? AND code = ?' . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$companyId, $code]);
        $v = $stmt->fetch();
        $today = today();
        if (!$v || !$v['is_active']) {
            throw new PosError("Voucher $code tidak ditemukan atau nonaktif.");
        }
        if (($v['starts_on'] && $v['starts_on'] > $today) || ($v['ends_on'] && $v['ends_on'] < $today)) {
            throw new PosError("Voucher $code tidak berlaku hari ini.");
        }
        // Voucher khusus pelanggan (mis. ulang tahun) hanya untuk pelanggan itu.
        if (!empty($v['customer_id']) && (int) $v['customer_id'] !== (int) $customerId) {
            throw new PosError("Voucher $code khusus untuk pelanggan tertentu. Pilih pelanggan pemilik voucher terlebih dahulu.");
        }
        if ($v['usage_limit'] !== null && (int) $v['used_count'] >= (int) $v['usage_limit']) {
            throw new PosError("Kuota voucher $code sudah habis.");
        }
        if (bccomp($subtotal, $v['min_purchase'], 2) < 0) {
            throw new PosError("Voucher $code berlaku untuk belanja minimal Rp " . Num::format($v['min_purchase']) . '.');
        }
        $amount = $v['kind'] === 'percent'
            ? Num::round(bcdiv(bcmul($subtotal, $v['value'], 4), '100', 4), 0)
            : $v['value'];
        if ($v['max_discount'] !== null && bccomp($amount, $v['max_discount'], 2) > 0) {
            $amount = $v['max_discount'];
        }
        if (bccomp($amount, $subtotal, 2) > 0) {
            $amount = $subtotal;
        }
        return ['voucher' => $v, 'amount' => bcadd($amount, '0', 2)];
    }

    // ------------------------------------------------------------------ Harga khusus pelanggan

    public static function customerPrices(int $companyId, int $customerId): array
    {
        $stmt = db()->prepare('SELECT cp.id, cp.price, v.sku, v.price AS base_price, v.color_name, p.name, p.sell_mode FROM customer_prices cp JOIN product_variants v ON v.id = cp.variant_id
            JOIN products p ON p.id = v.product_id WHERE cp.company_id = ? AND cp.customer_id = ? ORDER BY p.name, v.color_name');
        $stmt->execute([$companyId, $customerId]);
        return $stmt->fetchAll();
    }

    public static function saveCustomerPrice(array $user, int $customerId, string $sku, string $priceRaw): array
    {
        $companyId = (int) $user['company_id'];
        $stmt = db()->prepare('SELECT v.id, v.price FROM product_variants v WHERE v.company_id = ? AND v.sku = ?');
        $stmt->execute([$companyId, strtoupper(trim($sku))]);
        $v = $stmt->fetch() ?: throw new PosError('SKU tidak ditemukan.');
        $price = Num::parse(str_replace('.', '', trim($priceRaw)), 0);
        if ($price === null || Num::isZero($price)) {
            throw new PosError('Isi harga khusus.');
        }
        if (bccomp($price, (string) $v['price'], 2) >= 0) {
            throw new PosError('Harga khusus harus di bawah harga dasar (Rp ' . Num::format((string) $v['price']) . ').');
        }
        if (!Customers::find($companyId, $customerId)) {
            throw new PosError('Pelanggan tidak ditemukan.');
        }
        db()->prepare('INSERT INTO customer_prices (company_id, customer_id, variant_id, price, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE price = VALUES(price), created_by = VALUES(created_by), created_at = VALUES(created_at)')
            ->execute([$companyId, $customerId, $v['id'], $price, $user['id'], now()]);
        return ['variant_id' => (int) $v['id'], 'price' => $price];
    }
}

