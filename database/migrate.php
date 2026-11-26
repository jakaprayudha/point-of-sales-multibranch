<?php
declare(strict_types=1);

/*
 * Menjalankan file database/migrations/*.sql yang belum pernah dijalankan, sesuai urutan nama.
 * Pemakaian: php database/migrate.php
 * Tanpa SSH di hosting: impor file migrasi lewat phpMyAdmin sesuai urutan, lalu isi tabel
 * migrations dengan nama file yang sudah diimpor (lihat README).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/bootstrap.php';

$pdo = db();
$pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
    name VARCHAR(190) NOT NULL PRIMARY KEY,
    ran_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

$done = $pdo->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

$ran = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $done, true)) {
        continue;
    }
    // DDL MySQL melakukan commit otomatis, jadi pernyataan dijalankan satu per satu.
    $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
    $pdo->prepare('INSERT INTO migrations (name, ran_at) VALUES (?, ?)')->execute([$name, date('Y-m-d H:i:s')]);
    echo "Migrasi dijalankan: $name\n";
    $ran++;
}
echo $ran === 0 ? "Tidak ada migrasi baru.\n" : "Selesai.\n";
