<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Server bawaan PHP (lokal): biarkan file statis dilayani langsung.
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false;
}

require __DIR__ . '/../app/bootstrap.php';
security_headers();

if ($path !== '/' && str_ends_with($path, '/')) {
    redirect('/' . trim($path, '/'), 301);
}

// path => [view, title, description]
$pages = [
    '/' => ['home', 'Joinner POS — POS & Inventory Multi-Cabang untuk Bisnis Tekstil', 'Sistem POS dan inventory untuk bisnis tekstil: penjualan kain per meter atau yard, stok per roll, gudang, pembelian, dan banyak cabang.'],
    '/fitur' => ['fitur', 'Fitur — Joinner POS', 'Modul Joinner POS: POS tekstil, roll tracking, multi-cabang, gudang, transfer, pembelian, harga, pelanggan, dan laporan.'],
    '/solusi' => ['solusi', 'Solusi — Joinner POS', 'Joinner POS untuk retail toko kain, distributor tekstil, dan jaringan cabang.'],
    '/tentang' => ['tentang', 'Tentang — Joinner POS', 'Arah dan prinsip produk Joinner POS untuk operasional retail tekstil multi-cabang.'],
    '/kontak' => ['kontak', 'Kontak — Joinner POS', 'Hubungi tim Joinner POS atau ajukan permintaan demo.'],
    '/privacy' => ['privacy', 'Kebijakan Privasi — Joinner POS', 'Cara Joinner POS mengumpulkan dan menggunakan data dari website ini.'],
    '/terms' => ['terms', 'Ketentuan Penggunaan — Joinner POS', 'Ketentuan penggunaan website Joinner POS.'],
];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Webhook payment gateway (Midtrans): tanda tangan diverifikasi, tanpa sesi.
if ($path === '/api/payments/midtrans') {
    $ok = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && Payments::webhook(json_decode((string) file_get_contents('php://input'), true) ?: []);
    json_response(['ok' => $ok], $ok ? 200 : 403);
}

// REST API kanal online (kunci API, tanpa sesi).
if (str_starts_with($path, '/api/v1/')) {
    require __DIR__ . '/../app/routes/api.php';
    exit;
}

// Struk publik untuk pelanggan (tautan bertanda tangan dari WhatsApp/email).
if (preg_match('#^/struk/(\d+)-([a-f0-9]{20})$#', $path, $sm)) {
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    $sale = hash_equals(Receipt::signature((int) $sm[1]), $sm[2]) ? Pos::findSale(0, (int) $sm[1], null, true) : null;
    if (!$sale || $sale['status'] !== 'completed') {
        render('404', ['title' => 'Struk tidak ditemukan — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
        exit;
    }
    render('app/receipt', ['title' => 'Struk ' . $sale['sale_no'], 'paper' => '80'], ['sale' => $sale, 'public' => true], 200, 'app/receipt-layout');
    exit;
}

// PWA aplikasi: manifest, service worker, dan halaman offline (publik, tanpa sesi).
if ($path === '/app/manifest.webmanifest') {
    header('Content-Type: application/manifest+json; charset=UTF-8');
    header('Cache-Control: public, max-age=86400');
    echo json_encode([
        'name' => 'Joinner POS', 'short_name' => 'Joinner', 'description' => 'POS dan inventory multi-cabang untuk bisnis tekstil.',
        'lang' => 'id', 'dir' => 'ltr', 'id' => '/app/', 'start_url' => '/app/dashboard?source=pwa', 'scope' => '/app/', 'display' => 'standalone',
        'background_color' => '#F7F8F6', 'theme_color' => '#0F2433', 'categories' => ['business', 'productivity'],
        'icons' => [
            ['src' => '/assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ],
        'shortcuts' => [
            ['name' => 'POS Kasir', 'short_name' => 'POS', 'url' => '/app/sales/pos', 'icons' => [['src' => '/assets/img/icon-192.png', 'sizes' => '192x192']]],
            ['name' => 'Stock Overview', 'short_name' => 'Stok', 'url' => '/app/inventory/overview', 'icons' => [['src' => '/assets/img/icon-192.png', 'sizes' => '192x192']]],
            ['name' => 'Dashboard', 'url' => '/app/dashboard', 'icons' => [['src' => '/assets/img/icon-192.png', 'sizes' => '192x192']]],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
if ($path === '/app/sw.js') {
    header('Content-Type: application/javascript; charset=UTF-8');
    header('Cache-Control: no-cache');
    header('Service-Worker-Allowed: /app/');
    readfile(__DIR__ . '/assets/js/app-sw.js');
    exit;
}
if ($path === '/app/offline') {
    header('Cache-Control: no-cache');
    render('app/offline', ['title' => 'Tidak ada koneksi — Joinner POS', 'path' => $path, 'noindex' => true], [], 200, 'auth/layout');
    exit;
}

// Pemantauan untuk uptime monitor luar: /health?token=… (config monitor_token). 200 = sehat, 503 = ada masalah.
if ($path === '/health') {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $tokenCfg = (string) config('monitor_token', '');
    if ($tokenCfg === '' || !hash_equals($tokenCfg, (string) ($_GET['token'] ?? ''))) {
        json_response(['ok' => false, 'error' => 'token'], 403);
    }
    $checks = Monitor::checks();
    $healthy = Monitor::healthy($checks);
    json_response(['ok' => $healthy, 'checks' => array_map(fn ($c) => ['check' => $c['key'], 'ok' => $c['ok'], 'detail' => $c['detail']], $checks), 'at' => now()], $healthy ? 200 : 503);
}

// Layar pelanggan kasir: /layar/{token} (halaman) dan /layar/{token}/state (JSON keadaan terakhir).
if (preg_match('#^/layar/([A-Za-z0-9_-]{32})(/state)?$#', $path, $lm)) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');
    if (!empty($lm[2])) {
        json_response(CustomerDisplay::load($lm[1]) ?? ['phase' => 'idle', 'at' => 0]);
    }
    render('app/display', ['title' => 'Layar pelanggan'], ['token' => $lm[1]], 200, 'app/display-layout');
    exit;
}

// Portal pelanggan grosir (login pelanggan): /portal/{kode}/…
if (preg_match('#^/portal/([a-z0-9-]{2,40})(?:/(aktivasi/[A-Za-z0-9_-]{20,64}|katalog|p/\d+|keranjang|pesanan|tagihan|logout))?$#', $path, $pm)) {
    require __DIR__ . '/../app/routes/portal.php';
    exit;
}

// Katalog publik untuk pelanggan grosir: /katalog/{kode}, /katalog/{kode}/p/{id}, /katalog/{kode}/foto/{id}.
if (preg_match('#^/katalog/([a-z0-9-]{2,40})(?:/(p|foto)/(\d+)|/(ambil)|/pesanan/(\d+)-([a-f0-9]{20}))?$#', $path, $km)) {
    $co = PublicCatalog::company($km[1]);
    if (!$co) {
        render('404', ['title' => 'Katalog tidak ditemukan — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
        exit;
    }
    $cid = (int) $co['id'];
    $cfgc = Settings::all($cid);
    if (($km[2] ?? '') === 'foto') {
        $st = db()->prepare('SELECT photo_path FROM products WHERE id = ? AND company_id = ? AND is_active = 1');
        $st->execute([(int) $km[3], $cid]);
        $file = Catalog::photoFile((string) $st->fetchColumn());
        if ($file === '' || !is_file($file)) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: ' . ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)]);
        header('Cache-Control: public, max-age=86400');
        readfile($file);
        exit;
    }
    if ($cfgc['catalog_indexable'] !== '1') {
        header('X-Robots-Tag: noindex');
    }
    $meta = ['title' => $co['name'] . ' — Katalog', 'company' => $co, 'cfg' => $cfgc, 'slug' => PublicCatalog::slug($co)];
    // Click & collect: keranjang tamu di sesi, pesanan dengan cadangan stok, bayar QRIS.
    $collect = Collect::enabled($cid);
    if ($collect) {
        start_session();
        header('Cache-Control: private, no-store');
        $meta['collect'] = true;
        $bag = &$_SESSION['collect'][$cid];
        $bag = is_array($bag ?? null) ? $bag + ['cart' => [], 'branch' => 0] : ['cart' => [], 'branch' => 0];
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !csrf_valid()) {
            http_response_code(419);
            exit('Halaman kedaluwarsa. Muat ulang lalu coba lagi.');
        }
    }
    if (!empty($km[5])) {
        if (!$collect || !hash_equals(Collect::signature((int) $km[5]), $km[6]) || !($ord = Collect::sync($cid, (int) $km[5]))) {
            render('404', ['title' => 'Pesanan tidak ditemukan', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
            exit;
        }
        $intent = $ord['payment_intent_id'] ? Payments::find($cid, (int) $ord['payment_intent_id']) : null;
        if ($intent && $intent['provider'] === 'fake' && ($_POST['simulate'] ?? '') === '1' && !config('production', false)) {
            Payments::simulatePaid($intent);
            redirect($path);
        }
        $waiting = $ord['status'] === 'open' && $intent && bccomp($ord['dp_amount'], $ord['subtotal'], 2) < 0;
        $meta['refresh'] = $waiting ? 8 : ($ord['status'] === 'open' && !$ord['ready_at'] ? 60 : null);
        render('catalog/order', ['title' => 'Pesanan ' . $ord['order_no'] . ' — ' . $co['name']] + $meta, ['o' => $ord, 'intent' => $intent], 200, 'catalog/layout');
        exit;
    }
    if (!empty($km[4])) {
        if (!$collect) {
            render('404', ['title' => 'Halaman tidak ditemukan', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
            exit;
        }
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (($_POST['action'] ?? '') === 'remove') {
                unset($bag['cart'][(int) ($_POST['variant'] ?? 0)]);
                redirect($path);
            }
            if (RateLimit::tooMany('collect', ip_hash(), 5, 3600)) {
                $error = 'Terlalu banyak pesanan dari perangkat ini. Coba lagi nanti atau hubungi toko.';
            } else {
                try {
                    $r = Collect::create($co, $bag['cart'], (int) ($_POST['branch'] ?? 0), (string) ($_POST['name'] ?? ''), (string) ($_POST['phone'] ?? ''), (string) ($_POST['due_date'] ?? ''));
                    RateLimit::hit('collect', ip_hash());
                    $bag['cart'] = [];
                    redirect($r['url']);
                } catch (PosError $ex) {
                    $error = $ex->getMessage();
                }
            }
        }
        $lines = [];
        foreach ($bag['cart'] as $vid => $qty) {
            $s = db()->prepare('SELECT v.id, v.sku, v.color_name, v.pattern, v.price, p.name, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.id = ? AND v.company_id = ? AND v.is_active = 1');
            $s->execute([(int) $vid, $cid]);
            if ($v = $s->fetch()) {
                $price = (string) Pricing::priceFor(Pricing::tiers($cid, (int) $bag['branch'] ?: (int) array_key_first(Portal::stores($cid)), null, (int) $vid), (string) $qty)['price'];
                $lines[] = $v + ['qty' => $qty, 'unit_price' => $price, 'total' => round((float) $price * (float) $qty)];
            }
        }
        render('catalog/collect', ['title' => 'Pesan & ambil — ' . $co['name']] + $meta, ['lines' => $lines, 'stores' => Portal::stores($cid), 'branch' => (int) $bag['branch'],
            'error' => $error, 'pay' => Collect::mustPay($cid)], $error ? 422 : 200, 'catalog/layout');
        exit;
    }
    if (($km[2] ?? '') === 'p' && $collect && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $prod = PublicCatalog::product($cid, (int) $km[3]);
        $added = 0;
        if ($prod && isset(Portal::stores($cid)[(int) ($_POST['branch'] ?? 0)])) {
            $bag['branch'] = (int) $_POST['branch'];
            foreach ((array) ($_POST['qty'] ?? []) as $vid => $raw) {
                $raw = str_replace(',', '.', trim((string) $raw));
                $ok = array_filter($prod['variants'], fn ($x) => (int) $x['id'] === (int) $vid);
                $qty = $prod['sell_mode'] === 'length' ? Num::parse($raw, 2) : (ctype_digit($raw) ? $raw : null);
                if ($ok && $qty !== null && (float) $qty > 0 && (float) $qty <= 10000) {
                    $bag['cart'][(int) $vid] = $qty;
                    $added++;
                }
            }
        }
        redirect($added ? '/katalog/' . $meta['slug'] . '/ambil' : $path);
    }
    if (($km[2] ?? '') === 'p') {
        $prod = PublicCatalog::product($cid, (int) $km[3]);
        if (!$prod) {
            render('404', ['title' => 'Produk tidak ditemukan', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
            exit;
        }
        render('catalog/product', ['title' => $prod['name'] . ' — ' . $co['name']] + $meta, ['p' => $prod], 200, 'catalog/layout');
        exit;
    }
    $cq = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
    $cat = (int) ($_GET['kategori'] ?? 0);
    render('catalog/index', $meta, ['items' => PublicCatalog::products($cid, $cq, $cat), 'q' => $cq, 'cat' => $cat, 'cats' => Catalog::categoryOptions($cid)], 200, 'catalog/layout');
    exit;
}

// Persetujuan dari HP: tautan sekali pakai untuk penyetuju (tanpa sesi).
if (preg_match('#^/setuju/([A-Za-z0-9_-]{20,64})$#', $path, $qm)) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');
    if (RateLimit::tooMany('quick_approve', ip_hash(), 30, 900)) {
        http_response_code(429);
        exit('Terlalu banyak percobaan. Coba lagi nanti.');
    }
    RateLimit::hit('quick_approve', ip_hash());
    $result = null;
    $error = null;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        try {
            $result = QuickApprove::decide($qm[1], ($_POST['decision'] ?? '') === 'approve', mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 255));
        } catch (PosError $ex) {
            $error = $ex->getMessage();
        }
    }
    $info = $result === null ? QuickApprove::resolve($qm[1]) : [];
    render('app/quick-approve', ['title' => 'Persetujuan — Joinner POS', 'path' => $path, 'noindex' => true], ['token' => $qm[1], 'info' => $info, 'result' => $result, 'error' => $error], 200, 'auth/layout');
    exit;
}

// Tagihan publik untuk pelanggan (tautan bertanda tangan dari WhatsApp/email): hanya tagihan terbuka dan umur piutang.
if (preg_match('#^/tagihan/(\d+)-([a-f0-9]{20})$#', $path, $tm)) {
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    $st = null;
    if (hash_equals(Statements::signature((int) $tm[1]), $tm[2])) {
        $cs = db()->prepare('SELECT c.company_id, co.name FROM customers c JOIN companies co ON co.id = c.company_id WHERE c.id = ? AND co.is_active = 1');
        $cs->execute([(int) $tm[1]]);
        if ($co = $cs->fetch()) {
            $st = Statements::build((int) $co['company_id'], (int) $tm[1], today(), today());
        }
    }
    if (!$st) {
        render('404', ['title' => 'Tagihan tidak ditemukan — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
        exit;
    }
    render('app/statement', ['title' => 'Tagihan ' . $st['customer']['name']], ['st' => $st, 'company' => $co['name'], 'public' => true], 200, 'app/doc-layout');
    exit;
}

// Aplikasi operasional.
if ($path === '/app' || str_starts_with($path, '/app/')) {
    require __DIR__ . '/../app/routes/app.php';
    exit;
}

if ($path === '/demo') {
    start_session();
    $old = [];
    $errors = [];
    $formError = '';
    $status = 200;

    if ($method === 'POST') {
        $token = $_POST['csrf'] ?? '';
        [$old, $errors] = Lead::validate($_POST);

        if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
            $formError = 'Sesi form sudah berakhir. Silakan kirim ulang.';
            $status = 419;
        } elseif (($_POST['website'] ?? '') !== '') {
            // Honeypot terisi: kemungkinan bot. Tidak disimpan.
            $formError = 'Permintaan tidak dapat diproses.';
            $status = 422;
        } elseif ($errors) {
            $status = 422;
        } else {
            try {
                $ipHash = ip_hash();
                if (Lead::isRateLimited($ipHash)) {
                    $formError = 'Terlalu banyak pengiriman. Silakan coba lagi dalam satu jam.';
                    $status = 429;
                } else {
                    $code = Lead::store($old, $ipHash);
                    Lead::notify($code);
                    unset($_SESSION['csrf']);
                    $_SESSION['lead_code'] = $code;
                    redirect('/demo/terkirim');
                }
            } catch (PDOException $ex) {
                error_log('Gagal menyimpan lead: ' . $ex->getMessage());
                $formError = 'Permintaan belum berhasil disimpan. Silakan coba beberapa saat lagi.';
                $status = 500;
            }
        }
    }

    header('Cache-Control: no-store');
    render('demo', [
        'title' => 'Minta Demo — Joinner POS',
        'description' => 'Jadwalkan demo Joinner POS untuk bisnis tekstil Anda.',
        'path' => '/demo',
    ], compact('old', 'errors', 'formError'), $status);
    exit;
}

if ($path === '/demo/terkirim') {
    start_session();
    $leadCode = $_SESSION['lead_code'] ?? null;
    if ($leadCode === null) {
        redirect('/demo');
    }
    header('Cache-Control: no-store');
    render('demo-sukses', ['title' => 'Permintaan Terkirim — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], compact('leadCode'));
    exit;
}

if (isset($pages[$path])) {
    [$view, $title, $description] = $pages[$path];
    render($view, compact('title', 'description', 'path'));
    exit;
}

if ($path === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ([...array_keys($pages), '/demo'] as $p) {
        echo '  <url><loc>' . e(url($p)) . "</loc></url>\n";
    }
    echo "</urlset>\n";
    exit;
}

if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=UTF-8');
    echo "User-agent: *\nDisallow: /app/\n\nSitemap: " . url('/sitemap.xml') . "\n";
    exit;
}

render('404', ['title' => 'Halaman tidak ditemukan — Joinner POS', 'description' => '', 'path' => $path, 'noindex' => true], [], 404);
