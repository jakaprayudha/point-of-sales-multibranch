<?php
declare(strict_types=1);

/**
 * Salinan backup di luar server (penyimpanan S3-compatible: Cloudflare R2, AWS S3, Backblaze B2, Wasabi, MinIO).
 * Ditandatangani AWS Signature Version 4 tanpa SDK; URL gaya path (endpoint/bucket/kunci) agar berlaku di semua penyedia.
 * Bila backup.offsite.encrypt_key diisi, file dienkripsi AES-256-GCM sebelum dikirim (penyedia tidak dapat membacanya).
 *
 * config 'backup' => ['offsite' => ['endpoint' => 'https://ACCOUNT.r2.cloudflarestorage.com', 'region' => 'auto',
 *     'bucket' => 'joinner-backup', 'key' => 'ACCESS_KEY', 'secret' => 'SECRET', 'prefix' => 'joinner/', 'keep_days' => 30, 'encrypt_key' => '']]
 */
final class Offsite
{
    private const MAGIC = "JNPOSENC1\n";
    private const MAX_ENCRYPT_BYTES = 512 * 1048576;

    public static function configured(): bool
    {
        $c = self::cfg();
        return $c['endpoint'] !== '' && $c['bucket'] !== '' && $c['key'] !== '' && $c['secret'] !== '';
    }

    private static function cfg(): array
    {
        $c = (array) config('backup.offsite', []);
        return [
            'endpoint' => rtrim((string) ($c['endpoint'] ?? ''), '/'), 'region' => (string) ($c['region'] ?? '') ?: 'auto',
            'bucket' => (string) ($c['bucket'] ?? ''), 'key' => (string) ($c['key'] ?? ''), 'secret' => (string) ($c['secret'] ?? ''),
            'prefix' => trim((string) ($c['prefix'] ?? 'joinner/'), '/') . '/', 'keep_days' => max(1, (int) ($c['keep_days'] ?? 30)),
            'encrypt_key' => (string) ($c['encrypt_key'] ?? ''),
        ];
    }

    /** Ringkasan konfigurasi untuk System Health (tanpa rahasia). */
    public static function describe(): string
    {
        $c = self::cfg();
        return self::configured() ? parse_url($c['endpoint'], PHP_URL_HOST) . '/' . $c['bucket'] . '/' . $c['prefix'] . ($c['encrypt_key'] !== '' ? ' · terenkripsi' : ' · tanpa enkripsi') : 'belum diatur';
    }

    // ------------------------------------------------------------------ Signature V4

    /**
     * Header Authorization SigV4. $headers: nama huruf kecil => nilai (host dan x-amz-date wajib ada).
     * @return string nilai header Authorization
     */
    public static function authorization(string $method, string $path, array $query, array $headers, string $payloadHash,
        string $key, string $secret, string $region, string $service): string
    {
        ksort($headers);
        $amzDate = $headers['x-amz-date'];
        $day = substr($amzDate, 0, 8);
        ksort($query);
        $qs = [];
        foreach ($query as $k => $v) {
            $qs[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
        }
        $canonHeaders = '';
        foreach ($headers as $k => $v) {
            $canonHeaders .= strtolower($k) . ':' . trim(preg_replace('/\s+/', ' ', (string) $v)) . "\n";
        }
        $signed = implode(';', array_keys($headers));
        $canonPath = implode('/', array_map('rawurlencode', explode('/', $path)));
        $canonical = "$method\n$canonPath\n" . implode('&', $qs) . "\n$canonHeaders\n$signed\n$payloadHash";
        $scope = "$day/$region/$service/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonical);
        $k = hash_hmac('sha256', $day, 'AWS4' . $secret, true);
        $k = hash_hmac('sha256', $region, $k, true);
        $k = hash_hmac('sha256', $service, $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        return "AWS4-HMAC-SHA256 Credential=$key/$scope, SignedHeaders=$signed, Signature=" . hash_hmac('sha256', $toSign, $k);
    }

    /** @return array{0:int, 1:string} [status HTTP, isi respons] */
    private static function request(string $method, string $objectKey, array $query = [], ?string $file = null): array
    {
        $c = self::cfg();
        $path = '/' . $c['bucket'] . ($objectKey !== '' ? '/' . $objectKey : '');
        $host = (string) parse_url($c['endpoint'], PHP_URL_HOST) . (parse_url($c['endpoint'], PHP_URL_PORT) ? ':' . parse_url($c['endpoint'], PHP_URL_PORT) : '');
        $hash = $file !== null ? hash_file('sha256', $file) : hash('sha256', '');
        $headers = ['host' => $host, 'x-amz-content-sha256' => $hash, 'x-amz-date' => gmdate('Ymd\THis\Z')];
        $auth = self::authorization($method, $path, $query, $headers, $hash, $c['key'], $c['secret'], $c['region'], 's3');
        ksort($query);
        $url = $c['endpoint'] . implode('/', array_map('rawurlencode', explode('/', $path))) . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $send = ['Authorization: ' . $auth, 'x-amz-content-sha256: ' . $hash, 'x-amz-date: ' . $headers['x-amz-date']];
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi curl PHP diperlukan untuk backup offsite.');
        }
        $ch = curl_init($url);
        $fh = null;
        $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 900, CURLOPT_HTTPHEADER => $send];
        if ($file !== null) {
            $fh = fopen($file, 'rb');
            $opts += [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($file)];
            $opts[CURLOPT_HTTPHEADER][] = 'Content-Type: application/octet-stream';
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($fh) {
            fclose($fh);
        }
        if ($body === false) {
            throw new RuntimeException("Tidak dapat menghubungi penyimpanan offsite: $err");
        }
        return [$status, (string) $body];
    }

    private static function fail(string $what, int $status, string $body): never
    {
        $msg = preg_match('#<Message>([^<]*)</Message>#', $body, $m) ? $m[1] : mb_substr(trim(strip_tags($body)), 0, 160);
        throw new RuntimeException("$what gagal (HTTP $status" . ($msg !== '' ? ": $msg" : '') . ').');
    }

    // ------------------------------------------------------------------ Operasi

    /** @return list<array{key:string, size:int, modified:int}> */
    public static function list(): array
    {
        $c = self::cfg();
        $out = [];
        $token = null;
        do {
            $q = ['list-type' => '2', 'prefix' => $c['prefix']] + ($token ? ['continuation-token' => $token] : []);
            [$status, $body] = self::request('GET', '', $q);
            if ($status !== 200) {
                self::fail('Daftar backup offsite', $status, $body);
            }
            $x = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET) ?: throw new RuntimeException('Respons daftar offsite tidak valid.');
            foreach ($x->Contents as $o) {
                $out[] = ['key' => (string) $o->Key, 'size' => (int) $o->Size, 'modified' => (int) strtotime((string) $o->LastModified)];
            }
            $token = (string) $x->IsTruncated === 'true' ? (string) $x->NextContinuationToken : null;
        } while ($token);
        usort($out, fn ($a, $b) => $b['modified'] <=> $a['modified']);
        return $out;
    }

    /**
     * Kirim satu file backup (dienkripsi bila diatur), lalu hapus salinan offsite yang lebih tua dari keep_days
     * (minimal 3 salinan terbaru selalu disimpan).
     * @return array{key:string, bytes:int, encrypted:bool, pruned:int}
     */
    public static function push(string $file): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Backup offsite belum diatur (config backup.offsite).');
        }
        $c = self::cfg();
        $send = $file;
        $encrypted = $c['encrypt_key'] !== '';
        if ($encrypted) {
            $send = $file . '.enc';
            self::encryptFile($file, $send, $c['encrypt_key']);
        }
        try {
            $key = $c['prefix'] . basename($send);
            [$status, $body] = self::request('PUT', $key, [], $send);
            if ($status < 200 || $status >= 300) {
                self::fail('Unggah backup offsite', $status, $body);
            }
            $bytes = (int) filesize($send);
        } finally {
            if ($encrypted) {
                @unlink($send);
            }
        }
        $pruned = 0;
        $limit = time() - $c['keep_days'] * 86400;
        foreach (array_slice(self::list(), 3) as $o) {
            if ($o['modified'] < $limit && str_starts_with($o['key'], $c['prefix'])) {
                [$status, $body] = self::request('DELETE', $o['key']);
                if ($status >= 300) {
                    self::fail('Hapus backup offsite lama', $status, $body);
                }
                $pruned++;
            }
        }
        return ['key' => $key, 'bytes' => $bytes, 'encrypted' => $encrypted, 'pruned' => $pruned];
    }

    // ------------------------------------------------------------------ Enkripsi

    private static function aesKey(string $passphrase): string
    {
        return hash_hkdf('sha256', $passphrase, 32, 'joinner-backup-v1');
    }

    public static function encryptFile(string $in, string $out, string $passphrase): void
    {
        if (filesize($in) > self::MAX_ENCRYPT_BYTES) {
            throw new RuntimeException('Backup terlalu besar untuk dienkripsi di server ini (maks. 512 MB).');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) file_get_contents($in), 'aes-256-gcm', self::aesKey($passphrase), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($cipher === false) {
            throw new RuntimeException('Enkripsi backup gagal.');
        }
        file_put_contents($out, self::MAGIC . $iv . $tag . $cipher);
        @chmod($out, 0640);
    }

    /** Buka file .enc hasil enkripsi (untuk pemulihan: php database/backup.php --decrypt=FILE.enc). */
    public static function decryptFile(string $in, string $out, string $passphrase): void
    {
        $data = (string) file_get_contents($in);
        if (!str_starts_with($data, self::MAGIC)) {
            throw new RuntimeException('Bukan file backup terenkripsi Joinner POS.');
        }
        $o = strlen(self::MAGIC);
        $plain = openssl_decrypt(substr($data, $o + 28), 'aes-256-gcm', self::aesKey($passphrase), OPENSSL_RAW_DATA, substr($data, $o, 12), substr($data, $o + 12, 16), self::MAGIC);
        if ($plain === false) {
            throw new RuntimeException('Kunci enkripsi salah atau file rusak.');
        }
        file_put_contents($out, $plain);
    }
}
