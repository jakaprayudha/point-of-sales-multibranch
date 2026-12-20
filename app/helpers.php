<?php
declare(strict_types=1);

function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['config'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = '/'): string
{
    return rtrim((string) config('base_url'), '/') . $path;
}

/** Tautan WhatsApp untuk minta demo. Nomor bisa diganti lewat contact.whatsapp di config.php. */
function demo_url(): string
{
    $number = preg_replace('/\D/', '', (string) config('contact.whatsapp', '')) ?: '6282166524717';
    return 'https://wa.me/' . $number . '?text=' . rawurlencode('Halo, saya ingin minta demo Joinner POS untuk bisnis tekstil saya.');
}

/** URL aset dengan versi berdasarkan waktu ubah, agar cache browser ikut diperbarui. */
function asset(string $path): string
{
    $file = __DIR__ . '/../public_html/assets/' . $path;
    return '/assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/**
 * Render view di dalam layout.
 * $page tanpa "/" diambil dari Views/pages, dengan "/" diambil relatif dari Views.
 */
function render(string $page, array $meta, array $data = [], int $status = 200, string $layout = 'layout'): void
{
    http_response_code($status);
    $file = str_contains($page, '/') ? $page : "pages/$page";
    // Dokumen untuk pelanggan/supplier (struk, surat jalan, label, PDF laporan) tetap Bahasa Indonesia.
    if (in_array($layout, ['app/receipt-layout', 'app/doc-layout', 'app/labels-layout', 'app/report-layout', 'catalog/layout'], true)) {
        Lang::set('id');
    }
    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . "/Views/{$file}.php";
    $content = ob_get_clean();
    // Navigasi tanpa reload (app.js): hanya halaman ber-layout aplikasi tanpa skrip halaman sendiri yang boleh ditukar
    // di tempat; sisanya (POS, form dokumen, struk, login, dll.) dijawab "muat penuh".
    header('Vary: X-Pjax', false);
    if (($_SERVER['HTTP_X_PJAX'] ?? '') === '1' && ($layout !== 'app/layout' || preg_match('/<script(?![^>]*type="application\/json")/i', (string) $content))) {
        header('X-Pjax-Full: 1');
        return;
    }
    if (Lang::current() !== 'id') {
        ob_start();
        require __DIR__ . "/Views/{$layout}.php";
        echo Lang::filter((string) ob_get_clean());
        return;
    }
    require __DIR__ . "/Views/{$layout}.php";
}

function redirect(string $path, int $status = 303): never
{
    header('Location: ' . $path, true, $status);
    exit;
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    // Simpan sesi di folder sendiri, bukan folder sementara bersama milik hosting.
    $dir = __DIR__ . '/../storage/sessions';
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
    }
    session_name('joinner_session');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https(),
        'path' => '/',
    ]);
    session_start();
}

function is_https(): bool
{
    // Di belakang proxy/CDN (misalnya Cloudflare) protokol asli ada di X-Forwarded-Proto.
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    // Form biasa mengirim field "csrf"; permintaan JSON (fetch) mengirim header X-CSRF-Token.
    $token = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/** Simpan pesan untuk request berikutnya, atau ambil (sekali pakai) bila $message null. */
function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/** Ambil string dari $_POST dengan aman (bukan array, UTF-8 valid, dipangkas). */
function input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
}

function ip_hash(): string
{
    return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', (string) config('app_key'));
}

/**
 * Waktu aplikasi (Unix timestamp). Normalnya waktu server; generator data demo dapat
 * memajukannya hari demi hari lewat clock_set() agar transaksi tercatat di tanggal lampau.
 */
function clock(): int
{
    return $GLOBALS['__clock'] ?? time();
}

/** Atur waktu aplikasi (null = kembali ke waktu server). Hanya untuk skrip CLI. */
function clock_set(?int $timestamp): void
{
    $GLOBALS['__clock'] = $timestamp;
}

function now(): string
{
    return date('Y-m-d H:i:s', clock());
}

function today(): string
{
    return date('Y-m-d', clock());
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= new PDO((string) config('db.dsn'), config('db.user'), config('db.pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/** Kirim respons JSON lalu berhenti. */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    if (isset($data['error']) && is_string($data['error'])) {
        $data['error'] = t($data['error']);
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Body JSON dari permintaan fetch, atau array kosong. */
function json_input(): array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

/** Nonce CSP per permintaan untuk <script> inline. */
function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
}

/**
 * Header keamanan untuk semua respons: CSP (skrip hanya dari server sendiri atau ber-nonce, tanpa plugin/objek),
 * nosniff, kebijakan referrer, izin perangkat (kamera untuk pemindai barcode), dan HSTS saat HTTPS.
 */
function security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; manifest-src 'self'; worker-src 'self'; "
        . "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
