<?php
declare(strict_types=1);

/**
 * Fase 6: E-commerce / omnichannel.
 * - Kunci API per perusahaan (hanya hash SHA-256 yang disimpan) dengan cabang pemenuhan pesanan online.
 * - REST API /api/v1: katalog + harga + stok tersedia, stok per SKU, buat dan cek pesanan.
 * - Pesanan online masuk sebagai Sales Order dengan reservasi roll/stok di cabang pemenuhan, lalu diselesaikan di POS.
 *   Nomor pesanan eksternal (per kanal) membuat pengiriman ulang aman (idempoten).
 * - Impor pesanan marketplace dari CSV untuk kanal tanpa API.
 */
final class Integrations
{
    public const CHANNELS = ['web' => 'Toko online', 'tokopedia' => 'Tokopedia', 'shopee' => 'Shopee', 'tiktok' => 'TikTok Shop', 'lazada' => 'Lazada', 'whatsapp' => 'WhatsApp', 'other' => 'Lainnya'];

    // ================================================================== Kunci API
    /** @return array{id:int, key:string} kunci lengkap hanya ditampilkan sekali */
    public static function createKey(array $user, string $name, int $branchId): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new PosError('Nama kunci wajib diisi, maksimal 80 karakter (misalnya "Website toko").');
        }
        $branch = Company::findBranch((int) $user['company_id'], $branchId);
        if (!$branch || !$branch['is_active'] || Company::kind($branch['type']) !== 'store') {
            throw new PosError('Pilih cabang aktif sebagai lokasi pemenuhan pesanan online.');
        }
        $prefix = bin2hex(random_bytes(4));
        $key = 'jnr_' . $prefix . '_' . bin2hex(random_bytes(20));
        db()->prepare('INSERT INTO api_keys (company_id, name, key_prefix, key_hash, branch_id, can_orders, created_by, created_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?)')
            ->execute([$user['company_id'], $name, $prefix, hash('sha256', $key), $branchId, $user['id'], now()]);
        return ['id' => (int) db()->lastInsertId(), 'key' => $key];
    }

    public static function keys(int $companyId): array
    {
        $stmt = db()->prepare('SELECT k.*, b.name AS branch_name, b.code AS branch_code, u.name AS created_by_name,
                (SELECT COUNT(*) FROM sales_orders o WHERE o.company_id = k.company_id AND o.branch_id = k.branch_id AND o.channel <> \'store\') AS orders
            FROM api_keys k JOIN branches b ON b.id = k.branch_id JOIN users u ON u.id = k.created_by WHERE k.company_id = ? ORDER BY k.revoked_at IS NOT NULL, k.id DESC');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }

    public static function revoke(int $companyId, int $id): void
    {
        db()->prepare('UPDATE api_keys SET revoked_at = ? WHERE id = ? AND company_id = ? AND revoked_at IS NULL')->execute([now(), $id, $companyId]);
    }

    /** Kunci dari header Authorization: Bearer … atau X-Api-Key. */
    public static function authenticate(): ?array
    {
        $raw = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $key = str_starts_with($raw, 'Bearer ') ? trim(substr($raw, 7)) : trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
        if (!preg_match('/^jnr_[a-f0-9]{8}_[a-f0-9]{40}$/D', $key)) {
            return null;
        }
        $stmt = db()->prepare('SELECT k.*, c.is_active AS company_active, b.code AS branch_code, b.is_active AS branch_active FROM api_keys k
            JOIN companies c ON c.id = k.company_id JOIN branches b ON b.id = k.branch_id WHERE k.key_hash = ? AND k.revoked_at IS NULL');
        $stmt->execute([hash('sha256', $key)]);
        $k = $stmt->fetch();
        if (!$k || !$k['company_active'] || !$k['branch_active']) {
            return null;
        }
        db()->prepare('UPDATE api_keys SET last_used_at = ? WHERE id = ?')->execute([now(), $k['id']]);
        return $k;
    }

    // ================================================================== Katalog & stok
    /** Katalog untuk kanal: harga dasar dan stok tersedia (dikurangi reservasi) di cabang pemenuhan. */
    public static function catalog(int $companyId, int $branchId, array $skus = [], ?string $updatedSince = null): array
    {
        $where = 'v.company_id = ? AND v.is_active = 1 AND p.is_active = 1';
        $params = [$branchId, $branchId, $branchId, $companyId];
        if ($skus) {
            $where .= ' AND v.sku IN (' . implode(',', array_fill(0, count($skus), '?')) . ')';
            $params = array_merge($params, $skus);
        }
        if ($updatedSince) {
            $where .= ' AND (v.updated_at >= ? OR p.updated_at >= ?)';
            array_push($params, $updatedSince, $updatedSince);
        }
        $stmt = db()->prepare("SELECT v.sku, v.barcode, v.color_name, v.pattern, v.price, v.updated_at, p.code AS product_code, p.name AS product_name, p.material, p.width_cm,
                p.sell_mode, COALESCE(c.name, '') AS category,
                CASE WHEN p.sell_mode = 'length'
                    THEN (SELECT COALESCE(SUM(r.remaining_length), 0) FROM rolls r WHERE r.variant_id = v.id AND r.branch_id = ? AND r.status IN ('available', 'partial'))
                    ELSE (SELECT COALESCE(SUM(b.qty), 0) FROM inventory_balances b WHERE b.variant_id = v.id AND b.branch_id = ?) END
                  - (SELECT COALESCE(SUM(sr.qty), 0) FROM stock_reservations sr WHERE sr.variant_id = v.id AND sr.branch_id = ?) AS available
            FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN product_categories c ON c.id = p.category_id
            WHERE $where ORDER BY p.name, v.color_name LIMIT 2000");
        $stmt->execute($params);
        return array_map(fn ($r) => [
            'sku' => $r['sku'], 'barcode' => $r['barcode'], 'name' => variant_label($r), 'product_code' => $r['product_code'], 'category' => $r['category'],
            'material' => $r['material'], 'width_cm' => $r['width_cm'] !== null ? (float) $r['width_cm'] : null,
            'unit' => $r['sell_mode'] === 'length' ? 'm' : 'pcs', 'price' => (int) $r['price'],
            'available' => $r['sell_mode'] === 'length' ? round(max(0, (float) $r['available']), 3) : max(0, (int) $r['available']),
            'updated_at' => date('c', strtotime($r['updated_at'])),
        ], $stmt->fetchAll());
    }

    // ================================================================== Pesanan
    /**
     * Buat pesanan kanal online sebagai Sales Order dengan reservasi stok. Idempoten per (kanal, nomor eksternal).
     * $data: channel, external_ref, customer_name, customer_phone, note, lines [{sku, qty}]
     * @return array{order_id:int, order_no:string, duplicate:bool}
     */
    public static function createOrder(array $key, array $data): array
    {
        $companyId = (int) $key['company_id'];
        $channel = strtolower(trim((string) ($data['channel'] ?? 'web')));
        if (!isset(self::CHANNELS[$channel])) {
            throw new PosError('Kanal tidak dikenal. Pilihan: ' . implode(', ', array_keys(self::CHANNELS)) . '.');
        }
        $ref = trim((string) ($data['external_ref'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9._\/#-]{1,60}$/D', $ref)) {
            throw new PosError('external_ref wajib diisi (1–60 karakter: huruf, angka, . _ / # -).');
        }
        if ($existing = self::findOrder($companyId, $channel, $ref)) {
            return ['order_id' => (int) $existing['id'], 'order_no' => $existing['order_no'], 'duplicate' => true];
        }
        $lines = [];
        foreach (array_values(is_array($data['lines'] ?? null) ? $data['lines'] : []) as $i => $l) {
            $sku = trim((string) ($l['sku'] ?? ''));
            $stmt = db()->prepare('SELECT v.id, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.sku = ? AND v.is_active = 1');
            $stmt->execute([$companyId, $sku]);
            $v = $stmt->fetch();
            if (!$v) {
                throw new PosError('Baris ' . ($i + 1) . ": SKU $sku tidak ditemukan atau nonaktif.");
            }
            $lines[] = ['variant_id' => (int) $v['id'], 'uom' => $v['sell_mode'] === 'length' ? 'm' : 'pcs', 'qty' => str_replace(',', '.', (string) ($l['qty'] ?? ''))];
        }
        $user = Auth::profile((int) $key['created_by'], (int) $key['branch_id']) ?? throw new PosError('Pemilik kunci API tidak ditemukan.');
        $branch = Company::findBranch($companyId, (int) $key['branch_id']);
        $result = Sales::createOrder($user, $branch, null, [
            'customer_name' => mb_substr(trim((string) ($data['customer_name'] ?? '')), 0, 120) ?: self::CHANNELS[$channel] . ' ' . $ref,
            'customer_phone' => trim((string) ($data['customer_phone'] ?? '')),
            'due_date' => '', 'dp_amount' => '0',
            'note' => mb_substr(self::CHANNELS[$channel] . ' #' . $ref . (trim((string) ($data['note'] ?? '')) !== '' ? ' · ' . trim((string) $data['note']) : ''), 0, 255),
            'lines' => $lines,
        ]);
        try {
            db()->prepare('UPDATE sales_orders SET channel = ?, external_ref = ? WHERE id = ?')->execute([$channel, $ref, $result['order_id']]);
        } catch (PDOException $ex) {
            // Pengiriman bersamaan dengan nomor yang sama: batalkan pesanan ganda ini dan kembalikan yang sudah ada.
            if ($ex->getCode() === '23000' && ($existing = self::findOrder($companyId, $channel, $ref))) {
                Sales::cancelOrder($user, $branch, null, $result['order_id'], 'Duplikat pesanan kanal ' . $channel, 'cash');
                return ['order_id' => (int) $existing['id'], 'order_no' => $existing['order_no'], 'duplicate' => true];
            }
            throw $ex;
        }
        Audit::log('sales.order_created', $companyId, (int) $user['id'], 'order', (string) $result['order_id'], ['order_no' => $result['order_no'], 'channel' => $channel, 'external_ref' => $ref]);
        return $result + ['duplicate' => false];
    }

    public static function findOrder(int $companyId, string $channel, string $ref): ?array
    {
        $stmt = db()->prepare('SELECT o.*, s.sale_no FROM sales_orders o LEFT JOIN sales s ON s.id = o.sale_id WHERE o.company_id = ? AND o.channel = ? AND o.external_ref = ?');
        $stmt->execute([$companyId, $channel, $ref]);
        return $stmt->fetch() ?: null;
    }

    public static function presentOrder(array $o): array
    {
        $stmt = db()->prepare('SELECT sku, description, uom, qty, unit_price, line_total FROM sales_order_lines WHERE order_id = ? ORDER BY id');
        $stmt->execute([$o['id']]);
        return ['order_no' => $o['order_no'], 'channel' => $o['channel'], 'external_ref' => $o['external_ref'], 'status' => $o['status'],
            'customer_name' => $o['customer_name'], 'subtotal' => (int) $o['subtotal'], 'sale_no' => $o['sale_no'] ?? null, 'created_at' => date('c', strtotime($o['created_at'])),
            'lines' => array_map(fn ($l) => ['sku' => $l['sku'], 'name' => $l['description'], 'unit' => $l['uom'], 'qty' => (float) $l['qty'],
                'price' => (int) $l['unit_price'], 'total' => (int) $l['line_total']], $stmt->fetchAll())];
    }

    /**
     * Impor pesanan marketplace dari CSV: external_ref, channel, customer_name, customer_phone, sku, qty (satu baris per barang).
     * Baris dengan external_ref sama digabung menjadi satu pesanan.
     * @return list<array{ref:string, ok:bool, message:string}>
     */
    public static function importCsv(array $key, string $file): array
    {
        $fh = fopen($file, 'r');
        if (!$fh) {
            throw new PosError('File tidak dapat dibaca.');
        }
        $first = fgets($fh) ?: '';
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), str_getcsv($first, $delim, '"', ''));
        foreach (['external_ref', 'sku', 'qty'] as $req) {
            if (!in_array($req, $header, true)) {
                fclose($fh);
                throw new PosError("Kolom $req tidak ada. Kolom yang dibutuhkan: external_ref, channel, customer_name, customer_phone, sku, qty.");
            }
        }
        $orders = [];
        $n = 0;
        while (($row = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if (++$n > 5000) {
                break;
            }
            if (count(array_filter($row, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $r = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
            $ref = trim($r['external_ref']);
            $ch = strtolower(trim($r['channel'] ?? '')) ?: 'other';
            $k = "$ch|$ref";
            $orders[$k] ??= ['channel' => $ch, 'external_ref' => $ref, 'customer_name' => trim($r['customer_name'] ?? ''), 'customer_phone' => trim($r['customer_phone'] ?? ''), 'lines' => []];
            $orders[$k]['lines'][] = ['sku' => trim($r['sku']), 'qty' => trim($r['qty'])];
        }
        fclose($fh);
        $out = [];
        foreach ($orders as $o) {
            try {
                $res = self::createOrder($key, $o);
                $out[] = ['ref' => $o['channel'] . ' #' . $o['external_ref'], 'ok' => true, 'message' => ($res['duplicate'] ? 'Sudah ada: ' : 'Dibuat: ') . $res['order_no']];
            } catch (PosError $ex) {
                $out[] = ['ref' => $o['channel'] . ' #' . $o['external_ref'], 'ok' => false, 'message' => $ex->getMessage()];
            }
        }
        return $out;
    }
}
