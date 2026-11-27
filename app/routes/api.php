<?php
declare(strict_types=1);

/**
 * REST API kanal online (Fase 6). Tanpa sesi/cookie; autentikasi dengan kunci API:
 *   Authorization: Bearer jnr_xxxxxxxx_… (atau header X-Api-Key)
 *
 * GET  /api/v1/products[?sku=A,B&updated_since=ISO8601]  katalog, harga, stok tersedia di cabang pemenuhan
 * GET  /api/v1/stock?sku=A,B                             stok tersedia per SKU
 * POST /api/v1/orders                                    buat pesanan (idempoten per channel + external_ref)
 * GET  /api/v1/orders/{external_ref}?channel=web         status pesanan
 * @var string $path
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$key = Integrations::authenticate();
if ($key === null) {
    json_response(['error' => 'unauthorized', 'message' => 'Kunci API tidak valid atau sudah dicabut.'], 401);
}
// Batas 600 permintaan per jam per kunci.
if (RateLimit::tooMany('api', $key['key_prefix'], 600, 3600)) {
    json_response(['error' => 'rate_limited', 'message' => 'Terlalu banyak permintaan. Coba lagi nanti.'], 429);
}
RateLimit::hit('api', $key['key_prefix']);
$companyId = (int) $key['company_id'];
$branchId = (int) $key['branch_id'];
$skus = array_values(array_filter(array_map('trim', explode(',', (string) ($_GET['sku'] ?? ''))), fn ($s) => $s !== ''));
$skus = array_slice($skus, 0, 200);

if ($path === '/api/v1/products' && $method === 'GET') {
    $since = isset($_GET['updated_since']) && strtotime((string) $_GET['updated_since']) ? date('Y-m-d H:i:s', strtotime((string) $_GET['updated_since'])) : null;
    $items = Integrations::catalog($companyId, $branchId, $skus, $since);
    json_response(['location' => $key['branch_code'], 'count' => count($items), 'items' => $items]);
}
if ($path === '/api/v1/stock' && $method === 'GET') {
    if (!$skus) {
        json_response(['error' => 'invalid_request', 'message' => 'Isi parameter sku, misalnya ?sku=KT-001-NVY,AK-018-NAT'], 422);
    }
    json_response(['location' => $key['branch_code'], 'items' => array_map(fn ($i) => ['sku' => $i['sku'], 'unit' => $i['unit'], 'available' => $i['available'], 'price' => $i['price']],
        Integrations::catalog($companyId, $branchId, $skus))]);
}
if ($path === '/api/v1/orders' && $method === 'POST') {
    if (!$key['can_orders']) {
        json_response(['error' => 'forbidden', 'message' => 'Kunci ini tidak boleh membuat pesanan.'], 403);
    }
    try {
        $r = Integrations::createOrder($key, json_input());
        $o = Integrations::findOrder($companyId, strtolower(trim((string) (json_input()['channel'] ?? 'web'))), trim((string) (json_input()['external_ref'] ?? '')));
        json_response(['ok' => true, 'duplicate' => $r['duplicate']] + Integrations::presentOrder($o), $r['duplicate'] ? 200 : 201);
    } catch (PosError $ex) {
        json_response(['error' => 'unprocessable', 'message' => $ex->getMessage()], 422);
    }
}
if (preg_match('#^/api/v1/orders/([A-Za-z0-9._\#-]{1,60})$#', $path, $m) && $method === 'GET') {
    $o = Integrations::findOrder($companyId, strtolower((string) ($_GET['channel'] ?? 'web')), $m[1]);
    $o ? json_response(Integrations::presentOrder($o)) : json_response(['error' => 'not_found', 'message' => 'Pesanan tidak ditemukan.'], 404);
}
json_response(['error' => 'not_found', 'message' => 'Endpoint tidak dikenal. Lihat Administration › Integrations & API.'], 404);
