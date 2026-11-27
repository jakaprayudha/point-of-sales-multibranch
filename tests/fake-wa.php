<?php
/**
 * Gateway WhatsApp tiruan untuk uji: php -S localhost:8096 tests/fake-wa.php
 * Mencatat setiap permintaan ke tests/.work/wa-requests.log (path, header Authorization, isi) dan
 * menjawab seperti Fonnte/Wablas: {"status": true} atau {"status": false, "reason": ...} bila pesan memuat "TOLAK".
 */
$body = (string) file_get_contents('php://input');
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$fields = $_POST ?: (json_decode($body, true) ?: []);
file_put_contents(__DIR__ . '/.work/wa-requests.log', json_encode(['path' => parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), 'auth' => $auth, 'fields' => $fields]) . "\n", FILE_APPEND);
header('Content-Type: application/json');
echo str_contains((string) ($fields['message'] ?? ''), 'TOLAK') ? '{"status":false,"reason":"nomor tidak terdaftar"}' : '{"status":true,"detail":"success"}';
