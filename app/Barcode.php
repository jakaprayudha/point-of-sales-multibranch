<?php
declare(strict_types=1);

/**
 * Barcode Code 128 (set B, dengan set C untuk deret angka genap yang panjang) sebagai SVG.
 * Tanpa library pihak ketiga, sehingga berjalan di shared hosting.
 */
final class Barcode
{
    /** Lebar bar/spasi bergantian untuk nilai 0–106 (106 = stop). */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
        '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
        '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
        '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
        '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
        '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112',
    ];
    private const START_B = 104;
    private const START_C = 105;
    private const CODE_B = 100;
    private const CODE_C = 99;
    private const STOP = 106;

    /** Nilai simbol Code 128 untuk teks ASCII 32–126. */
    public static function codes(string $text): array
    {
        if ($text === '' || !preg_match('/^[\x20-\x7E]+$/D', $text)) {
            throw new InvalidArgumentException('Barcode hanya mendukung karakter ASCII yang dapat dicetak.');
        }
        $codes = [];
        $set = null;
        $i = 0;
        $len = strlen($text);
        while ($i < $len) {
            // Deret angka panjang lebih ringkas dengan set C (dua digit per simbol).
            preg_match('/^\d+/', substr($text, $i), $m);
            $digits = strlen($m[0] ?? '');
            $useC = $digits >= 4 && ($i === 0 || $i + $digits === $len ? $digits >= 4 : $digits >= 6);
            if ($useC) {
                $run = $digits - ($digits % 2);
                $codes[] = $set === null ? self::START_C : ($set === 'C' ? null : self::CODE_C);
                $set = 'C';
                for ($k = 0; $k < $run; $k += 2) {
                    $codes[] = (int) substr($text, $i + $k, 2);
                }
                $i += $run;
                continue;
            }
            if ($set !== 'B') {
                $codes[] = $set === null ? self::START_B : self::CODE_B;
                $set = 'B';
            }
            $codes[] = ord($text[$i]) - 32;
            $i++;
        }
        $codes = array_values(array_filter($codes, fn ($c) => $c !== null));
        $sum = $codes[0];
        for ($k = 1, $n = count($codes); $k < $n; $k++) {
            $sum += $codes[$k] * $k;
        }
        $codes[] = $sum % 103;
        $codes[] = self::STOP;
        return $codes;
    }

    /** Urutan lebar modul (bar, spasi, bar, ...). */
    public static function modules(string $text): string
    {
        return implode('', array_map(fn ($c) => self::PATTERNS[$c], self::codes($text)));
    }

    /** SVG barcode. Lebar mengikuti wadah (viewBox), tinggi dalam satuan modul. */
    public static function svg(string $text, int $height = 40): string
    {
        $widths = self::modules($text);
        $quiet = 10;
        $x = $quiet;
        $rects = '';
        foreach (str_split($widths) as $i => $w) {
            if ($i % 2 === 0) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="' . $height . '"/>';
            }
            $x += (int) $w;
        }
        $total = $x + $quiet;
        return '<svg class="barcode" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $height . '" preserveAspectRatio="none" role="img" aria-label="Barcode ' . e($text) . '"><g fill="#000">' . $rects . '</g></svg>';
    }

    /** Barcode EAN-13 internal toko (awalan 2) untuk varian baru tanpa barcode pabrik. */
    public static function internalEan(int $companyId, int $seq): string
    {
        $base = '2' . str_pad((string) ($companyId % 1000), 3, '0', STR_PAD_LEFT) . str_pad((string) $seq, 8, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($base) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }
        return $base . ((10 - $sum % 10) % 10);
    }
}
