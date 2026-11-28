<?php
declare(strict_types=1);

/**
 * Impor data awal dari Excel (.xlsx) atau CSV: produk & varian, harga, stok awal (roll/pcs), pelanggan, supplier.
 * Seluruh file diproses dalam satu transaksi: pratinjau menjalankan proses yang sama lalu membatalkannya,
 * sehingga kesalahan per baris tampil persis seperti saat impor sungguhan, dan impor bersifat semua-atau-tidak.
 */
final class Import
{
    public const MAX_ROWS = 5000;

    /** type => [label, kolom wajib, kolom opsional, keterangan] */
    public const TYPES = [
        'products' => ['Produk & varian', ['product_code', 'product_name', 'sku', 'price'],
            ['category', 'sell_mode', 'brand', 'material', 'width_cm', 'gsm', 'supplier_name', 'description', 'color', 'color_hex', 'pattern', 'grade', 'barcode', 'cost_price'],
            'Satu baris per varian. Baris dengan product_code sama menjadi satu produk. sell_mode: meter (kain per roll) atau pcs. Produk/SKU yang sudah ada diperbarui; sel kosong tidak mengubah data lama.'],
        'prices' => ['Harga jual', ['sku', 'price'], [], 'Perbarui harga dasar per SKU. Perubahan dicatat di histori harga.'],
        'stock' => ['Stok awal', ['location_code', 'sku'], ['length', 'qty', 'unit_cost', 'batch', 'bin'],
            'Kain: satu baris per roll dengan length (meter). Barang pcs: isi qty. unit_cost = harga pokok per meter/pcs (kosong = HPP varian). Tercatat sebagai "Saldo awal" di ledger.'],
        'customers' => ['Pelanggan', ['name'], ['code', 'type', 'group', 'phone', 'email', 'address', 'tax_id', 'credit_limit', 'payment_terms', 'birth_date', 'note'],
            'Dicocokkan dengan code, lalu nomor telepon. type: retail, grosir, atau reseller. group dibuat bila belum ada.'],
        'suppliers' => ['Supplier', ['code', 'name'], ['contact_name', 'phone', 'email', 'address', 'payment_terms', 'bank_name', 'bank_account', 'bank_holder', 'note'],
            'Dicocokkan dengan code; supplier yang sudah ada diperbarui.'],
    ];

    /** Nama kolom alternatif (bahasa Indonesia) => nama baku. */
    private const ALIASES = [
        'kode_produk' => 'product_code', 'nama_produk' => 'product_name', 'harga' => 'price', 'harga_jual' => 'price', 'kategori' => 'category',
        'mode_jual' => 'sell_mode', 'merek' => 'brand', 'bahan' => 'material', 'lebar' => 'width_cm', 'lebar_cm' => 'width_cm', 'warna' => 'color',
        'motif' => 'pattern', 'hpp' => 'cost_price', 'harga_pokok' => 'cost_price', 'lokasi' => 'location_code', 'kode_lokasi' => 'location_code',
        'panjang' => 'length', 'panjang_m' => 'length', 'jumlah' => 'qty', 'harga_beli' => 'unit_cost', 'rak' => 'bin', 'nama' => 'name', 'kode' => 'code',
        'jenis' => 'type', 'kelompok' => 'group', 'telepon' => 'phone', 'hp' => 'phone', 'alamat' => 'address', 'npwp' => 'tax_id',
        'limit_kredit' => 'credit_limit', 'tempo' => 'payment_terms', 'tempo_hari' => 'payment_terms', 'catatan' => 'note', 'kontak' => 'contact_name',
        'bank' => 'bank_name', 'no_rekening' => 'bank_account', 'atas_nama' => 'bank_holder', 'color_name' => 'color', 'deskripsi' => 'description', 'tanggal_lahir' => 'birth_date', 'tgl_lahir' => 'birth_date', 'ulang_tahun' => 'birth_date',
    ];

    /** Contoh isi template per jenis (baris pertama = header). */
    public static function template(string $type): array
    {
        [, $req, $opt] = self::TYPES[$type];
        $cols = array_merge($req, $opt);
        $sample = match ($type) {
            'products' => [
                ['product_code' => 'KTN-TOYOBO', 'product_name' => 'Katun Toyobo', 'sku' => 'KTN-TOYOBO-HTM', 'price' => '45000', 'category' => 'Katun', 'sell_mode' => 'meter', 'width_cm' => '150', 'color' => 'Hitam', 'color_hex' => '#111111'],
                ['product_code' => 'KTN-TOYOBO', 'product_name' => 'Katun Toyobo', 'sku' => 'KTN-TOYOBO-PTH', 'price' => '45000', 'category' => 'Katun', 'sell_mode' => 'meter', 'width_cm' => '150', 'color' => 'Putih', 'color_hex' => '#FFFFFF'],
                ['product_code' => 'KANCING-12', 'product_name' => 'Kancing Kemeja 12mm', 'sku' => 'KANCING-12-PTH', 'price' => '2500', 'category' => 'Aksesoris', 'sell_mode' => 'pcs', 'color' => 'Putih', 'cost_price' => '1200'],
            ],
            'prices' => [['sku' => 'KTN-TOYOBO-HTM', 'price' => '47500']],
            'stock' => [
                ['location_code' => 'GDG-PUSAT', 'sku' => 'KTN-TOYOBO-HTM', 'length' => '50.5', 'unit_cost' => '32000', 'batch' => 'B2406', 'bin' => 'A-01-1'],
                ['location_code' => 'GDG-PUSAT', 'sku' => 'KTN-TOYOBO-HTM', 'length' => '48', 'unit_cost' => '32000', 'batch' => 'B2406', 'bin' => 'A-01-1'],
                ['location_code' => 'BDG-01', 'sku' => 'KANCING-12-PTH', 'qty' => '500', 'unit_cost' => '1200'],
            ],
            'customers' => [['code' => '', 'name' => 'Konveksi Maju Jaya', 'type' => 'grosir', 'group' => 'Konveksi', 'phone' => '081234567890', 'credit_limit' => '5000000', 'payment_terms' => '30', 'birth_date' => '1985-04-23']],
            'suppliers' => [['code' => 'SUP-TEXMACO', 'name' => 'PT Texmaco Jaya', 'contact_name' => 'Budi', 'phone' => '0215550001', 'payment_terms' => '45', 'bank_name' => 'BCA', 'bank_account' => '1234567890', 'bank_holder' => 'PT Texmaco Jaya']],
        };
        $rows = [$cols];
        foreach ($sample as $s) {
            $rows[] = array_map(fn ($c) => $s[$c] ?? '', $cols);
        }
        return $rows;
    }

    // ------------------------------------------------------------------ Membaca file

    /** @return list<array<string,string>> baris dengan kunci kolom baku; '_row' = nomor baris di file. */
    public static function read(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $raw = match ($ext) {
            'xlsx' => self::readXlsx($path),
            'csv', 'txt' => self::readCsv($path),
            default => throw new PosError('Format file harus .xlsx atau .csv.'),
        };
        if (!$raw) {
            throw new PosError('File kosong.');
        }
        $header = array_map(function ($h) {
            $h = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
            $h = trim(preg_replace('/[^a-z0-9]+/', '_', preg_replace('/\s*\(.*\)$/', '', $h)), '_');
            return self::ALIASES[$h] ?? $h;
        }, array_shift($raw));
        $rows = [];
        foreach ($raw as $i => $cells) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new PosError('Maksimal ' . self::MAX_ROWS . ' baris per file. Pecah file menjadi beberapa bagian.');
            }
            $r = ['_row' => (string) ($i + 2)];
            foreach ($header as $k => $h) {
                if ($h !== '' && !isset($r[$h])) {
                    $r[$h] = trim((string) ($cells[$k] ?? ''));
                }
            }
            $rows[] = $r;
        }
        return $rows;
    }

    private static function readCsv(string $path): array
    {
        $fh = fopen($path, 'r') ?: throw new PosError('File tidak dapat dibaca.');
        $first = (string) fgets($fh);
        rewind($fh);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $out = [];
        while (($row = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            $out[] = array_map(fn ($c) => mb_check_encoding((string) $c, 'UTF-8') ? (string) $c : mb_convert_encoding((string) $c, 'UTF-8', 'Windows-1252'), $row);
            if (count($out) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($fh);
        return $out;
    }

    /** Lembar pertama XLSX (Office Open XML) tanpa library: shared strings, inline string, angka, boolean. */
    private static function readXlsx(string $path): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new PosError('Ekstensi zip PHP tidak aktif; simpan file sebagai CSV.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new PosError('File Excel tidak dapat dibuka. Pastikan formatnya .xlsx (bukan .xls lama).');
        }
        $xml = function (string $name) use ($zip): ?SimpleXMLElement {
            $s = $zip->getFromName($name);
            if ($s === false || strlen($s) > 50 * 1048576) {
                return null;
            }
            $x = simplexml_load_string($s, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
            return $x === false ? null : $x;
        };
        $shared = [];
        if ($ss = $xml('xl/sharedStrings.xml')) {
            foreach ($ss->si as $si) {
                $t = isset($si->t) ? (string) $si->t : '';
                foreach ($si->r as $run) {
                    $t .= (string) $run->t;
                }
                $shared[] = $t;
            }
        }
        // Lembar pertama sesuai urutan workbook.
        $sheetPath = 'xl/worksheets/sheet1.xml';
        $wb = $xml('xl/workbook.xml');
        $rels = $xml('xl/_rels/workbook.xml.rels');
        if ($wb && $rels && isset($wb->sheets->sheet[0])) {
            $rid = (string) $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');
                    $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }
        $sheet = $xml($sheetPath) ?? throw new PosError('Lembar kerja tidak ditemukan di file Excel.');
        $out = [];
        foreach ($sheet->sheetData->row as $row) {
            $rn = (int) $row['r'] - 1;
            if ($rn > self::MAX_ROWS + 1) {
                break;
            }
            $cells = [];
            foreach ($row->c as $c) {
                $col = 0;
                foreach (str_split(preg_replace('/\d+/', '', (string) $c['r'])) as $ch) {
                    $col = $col * 26 + (ord($ch) - 64);
                }
                $t = (string) $c['t'];
                $v = match ($t) {
                    's' => $shared[(int) $c->v] ?? '',
                    'inlineStr' => (string) $c->is->t,
                    'b' => (string) $c->v === '1' ? '1' : '0',
                    default => (string) $c->v,
                };
                // Angka Excel (mis. 50.619999999999997) dibulatkan ke 6 desimal.
                if ($t === '' && is_numeric($v) && (str_contains($v, '.') || stripos($v, 'e') !== false)) {
                    $v = rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.');
                }
                $cells[$col - 1] = $v;
            }
            if ($cells) {
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $k => $v) {
                    $line[$k] = $v;
                }
                $out[$rn] = $line;
            }
        }
        $zip->close();
        ksort($out);
        // Baris kosong di tengah dipertahankan agar nomor baris sesuai Excel.
        $res = [];
        $max = $out ? max(array_keys($out)) : -1;
        for ($i = min(array_keys($out) ?: [0]); $i <= $max; $i++) {
            $res[] = $out[$i] ?? [];
        }
        return $res;
    }

    // ------------------------------------------------------------------ Proses

    /**
     * @return array{ok:bool, rows:int, created:int, updated:int, errors:list<array{row:string,message:string}>, notes:list<string>, batch_id:?int}
     */
    public static function run(array $user, string $type, array $rows, string $filename, bool $commit): array
    {
        if (!isset(self::TYPES[$type])) {
            throw new PosError('Pilih jenis data.');
        }
        if (!$rows) {
            throw new PosError('Tidak ada baris data di bawah header.');
        }
        $missing = array_diff(self::TYPES[$type][1], array_keys($rows[0]));
        if ($missing) {
            throw new PosError('Kolom wajib tidak ada: ' . implode(', ', $missing) . '. Unduh template untuk melihat susunan kolom.');
        }
        $res = ['ok' => false, 'rows' => count($rows), 'created' => 0, 'updated' => 0, 'errors' => [], 'notes' => [], 'batch_id' => null, 'audit' => []];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO import_batches (company_id, type, filename, row_count, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$user['company_id'], $type, mb_substr($filename, 0, 190), count($rows), $user['id'], now()]);
            $batchId = (int) $pdo->lastInsertId();
            match ($type) {
                'products' => self::products($user, $rows, $res),
                'prices' => self::prices($user, $rows, $res),
                'stock' => self::stock($user, $rows, $res, $batchId),
                'customers' => self::customers($user, $rows, $res),
                'suppliers' => self::suppliers($user, $rows, $res),
            };
            $res['ok'] = !$res['errors'];
            if ($res['ok'] && $commit) {
                $pdo->prepare('UPDATE import_batches SET summary = ? WHERE id = ?')
                    ->execute([json_encode(['created' => $res['created'], 'updated' => $res['updated'], 'notes' => array_slice($res['notes'], 0, 20)]), $batchId]);
                $pdo->commit();
                $res['batch_id'] = $batchId;
            } else {
                $pdo->rollBack();
            }
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return $res;
    }

    private static function err(array &$res, array|string $rows, string $message): void
    {
        if (count($res['errors']) < 300) {
            $res['errors'][] = ['row' => is_array($rows) ? implode(', ', $rows) : $rows, 'message' => $message];
        }
    }

    private static function money(string $v): ?string
    {
        $v = trim(str_replace(['Rp', 'rp', ' '], '', $v));
        // 150.000 / 150,000 (ribuan) → 150000; 150000,50 → 150000.50
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/D', $v)) {
            $v = str_replace(['.', ','], '', $v);
        }
        return Num::parse($v, 2);
    }

    /** Tanggal dari Excel/CSV: 2001-04-23, 23/04/2001, 23-04-2001, atau nomor seri tanggal Excel. */
    private static function date(string $v): string
    {
        $v = trim($v);
        if ($v === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v)) {
            return $v;
        }
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#D', $v, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('/^\d{4,5}$/D', $v)) {
            return gmdate('Y-m-d', ((int) $v - 25569) * 86400);
        }
        return $v;
    }

    private static function products(array $user, array $rows, array &$res): void
    {
        $companyId = (int) $user['company_id'];
        $groups = [];
        foreach ($rows as $r) {
            $groups[strtoupper($r['product_code'])][] = $r;
        }
        // Kategori dicocokkan dengan nama ("Katun") atau jalur lengkap ("Kain › Katun").
        $cats = [];
        foreach (Catalog::categoryOptions($companyId, false) as $id => $label) {
            $cats[mb_strtolower($label)] = (int) $id;
            $short = mb_strtolower(trim((string) preg_replace('/^.*›\s*/u', '', $label)));
            $cats[$short] ??= (int) $id;
        }
        foreach ($groups as $code => $items) {
            $first = $items[0];
            $rowNos = array_column($items, '_row');
            $stmt = db()->prepare('SELECT id FROM products WHERE company_id = ? AND code = ?');
            $stmt->execute([$companyId, $code]);
            $pid = (int) $stmt->fetchColumn();
            $existing = $pid ? Catalog::findProduct($companyId, $pid) : null;
            $pick = function (string $col, string $field) use ($items, $existing) {
                foreach ($items as $it) {
                    if (($it[$col] ?? '') !== '') {
                        return $it[$col];
                    }
                }
                return $existing ? (string) ($existing[$field] ?? '') : '';
            };
            $catName = $pick('category', 'category_name');
            $catId = null;
            if ($catName !== '') {
                $catId = $cats[mb_strtolower($catName)] ?? null;
                if ($catId === null) {
                    if (mb_strlen($catName) > 80) {
                        self::err($res, $rowNos, 'Nama kategori maksimal 80 karakter.');
                        continue;
                    }
                    db()->prepare('INSERT INTO product_categories (company_id, parent_id, name, is_active, created_at, updated_at) VALUES (?, NULL, ?, 1, ?, ?)')
                        ->execute([$companyId, $catName, now(), now()]);
                    $catId = (int) db()->lastInsertId();
                    $cats[mb_strtolower($catName)] = $catId;
                    $res['notes'][] = "Kategori baru: $catName";
                }
            }
            $mode = strtolower($pick('sell_mode', 'sell_mode'));
            $mode = match ($mode) {
                '', 'meter', 'm', 'length', 'roll', 'kain', 'panjang' => 'length',
                'pcs', 'unit', 'satuan', 'piece', 'buah' => 'unit',
                'jasa', 'service', 'layanan' => 'service',
                default => $mode,
            };
            $in = [
                'code' => $code, 'name' => $pick('product_name', 'name'), 'category_id' => (string) ($catId ?? ''),
                'brand' => $pick('brand', 'brand'), 'material' => $pick('material', 'material'), 'width_cm' => $pick('width_cm', 'width_cm'),
                'gsm' => $pick('gsm', 'gsm'), 'supplier_name' => $pick('supplier_name', 'supplier_name'), 'description' => $pick('description', 'description'),
                'sell_mode' => $mode, 'is_active' => $existing ? (string) $existing['is_active'] : '1',
            ];
            // Varian lama dipertahankan; baris file memperbarui atau menambah.
            $variants = [];
            $bySku = [];
            foreach ($existing['variants'] ?? [] as $v) {
                $variants['e' . $v['id']] = ['id' => $v['id'], 'sku' => $v['sku'], 'barcode' => (string) $v['barcode'], 'color_name' => (string) $v['color_name'],
                    'color_hex' => (string) $v['color_hex'], 'pattern' => (string) $v['pattern'], 'grade' => (string) $v['grade'], 'price' => $v['price'], 'is_active' => (string) $v['is_active']];
                $bySku[$v['sku']] = 'e' . $v['id'];
            }
            $keyRow = [];
            $costs = [];
            $bad = false;
            foreach ($items as $it) {
                $sku = strtoupper($it['sku']);
                $price = self::money($it['price']);
                if ($price === null) {
                    self::err($res, $it['_row'], "Harga \"{$it['price']}\" tidak valid.");
                    $bad = true;
                    continue;
                }
                $key = $bySku[$sku] ?? 'r' . $it['_row'];
                if (isset($keyRow[$key])) {
                    self::err($res, $it['_row'], "SKU $sku ganda di file (baris {$keyRow[$key]}).");
                    $bad = true;
                    continue;
                }
                if (!isset($bySku[$sku])) {
                    $stmt = db()->prepare('SELECT p.code FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.sku = ?');
                    $stmt->execute([$companyId, $sku]);
                    if ($other = $stmt->fetchColumn()) {
                        self::err($res, $it['_row'], "SKU $sku sudah dipakai produk $other.");
                        $bad = true;
                        continue;
                    }
                }
                $old = $variants[$key] ?? ['id' => null, 'barcode' => '', 'color_name' => '', 'color_hex' => '', 'pattern' => '', 'grade' => '', 'is_active' => '1'];
                $variants[$key] = [
                    'id' => $old['id'], 'sku' => $sku, 'price' => $price, 'is_active' => '1',
                    'barcode' => ($it['barcode'] ?? '') !== '' ? $it['barcode'] : $old['barcode'],
                    'color_name' => ($it['color'] ?? '') !== '' ? $it['color'] : $old['color_name'],
                    'color_hex' => ($it['color_hex'] ?? '') !== '' ? $it['color_hex'] : $old['color_hex'],
                    'pattern' => ($it['pattern'] ?? '') !== '' ? $it['pattern'] : $old['pattern'],
                    'grade' => ($it['grade'] ?? '') !== '' ? $it['grade'] : $old['grade'],
                ];
                $keyRow[$key] = $it['_row'];
                $bySku[$sku] = $key;
                if (($it['cost_price'] ?? '') !== '') {
                    $c = self::money($it['cost_price']);
                    $c === null ? self::err($res, $it['_row'], 'cost_price tidak valid.') : $costs[$sku] = $c;
                }
            }
            if ($bad) {
                continue;
            }
            // saveProduct membaca harga gaya form (titik = ribuan): kirim desimal dengan koma.
            foreach ($variants as &$vv) {
                $vv['price'] = str_replace('.', ',', (string) $vv['price']);
            }
            unset($vv);
            $r = Catalog::saveProduct($user, $existing, $in, $variants, null);
            if (!$r['id']) {
                foreach ($r['errors'] as $field => $msg) {
                    self::err($res, $rowNos, (['code' => 'product_code', 'name' => 'product_name', 'category_id' => 'category'][$field] ?? $field) . ': ' . $msg);
                }
                foreach ($r['row_errors'] as $key => $msgs) {
                    self::err($res, $keyRow[$key] ?? $rowNos, implode('; ', (array) $msgs));
                }
                continue;
            }
            $existing ? $res['updated']++ : $res['created']++;
            foreach ($r['price_changes'] as $pc) {
                $res['audit'][] = ['products.price_changed', 'product', (string) $r['id'], $pc + ['source' => 'import']];
            }
            foreach ($costs as $sku => $c) {
                // HPP awal hanya diisi untuk varian yang belum punya HPP (stok awal mengisi HPP sendiri).
                db()->prepare('UPDATE product_variants SET cost_price = ?, last_cost = ? WHERE company_id = ? AND sku = ? AND cost_price IS NULL')->execute([$c, $c, $companyId, $sku]);
            }
        }
    }

    private static function prices(array $user, array $rows, array &$res): void
    {
        $companyId = (int) $user['company_id'];
        $seen = [];
        foreach ($rows as $r) {
            $sku = strtoupper($r['sku']);
            if (isset($seen[$sku])) {
                self::err($res, $r['_row'], "SKU $sku ganda di file (baris {$seen[$sku]}).");
                continue;
            }
            $seen[$sku] = $r['_row'];
            $stmt = db()->prepare('SELECT id, product_id, price FROM product_variants WHERE company_id = ? AND sku = ? FOR UPDATE');
            $stmt->execute([$companyId, $sku]);
            $v = $stmt->fetch();
            $price = self::money($r['price']);
            if (!$v) {
                self::err($res, $r['_row'], "SKU $sku tidak ditemukan.");
            } elseif ($price === null || Num::isZero($price)) {
                self::err($res, $r['_row'], "Harga \"{$r['price']}\" tidak valid.");
            } elseif (bccomp($price, $v['price'], 2) !== 0) {
                db()->prepare('UPDATE product_variants SET price = ?, updated_at = ? WHERE id = ?')->execute([$price, now(), $v['id']]);
                $res['updated']++;
                $res['audit'][] = ['products.price_changed', 'product', (string) $v['product_id'], ['sku' => $sku, 'from' => $v['price'], 'to' => $price, 'source' => 'import']];
            }
        }
        if (!$res['updated'] && !$res['errors']) {
            $res['notes'][] = 'Semua harga sama dengan harga sekarang.';
        }
    }

    private static function stock(array $user, array $rows, array &$res, int $batchId): void
    {
        $companyId = (int) $user['company_id'];
        $uid = (int) $user['id'];
        $locs = [];
        foreach ($user['branches'] as $b) {
            $locs[strtoupper($b['code'])] = $b;
        }
        $variants = [];
        $totals = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $loc = $locs[strtoupper($r['location_code'])] ?? null;
            if (!$loc) {
                self::err($res, $n, "Lokasi \"{$r['location_code']}\" tidak ditemukan atau di luar akses Anda.");
                continue;
            }
            $sku = strtoupper($r['sku']);
            if (!array_key_exists($sku, $variants)) {
                $stmt = db()->prepare('SELECT v.id, v.cost_price, p.sell_mode FROM product_variants v JOIN products p ON p.id = v.product_id WHERE v.company_id = ? AND v.sku = ?');
                $stmt->execute([$companyId, $sku]);
                $variants[$sku] = $stmt->fetch() ?: null;
            }
            $v = $variants[$sku];
            if (!$v) {
                self::err($res, $n, "SKU $sku tidak ditemukan. Impor produk terlebih dahulu.");
                continue;
            }
            $cost = ($r['unit_cost'] ?? '') !== '' ? self::money($r['unit_cost']) : ($v['cost_price'] !== null ? (string) $v['cost_price'] : '0');
            if ($cost === null) {
                self::err($res, $n, "unit_cost \"{$r['unit_cost']}\" tidak valid.");
                continue;
            }
            $batch = mb_substr((string) ($r['batch'] ?? ''), 0, 40) ?: null;
            $bin = mb_substr(strtoupper((string) ($r['bin'] ?? '')), 0, 40) ?: null;
            if ($v['sell_mode'] === 'length') {
                $len = Num::parse((string) ($r['length'] ?? ''), 3);
                if ($len === null || Num::isZero($len) || bccomp($len, '9999', 3) > 0) {
                    self::err($res, $n, "$sku dijual per meter: isi length (panjang roll, meter) 0–9999.");
                    continue;
                }
                Stock::updateAverageCost((int) $v['id'], $len, $cost);
                $code = Stock::nextRollCode($companyId, $loc['code']);
                db()->prepare("INSERT INTO rolls (company_id, variant_id, branch_id, roll_code, batch, bin_location, unit_cost, initial_length, remaining_length,
                        status, note, received_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available', ?, ?, ?, ?)")
                    ->execute([$companyId, $v['id'], $loc['id'], $code, $batch, $bin, $cost, $len, $len, 'Saldo awal (impor)', now(), now(), now()]);
                $rollId = (int) db()->lastInsertId();
                Stock::move($companyId, (int) $loc['id'], (int) $v['id'], $rollId, 'opening_balance', $len, 'm', 'import', $batchId, $uid, 'Saldo awal impor');
                Stock::rollEvent($rollId, 'received', null, 'available', 'Saldo awal impor', $uid);
                $totals[$loc['code']]['rolls'] = ($totals[$loc['code']]['rolls'] ?? 0) + 1;
                $totals[$loc['code']]['m'] = bcadd($totals[$loc['code']]['m'] ?? '0', $len, 3);
            } else {
                $qty = Num::parse((string) ($r['qty'] ?? ''), 0);
                if ($qty === null || Num::isZero($qty)) {
                    self::err($res, $n, "$sku dijual per pcs: isi qty (bilangan bulat).");
                    continue;
                }
                Stock::updateAverageCost((int) $v['id'], $qty, $cost);
                Stock::changeUnit($companyId, (int) $loc['id'], (int) $v['id'], $qty, 'opening_balance', 'import', $batchId, $uid, 'Saldo awal impor');
                $totals[$loc['code']]['pcs'] = bcadd($totals[$loc['code']]['pcs'] ?? '0', $qty, 0);
            }
            $res['created']++;
        }
        foreach ($totals as $code => $t) {
            $res['notes'][] = "$code: " . implode(', ', array_filter([
                isset($t['rolls']) ? $t['rolls'] . ' roll (' . Num::length($t['m']) . ' m)' : null,
                isset($t['pcs']) ? Num::format($t['pcs']) . ' pcs' : null,
            ]));
        }
    }

    private static function customers(array $user, array $rows, array &$res): void
    {
        $companyId = (int) $user['company_id'];
        $groups = [];
        $stmt = db()->prepare('SELECT id, name FROM customer_groups WHERE company_id = ?');
        $stmt->execute([$companyId]);
        foreach ($stmt->fetchAll() as $g) {
            $groups[mb_strtolower($g['name'])] = (int) $g['id'];
        }
        $seen = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $code = strtoupper((string) ($r['code'] ?? ''));
            $phone = (string) ($r['phone'] ?? '');
            $existing = null;
            if ($code !== '') {
                $s = db()->prepare('SELECT * FROM customers WHERE company_id = ? AND code = ?');
                $s->execute([$companyId, $code]);
                $existing = $s->fetch() ?: null;
            } elseif ($phone !== '') {
                $s = db()->prepare('SELECT * FROM customers WHERE company_id = ? AND phone = ? ORDER BY id LIMIT 1');
                $s->execute([$companyId, $phone]);
                $existing = $s->fetch() ?: null;
            }
            $dupKey = $code ?: ($phone !== '' ? "tel:$phone" : null);
            if ($dupKey !== null && isset($seen[$dupKey])) {
                self::err($res, $n, "Pelanggan ganda di file (baris {$seen[$dupKey]}).");
                continue;
            }
            if ($dupKey !== null) {
                $seen[$dupKey] = $n;
            }
            $type = strtolower((string) ($r['type'] ?? ''));
            $type = match ($type) { '' => $existing['type'] ?? 'retail', 'grosir', 'wholesale' => 'wholesale', 'eceran', 'retail' => 'retail', 'reseller' => 'reseller', default => $type };
            $groupId = $existing['group_id'] ?? '';
            $gname = trim((string) ($r['group'] ?? ''));
            if ($gname !== '') {
                if (!isset($groups[mb_strtolower($gname)])) {
                    try {
                        $groups[mb_strtolower($gname)] = Customers::saveGroup($companyId, null, $gname, '', '0');
                        $res['notes'][] = "Kelompok pelanggan baru: $gname";
                    } catch (PosError $ex) {
                        self::err($res, $n, $ex->getMessage());
                        continue;
                    }
                }
                $groupId = $groups[mb_strtolower($gname)];
            }
            $val = fn (string $k, string $col) => ($r[$k] ?? '') !== '' ? (string) $r[$k] : (string) ($existing[$col] ?? '');
            $credit = ($r['credit_limit'] ?? '') !== '' ? self::money($r['credit_limit']) : (string) ($existing['credit_limit'] ?? '0');
            $credit = $credit === null ? null : Num::round($credit, 0);   // Customers::save membaca rupiah utuh
            $d = [
                'code' => $code !== '' ? $code : ($existing['code'] ?? ''), 'name' => $val('name', 'name'), 'type' => $type, 'group_id' => (string) $groupId,
                'phone' => $val('phone', 'phone'), 'email' => $val('email', 'email'), 'address' => $val('address', 'address'), 'tax_id' => $val('tax_id', 'tax_id'),
                'credit_limit' => $credit === null ? 'x' : (string) $credit, 'payment_terms' => $val('payment_terms', 'payment_terms') ?: '0', 'note' => $val('note', 'note'),
                'birth_date' => self::date($val('birth_date', 'birth_date')),
            ];
            $e = Customers::validate($companyId, $d, $existing ? (int) $existing['id'] : null);
            if ($e) {
                self::err($res, $n, implode('; ', array_map(fn ($k, $m) => "$k: $m", array_keys($e), $e)));
                continue;
            }
            Customers::save($companyId, $existing ? (int) $existing['id'] : null, $d, (int) $user['id']);
            $existing ? $res['updated']++ : $res['created']++;
        }
    }

    private static function suppliers(array $user, array $rows, array &$res): void
    {
        $companyId = (int) $user['company_id'];
        $seen = [];
        foreach ($rows as $r) {
            $n = $r['_row'];
            $code = strtoupper($r['code']);
            if (isset($seen[$code])) {
                self::err($res, $n, "Kode $code ganda di file (baris {$seen[$code]}).");
                continue;
            }
            $seen[$code] = $n;
            $s = db()->prepare('SELECT * FROM suppliers WHERE company_id = ? AND code = ?');
            $s->execute([$companyId, $code]);
            $existing = $s->fetch() ?: null;
            $d = ['code' => $code];
            foreach (['name', 'contact_name', 'phone', 'email', 'address', 'payment_terms', 'bank_name', 'bank_account', 'bank_holder', 'note'] as $k) {
                $d[$k] = ($r[$k] ?? '') !== '' ? (string) $r[$k] : (string) ($existing[$k] ?? '');
            }
            $d['payment_terms'] = $d['payment_terms'] === '' ? '0' : $d['payment_terms'];
            $e = Purchasing::validateSupplier($companyId, $d, $existing ? (int) $existing['id'] : null);
            if ($e) {
                self::err($res, $n, implode('; ', array_map(fn ($k, $m) => "$k: $m", array_keys($e), $e)));
                continue;
            }
            Purchasing::saveSupplier($companyId, $existing ? (int) $existing['id'] : null, $d);
            $existing ? $res['updated']++ : $res['created']++;
        }
    }

    // ------------------------------------------------------------------ File pratinjau

    private static function dir(int $companyId): string
    {
        $dir = Catalog::uploadRoot() . '/imports/' . $companyId;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new PosError('Folder impor tidak dapat dibuat.');
        }
        return $dir;
    }

    /** Simpan file pratinjau; token dipakai saat konfirmasi (file tidak perlu diunggah ulang). */
    public static function stash(int $companyId, string $tmp, string $name): string
    {
        $token = bin2hex(random_bytes(16));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'xlsx' ? 'xlsx' : 'csv';
        if (!move_uploaded_file($tmp, self::dir($companyId) . "/$token.$ext") && !rename($tmp, self::dir($companyId) . "/$token.$ext")) {
            throw new PosError('File tidak dapat disimpan.');
        }
        file_put_contents(self::dir($companyId) . "/$token.name", mb_substr($name, 0, 190));
        // Bersihkan pratinjau lama (lebih dari 1 hari).
        foreach (glob(self::dir($companyId) . '/*') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
        return $token;
    }

    /** @return array{0:string, 1:string}|null [path, nama asli] */
    public static function stashed(int $companyId, string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
            return null;
        }
        foreach (['xlsx', 'csv'] as $ext) {
            $p = self::dir($companyId) . "/$token.$ext";
            if (is_file($p)) {
                return [$p, (string) @file_get_contents(self::dir($companyId) . "/$token.name") ?: "impor.$ext"];
            }
        }
        return null;
    }

    public static function forget(int $companyId, string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $token)) {
            foreach (glob(self::dir($companyId) . "/$token.*") ?: [] as $f) {
                @unlink($f);
            }
        }
    }

    public static function history(int $companyId): array
    {
        $stmt = db()->prepare('SELECT b.*, u.name AS user_name FROM import_batches b JOIN users u ON u.id = b.created_by WHERE b.company_id = ? AND b.summary IS NOT NULL ORDER BY b.id DESC LIMIT 20');
        $stmt->execute([$companyId]);
        return $stmt->fetchAll();
    }
}
