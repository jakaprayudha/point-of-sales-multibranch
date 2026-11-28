<?php
declare(strict_types=1);

/**
 * WhatsApp ke pelanggan lewat gateway pihak ketiga. Pesan masuk antrean (whatsapp_messages) dan dikirim setelah
 * respons halaman selesai (atau oleh cron), sehingga POS tidak menunggu gateway.
 * config 'whatsapp' => ['provider' => '' | 'fonnte' | 'wablas' | 'webhook' | 'fake', 'token' => '', 'url' => '']
 *   fonnte  : https://api.fonnte.com/send (header Authorization: token; target, message)
 *   wablas  : url = https://{server}.wablas.com, POST /api/send-message (header Authorization: token; phone, message)
 *   webhook : POST JSON {phone, message} ke url dengan header Authorization: Bearer token (untuk penyedia lain)
 *   fake    : tidak dikirim, hanya ditandai terkirim (uji/demo)
 * Jenis pesan diaktifkan per perusahaan: wa_receipt, wa_order_ready, wa_birthday, wa_reminder.
 */
final class Messaging
{
    public const KINDS = ['receipt' => 'Struk setelah transaksi', 'order_ready' => 'Pesanan siap diambil', 'birthday' => 'Voucher ulang tahun', 'reminder' => 'Pengingat tagihan', 'approval' => 'Tautan persetujuan (ke penyetuju)'];
    public const PROVIDERS = ['fonnte' => 'Fonnte', 'wablas' => 'Wablas', 'webhook' => 'Webhook (penyedia lain)', 'fake' => 'Mode uji (tidak terkirim)'];

    private static bool $flushScheduled = false;

    public static function provider(): string
    {
        $p = (string) config('whatsapp.provider', '');
        return isset(self::PROVIDERS[$p]) ? $p : '';
    }

    public static function enabled(): bool
    {
        return self::provider() !== '';
    }

    /** Jenis pesan aktif untuk perusahaan. */
    public static function wants(int $companyId, string $kind): bool
    {
        return self::enabled() && Settings::get($companyId, "wa_$kind") === '1';
    }

    /** Nomor internasional tanpa tanda: 0812… → 62812… */
    public static function normalize(string $phone): ?string
    {
        $d = preg_replace('/\D/', '', $phone);
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        } elseif (str_starts_with($d, '8')) {
            $d = '62' . $d;
        }
        return preg_match('/^62\d{8,13}$/D', $d) ? $d : null;
    }

    /** Masukkan ke antrean; dikirim setelah respons. @return bool nomor valid dan masuk antrean */
    public static function send(int $companyId, string $phone, string $text, string $kind): bool
    {
        $to = self::normalize($phone);
        if (!self::enabled() || $to === null || trim($text) === '') {
            return false;
        }
        db()->prepare('INSERT INTO whatsapp_messages (company_id, phone, kind, body, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$companyId, $to, $kind, mb_substr($text, 0, 4000), now()]);
        if (!self::$flushScheduled && PHP_SAPI !== 'cli') {
            self::$flushScheduled = true;
            register_shutdown_function(function () {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }
                self::flush(20);
            });
        }
        return true;
    }

    /** Kirim pesan di antrean (maksimal $limit, maksimal 3 percobaan per pesan). @return int terkirim */
    public static function flush(int $limit = 100): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $stmt = db()->prepare("SELECT * FROM whatsapp_messages WHERE status = 'queued' AND attempts < 3 ORDER BY id LIMIT " . max(1, $limit));
        $stmt->execute();
        $n = 0;
        foreach ($stmt->fetchAll() as $m) {
            // Klaim pesan agar dua proses tidak mengirim yang sama.
            $claim = db()->prepare("UPDATE whatsapp_messages SET status = 'sending', attempts = attempts + 1 WHERE id = ? AND status = 'queued'");
            $claim->execute([$m['id']]);
            if ($claim->rowCount() === 0) {
                continue;
            }
            try {
                self::deliver($m['phone'], $m['body']);
                db()->prepare("UPDATE whatsapp_messages SET status = 'sent', provider = ?, sent_at = ?, error = NULL WHERE id = ?")->execute([self::provider(), now(), $m['id']]);
                $n++;
            } catch (Throwable $ex) {
                $final = (int) $m['attempts'] + 1 >= 3;
                db()->prepare('UPDATE whatsapp_messages SET status = ?, provider = ?, error = ? WHERE id = ?')
                    ->execute([$final ? 'failed' : 'queued', self::provider(), mb_substr($ex->getMessage(), 0, 255), $m['id']]);
            }
        }
        return $n;
    }

    private static function deliver(string $phone, string $text): void
    {
        $p = self::provider();
        if ($p === 'fake') {
            return;
        }
        $token = (string) config('whatsapp.token', '');
        [$url, $headers, $body] = match ($p) {
            'fonnte' => ['https://api.fonnte.com/send', ["Authorization: $token"], http_build_query(['target' => $phone, 'message' => $text, 'countryCode' => '62'])],
            'wablas' => [rtrim((string) config('whatsapp.url', ''), '/') . '/api/send-message', ["Authorization: $token"], http_build_query(['phone' => $phone, 'message' => $text])],
            'webhook' => [(string) config('whatsapp.url', ''), ["Authorization: Bearer $token", 'Content-Type: application/json'], json_encode(['phone' => $phone, 'message' => $text])],
        };
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi curl PHP diperlukan untuk WhatsApp.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res === false) {
            throw new RuntimeException("Gateway tidak dapat dihubungi: $err");
        }
        $j = json_decode((string) $res, true);
        // Fonnte & Wablas: {"status": true|false, "reason"/"message": ...}
        if ($code >= 300 || (is_array($j) && array_key_exists('status', $j) && $j['status'] === false)) {
            throw new RuntimeException("Gateway menolak (HTTP $code): " . mb_substr((string) ($j['reason'] ?? $j['message'] ?? $res), 0, 160));
        }
    }

    public static function recent(int $companyId, int $limit = 30): array
    {
        $stmt = db()->prepare("SELECT * FROM whatsapp_messages WHERE company_id = ? ORDER BY id DESC LIMIT $limit");
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }
}
