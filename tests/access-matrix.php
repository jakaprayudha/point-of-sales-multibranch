<?php
declare(strict_types=1);
/**
 * Daftar menu aplikasi beserta hasil yang diharapkan untuk satu pengguna: "url allow|deny".
 * Dipakai tests/suites/phase8.sh untuk memastikan setiap menu menolak (403) pengguna tanpa hak akses
 * dan tidak ada menu yang terbuka hanya karena tidak tercantum di menu.
 * Pemakaian: php tests/access-matrix.php <username> [branch_id]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
$stmt = db()->prepare('SELECT id, session_version FROM users WHERE username = ?');
$stmt->execute([$argv[1] ?? '']);
$u = $stmt->fetch() ?: exit("pengguna tidak ditemukan\n");
$_SESSION = ['uid' => (int) $u['id'], 'ver' => (int) $u['session_version'], 'last_activity' => time()];
if (isset($argv[2]) && $argv[2] !== '') {
    $_SESSION['branch_id'] = (int) $argv[2];
}
foreach (Modules::all() as $group => [, $items]) {
    foreach ($items as $item => $def) {
        if (empty($def[5])) {
            continue;
        }
        $perm = "$group.$item.view";
        echo "/app/$group/$item " . (Auth::can($perm) ? 'allow' : 'deny') . "\n";
    }
}
