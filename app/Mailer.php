<?php
declare(strict_types=1);

/**
 * Pengirim email sederhana tanpa library pihak ketiga.
 * Driver: log (tulis ke storage/logs/mail.log), mail (fungsi mail()), smtp.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $text, ?string $html = null): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log('Mailer: alamat tujuan tidak valid.');
            return false;
        }
        $fromAddress = self::clean((string) config('mail.from_address'));
        $fromName = self::clean((string) config('mail.from_name', 'Joinner POS'));
        $subject = self::clean($subject);
        $message = self::build($to, $fromAddress, $fromName, $subject, $text, $html);

        try {
            return match ((string) config('mail.driver', 'log')) {
                'smtp' => self::smtp($fromAddress, $to, $message),
                'mail' => self::phpMail($to, $subject, $message),
                default => self::log($message),
            };
        } catch (Throwable $ex) {
            error_log('Mailer gagal: ' . $ex->getMessage());
            return false;
        }
    }

    /** Hapus CR/LF agar tidak bisa menyisipkan header tambahan. */
    private static function clean(string $value): string
    {
        return trim(str_replace(["\r", "\n"], ' ', $value));
    }

    private static function encodeHeader(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    /** @return array{headers: string, body: string} */
    private static function build(string $to, string $fromAddress, string $fromName, string $subject, string $text, ?string $html): array
    {
        $domain = substr(strrchr($fromAddress, '@') ?: '@localhost', 1);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeHeader($fromName) . " <$fromAddress>",
            "To: <$to>",
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(16)) . "@$domain>",
            'MIME-Version: 1.0',
        ];
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if ($html === null) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($text));
        } else {
            $boundary = 'b_' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/alternative; boundary=\"$boundary\"";
            $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($text))
                . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($html))
                . "--$boundary--\r\n";
        }
        return ['headers' => implode("\r\n", $headers), 'body' => $body];
    }

    private static function log(array $message): bool
    {
        $file = __DIR__ . '/../storage/logs/mail.log';
        $entry = "==== " . date('c') . " ====\r\n" . $message['headers'] . "\r\n\r\n" . $message['body'] . "\r\n";
        return file_put_contents($file, $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    private static function phpMail(string $to, string $subject, array $message): bool
    {
        // mail() menambahkan To dan Subject sendiri, jadi keduanya dikeluarkan dari header.
        $headers = implode("\r\n", array_filter(
            explode("\r\n", $message['headers']),
            fn ($h) => !str_starts_with($h, 'To:') && !str_starts_with($h, 'Subject:')
        ));
        return mail($to, self::encodeHeader($subject), $message['body'], $headers);
    }

    private static function smtp(string $from, string $to, array $message): bool
    {
        $cfg = (array) config('mail.smtp', []);
        $host = (string) ($cfg['host'] ?? '');
        $port = (int) ($cfg['port'] ?? 587);
        $enc = (string) ($cfg['encryption'] ?? 'tls');
        if ($host === '') {
            throw new RuntimeException('SMTP host belum diatur.');
        }

        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $socket = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new RuntimeException("Tidak dapat terhubung ke SMTP: $errstr");
        }
        stream_set_timeout($socket, 15);

        try {
            self::expect($socket, 220);
            $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
            self::command($socket, $ehlo, 250);
            if ($enc === 'tls') {
                self::command($socket, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new RuntimeException('STARTTLS gagal.');
                }
                self::command($socket, $ehlo, 250);
            }
            if (($cfg['username'] ?? '') !== '') {
                self::command($socket, 'AUTH LOGIN', 334);
                self::command($socket, base64_encode((string) $cfg['username']), 334);
                self::command($socket, base64_encode((string) ($cfg['password'] ?? '')), 235, true);
            }
            self::command($socket, "MAIL FROM:<$from>", 250);
            self::command($socket, "RCPT TO:<$to>", [250, 251]);
            self::command($socket, 'DATA', 354);
            // Baris yang diawali titik perlu digandakan titiknya (dot-stuffing).
            $data = preg_replace('/^\./m', '..', $message['headers'] . "\r\n\r\n" . $message['body']);
            self::command($socket, rtrim((string) $data, "\r\n") . "\r\n.", 250);
            fwrite($socket, "QUIT\r\n");
            return true;
        } finally {
            fclose($socket);
        }
    }

    /** @param int|int[] $expect */
    private static function command($socket, string $line, int|array $expect, bool $secret = false): void
    {
        fwrite($socket, $line . "\r\n");
        self::expect($socket, $expect, $secret ? '[rahasia]' : strtok($line, "\r\n"));
    }

    /** @param int|int[] $expect */
    private static function expect($socket, int|array $expect, string $after = 'connect'): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expect, true)) {
            throw new RuntimeException("SMTP menolak setelah \"$after\": " . trim($response));
        }
    }
}
