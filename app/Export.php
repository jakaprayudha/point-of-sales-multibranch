<?php
declare(strict_types=1);

/**
 * Ekspor spec laporan (lihat Reports) ke CSV dan XLSX tanpa library tambahan.
 * XLSX ditulis langsung sebagai Office Open XML dengan ZipArchive (ekstensi zip tersedia di shared hosting umum).
 * Angka diekspor sebagai angka (bukan teks) agar dapat dijumlahkan di Excel.
 */
final class Export
{
    /** Nilai mentah sel untuk ekspor: angka sebagai float/int, sisanya teks. */
    public static function value(array $col, array $row): string|int|float|null
    {
        [$key, , $type] = $col;
        $v = $row[$key] ?? null;
        if ($v === null || $v === '') {
            return null;
        }
        return match ($type) {
            'int' => (int) $v,
            'money' => round((float) $v, 0),
            'm', 'qty' => round((float) $v, 3),
            'pct' => round((float) $v, 1),
            'badge' => is_array($v) ? (string) $v[0] : (string) $v,
            default => (string) $v,
        };
    }

    /** Judul kolom ekspor: satuan ikut disebut agar angka tidak ambigu. */
    private static function header(array $col): string
    {
        return match ($col[2]) {
            'money' => $col[1] . ' (Rp)',
            'pct' => str_contains($col[1], 'hari') ? $col[1] : $col[1] . ' (%)',
            'qty' => $col[1] . ' (m/pcs)',
            default => $col[1],
        };
    }

    /** @return array<int, array<int, string|int|float|null>> baris data siap tulis (judul kolom + isi + total) */
    private static function matrix(array $spec): array
    {
        $out = [array_map([self::class, 'header'], $spec['columns'])];
        foreach ($spec['rows'] as $row) {
            $out[] = array_map(fn ($c) => self::value($c, $row), $spec['columns']);
        }
        if (!empty($spec['totals'])) {
            $line = [];
            foreach ($spec['columns'] as $i => $c) {
                $line[] = $i === 0 ? 'TOTAL' : (array_key_exists($c[0], $spec['totals']) ? self::value($c, $spec['totals']) : null);
            }
            $out[] = $line;
        }
        return $out;
    }

    public static function csv(array $spec, string $filename, array $meta): never
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        $fh = fopen('php://output', 'w');
        fwrite($fh, "\xEF\xBB\xBF");   // BOM agar Excel membaca UTF-8
        foreach ($meta as $line) {
            fputcsv($fh, [$line], ',', '"', '');
        }
        if ($meta) {
            fputcsv($fh, [], ',', '"', '');
        }
        foreach (self::matrix($spec) as $row) {
            fputcsv($fh, array_map(fn ($v) => $v === null ? '' : (is_float($v) ? rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') : (string) $v), $row), ',', '"', '');
        }
        fclose($fh);
        exit;
    }

    public static function xlsx(array $spec, string $filename, string $sheetTitle, array $meta): never
    {
        if (!class_exists(ZipArchive::class)) {
            self::csv($spec, $filename, $meta);
        }
        $rows = self::matrix($spec);
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml(mb_substr(preg_replace('#[\[\]:*?/\\\\]#', ' ', $sheetTitle), 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        // Gaya: 0 normal, 1 tebal, 2 ribuan, 3 desimal 3, 4 desimal 1, 5 tebal + ribuan, 6 judul besar.
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="#,##0.000"/><numFmt numFmtId="165" formatCode="0.0"/></numFmts>'
            . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2F1F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="3" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs></styleSheet>');

        $styleOf = fn (string $type) => match ($type) { 'int', 'money' => 2, 'm', 'qty' => 3, 'pct' => 4, default => 0 };
        $xmlRows = [];
        $r = 1;
        foreach ($meta as $i => $line) {
            $xmlRows[] = '<row r="' . $r . '">' . self::cell('A' . $r, $line, $i === 0 ? 6 : 0) . '</row>';
            $r++;
        }
        if ($meta) {
            $r++;
        }
        $headerRow = $r;
        $last = count($rows) - 1;
        $hasTotals = !empty($spec['totals']);
        foreach ($rows as $i => $values) {
            $cells = '';
            foreach ($values as $c => $v) {
                $ref = self::col($c) . $r;
                if ($i === 0) {
                    $style = 1;
                } elseif ($hasTotals && $i === $last) {
                    $style = is_string($v) || $v === null ? 1 : 5;
                } else {
                    $style = $styleOf($spec['columns'][$c][2]);
                }
                $cells .= self::cell($ref, $v, $style);
            }
            $xmlRows[] = '<row r="' . $r . '">' . $cells . '</row>';
            $r++;
        }
        // Lebar kolom dari isi terpanjang (perkiraan).
        $widths = '';
        foreach ($spec['columns'] as $c => $col) {
            $len = mb_strlen(self::header($col));
            foreach (array_slice($rows, 1, 200) as $values) {
                $len = max($len, mb_strlen((string) ($values[$c] ?? '')) + 2);
            }
            $widths .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . min(48, max(8, $len + 1)) . '" customWidth="1"/>';
        }
        $lastCol = self::col(max(0, count($spec['columns']) - 1));
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRow . '" topLeftCell="A' . ($headerRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . ($widths ? "<cols>$widths</cols>" : '')
            . '<sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . (count($rows) > 1 ? '<autoFilter ref="A' . $headerRow . ':' . $lastCol . ($headerRow + count($rows) - ($hasTotals ? 2 : 1)) . '"/>' : '')
            . '</worksheet>');
        $zip->close();

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }

    private static function cell(string $ref, string|int|float|null $v, int $style): string
    {
        if ($v === null) {
            return $style ? '<c r="' . $ref . '" s="' . $style . '"/>' : '';
        }
        if (is_int($v) || is_float($v)) {
            return '<c r="' . $ref . '" s="' . $style . '"><v>' . $v . '</v></c>';
        }
        return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml($v) . '</t></is></c>';
    }

    /** Nomor kolom (0 = A) ke huruf Excel. */
    private static function col(int $n): string
    {
        $s = '';
        for ($n++; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }

    private static function xml(string $s): string
    {
        // Buang karakter kontrol yang tidak sah di XML.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
