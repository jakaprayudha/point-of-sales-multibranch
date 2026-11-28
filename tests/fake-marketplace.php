<?php
/**
 * Marketplace tiruan untuk uji: php -S localhost:8094 tests/fake-marketplace.php
 * Meniru endpoint Shopee Open Platform v2 (/api/v2/...) dan TikTok Shop 202309 (/product/202309/..., /order/202309/...)
 * yang dipakai app/Marketplace.php, lengkap dengan verifikasi tanda tangan.
 * Data produk & pesanan dibaca dari tests/.work/mp-state.json; setiap permintaan dicatat di tests/.work/mp-requests.log.
 * Rahasia uji: Shopee partner_key "SHOPEE-KEY-UJI", TikTok app_secret "TIKTOK-SECRET-UJI".
 */
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $q);
$body = (string) file_get_contents('php://input');
$state = json_decode((string) @file_get_contents(__DIR__ . '/.work/mp-state.json'), true) ?: ['shopee' => ['items' => [], 'orders' => []], 'tiktok' => ['products' => [], 'orders' => []]];
file_put_contents(__DIR__ . '/.work/mp-requests.log', json_encode(['path' => $path, 'query' => $q, 'body' => json_decode($body, true)]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
$out = fn (array $d) => exit(json_encode($d));

if (str_starts_with($path, '/api/v2/')) {
    $sign = hash_hmac('sha256', ($q['partner_id'] ?? '') . $path . ($q['timestamp'] ?? '') . ($q['access_token'] ?? '') . ($q['shop_id'] ?? ''), 'SHOPEE-KEY-UJI');
    if (!hash_equals($sign, (string) ($q['sign'] ?? ''))) {
        $out(['error' => 'error_sign', 'message' => 'Wrong sign.']);
    }
    $s = $state['shopee'];
    switch ($path) {
        case '/api/v2/product/get_item_list':
            $out(['error' => '', 'response' => ['item' => array_map(fn ($i) => ['item_id' => $i['item_id']], $s['items']), 'has_next_page' => false]]);
        case '/api/v2/product/get_item_base_info':
            $ids = explode(',', (string) ($q['item_id_list'] ?? ''));
            $out(['error' => '', 'response' => ['item_list' => array_values(array_map(fn ($i) => ['item_id' => $i['item_id'], 'item_sku' => $i['item_sku'] ?? '', 'has_model' => !empty($i['models'])],
                array_filter($s['items'], fn ($i) => in_array((string) $i['item_id'], $ids, true))))]]);
        case '/api/v2/product/get_model_list':
            $it = current(array_filter($s['items'], fn ($i) => (string) $i['item_id'] === (string) ($q['item_id'] ?? '')));
            $out(['error' => '', 'response' => ['model' => $it['models'] ?? []]]);
        case '/api/v2/product/update_stock':
            $out(['error' => '', 'response' => ['success_list' => [['model_id' => json_decode($body, true)['stock_list'][0]['model_id'] ?? 0]]]]);
        case '/api/v2/order/get_order_list':
            $list = array_filter($s['orders'], fn ($o) => $o['order_status'] === ($q['order_status'] ?? '') && $o['update_time'] >= (int) $q['time_from'] && $o['update_time'] <= (int) $q['time_to']);
            $out(['error' => '', 'response' => ['order_list' => array_values(array_map(fn ($o) => ['order_sn' => $o['order_sn']], $list)), 'more' => false]]);
        case '/api/v2/order/get_order_detail':
            $sns = explode(',', (string) ($q['order_sn_list'] ?? ''));
            $out(['error' => '', 'response' => ['order_list' => array_values(array_filter($s['orders'], fn ($o) => in_array($o['order_sn'], $sns, true)))]]);
    }
    $out(['error' => 'error_not_found', 'message' => 'Unknown path']);
}

if (str_starts_with($path, '/product/202309/') || str_starts_with($path, '/order/202309/')) {
    $params = $q;
    unset($params['sign'], $params['access_token']);
    ksort($params);
    $str = $path;
    foreach ($params as $k => $v) {
        $str .= $k . $v;
    }
    $sign = hash_hmac('sha256', 'TIKTOK-SECRET-UJI' . $str . $body . 'TIKTOK-SECRET-UJI', 'TIKTOK-SECRET-UJI');
    if (!hash_equals($sign, (string) ($q['sign'] ?? '')) || ($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') === '') {
        $out(['code' => 106001, 'message' => 'Invalid signature']);
    }
    $t = $state['tiktok'];
    $b = json_decode($body, true) ?: [];
    if ($path === '/product/202309/products/search') {
        $out(['code' => 0, 'data' => ['products' => $t['products'], 'next_page_token' => '']]);
    }
    if (preg_match('#^/product/202309/products/([^/]+)/inventory/update$#', $path)) {
        $out(['code' => 0, 'data' => new stdClass()]);
    }
    if ($path === '/order/202309/orders/search') {
        $list = array_filter($t['orders'], fn ($o) => $o['update_time'] >= (int) ($b['update_time_ge'] ?? 0) && $o['update_time'] < (int) ($b['update_time_lt'] ?? PHP_INT_MAX));
        $out(['code' => 0, 'data' => ['orders' => array_values($list), 'next_page_token' => '']]);
    }
    $out(['code' => 40006, 'message' => 'Unknown path']);
}
http_response_code(404);
$out(['error' => 'not_found']);
