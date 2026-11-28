<?php
declare(strict_types=1);

/**
 * Portal pelanggan grosir: /portal/{kode}[/aktivasi/{token}|/katalog|/p/{id}|/keranjang|/pesanan|/tagihan|/logout].
 * Sesi terpisah dari staf ($_SESSION['portal']); CSRF dan pembatas percobaan login sama dengan aplikasi.
 * @var array $pm hasil preg_match path
 */
start_session();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$co = Portal::company($pm[1]);
if (!$co) {
    render('404', ['title' => 'Portal tidak ditemukan — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
    exit;
}
$cid = (int) $co['id'];
$base = Portal::base($co);
$sub = $pm[2] ?? '';
$page = function (string $view, string $title, array $data = [], int $status = 200) use ($co, $base, $path): never {
    render("portal/$view", ['title' => "$title — {$co['name']}", 'company' => $co, 'base' => $base, 'path' => $path], $data + ['base' => $base, 'company' => $co], $status, 'portal/layout');
    exit;
};
if ($method === 'POST' && !csrf_valid()) {
    http_response_code(419);
    $page('message', 'Sesi berakhir', ['message' => 'Halaman kedaluwarsa. Muat ulang lalu coba lagi.'], 419);
}

// ---- Aktivasi (buat password dari tautan)
if (str_starts_with($sub, 'aktivasi/')) {
    $token = substr($sub, 9);
    $acc = Portal::byToken($cid, $token);
    $error = null;
    if ($method === 'POST' && $acc) {
        try {
            $acc = Portal::activate($cid, $token, (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''));
            Audit::log('portal.activated', $cid, null, 'customer', (string) $acc['customer_id']);
            flash('success', 'Password dibuat. Silakan login.');
            redirect($base);
        } catch (PosError $ex) {
            $error = $ex->getMessage();
        }
    }
    $page('activate', 'Aktivasi portal', ['acc' => $acc, 'error' => $error, 'token' => $token], $acc ? 200 : 404);
}

$me = Portal::current($cid);

// ---- Login
if ($sub === '' && !$me) {
    $error = null;
    $login = '';
    if ($method === 'POST') {
        $login = mb_substr(trim((string) ($_POST['login'] ?? '')), 0, 160);
        $key = 'portal:' . $cid . ':' . mb_strtolower($login);
        if (RateLimit::tooMany('portal_login', $key, 5, 900) || RateLimit::tooMany('portal_ip', ip_hash(), 30, 900)) {
            $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
        } elseif ($acc = Portal::attempt($cid, $login, (string) ($_POST['password'] ?? ''))) {
            RateLimit::clear('portal_login', $key);
            Portal::login($acc);
            Audit::log('portal.login', $cid, null, 'customer', (string) $acc['customer_id']);
            redirect($base);
        } else {
            RateLimit::hit('portal_login', $key);
            RateLimit::hit('portal_ip', ip_hash());
            $error = 'Email/nomor HP atau password salah.';
        }
    }
    $page('login', 'Login portal', ['error' => $error, 'login' => $login], $error ? 422 : 200);
}
if (!$me) {
    redirect($base);
}

if ($sub === 'logout' && $method === 'POST') {
    Portal::logout();
    redirect($base);
}

$stores = Portal::stores($cid);
$branchId = (int) ($_SESSION['portal']['branch'] ?? 0);
if (isset($_GET['cabang']) && isset($stores[(int) $_GET['cabang']])) {
    $branchId = $_SESSION['portal']['branch'] = (int) $_GET['cabang'];
}
if (!isset($stores[$branchId])) {
    $branchId = $_SESSION['portal']['branch'] = (int) array_key_first($stores);
}
$cart = &$_SESSION['portal']['cart'];
$cart = is_array($cart ?? null) ? $cart : [];

// ---- Beranda
if ($sub === '') {
    $credit = Portal::credit($cid, $me);
    $orders = array_slice(Portal::orders($cid, (int) $me['id']), 0, 5);
    $open = Finance::customerReceivables($cid, (int) $me['id']);
    $page('home', 'Beranda', compact('me', 'credit', 'orders', 'open', 'cart'));
}

// ---- Katalog dan detail produk (harga pelanggan + ketersediaan di cabang terpilih)
if ($sub === 'katalog') {
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
    $products = PublicCatalog::products($cid, $q, 0);
    $page('catalog', 'Katalog', compact('me', 'products', 'q', 'stores', 'branchId', 'cart'));
}
if (preg_match('#^p/(\d+)$#', $sub, $xm)) {
    $prod = PublicCatalog::product($cid, (int) $xm[1]);
    if (!$prod) {
        $page('message', 'Produk tidak ditemukan', ['message' => 'Produk tidak ditemukan atau sudah tidak dijual.'], 404);
    }
    $error = null;
    if ($method === 'POST') {
        $added = 0;
        foreach ((array) ($_POST['qty'] ?? []) as $vid => $raw) {
            $raw = str_replace(',', '.', trim((string) $raw));
            if ($raw === '' || (float) $raw <= 0) {
                continue;
            }
            $v = current(array_filter($prod['variants'], fn ($x) => (int) $x['id'] === (int) $vid));
            if (!$v) {
                continue;
            }
            $qty = $prod['sell_mode'] === 'length' ? Num::parse($raw, 2) : (ctype_digit($raw) ? $raw : null);
            if ($qty === null || (float) $qty > 100000) {
                $error = 'Jumlah tidak valid' . ($prod['sell_mode'] === 'length' ? ' (meter, boleh desimal).' : ' (bilangan bulat).');
                break;
            }
            $cart[(int) $vid] = $qty;
            $added++;
        }
        if (!$error) {
            flash('success', $added ? "$added barang masuk keranjang." : 'Isi jumlah pada varian yang ingin dipesan.');
            redirect($added ? "$base/keranjang" : "$base/p/{$prod['id']}");
        }
    }
    $prices = [];
    $avail = [];
    foreach ($prod['variants'] as $v) {
        $prices[(int) $v['id']] = Portal::price($cid, $me, $branchId, (int) $v['id']);
        $avail[(int) $v['id']] = Portal::available($branchId, $v + ['sell_mode' => $prod['sell_mode']]);
    }
    $page('product', $prod['name'], compact('me', 'prod', 'prices', 'avail', 'stores', 'branchId', 'cart', 'error'), $error ? 422 : 200);
}

// ---- Keranjang dan kirim pesanan
if ($sub === 'keranjang') {
    $error = null;
    if ($method === 'POST') {
        $act = (string) ($_POST['action'] ?? '');
        if ($act === 'remove') {
            unset($cart[(int) ($_POST['variant'] ?? 0)]);
            redirect("$base/keranjang");
        }
        if ($act === 'order') {
            try {
                $r = Portal::placeOrder($cid, $me, $cart, (int) ($_POST['branch'] ?? 0), (string) ($_POST['due_date'] ?? ''), mb_substr((string) ($_POST['note'] ?? ''), 0, 200));
                $cart = [];
                flash('success', "Pesanan {$r['order_no']} terkirim. Kami kabari saat siap diambil.");
                redirect("$base/pesanan");
            } catch (PosError $ex) {
                $error = $ex->getMessage();
            }
        }
    }
    $lines = [];
    foreach ($cart as $vid => $qty) {
        $s = db()->prepare('SELECT v.id, v.sku, v.color_name, v.pattern, p.name, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1');
        $s->execute([(int) $vid, $cid]);
        if ($v = $s->fetch()) {
            $price = Portal::price($cid, $me, $branchId, (int) $vid, (string) $qty);
            $lines[] = $v + ['qty' => $qty, 'price' => $price, 'total' => round((float) $price * (float) $qty), 'free' => Portal::available($branchId, $v)];
        }
    }
    $credit = Portal::credit($cid, $me);
    $page('cart', 'Keranjang', compact('me', 'lines', 'stores', 'branchId', 'credit', 'error', 'cart'), $error ? 422 : 200);
}

// ---- Riwayat pesanan
if ($sub === 'pesanan') {
    $orders = Portal::orders($cid, (int) $me['id']);
    $page('orders', 'Pesanan', compact('me', 'orders', 'cart'));
}

// ---- Rekening koran (tautan bertanda tangan yang sama dengan WhatsApp/email)
if ($sub === 'tagihan') {
    redirect(Statements::publicUrl((int) $me['id']));
}

$page('message', 'Halaman tidak ditemukan', ['message' => 'Halaman tidak ditemukan.'], 404);
