<?php
/**
 * Autentikator perangkat lunak untuk uji passkey (P-256, ES256, atestasi "none").
 *   php tests/webauthn-soft.php create <origin> <rpId> <options.json> <state file>   → JSON {clientDataJSON, attestationObject}
 *   php tests/webauthn-soft.php get <origin> <rpId> <options.json> <state file> [counter]  → JSON {id, clientDataJSON, authenticatorData, signature}
 * State file menyimpan kunci privat & id kredensial.
 */
[, $mode, $origin, $rpId, $optFile, $state] = $argv;
$counter = (int) ($argv[6] ?? 1);
$o = json_decode(file_get_contents($optFile), true);
$b64u = fn (string $b) => rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
$cborLen = function (int $major, int $len): string {
    if ($len < 24) return chr($major << 5 | $len);
    if ($len < 256) return chr($major << 5 | 24) . chr($len);
    return chr($major << 5 | 25) . pack('n', $len);
};
$cbor = function ($v) use (&$cbor, $cborLen): string {
    if (is_int($v)) return $v >= 0 ? $cborLen(0, $v) : $cborLen(1, -1 - $v);
    if (is_array($v) && array_key_exists('__bytes', $v)) return $cborLen(2, strlen($v['__bytes'])) . $v['__bytes'];
    if (is_string($v)) return $cborLen(3, strlen($v)) . $v;
    if (is_array($v)) { $s = $cborLen(5, count($v)); foreach ($v as $k => $x) $s .= $cbor($k) . $cbor($x); return $s; }
    throw new Exception('cbor');
};
$flags = chr(0x01 | 0x04 | ($mode === 'create' ? 0x40 : 0));
$rpHash = hash('sha256', $rpId, true);
if ($mode === 'create') {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($key, $pem);
    $d = openssl_pkey_get_details($key);
    $credId = random_bytes(16);
    file_put_contents($state, json_encode(['pem' => $pem, 'id' => $b64u($credId)]));
    $cose = $cbor([1 => 2, 3 => -7, -1 => 1, -2 => ['__bytes' => $d['ec']['x']], -3 => ['__bytes' => $d['ec']['y']]]);
    $authData = $rpHash . $flags . pack('N', 0) . str_repeat("\0", 16) . pack('n', strlen($credId)) . $credId . $cose;
    $client = json_encode(['type' => 'webauthn.create', 'challenge' => $o['challenge'], 'origin' => $origin, 'crossOrigin' => false]);
    $att = $cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => ['__bytes' => $authData]]);
    echo json_encode(['clientDataJSON' => $b64u($client), 'attestationObject' => $b64u($att), 'name' => 'Laptop uji']);
} else {
    $st = json_decode(file_get_contents($state), true);
    $authData = $rpHash . $flags . pack('N', $counter);
    $client = json_encode(['type' => 'webauthn.get', 'challenge' => $o['challenge'], 'origin' => $origin, 'crossOrigin' => false]);
    openssl_sign($authData . hash('sha256', $client, true), $sig, $st['pem'], OPENSSL_ALGO_SHA256);
    echo json_encode(['id' => $st['id'], 'clientDataJSON' => $b64u($client), 'authenticatorData' => $b64u($authData), 'signature' => $b64u($sig)]);
}
