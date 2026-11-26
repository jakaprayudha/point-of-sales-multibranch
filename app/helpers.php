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

/** URL aset dengan versi berdasarkan waktu ubah, agar cache browser ikut diperbarui. */
function asset(string $path): string
{
    $file = __DIR__ . '/../public_html/assets/' . $path;
    return '/assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function render(string $page, array $meta, array $data = [], int $status = 200): void
{
    http_response_code($status);
    extract($data, EXTR_SKIP);
    ob_start();
    require __DIR__ . "/Views/pages/{$page}.php";
    $content = ob_get_clean();
    require __DIR__ . '/Views/layout.php';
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
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path' => '/',
    ]);
    session_start();
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $pdo = new PDO((string) config('db.dsn'), config('db.user'), config('db.pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS leads (
            id INTEGER PRIMARY KEY AUTOINCREMENT, lead_code TEXT NOT NULL UNIQUE,
            full_name TEXT NOT NULL, company_name TEXT NOT NULL, job_title TEXT NOT NULL,
            email TEXT NOT NULL, phone TEXT NOT NULL, branch_range TEXT NOT NULL,
            sku_estimate TEXT, main_need TEXT NOT NULL, notes TEXT,
            consent_at TEXT NOT NULL, ip_hash TEXT NOT NULL, created_at TEXT NOT NULL)');
    }
    return $pdo;
}
