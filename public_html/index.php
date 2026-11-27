<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Server bawaan PHP (lokal): biarkan file statis dilayani langsung.
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false;
}

require __DIR__ . '/../app/bootstrap.php';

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
