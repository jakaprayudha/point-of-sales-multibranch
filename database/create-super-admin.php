<?php
declare(strict_types=1);

/*
 * Membuat akun Super Admin (vendor) dari server.
 * Pemakaian:
 *   php database/create-super-admin.php --name="Nama Lengkap" --username=nama --email=nama@domain.com
 * Password diminta lewat input (tidak ditulis di argumen agar tidak tersimpan di riwayat shell).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

$opts = getopt('', ['name:', 'username:', 'email:']);
$data = [
    'name' => trim((string) ($opts['name'] ?? '')),
    'username' => mb_strtolower(trim((string) ($opts['username'] ?? ''))),
    'email' => mb_strtolower(trim((string) ($opts['email'] ?? ''))),
];

$readSecret = function (string $prompt): string {
    fwrite(STDERR, $prompt);
    $tty = function_exists('posix_isatty') && posix_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        fwrite(STDERR, "\n");
    }
    return $value;
};
$data['password'] = $readSecret('Password: ');
$data['password_confirmation'] = $readSecret('Ulangi password: ');

$errors = Platform::validateUser($data);
if ($errors) {
    foreach ($errors as $field => $message) {
        fwrite(STDERR, "- $field: $message\n");
    }
    exit(1);
}

$userId = Platform::createSuperAdmin($data['name'], $data['username'], $data['email'], $data['password']);
Audit::log('platform.super_admin_created_cli', null, $userId, 'user', (string) $userId);
echo "Super Admin dibuat: {$data['username']} (ID $userId)\n";
