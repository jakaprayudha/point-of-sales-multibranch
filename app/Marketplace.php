<?php
declare(strict_types=1);

/**
 * Integrasi langsung marketplace lewat API resmi:
 *   shopee  Shopee Open Platform v2 (tanda tangan HMAC-SHA256 partner_key atas partner_id+path+timestamp+access_token+shop_id)
 *   tiktok  TikTok Shop Partner API 202309, juga untuk toko Tokopedia (HMAC-SHA256 app_secret atas
 *           app_secret + path + parameter terurut + body + app_secret)
 *
 * Alur per koneksi (cron atau tombol "Sinkron sekarang"):
 *   1. Pemetaan: SKU penjual di marketplace dicocokkan dengan SKU varian di Joinner (sama persis, huruf besar).
 *   2. Pesanan: pesanan siap dikirim (READY_TO_SHIP / AWAITING_SHIPMENT) sejak kursor terakhir dibuat sebagai
 *      Sales Order kanal marketplace dengan cadangan stok (idempoten per nomor pesanan); pesanan yang dibatalkan
 *      di marketplace ikut dibatalkan bila belum diproses.
 *   3. Stok: stok bebas cabang sumber (dikurangi cadangan) dikirim untuk SKU terpetakan yang nilainya berubah.
 *      Kain dikirim dalam meter utuh (dibulatkan ke bawah).
 */
final class Marketplace
{
    public const DRIVERS = ['shopee' => 'Shopee', 'tiktok' => 'TikTok Shop / Tokopedia'];
    public const HOSTS = ['shopee' => 'https://partner.shopeemobile.com', 'tiktok' => 'https://open-api.tiktokglobalshop.com'];
    public const CREDENTIAL_FIELDS = [
        'shopee' => ['partner_id' => 'Partner ID', 'partner_key' => 'Partner key', 'access_token' => 'Access token'],
        'tiktok' => ['app_key' => 'App key', 'app_secret' => 'App secret', 'access_token' => 'Access token', 'shop_cipher' => 'Shop cipher', 'warehouse_id' => 'Warehouse ID (opsional)'],
    ];

    // ------------------------------------------------------------------ Kredensial

    private static function key(): string
    {
        return hash('sha256', 'marketplace|' . (string) config('app_key'), true);
    }

    public static function encrypt(array $cred): string
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt(json_encode($cred), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $stored): array
    {
        $raw = base64_decode($stored, true);
        $pt = $raw !== false && strlen($raw) > 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16)) : false;
        return $pt === false ? [] : (json_decode($pt, true) ?: []);
    }

    // ------------------------------------------------------------------ Koneksi

    public static function connections(int $companyId): array
    {
        $s = db()->prepare('SELECT c.*, b.name AS branch_name FROM marketplace_connections c JOIN branches b ON b.id = c.branch_id WHERE c.company_id = ? ORDER BY c.id');
        try {
            $s->execute([$companyId]);
        } catch (PDOException) {
            return [];
        }
        return $s->fetchAll();
    }

    public static function find(int $companyId, int $id): ?array
    {
        $s = db()->prepare('SELECT * FROM marketplace_connections WHERE id = ? AND company_id = ?');
        $s->execute([$id, $companyId]);
        return $s->fetch() ?: null;
    }

    public static function save(array $user, array $in): int
    {
        $companyId = (int) $user['company_id'];
        $driver = (string) ($in['driver'] ?? '');
        if (!isset(self::DRIVERS[$driver])) {
            throw new PosError('Pilih marketplace.');
        }
        $channel = $driver === 'shopee' ? 'shopee' : (($in['channel'] ?? '') === 'tokopedia' ? 'tokopedia' : 'tiktok');
        $branch = Company::findBranch($companyId, (int) ($in['branch_id'] ?? 0));
        if (!$branch || !$branch['is_active']) {
            throw new PosError('Pilih lokasi sumber stok.');
        }
        $shop = trim((string) ($in['shop_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,60}$/D', $shop)) {
            throw new PosError('Shop ID tidak valid.');
        }
        $cred = [];
        foreach (self::CREDENTIAL_FIELDS[$driver] as $k => $label) {
            $v = trim((string) ($in[$driver . '_' . $k] ?? $in[$k] ?? ''));
            if ($v === '' && $k !== 'warehouse_id') {
                throw new PosError("$label wajib diisi.");
            }
            $cred[$k] = mb_substr($v, 0, 500);
        }
        $base = trim((string) ($in['base_url'] ?? ''));
        if ($base !== '' && !preg_match('#^https?://[A-Za-z0-9.:-]+(/[A-Za-z0-9._/-]*)?$#D', $base)) {
            throw new PosError('Alamat API tidak valid.');
        }
        db()->prepare('INSERT INTO marketplace_connections (company_id, driver, channel, label, branch_id, shop_id, credentials, base_url, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $driver, $channel, mb_substr(trim((string) ($in['label'] ?? '')) ?: Integrations::CHANNELS[$channel], 0, 80), $branch['id'], $shop,
                self::encrypt($cred), rtrim($base, '/') ?: null, $user['id'], now()]);
        return (int) db()->lastInsertId();
    }

    private static function log(int $connId, string $kind, string $message): void
    {
        db()->prepare('INSERT INTO marketplace_log (connection_id, kind, message, created_at) VALUES (?, ?, ?, ?)')->execute([$connId, $kind, mb_substr($message, 0, 255), now()]);
    }

    public static function logs(int $connId, int $limit = 10): array
    {
        $s = db()->prepare("SELECT * FROM marketplace_log WHERE connection_id = ? ORDER BY id DESC LIMIT $limit");
        $s->execute([$connId]);
        return $s->fetchAll();
    }

    // ------------------------------------------------------------------ HTTP + tanda tangan

    /** Tanda tangan Shopee v2. */
    public static function shopeeSign(string $partnerKey, string $partnerId, string $path, int $ts, string $token, string $shopId): string
    {
        return hash_hmac('sha256', $partnerId . $path . $ts . $token . $shopId, $partnerKey);
    }

    /** Tanda tangan TikTok Shop 202309: parameter tanpa sign/access_token diurutkan, path di depan, body di belakang. */
    public static function tiktokSign(string $secret, string $path, array $query, string $body): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query);
        $s = $path;
        foreach ($query as $k => $v) {
            $s .= $k . $v;
        }
        return hash_hmac('sha256', $secret . $s . $body . $secret, $secret);
    }

    /** @var callable|null pengganti HTTP untuk uji unit */
    public static $transport = null;

    private static function request(array $conn, string $method, string $path, array $query, ?array $body): array
    {
        $cred = self::decrypt($conn['credentials']);
        $ts = clock();
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_SLASHES);
        $headers = ['Content-Type: application/json'];
        if ($conn['driver'] === 'shopee') {
            $query += ['partner_id' => $cred['partner_id'] ?? '', 'timestamp' => $ts, 'access_token' => $cred['access_token'] ?? '', 'shop_id' => $conn['shop_id']];
            $query['sign'] = self::shopeeSign((string) ($cred['partner_key'] ?? ''), (string) ($cred['partner_id'] ?? ''), $path, $ts, (string) ($cred['access_token'] ?? ''), (string) $conn['shop_id']);
        } else {
            $query += ['app_key' => $cred['app_key'] ?? '', 'timestamp' => $ts, 'shop_cipher' => $cred['shop_cipher'] ?? ''];
            $query['sign'] = self::tiktokSign((string) ($cred['app_secret'] ?? ''), $path, $query, $json);
            $headers[] = 'x-tts-access-token: ' . ($cred['access_token'] ?? '');
        }
        $url = ($conn['base_url'] ?: self::HOSTS[$conn['driver']]) . $path . '?' . http_build_query($query);
        if (self::$transport) {
            [$code, $resp] = (self::$transport)($method, $url, $headers, $json);
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            }
            $resp = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($code === 0) {
                throw new PosError('Tidak dapat terhubung ke ' . self::DRIVERS[$conn['driver']] . ': ' . $err);
            }
        }
        $d = json_decode((string) $resp, true);
        if (!is_array($d)) {
            throw new PosError(self::DRIVERS[$conn['driver']] . " menjawab HTTP $code tanpa JSON.");
        }
        $error = $conn['driver'] === 'shopee' ? (string) ($d['error'] ?? '') : ((int) ($d['code'] ?? 0) !== 0 ? (string) ($d['code'] ?? '') : '');
        if ($error !== '' || $code >= 400) {
            throw new PosError(self::DRIVERS[$conn['driver']] . ' menolak: ' . ($d['message'] ?? $d['msg'] ?? $error ?: "HTTP $code"));
        }
        return $conn['driver'] === 'shopee' ? ($d['response'] ?? []) : ($d['data'] ?? []);
    }

    // ------------------------------------------------------------------ Pemetaan SKU

    /** Ambil semua produk aktif di marketplace dan petakan SKU penjual ke varian. Mengembalikan jumlah yang terpetakan. */
    public static function mapItems(array $conn): int
    {
        $found = []; // sku => [item_id, model_id]
        if ($conn['driver'] === 'shopee') {
            $offset = 0;
            for ($page = 0; $page < 100; $page++) {
                $r = self::request($conn, 'GET', '/api/v2/product/get_item_list', ['offset' => $offset, 'page_size' => 100, 'item_status' => 'NORMAL'], null);
                $ids = array_map(fn ($i) => (string) $i['item_id'], $r['item'] ?? []);
                if ($ids) {
                    $base = self::request($conn, 'GET', '/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $ids)], null);
                    foreach ($base['item_list'] ?? [] as $it) {
                        if (!empty($it['has_model'])) {
                            $m = self::request($conn, 'GET', '/api/v2/product/get_model_list', ['item_id' => $it['item_id']], null);
                            foreach ($m['model'] ?? [] as $mo) {
                                if (($mo['model_sku'] ?? '') !== '') {
                                    $found[strtoupper(trim($mo['model_sku']))] = [(string) $it['item_id'], (string) $mo['model_id']];
                                }
                            }
                        } elseif (($it['item_sku'] ?? '') !== '') {
                            $found[strtoupper(trim($it['item_sku']))] = [(string) $it['item_id'], null];
                        }
                    }
                }
                if (empty($r['has_next_page'])) {
                    break;
                }
                $offset = (int) ($r['next_offset'] ?? $offset + 100);
            }
        } else {
            $token = '';
            for ($page = 0; $page < 100; $page++) {
                $r = self::request($conn, 'POST', '/product/202309/products/search', ['page_size' => 100] + ($token !== '' ? ['page_token' => $token] : []), ['status' => 'ACTIVATE']);
                foreach ($r['products'] ?? [] as $p) {
                    foreach ($p['skus'] ?? [] as $sku) {
                        if (($sku['seller_sku'] ?? '') !== '') {
                            $found[strtoupper(trim($sku['seller_sku']))] = [(string) $p['id'], (string) $sku['id']];
                        }
                    }
                }
                $token = (string) ($r['next_page_token'] ?? '');
                if ($token === '') {
                    break;
                }
            }
        }
        $variants = [];
        if ($found) {
            $s = db()->prepare(sprintf("SELECT v.sku, v.id FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.is_active = 1 AND p.sell_mode <> 'service' AND v.sku IN (%s)",
                implode(',', array_fill(0, count($found), '?'))));
            $s->execute(array_merge([$conn['company_id']], array_keys($found)));
            $variants = $s->fetchAll(PDO::FETCH_KEY_PAIR);
        }
        $pdo = db();
        $keep = [];
        $up = $pdo->prepare('INSERT INTO marketplace_items (connection_id, sku, variant_id, item_id, model_id) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE variant_id = VALUES(variant_id), item_id = VALUES(item_id), model_id = VALUES(model_id)');
        foreach ($found as $sku => [$item, $model]) {
            $up->execute([$conn['id'], $sku, $variants[$sku] ?? null, $item, $model]);
            $keep[] = $sku;
        }
        if ($keep) {
            $pdo->prepare(sprintf('DELETE FROM marketplace_items WHERE connection_id = ? AND sku NOT IN (%s)', implode(',', array_fill(0, count($keep), '?'))))->execute(array_merge([$conn['id']], $keep));
        } else {
            $pdo->prepare('DELETE FROM marketplace_items WHERE connection_id = ?')->execute([$conn['id']]);
        }
        $mapped = count(array_intersect_key($found, $variants));
        $pdo->prepare('UPDATE marketplace_connections SET mapped_count = ? WHERE id = ?')->execute([$mapped, $conn['id']]);
        self::log((int) $conn['id'], 'map', count($found) . " SKU di marketplace, $mapped cocok dengan Joinner.");
        return $mapped;
    }

    // ------------------------------------------------------------------ Stok

    /** Kirim stok bebas yang berubah. Mengembalikan jumlah SKU yang diperbarui. */
    public static function pushStock(array $conn): int
    {
        $s = db()->prepare("SELECT i.*, p.sell_mode FROM marketplace_items i JOIN product_variants v ON v.id = i.variant_id JOIN products p ON p.id = v.product_id WHERE i.connection_id = ?");
        $s->execute([$conn['id']]);
        $cred = self::decrypt($conn['credentials']);
        $n = 0;
        foreach ($s->fetchAll() as $it) {
            $qty = (int) floor(Portal::available((int) $conn['branch_id'], ['id' => $it['variant_id'], 'sell_mode' => $it['sell_mode']]) + 1e-9);
            if ($it['pushed_qty'] !== null && (int) $it['pushed_qty'] === $qty) {
                continue;
            }
            if ($conn['driver'] === 'shopee') {
                self::request($conn, 'POST', '/api/v2/product/update_stock', [], ['item_id' => (int) $it['item_id'],
                    'stock_list' => [['model_id' => (int) ($it['model_id'] ?? 0), 'seller_stock' => [['stock' => $qty]]]]]);
            } else {
                $inv = ['quantity' => $qty] + (($cred['warehouse_id'] ?? '') !== '' ? ['warehouse_id' => $cred['warehouse_id']] : []);
                self::request($conn, 'POST', '/product/202309/products/' . rawurlencode($it['item_id']) . '/inventory/update', [], ['skus' => [['id' => $it['model_id'], 'inventory' => [$inv]]]]);
            }
            db()->prepare('UPDATE marketplace_items SET pushed_qty = ?, pushed_at = ? WHERE connection_id = ? AND sku = ?')->execute([$qty, now(), $conn['id'], $it['sku']]);
            $n++;
        }
        if ($n) {
            self::log((int) $conn['id'], 'stock', "$n SKU diperbarui stoknya.");
        }
        return $n;
    }

    // ------------------------------------------------------------------ Pesanan

    /** Pesanan yang diperbarui sejak kursor: [ref, status ('ready'|'cancelled'|lainnya), buyer, phone, lines [[sku, qty]], update_time]. */
    private static function fetchOrders(array $conn, int $from, int $to): array
    {
        $out = [];
        if ($conn['driver'] === 'shopee') {
            foreach (['READY_TO_SHIP', 'CANCELLED'] as $status) {
                $cursor = '';
                for ($page = 0; $page < 50; $page++) {
                    $r = self::request($conn, 'GET', '/api/v2/order/get_order_list', ['time_range_field' => 'update_time', 'time_from' => $from, 'time_to' => $to,
                        'page_size' => 50, 'order_status' => $status] + ($cursor !== '' ? ['cursor' => $cursor] : []), null);
                    $sns = array_map(fn ($o) => (string) $o['order_sn'], $r['order_list'] ?? []);
                    if ($sns) {
                        $d = self::request($conn, 'GET', '/api/v2/order/get_order_detail', ['order_sn_list' => implode(',', $sns), 'response_optional_fields' => 'item_list,buyer_username,recipient_address,update_time'], null);
                        foreach ($d['order_list'] ?? [] as $o) {
                            $lines = [];
                            foreach ($o['item_list'] ?? [] as $l) {
                                $sku = strtoupper(trim((string) (($l['model_sku'] ?? '') !== '' ? $l['model_sku'] : ($l['item_sku'] ?? ''))));
                                $lines[$sku] = ($lines[$sku] ?? 0) + (int) ($l['model_quantity_purchased'] ?? 0);
                            }
                            $out[] = ['ref' => (string) $o['order_sn'], 'status' => $o['order_status'] === 'CANCELLED' ? 'cancelled' : ($o['order_status'] === 'READY_TO_SHIP' ? 'ready' : 'other'),
                                'buyer' => (string) ($o['recipient_address']['name'] ?? $o['buyer_username'] ?? ''), 'phone' => (string) ($o['recipient_address']['phone'] ?? ''),
                                'lines' => $lines, 'updated' => (int) ($o['update_time'] ?? $to)];
                        }
                    }
                    if (empty($r['more'])) {
                        break;
                    }
                    $cursor = (string) ($r['next_cursor'] ?? '');
                }
            }
        } else {
            $token = '';
            for ($page = 0; $page < 50; $page++) {
                $r = self::request($conn, 'POST', '/order/202309/orders/search', ['page_size' => 50] + ($token !== '' ? ['page_token' => $token] : []),
                    ['update_time_ge' => $from, 'update_time_lt' => $to]);
                foreach ($r['orders'] ?? [] as $o) {
                    $lines = [];
                    foreach ($o['line_items'] ?? [] as $l) {
                        // TikTok Shop: satu baris per unit.
                        $sku = strtoupper(trim((string) ($l['seller_sku'] ?? '')));
                        $lines[$sku] = ($lines[$sku] ?? 0) + (int) ($l['quantity'] ?? 1);
                    }
                    $out[] = ['ref' => (string) $o['id'], 'status' => $o['status'] === 'CANCELLED' ? 'cancelled' : ($o['status'] === 'AWAITING_SHIPMENT' ? 'ready' : 'other'),
                        'buyer' => (string) ($o['recipient_address']['name'] ?? ''), 'phone' => (string) ($o['recipient_address']['phone_number'] ?? ''),
                        'lines' => $lines, 'updated' => (int) ($o['update_time'] ?? $to)];
                }
                $token = (string) ($r['next_page_token'] ?? '');
                if ($token === '') {
                    break;
                }
            }
        }
        return $out;
    }

    /** Tarik pesanan sejak kursor (pertama kali: 3 hari terakhir). Mengembalikan [dibuat, dibatalkan, dilewati]. */
    public static function pullOrders(array $conn): array
    {
        $to = clock();
        $from = $conn['order_cursor'] ? (int) $conn['order_cursor'] - 300 : $to - 3 * 86400; // tumpang 5 menit agar tidak ada yang terlewat
        $made = $cancelled = $skipped = 0;
        $key = ['company_id' => $conn['company_id'], 'branch_id' => $conn['branch_id'], 'created_by' => $conn['created_by']];
        foreach (self::fetchOrders($conn, $from, $to) as $o) {
            $existing = Integrations::findOrder((int) $conn['company_id'], $conn['channel'], $o['ref']);
            if ($o['status'] === 'cancelled') {
                if ($existing && $existing['status'] === 'open') {
                    $user = Auth::profile((int) $conn['created_by'], (int) $existing['branch_id']);
                    Sales::cancelOrder($user, Company::findBranch((int) $conn['company_id'], (int) $existing['branch_id']), null, (int) $existing['id'], 'Dibatalkan di ' . Integrations::CHANNELS[$conn['channel']], 'cash');
                    Audit::log('sales.order_cancelled', (int) $conn['company_id'], (int) $conn['created_by'], 'order', (string) $existing['id'], ['channel' => $conn['channel'], 'external_ref' => $o['ref']]);
                    $cancelled++;
                }
                continue;
            }
            if ($o['status'] !== 'ready' || $existing) {
                continue;
            }
            try {
                $r = Integrations::createOrder($key, ['channel' => $conn['channel'], 'external_ref' => $o['ref'], 'customer_name' => $o['buyer'], 'customer_phone' => preg_match('/^\+?[0-9 ().-]{6,30}$/D', $o['phone']) ? $o['phone'] : '',
                    'lines' => array_map(fn ($sku, $qty) => ['sku' => $sku, 'qty' => (string) $qty], array_keys($o['lines']), $o['lines'])]);
                $made += $r['duplicate'] ? 0 : 1;
            } catch (PosError $ex) {
                $skipped++;
                self::log((int) $conn['id'], 'error', "Pesanan {$o['ref']} tidak dibuat: " . $ex->getMessage());
                Notifications::notify((int) $conn['company_id'], Notifications::locationAdmins((int) $conn['branch_id']), 'order', "Pesanan {$conn['label']} {$o['ref']} perlu dicek",
                    $ex->getMessage(), '/app/admin/integrations#marketplace', 'mp:' . $conn['id'] . ':' . $o['ref']);
            }
        }
        db()->prepare('UPDATE marketplace_connections SET order_cursor = ? WHERE id = ?')->execute([$to, $conn['id']]);
        if ($made || $cancelled || $skipped) {
            self::log((int) $conn['id'], 'orders', "$made pesanan baru, $cancelled dibatalkan, $skipped perlu dicek.");
        }
        return [$made, $cancelled, $skipped];
    }

    /** Sinkron lengkap satu koneksi: pemetaan (bila belum/sehari sekali), pesanan, lalu stok. */
    public static function sync(array $conn, bool $remap = false): array
    {
        try {
            $hasMap = (int) db()->query('SELECT COUNT(*) FROM marketplace_items WHERE connection_id = ' . (int) $conn['id'])->fetchColumn() > 0;
            if ($remap || !$hasMap || !$conn['last_sync_at'] || date('Y-m-d', strtotime($conn['last_sync_at'])) !== today()) {
                self::mapItems($conn);
            }
            [$made, $cancelled, $skipped] = self::pullOrders(self::find((int) $conn['company_id'], (int) $conn['id']));
            $stock = self::pushStock($conn);
            db()->prepare('UPDATE marketplace_connections SET last_sync_at = ?, last_error = NULL WHERE id = ?')->execute([now(), $conn['id']]);
            return ['ok' => true, 'orders' => $made, 'cancelled' => $cancelled, 'skipped' => $skipped, 'stock' => $stock];
        } catch (PosError $ex) {
            db()->prepare('UPDATE marketplace_connections SET last_sync_at = ?, last_error = ? WHERE id = ?')->execute([now(), mb_substr($ex->getMessage(), 0, 255), $conn['id']]);
            self::log((int) $conn['id'], 'error', $ex->getMessage());
            return ['ok' => false, 'error' => $ex->getMessage()];
        }
    }

    /** Cron: semua koneksi aktif. */
    public static function syncAll(): int
    {
        try {
            $rows = db()->query('SELECT * FROM marketplace_connections WHERE is_active = 1')->fetchAll();
        } catch (PDOException) {
            return 0;
        }
        $n = 0;
        foreach ($rows as $c) {
            $n += self::sync($c)['ok'] ? 1 : 0;
        }
        return $n;
    }
}
