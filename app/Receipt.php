<?php
declare(strict_types=1);

/**
 * Struk dalam bentuk teks (lebar kolom tetap) untuk printer thermal ESC/POS, WhatsApp, dan email,
 * plus tautan struk publik bertanda tangan (HMAC) agar pelanggan dapat membuka struk tanpa login.
 */
final class Receipt
{
    public const PAPERS = ['80' => '80 mm (48 karakter)', '58' => '58 mm (32 karakter)'];

    public static function columns(int $companyId): int
    {
        return Settings::get($companyId, 'receipt_paper') === '58' ? 32 : 48;
    }

    /** Baris kiri-kanan dengan spasi di tengah; teks kiri dipotong bila terlalu panjang. */
    private static function lr(string $left, string $right, int $w): string
    {
        $space = $w - mb_strlen($right) - 1;
        $left = mb_strlen($left) > $space ? mb_substr($left, 0, $space) : $left;
        return $left . str_repeat(' ', max(1, $w - mb_strlen($left) - mb_strlen($right))) . $right;
    }

    private static function center(string $s, int $w): string
    {
        $s = mb_substr($s, 0, $w);
        return str_repeat(' ', intdiv($w - mb_strlen($s), 2)) . $s;
    }

    /** @return list<array{0:string,1:string}> [teks, gaya] — gaya: '' | 'center' | 'bold' | 'big' */
    public static function lines(array $sale, int $w): array
    {
        $cfg = Settings::all((int) $sale['company_id']);
        $out = [];
        $add = function (string $t, string $style = '') use (&$out): void {
            $out[] = [$t, $style];
        };
        $rule = str_repeat('-', $w);
        $add($sale['company_name'], 'big');
        $add($sale['branch_name'], 'center');
        foreach (array_filter([$cfg['tax_id'] !== '' ? 'NPWP ' . $cfg['tax_id'] : '', (string) $sale['branch_address'], $sale['branch_phone'] ? 'Telp ' . $sale['branch_phone'] : '']) as $l) {
            foreach (mb_str_split($l, $w) as $part) {
                $add($part, 'center');
            }
        }
        $add($rule);
        $add($sale['sale_no']);
        $add(self::lr(date('d/m/Y H:i', strtotime($sale['created_at'])), 'Kasir: ' . mb_substr($sale['cashier_name'], 0, 14), $w));
        if ($sale['customer_name']) {
            $add('Pelanggan: ' . mb_substr($sale['customer_name'], 0, $w - 11));
        }
        $add($rule);
        foreach ($sale['lines'] as $l) {
            foreach (mb_str_split($l['description'], $w) as $part) {
                $add($part);
            }
            $qty = $l['uom'] === 'pcs' ? Num::format($l['qty']) . ' pcs' : Num::length($l['qty']) . ' ' . $l['uom'];
            $add(self::lr('  ' . $qty . ' x ' . Num::format($l['unit_price']), Num::format($l['line_total']), $w));
        }
        $add($rule);
        $add(self::lr('Subtotal', Num::format($sale['subtotal']), $w));
        foreach ($sale['promotions'] ?? [] as $pr) {
            $add(self::lr(mb_strimwidth('Promo ' . $pr['name'], 0, $w - 12, '…'), '-' . Num::format($pr['amount']), $w));
        }
        if ((float) $sale['discount_total']) {
            $add(self::lr('Diskon', '-' . Num::format($sale['discount_total']), $w));
        }
        if ((float) ($sale['voucher_amount'] ?? 0)) {
            $add(self::lr('Voucher ' . $sale['voucher_code'], '-' . Num::format($sale['voucher_amount']), $w));
        }
        $add(self::lr('TOTAL', Num::format($sale['total']), $w), 'bold');
        foreach ($sale['payments'] as $p) {
            $add(self::lr(Pos::PAYMENT_LABELS[$p['method']] ?? $p['method'], Num::format($p['amount']), $w));
        }
        $add(self::lr('Kembali', Num::format($sale['change_amount']), $w));
        if (!empty($sale['loyalty'])) {
            $add($rule);
            if ($sale['loyalty']['redeemed']) {
                $add(self::lr('Poin ditukar', '-' . Num::format((string) $sale['loyalty']['redeemed']), $w));
            }
            $add(self::lr('Poin didapat', '+' . Num::format((string) $sale['loyalty']['earned']), $w));
            $add(self::lr('Saldo poin', Num::format((string) $sale['loyalty']['balance']), $w));
        }
        $add($rule);
        if ($cfg['receipt_footer'] !== '') {
            foreach (mb_str_split($cfg['receipt_footer'], $w) as $part) {
                $add($part, 'center');
            }
        }
        return $out;
    }

    /** Teks polos (untuk email dan WhatsApp). */
    public static function text(array $sale, int $w = 32): string
    {
        return implode("\n", array_map(fn ($l) => in_array($l[1], ['center', 'big'], true) ? self::center($l[0], $w) : $l[0], self::lines($sale, $w)));
    }

    /**
     * Perintah ESC/POS: inisialisasi, rata tengah/tebal/ukuran ganda, teks, lalu potong kertas.
     * Karakter non-ASCII diganti agar aman di code page printer murah.
     */
    public static function escpos(array $sale): string
    {
        $w = self::columns((int) $sale['company_id']);
        $ascii = fn (string $s) => preg_replace('/[^\x20-\x7E]/', '?', strtr($s, ['–' => '-', '—' => '-', '·' => '-', '×' => 'x', '’' => "'", '“' => '"', '”' => '"']));
        $b = "\x1B\x40";                       // ESC @  inisialisasi
        foreach (self::lines($sale, $w) as [$text, $style]) {
            $b .= match ($style) {
                'big' => "\x1B\x61\x01\x1D\x21\x11" . $ascii(mb_substr($text, 0, intdiv($w, 2))) . "\n\x1D\x21\x00\x1B\x61\x00",
                'center' => "\x1B\x61\x01" . $ascii($text) . "\n\x1B\x61\x00",
                'bold' => "\x1B\x45\x01" . $ascii($text) . "\n\x1B\x45\x00",
                default => $ascii($text) . "\n",
            };
        }
        return $b . "\n\n\n\x1D\x56\x42\x00";  // GS V B 0  potong (partial cut) setelah feed
    }

    public static function signature(int $saleId): string
    {
        return substr(hash_hmac('sha256', "receipt:$saleId", (string) config('app_key')), 0, 20);
    }

    /** Tautan struk publik untuk pelanggan (tanpa login). */
    public static function publicUrl(int $saleId): string
    {
        $base = rtrim((string) config('base_url', ''), '/');
        return $base . '/struk/' . $saleId . '-' . self::signature($saleId);
    }

    /** Nomor WhatsApp format internasional (62…), atau '' bila tidak valid. */
    public static function waNumber(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone);
        if (str_starts_with($d, '0')) {
            $d = '62' . substr($d, 1);
        }
        return preg_match('/^62\d{8,13}$/D', $d) ? $d : '';
    }
}
