<?php
declare(strict_types=1);

/**
 * Login tanpa password dengan passkey (WebAuthn / FIDO2): sidik jari, Face ID, PIN perangkat, atau kunci keamanan.
 * Verifikasi tanpa library: CBOR minimal, kunci COSE ES256 (P-256) atau RS256 diubah ke PEM, lalu openssl_verify.
 * Atestasi "none" (tidak memeriksa merek perangkat). Passkey dengan verifikasi pengguna (UV) dihitung sebagai
 * login 2 langkah, jadi memenuhi kebijakan require_2fa.
 */
final class Passkey
{
    public static function rpId(): string
    {
        return (string) parse_url((string) config('base_url'), PHP_URL_HOST);
    }

    public static function origin(): string
    {
        $u = parse_url((string) config('base_url'));
        return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
    }

    public static function b64u(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64u(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        if ($r === false) {
            throw new PosError('Data passkey tidak valid.');
        }
        return $r;
    }

    // ------------------------------------------------------------------ CBOR (subset WebAuthn)

    /** @return array{0:mixed, 1:int} nilai dan posisi berikutnya */
    public static function cbor(string $b, int $p = 0): array
    {
        if ($p >= strlen($b)) {
            throw new PosError('CBOR terpotong.');
        }
        $ib = ord($b[$p++]);
        $mt = $ib >> 5;
        $ai = $ib & 31;
        if ($ai < 24) {
            $len = $ai;
        } elseif ($ai === 24) {
            $len = ord($b[$p]);
            $p += 1;
        } elseif ($ai === 25) {
            $len = unpack('n', substr($b, $p, 2))[1];
            $p += 2;
        } elseif ($ai === 26) {
            $len = unpack('N', substr($b, $p, 4))[1];
            $p += 4;
        } elseif ($ai === 27) {
            $len = unpack('J', substr($b, $p, 8))[1];
            $p += 8;
        } else {
            throw new PosError('CBOR tidak didukung.');
        }
        switch ($mt) {
            case 0: return [$len, $p];
            case 1: return [-1 - $len, $p];
            case 2: return [substr($b, $p, $len), $p + $len];
            case 3: return [substr($b, $p, $len), $p + $len];
            case 4:
                $a = [];
                for ($i = 0; $i < $len; $i++) {
                    [$a[], $p] = self::cbor($b, $p);
                }
                return [$a, $p];
            case 5:
                $m = [];
                for ($i = 0; $i < $len; $i++) {
                    [$k, $p] = self::cbor($b, $p);
                    [$m[$k], $p] = self::cbor($b, $p);
                }
                return [$m, $p];
            case 7:
                return [$ai === 20 ? false : ($ai === 21 ? true : null), $p];
        }
        throw new PosError('CBOR tidak didukung.');
    }

    /** Kunci COSE → PEM (ES256 / RS256). */
    public static function coseToPem(array $k): array
    {
        $der = fn (int $tag, string $v) => chr($tag) . self::derLen(strlen($v)) . $v;
        if (($k[1] ?? null) === 2 && ($k[3] ?? null) === -7 && ($k[-1] ?? null) === 1) {
            $point = "\x04" . $k[-2] . $k[-3];
            $alg = $der(0x30, $der(0x06, "\x2a\x86\x48\xce\x3d\x02\x01") . $der(0x06, "\x2a\x86\x48\xce\x3d\x03\x01\x07"));
            $spki = $der(0x30, $alg . $der(0x03, "\x00" . $point));
            $type = 'ES256';
        } elseif (($k[1] ?? null) === 3 && ($k[3] ?? null) === -257) {
            $int = fn (string $v) => $der(0x02, (ord($v[0]) & 0x80 ? "\x00" : '') . $v);
            $rsa = $der(0x30, $int($k[-1]) . $int($k[-2]));
            $alg = $der(0x30, $der(0x06, "\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01") . "\x05\x00");
            $spki = $der(0x30, $alg . $der(0x03, "\x00" . $rsa));
            $type = 'RS256';
        } else {
            throw new PosError('Jenis kunci passkey tidak didukung (gunakan ES256 atau RS256).');
        }
        return [$type, "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n"];
    }

    private static function derLen(int $n): string
    {
        if ($n < 128) {
            return chr($n);
        }
        $s = ltrim(pack('N', $n), "\x00");
        return chr(0x80 | strlen($s)) . $s;
    }

    // ------------------------------------------------------------------ Registrasi

    public static function list(int $userId): array
    {
        $s = db()->prepare('SELECT id, name, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY id');
        $s->execute([$userId]);
        return $s->fetchAll();
    }

    public static function registerOptions(array $user): array
    {
        $challenge = random_bytes(32);
        $_SESSION['passkey_reg'] = ['c' => self::b64u($challenge), 'at' => time()];
        $s = db()->prepare('SELECT credential_id FROM user_passkeys WHERE user_id = ?');
        $s->execute([$user['id']]);
        return [
            'challenge' => self::b64u($challenge),
            'rp' => ['name' => 'Joinner POS', 'id' => self::rpId()],
            'user' => ['id' => self::b64u(hash('sha256', 'passkey-user|' . $user['id'] . '|' . config('app_key'), true)), 'name' => (string) ($user['username'] ?: $user['email']), 'displayName' => $user['name']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'timeout' => 120000, 'attestation' => 'none',
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'excludeCredentials' => array_map(fn ($c) => ['type' => 'public-key', 'id' => $c], $s->fetchAll(PDO::FETCH_COLUMN)),
        ];
    }

    private static function clientData(string $json, string $type, string $challenge): void
    {
        $c = json_decode($json, true);
        if (!is_array($c) || ($c['type'] ?? '') !== $type) {
            throw new PosError('Respons passkey tidak valid.');
        }
        if (!hash_equals($challenge, (string) ($c['challenge'] ?? ''))) {
            throw new PosError('Tantangan passkey tidak cocok. Coba lagi.');
        }
        if (($c['origin'] ?? '') !== self::origin()) {
            throw new PosError('Passkey dibuat untuk alamat lain.');
        }
    }

    /** @return array{rpIdHash:string, flags:int, count:int, rest:string} */
    private static function authData(string $ad): array
    {
        if (strlen($ad) < 37) {
            throw new PosError('Data autentikator tidak lengkap.');
        }
        $r = ['rpIdHash' => substr($ad, 0, 32), 'flags' => ord($ad[32]), 'count' => unpack('N', substr($ad, 33, 4))[1], 'rest' => substr($ad, 37)];
        if (!hash_equals(hash('sha256', self::rpId(), true), $r['rpIdHash'])) {
            throw new PosError('Passkey bukan untuk situs ini.');
        }
        if (!($r['flags'] & 0x01) || !($r['flags'] & 0x04)) {
            throw new PosError('Perangkat harus memverifikasi Anda (sidik jari, wajah, atau PIN).');
        }
        return $r;
    }

    public static function register(array $user, array $in): int
    {
        $reg = $_SESSION['passkey_reg'] ?? null;
        unset($_SESSION['passkey_reg']);
        if (!$reg || time() - (int) $reg['at'] > 300) {
            throw new PosError('Waktu pendaftaran passkey habis. Coba lagi.');
        }
        $clientJson = self::unb64u((string) ($in['clientDataJSON'] ?? ''));
        self::clientData($clientJson, 'webauthn.create', $reg['c']);
        [$att] = self::cbor(self::unb64u((string) ($in['attestationObject'] ?? '')));
        if (!is_array($att) || !isset($att['authData'])) {
            throw new PosError('Atestasi passkey tidak valid.');
        }
        $ad = self::authData((string) $att['authData']);
        if (!($ad['flags'] & 0x40) || strlen($ad['rest']) < 18) {
            throw new PosError('Data kredensial tidak ada.');
        }
        $idLen = unpack('n', substr($ad['rest'], 16, 2))[1];
        $credId = substr($ad['rest'], 18, $idLen);
        [$cose] = self::cbor($ad['rest'], 18 + $idLen);
        [$alg, $pem] = self::coseToPem($cose);
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 60) ?: 'Passkey ' . date('j M Y', clock());
        try {
            db()->prepare('INSERT INTO user_passkeys (user_id, credential_id, public_key, alg, sign_count, name, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$user['id'], self::b64u($credId), $pem, $alg, $ad['count'], $name, now()]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                throw new PosError('Passkey ini sudah terdaftar.');
            }
            throw $ex;
        }
        return (int) db()->lastInsertId();
    }

    public static function remove(int $userId, int $id): void
    {
        db()->prepare('DELETE FROM user_passkeys WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }

    public static function enabled(int $userId): bool
    {
        $s = db()->prepare('SELECT 1 FROM user_passkeys WHERE user_id = ? LIMIT 1');
        try {
            $s->execute([$userId]);
        } catch (PDOException) {
            return false;
        }
        return (bool) $s->fetchColumn();
    }

    // ------------------------------------------------------------------ Login

    public static function loginOptions(): array
    {
        $challenge = random_bytes(32);
        $_SESSION['passkey_login'] = ['c' => self::b64u($challenge), 'at' => time()];
        return ['challenge' => self::b64u($challenge), 'rpId' => self::rpId(), 'timeout' => 120000, 'userVerification' => 'required', 'allowCredentials' => []];
    }

    /** Verifikasi assertion; mengembalikan baris pengguna (id, company_id, session_version) atau melempar PosError. */
    public static function verifyLogin(array $in): array
    {
        $st = $_SESSION['passkey_login'] ?? null;
        unset($_SESSION['passkey_login']);
        if (!$st || time() - (int) $st['at'] > 300) {
            throw new PosError('Waktu login passkey habis. Coba lagi.');
        }
        $s = db()->prepare('SELECT p.*, u.company_id, u.is_active, u.session_version, c.is_active AS company_active FROM user_passkeys p JOIN users u ON u.id = p.user_id
            LEFT JOIN companies c ON c.id = u.company_id WHERE p.credential_id = ?');
        $s->execute([(string) ($in['id'] ?? '')]);
        $pk = $s->fetch();
        if (!$pk || !$pk['is_active'] || ($pk['company_id'] !== null && !$pk['company_active'])) {
            throw new PosError('Passkey tidak dikenal atau akun nonaktif.');
        }
        $clientJson = self::unb64u((string) ($in['clientDataJSON'] ?? ''));
        self::clientData($clientJson, 'webauthn.get', $st['c']);
        $adRaw = self::unb64u((string) ($in['authenticatorData'] ?? ''));
        $ad = self::authData($adRaw);
        $sig = self::unb64u((string) ($in['signature'] ?? ''));
        if (openssl_verify($adRaw . hash('sha256', $clientJson, true), $sig, $pk['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            throw new PosError('Tanda tangan passkey tidak valid.');
        }
        // Penghitung yang tidak naik menandakan autentikator digandakan (bila perangkat memakai penghitung).
        if ((int) $pk['sign_count'] > 0 && $ad['count'] <= (int) $pk['sign_count']) {
            throw new PosError('Passkey ditolak (penghitung tidak naik). Hubungi admin.');
        }
        db()->prepare('UPDATE user_passkeys SET sign_count = ?, last_used_at = ? WHERE id = ?')->execute([$ad['count'], now(), $pk['id']]);
        return ['id' => (int) $pk['user_id'], 'company_id' => $pk['company_id'], 'session_version' => (int) $pk['session_version']];
    }
}
