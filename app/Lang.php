<?php
declare(strict_types=1);

/**
 * Bahasa tampilan (Bahasa Indonesia bawaan, English opsional) per pengguna.
 *
 * Teks sumber tetap Bahasa Indonesia di kode. Untuk English:
 *  - t('teks') / t('Halo {name}', ['name' => ...]) untuk kalimat yang dirangkai di kode;
 *  - filter() menerjemahkan HTML jadi: setiap node teks, placeholder, title, aria-label, dan alt yang SAMA PERSIS
 *    dengan kunci kamus diganti. Data pengguna (nama produk, pelanggan, catatan) tidak ikut berubah kecuali kebetulan
 *    sama persis dengan label; bungkus dengan translate="no" untuk memastikan. <script>, <style>, <textarea> dilewati.
 * Struk, bukti retur, dan dokumen untuk pelanggan/supplier tetap Bahasa Indonesia.
 */
final class Lang
{
    public const LANGS = ['id' => 'Bahasa Indonesia', 'en' => 'English'];
    private static ?string $current = null;
    private static ?array $dict = null;
    /** @var list<array{0:string,1:string}>|null pola dengan {angka}/{teks} */
    private static ?array $patterns = null;

    public static function current(): string
    {
        if (self::$current !== null) {
            return self::$current;
        }
        $lang = 'id';
        $uid = Auth::user()['id'] ?? null;
        if ($uid !== null) {
            try {
                $s = db()->prepare('SELECT locale FROM users WHERE id = ?');
                $s->execute([$uid]);
                $lang = (string) ($s->fetchColumn() ?: 'id');
            } catch (PDOException) {
                $lang = 'id'; // kolom belum ada (migrasi belum dijalankan)
            }
        } elseif (isset($_COOKIE['lang'])) {
            $lang = (string) $_COOKIE['lang'];
        }
        return self::$current = isset(self::LANGS[$lang]) ? $lang : 'id';
    }

    public static function set(string $lang): void
    {
        self::$current = isset(self::LANGS[$lang]) ? $lang : 'id';
    }

    public static function dict(): array
    {
        if (self::$dict === null) {
            self::$dict = self::current() === 'en'
                ? (require dirname(__DIR__) . '/lang/en.php') + (require dirname(__DIR__) . '/lang/en-js.php') : [];
            // Pola dikelompokkan per 2 huruf awal literalnya agar tiap teks hanya dicoba ke sedikit pola.
            self::$patterns = [];
            foreach (self::$dict as $k => $v) {
                if (str_contains($k, '{n}') || str_contains($k, '{s}')) {
                    $re = '/^' . preg_replace(['/\\\\\{n\\\\\}/', '/\\\\\{s\\\\\}/'], ['([0-9][0-9.,]*)', '(.+?)'], preg_quote($k, '/')) . '$/uD';
                    $prefix = mb_strtolower(mb_substr(preg_split('/\{[ns]\}/', $k)[0], 0, 2));
                    self::$patterns[mb_strlen($prefix) === 2 ? $prefix : ''][] = [$re, $v];
                }
            }
        }
        return self::$dict;
    }

    /** Terjemahkan satu teks; {nama} diganti dari $vars setelah diterjemahkan. */
    public static function t(string $text, array $vars = []): string
    {
        $out = self::current() === 'en' ? (self::dict()[$text] ?? self::pattern($text) ?? $text) : $text;
        foreach ($vars as $k => $v) {
            $out = str_replace('{' . $k . '}', (string) $v, $out);
        }
        return $out;
    }

    private static function pattern(string $text): ?string
    {
        $bucket = mb_strtolower(mb_substr($text, 0, 2));
        foreach (array_merge(self::$patterns[$bucket] ?? [], self::$patterns[''] ?? []) as [$re, $en]) {
            if (preg_match($re, $text, $m)) {
                $i = 0;
                // Teks tetap di dalam {s} (mis. "Semua lokasi") ikut diterjemahkan bila ada di kamus.
                return preg_replace_callback('/\{[ns]\}/', function () use ($m, &$i) {
                    $v = $m[++$i] ?? '';
                    return self::$dict[$v] ?? implode(' · ', array_map(fn ($x) => self::$dict[$x] ?? $x, explode(' · ', $v)));
                }, $en);
            }
        }
        return null;
    }

    /** Terjemahkan HTML jadi (dipanggil render() bila bahasa bukan Indonesia). */
    public static function filter(string $html): string
    {
        if (self::current() === 'id') {
            return $html;
        }
        $dict = self::dict();
        $tr = function (string $raw) use ($dict): string {
            $trim = trim($raw);
            if ($trim === '' || !preg_match('/\pL/u', $trim)) {
                return $raw;
            }
            $plain = html_entity_decode($trim, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $norm = preg_replace('/\s+/u', ' ', $plain);
            $en = $dict[$norm] ?? self::pattern($norm);
            if ($en === null) {
                return $raw;
            }
            $lead = substr($raw, 0, strlen($raw) - strlen(ltrim($raw)));
            $tail = substr($raw, strlen(rtrim($raw)));
            return $lead . htmlspecialchars($en, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . $tail;
        };
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $skip = 0;      // di dalam script/style/textarea
        $noTr = [];     // tumpukan elemen translate="no"
        $out = '';
        foreach ($parts as $p) {
            if ($p === '') {
                continue;
            }
            if ($p[0] === '<') {
                if (preg_match('#^<(script|style|textarea)\b#i', $p)) {
                    $skip++;
                } elseif (preg_match('#^</(script|style|textarea)>#i', $p)) {
                    $skip = max(0, $skip - 1);
                }
                if (preg_match('#^<([a-z0-9]+)\b[^>]*\btranslate="no"#i', $p, $m) && !str_ends_with($p, '/>')) {
                    $noTr[] = strtolower($m[1]);
                } elseif ($noTr && preg_match('#^</([a-z0-9]+)>#i', $p, $m) && strtolower($m[1]) === end($noTr)) {
                    array_pop($noTr);
                }
                if (!$skip && !$noTr && $p[1] !== '/' && $p[1] !== '!') {
                    $p = preg_replace_callback('/\b(placeholder|title|aria-label|alt|data-confirm)="([^"]*)"/', fn ($m) => $m[1] . '="' . $tr($m[2]) . '"', $p);
                }
                $out .= $p;
                continue;
            }
            $out .= ($skip || $noTr) ? $p : $tr($p);
        }
        return $out;
    }

    /** Kamus untuk JavaScript POS (lang/en-js.php), kosong untuk Bahasa Indonesia. */
    public static function jsDict(): array
    {
        return self::current() === 'en' ? require dirname(__DIR__) . '/lang/en-js.php' : [];
    }
}

function t(string $text, array $vars = []): string
{
    return Lang::t($text, $vars);
}
