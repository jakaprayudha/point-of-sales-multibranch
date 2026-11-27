<?php
declare(strict_types=1);
/**
 * Server S3 tiruan untuk uji backup offsite: php -S localhost:8098 tests/fake-s3.php
 * Memeriksa tanda tangan SigV4 (kunci UJIKEY / rahasia UJISECRET, region auto) dan hash isi,
 * lalu mendukung PUT objek, GET daftar (list-type=2, prefix), dan DELETE. Objek disimpan di tests/.work/s3/.
 */
require __DIR__ . '/../app/Offsite.php';
$root = __DIR__ . '/.work/s3';
$method = $_SERVER['REQUEST_METHOD'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$h = array_change_key_case(getallheaders(), CASE_LOWER);
$body = $method === 'PUT' ? (string) file_get_contents('php://input') : '';
$deny = function (int $code, string $msg) {
    http_response_code($code);
    echo "<Error><Code>Denied</Code><Message>$msg</Message></Error>";
    exit;
};
if (!preg_match('#Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request, SignedHeaders=([^,]+), Signature=([a-f0-9]{64})#', $h['authorization'] ?? '', $m)) {
    $deny(403, 'Authorization tidak ada');
}
if ($m[1] !== 'UJIKEY') {
    $deny(403, 'InvalidAccessKeyId');
}
if (hash('sha256', $body) !== ($h['x-amz-content-sha256'] ?? '')) {
    $deny(400, 'XAmzContentSHA256Mismatch');
}
$signedHeaders = [];
foreach (explode(';', $m[4]) as $name) {
    $signedHeaders[$name] = $h[$name] ?? '';
}
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$expected = Offsite::authorization($method, $path, $query, $signedHeaders, $h['x-amz-content-sha256'], 'UJIKEY', 'UJISECRET', $m[3], 's3');
if (!hash_equals($expected, $h['authorization'])) {
    $deny(403, 'SignatureDoesNotMatch');
}
[$bucket, $key] = array_pad(explode('/', ltrim($path, '/'), 2), 2, '');
$file = $root . '/' . $bucket . '/' . str_replace(['..', "\0"], '', $key);
if ($method === 'PUT') {
    @mkdir(dirname($file), 0777, true);
    file_put_contents($file, $body);
    header('ETag: "' . md5($body) . '"');
    exit;
}
if ($method === 'DELETE') {
    @unlink($file);
    http_response_code(204);
    exit;
}
if ($method === 'GET' && ($query['list-type'] ?? '') === '2') {
    $prefix = (string) ($query['prefix'] ?? '');
    header('Content-Type: application/xml');
    echo '<?xml version="1.0" encoding="UTF-8"?><ListBucketResult><Name>' . htmlspecialchars($bucket) . '</Name><IsTruncated>false</IsTruncated>';
    foreach (glob($root . '/' . $bucket . '/' . $prefix . '*') ?: [] as $f) {
        echo '<Contents><Key>' . htmlspecialchars(substr($f, strlen($root . '/' . $bucket . '/'))) . '</Key><LastModified>' . gmdate('Y-m-d\TH:i:s.000\Z', filemtime($f))
            . '</LastModified><Size>' . filesize($f) . '</Size></Contents>';
    }
    echo '</ListBucketResult>';
    exit;
}
$deny(400, 'Operasi tidak didukung');
