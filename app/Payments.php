<?php
declare(strict_types=1);

/**
 * QRIS dinamis lewat payment gateway. Pelanggan memindai QR berisi nominal tepat; status lunas datang dari
 * webhook gateway (bertanda tangan) atau pengecekan status, sehingga kasir tidak perlu memeriksa ponsel.
 *
 * Konfigurasi (config.php):
 *   'payment' => ['qris' => ['provider' => 'midtrans', 'server_key' => 'SB-Mid-server-…', 'production' => false, 'acquirer' => 'gopay']]
 *   provider 'fake' = mode uji/demo tanpa akun gateway (QR palsu, tombol "Simulasikan lunas"). Kosong = fitur nonaktif.
 * Webhook Midtrans: arahkan Payment Notification URL ke {base_url}/api/payments/midtrans.
 */
final class Payments
{
    public const TTL_MINUTES = 15;

    public static function provider(): string
    {
        $p = (string) config('payment.qris.provider', '');
        return in_array($p, ['midtrans', 'fake'], true) ? $p : '';
    }

    public static function enabled(): bool
    {
        return self::provider() === 'fake' || (self::provider() === 'midtrans' && (string) config('payment.qris.server_key', '') !== '');
    }

    private static function midtransBase(): string
    {
        return config('payment.qris.production', false) ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    /** @return array tagihan baru dengan qr_string */
    public static function createQris(array $user, int $branchId, string $amountRaw): array
    {
        if (!self::enabled()) {
            throw new PosError('QRIS dinamis belum diaktifkan.');
        }
        $amount = Num::parse(str_replace('.', '', $amountRaw), 0);
        if ($amount === null || bccomp($amount, '1', 0) < 0 || bccomp($amount, '10000000', 0) > 0) {
            throw new PosError('Nominal QRIS 1 – 10.000.000 rupiah.');
        }
        $companyId = (int) $user['company_id'];
        $ref = 'JNR-' . $companyId . '-' . date('ymdHis', clock()) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $provider = self::provider();
        $qr = null;
        $txn = null;
        $raw = null;
        if ($provider === 'midtrans') {
            $res = self::midtrans('POST', '/v2/charge', [
                'payment_type' => 'qris',
                'transaction_details' => ['order_id' => $ref, 'gross_amount' => (int) $amount],
                'qris' => ['acquirer' => (string) config('payment.qris.acquirer', 'gopay')],
                'custom_expiry' => ['expiry_duration' => self::TTL_MINUTES, 'unit' => 'minute'],
            ]);
            if (!in_array((string) ($res['status_code'] ?? ''), ['200', '201'], true) || empty($res['qr_string'])) {
                throw new PosError('Gateway menolak QRIS: ' . ($res['status_message'] ?? 'tidak ada respons') . '.');
            }
            $qr = (string) $res['qr_string'];
            $txn = $res['transaction_id'] ?? null;
            $raw = $res;
        } else {
            // Mode uji: payload berformat QRIS (EMVCo) tetapi tidak dapat dibayar.
            $payload = '000201010212' . '26' . sprintf('%02d', strlen('0011ID.JOINNER0106' . substr($ref, -6))) . '0011ID.JOINNER0106' . substr($ref, -6)
                . '5204541153033605' . sprintf('%02d', strlen($amount)) . $amount . '5802ID5908JOINNER6007BANDUNG6304';
            $qr = $payload . strtoupper(dechex(crc32($payload) & 0xFFFF));
        }
        db()->prepare('INSERT INTO payment_intents (company_id, branch_id, provider, ref, amount, status, qr_string, provider_txn_id, expires_at, raw, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, \'pending\', ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $branchId, $provider, $ref, $amount, $qr, $txn, date('Y-m-d H:i:s', clock() + self::TTL_MINUTES * 60),
                $raw ? json_encode($raw) : null, $user['id'], now()]);
        return self::find($companyId, (int) db()->lastInsertId());
    }

    public static function find(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT * FROM payment_intents WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        return $stmt->fetch() ?: null;
    }

    /** Status terbaru; tagihan pending di Midtrans dicek ulang (cadangan bila webhook tidak sampai). */
    public static function refresh(array $intent): array
    {
        if ($intent['status'] === 'pending' && strtotime($intent['expires_at']) < clock()) {
            db()->prepare("UPDATE payment_intents SET status = 'expired' WHERE id = ? AND status = 'pending'")->execute([$intent['id']]);
            $intent['status'] = 'expired';
        }
        if ($intent['status'] === 'pending' && $intent['provider'] === 'midtrans') {
            try {
                $res = self::midtrans('GET', '/v2/' . rawurlencode($intent['ref']) . '/status', null);
                self::apply($intent['ref'], (string) ($res['transaction_status'] ?? ''), $res);
                $intent = self::find((int) $intent['company_id'], (int) $intent['id']);
            } catch (Throwable $ex) {
                error_log('Cek status QRIS gagal: ' . $ex->getMessage());
            }
        }
        return $intent;
    }

    /** Terapkan status gateway ke tagihan (idempoten). */
    public static function apply(string $ref, string $txStatus, array $raw): void
    {
        $status = match ($txStatus) {
            'settlement', 'capture' => 'paid',
            'expire' => 'expired',
            'cancel', 'deny', 'failure' => 'failed',
            default => null,
        };
        if ($status === null) {
            return;
        }
        db()->prepare("UPDATE payment_intents SET status = ?, paid_at = IF(? = 'paid', COALESCE(paid_at, ?), paid_at), raw = ? WHERE ref = ? AND status = 'pending'")
            ->execute([$status, $status, now(), json_encode($raw), $ref]);
    }

    /** Webhook Midtrans: tanda tangan SHA-512(order_id + status_code + gross_amount + server_key) wajib cocok. */
    public static function webhook(array $n): bool
    {
        $key = (string) config('payment.qris.server_key', '');
        $sig = hash('sha512', ($n['order_id'] ?? '') . ($n['status_code'] ?? '') . ($n['gross_amount'] ?? '') . $key);
        if ($key === '' || !hash_equals($sig, (string) ($n['signature_key'] ?? ''))) {
            return false;
        }
        $stmt = db()->prepare('SELECT amount FROM payment_intents WHERE ref = ?');
        $stmt->execute([(string) $n['order_id']]);
        $amount = $stmt->fetchColumn();
        // Nominal harus sama dengan tagihan.
        if ($amount === false || bccomp((string) $amount, (string) ($n['gross_amount'] ?? '0'), 2) !== 0) {
            return false;
        }
        self::apply((string) $n['order_id'], (string) ($n['transaction_status'] ?? ''), $n);
        return true;
    }

    /** Mode uji: tandai lunas. */
    public static function simulatePaid(array $intent): void
    {
        if ($intent['provider'] !== 'fake') {
            throw new PosError('Simulasi hanya untuk mode uji.');
        }
        self::apply($intent['ref'], 'settlement', ['simulated' => true]);
    }

    /**
     * Validasi pembayaran QRIS dinamis di checkout (dipanggil di dalam transaksi): tagihan lunas, cabang dan nominal sama,
     * belum dipakai penjualan lain. Mengembalikan baris tagihan yang dikunci.
     */
    public static function lockForSale(int $companyId, int $branchId, int $intentId, string $amount): array
    {
        $stmt = db()->prepare('SELECT * FROM payment_intents WHERE id = ? AND company_id = ? FOR UPDATE');
        $stmt->execute([$intentId, $companyId]);
        $i = $stmt->fetch();
        if (!$i || (int) $i['branch_id'] !== $branchId) {
            throw new PosError('Tagihan QRIS tidak ditemukan di cabang ini.');
        }
        if ($i['status'] !== 'paid') {
            throw new PosError('QRIS belum dibayar pelanggan.');
        }
        if ($i['sale_id'] !== null) {
            throw new PosError('Tagihan QRIS ini sudah dipakai transaksi lain.');
        }
        if (bccomp($i['amount'], $amount, 2) !== 0) {
            throw new PosError('Nominal QRIS (Rp ' . Num::format($i['amount']) . ') berbeda dengan pembayaran.');
        }
        return $i;
    }

    private static function midtrans(string $method, string $path, ?array $body): array
    {
        $ch = curl_init(self::midtransBase() . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json',
                'Authorization: Basic ' . base64_encode((string) config('payment.qris.server_key', '') . ':')],
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $out = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($out === false) {
            throw new PosError('Gateway tidak dapat dihubungi: ' . $err);
        }
        return json_decode((string) $out, true) ?: [];
    }
}
