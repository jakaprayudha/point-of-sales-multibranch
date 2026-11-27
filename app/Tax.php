<?php
declare(strict_types=1);

/**
 * PPN untuk perusahaan PKP: perhitungan DPP/PPN per transaksi, pemisahan PPN Keluaran di jurnal,
 * faktur pajak untuk pembeli ber-NPWP, dan ekspor XML impor Coretax DJP.
 * Bawaan mengikuti ketentuan 2025: tarif 12% dengan DPP nilai lain 11/12 × harga jual (efektif 11%) untuk barang non-mewah.
 * Struktur XML mengikuti template konverter Coretax (TaxInvoiceBulk); uji unggah di Coretax sebelum dipakai rutin.
 */
final class Tax
{
    public const STATUS = ['draft' => 'Draf', 'exported' => 'Diekspor', 'uploaded' => 'Terunggah (ber-NSFP)', 'void' => 'Batal'];

    public static function pkp(int $companyId): bool
    {
        return Settings::get($companyId, 'vat_pkp') === '1';
    }

    /** @return array{dpp:string, dpp_other:string, ppn:string} untuk nilai penjualan bersih $amount */
    public static function split(int $companyId, string $amount): array
    {
        $rate = (string) Settings::get($companyId, 'vat_rate');
        $other = Settings::get($companyId, 'vat_dpp_other') === '1';
        $incl = Settings::get($companyId, 'vat_price_includes') === '1';
        // Tarif efektif terhadap DPP harga jual: 12% × 11/12 = 11% bila DPP nilai lain dipakai.
        $eff = $other ? bcdiv(bcmul($rate, '11', 6), '12', 6) : $rate;
        $dpp = $incl ? Num::round(bcdiv(bcmul($amount, '100', 6), bcadd('100', $eff, 6), 6), 0) : bcadd($amount, '0', 2);
        $dppOther = $other ? Num::round(bcdiv(bcmul($dpp, '11', 6), '12', 6), 0) : $dpp;
        $ppn = $incl ? bcsub($amount, $dpp, 2) : Num::round(bcdiv(bcmul($dppOther, $rate, 6), '100', 6), 0);
        return ['dpp' => bcadd($dpp, '0', 2), 'dpp_other' => bcadd($dppOther, '0', 2), 'ppn' => bcadd($ppn, '0', 2)];
    }

    /** NPWP/NIK pembeli: 15 digit NPWP lama diubah ke 16 digit (awalan 0); NIK 16 digit. */
    public static function tin(?string $raw): ?string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if (strlen($d) === 15) {
            $d = '0' . $d;
        }
        return strlen($d) === 16 ? $d : null;
    }

    /** Ringkasan PPN periode: semua penjualan, dibagi pembeli ber-NPWP dan digunggung. */
    public static function summary(int $companyId, string $from, string $to): array
    {
        $stmt = db()->prepare("SELECT s.total, c.tax_id FROM sales s LEFT JOIN customers c ON c.id = s.customer_id
            WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ?");
        $stmt->execute([$companyId, $from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00']);
        $out = ['npwp' => ['n' => 0, 'total' => '0', 'dpp' => '0', 'ppn' => '0'], 'retail' => ['n' => 0, 'total' => '0', 'dpp' => '0', 'ppn' => '0']];
        foreach ($stmt->fetchAll() as $r) {
            $k = self::tin($r['tax_id']) ? 'npwp' : 'retail';
            $t = self::split($companyId, (string) $r['total']);
            $out[$k]['n']++;
            $out[$k]['total'] = bcadd($out[$k]['total'], (string) $r['total'], 2);
            $out[$k]['dpp'] = bcadd($out[$k]['dpp'], $t['dpp'], 2);
            $out[$k]['ppn'] = bcadd($out[$k]['ppn'], $t['ppn'], 2);
        }
        return $out;
    }

    /** Penjualan ke pembeli ber-NPWP pada periode, beserta faktur bila sudah dibuat. */
    public static function eligible(int $companyId, string $from, string $to): array
    {
        $stmt = db()->prepare("SELECT s.id, s.sale_no, s.created_at, s.total, c.id AS customer_id, c.name, c.tax_id, b.code AS branch_code,
                t.id AS tax_id_row, t.status, t.nsfp, t.ppn
            FROM sales s JOIN customers c ON c.id = s.customer_id JOIN branches b ON b.id = s.branch_id LEFT JOIN tax_invoices t ON t.sale_id = s.id
            WHERE s.company_id = ? AND s.status = 'completed' AND s.created_at >= ? AND s.created_at < ? AND c.tax_id IS NOT NULL AND c.tax_id <> ''
            ORDER BY s.created_at DESC LIMIT 500");
        $stmt->execute([$companyId, $from . ' 00:00:00', date('Y-m-d', strtotime($to) + 86400) . ' 00:00:00']);
        return array_values(array_filter($stmt->fetchAll(), fn ($r) => self::tin($r['tax_id']) !== null));
    }

    /** Buat draf faktur untuk penjualan terpilih. @return int jumlah dibuat */
    public static function create(array $user, array $saleIds): int
    {
        $companyId = (int) $user['company_id'];
        if (!self::pkp($companyId)) {
            throw new PosError('Aktifkan status PKP di pengaturan pajak terlebih dahulu.');
        }
        if (!self::tin(Settings::get($companyId, 'tax_id'))) {
            throw new PosError('Isi NPWP perusahaan (16 digit) di System Settings.');
        }
        $n = 0;
        foreach (array_unique(array_map('intval', $saleIds)) as $sid) {
            $stmt = db()->prepare("SELECT s.id, s.total, s.created_at, c.id AS customer_id, c.name, c.address, c.tax_id FROM sales s JOIN customers c ON c.id = s.customer_id
                WHERE s.id = ? AND s.company_id = ? AND s.status = 'completed' AND NOT EXISTS (SELECT 1 FROM tax_invoices t WHERE t.sale_id = s.id)");
            $stmt->execute([$sid, $companyId]);
            $s = $stmt->fetch();
            if (!$s || !($tin = self::tin($s['tax_id']))) {
                continue;
            }
            $t = self::split($companyId, (string) $s['total']);
            db()->prepare('INSERT INTO tax_invoices (company_id, sale_id, customer_id, invoice_date, buyer_tin, buyer_name, buyer_address, dpp, dpp_other, ppn, created_by, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$companyId, $s['id'], $s['customer_id'], substr($s['created_at'], 0, 10), $tin, mb_substr($s['name'], 0, 160), $s['address'] ? mb_substr($s['address'], 0, 255) : null,
                    $t['dpp'], $t['dpp_other'], $t['ppn'], $user['id'], now(), now()]);
            $n++;
        }
        return $n;
    }

    public static function setNsfp(array $user, int $id, string $nsfp): void
    {
        $nsfp = preg_replace('/\s+/', '', $nsfp);
        if (!preg_match('/^[0-9A-Za-z.\-]{8,30}$/D', $nsfp)) {
            throw new PosError('Nomor faktur (NSFP) tidak valid.');
        }
        $u = db()->prepare("UPDATE tax_invoices SET nsfp = ?, status = 'uploaded', updated_at = ? WHERE id = ? AND company_id = ? AND status IN ('draft', 'exported')");
        $u->execute([$nsfp, now(), $id, $user['company_id']]);
        if ($u->rowCount() === 0) {
            throw new PosError('Faktur tidak ditemukan atau sudah final.');
        }
    }

    public static function find(int $companyId, int $id): ?array
    {
        $stmt = db()->prepare('SELECT t.*, s.sale_no, s.subtotal, s.total FROM tax_invoices t JOIN sales s ON s.id = t.sale_id WHERE t.id = ? AND t.company_id = ?');
        $stmt->execute([$id, $companyId]);
        $t = $stmt->fetch();
        if (!$t) {
            return null;
        }
        $stmt = db()->prepare('SELECT l.description, l.uom, l.base_qty, l.unit_price, l.line_total, p.sell_mode FROM sale_lines l JOIN product_variants v ON v.id = l.variant_id
            JOIN products p ON p.id = v.product_id WHERE l.sale_id = ? ORDER BY l.id');
        $stmt->execute([$t['sale_id']]);
        $t['lines'] = $stmt->fetchAll();
        return $t;
    }

    private static function x(string $v): string
    {
        return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** XML impor Coretax (TaxInvoiceBulk) untuk faktur terpilih; nilai barang dibagi proporsional dari DPP faktur. */
    public static function coretaxXml(int $companyId, array $ids): string
    {
        $seller = self::tin(Settings::get($companyId, 'tax_id')) ?? '';
        $rate = (string) Settings::get($companyId, 'vat_rate');
        $units = ['length' => Settings::get($companyId, 'vat_unit_m'), 'unit' => Settings::get($companyId, 'vat_unit_pcs')];
        $out = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<TaxInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="TaxInvoice.xsd">'
            . '<TIN>' . $seller . '</TIN><ListOfTaxInvoice>';
        foreach ($ids as $id) {
            $t = self::find($companyId, (int) $id);
            if (!$t || $t['status'] === 'void') {
                continue;
            }
            $out .= '<TaxInvoice><TaxInvoiceDate>' . $t['invoice_date'] . '</TaxInvoiceDate><TaxInvoiceOpt>Normal</TaxInvoiceOpt>'
                . '<TrxCode>' . (Settings::get($companyId, 'vat_dpp_other') === '1' ? '04' : '01') . '</TrxCode><AddInfo/><CustomDoc/><RefDesc>' . self::x($t['sale_no']) . '</RefDesc>'
                . '<FacilityStamp/><SellerIDTKU>' . $seller . '000000</SellerIDTKU><BuyerTin>' . $t['buyer_tin'] . '</BuyerTin><BuyerDocument>TIN</BuyerDocument>'
                . '<BuyerCountry>IDN</BuyerCountry><BuyerDocumentNumber>-</BuyerDocumentNumber><BuyerName>' . self::x($t['buyer_name']) . '</BuyerName>'
                . '<BuyerAdress>' . self::x((string) $t['buyer_address'] ?: '-') . '</BuyerAdress><BuyerEmail/><BuyerIDTKU>' . $t['buyer_tin'] . '000000</BuyerIDTKU><ListOfGoodService>';
            // DPP & PPN dibagi ke baris sesuai porsi nilai baris; selisih pembulatan ke baris terakhir.
            $sum = array_reduce($t['lines'], fn ($c, $l) => bcadd($c, (string) $l['line_total'], 2), '0');
            [$leftDpp, $leftOther, $leftPpn] = [(string) $t['dpp'], (string) $t['dpp_other'], (string) $t['ppn']];
            foreach ($t['lines'] as $i => $l) {
                $last = $i === count($t['lines']) - 1;
                $share = bccomp($sum, '0', 2) > 0 ? bcdiv((string) $l['line_total'], $sum, 8) : '0';
                $dpp = $last ? $leftDpp : Num::round(bcmul((string) $t['dpp'], $share, 6), 0);
                $other = $last ? $leftOther : Num::round(bcmul((string) $t['dpp_other'], $share, 6), 0);
                $ppn = $last ? $leftPpn : Num::round(bcmul((string) $t['ppn'], $share, 6), 0);
                [$leftDpp, $leftOther, $leftPpn] = [bcsub($leftDpp, $dpp, 2), bcsub($leftOther, $other, 2), bcsub($leftPpn, $ppn, 2)];
                $qty = rtrim(rtrim((string) $l['base_qty'], '0'), '.');
                $price = bccomp((string) $l['base_qty'], '0', 3) > 0 ? Num::round(bcdiv($dpp, (string) $l['base_qty'], 6), 2) : $dpp;
                $out .= '<GoodService><Opt>A</Opt><Code>000000</Code><Name>' . self::x(mb_substr($l['description'], 0, 200)) . '</Name><Unit>' . self::x((string) $units[$l['sell_mode']]) . '</Unit>'
                    . '<Price>' . $price . '</Price><Qty>' . $qty . '</Qty><TotalDiscount>0</TotalDiscount><TaxBase>' . bcadd($dpp, '0', 2) . '</TaxBase><OtherTaxBase>' . bcadd($other, '0', 2) . '</OtherTaxBase>'
                    . '<VATRate>' . rtrim(rtrim($rate, '0'), '.') . '</VATRate><VAT>' . bcadd($ppn, '0', 2) . '</VAT><STLGRate>0</STLGRate><STLG>0</STLG></GoodService>';
            }
            $out .= '</ListOfGoodService></TaxInvoice>';
        }
        return $out . '</ListOfTaxInvoice></TaxInvoiceBulk>';
    }

    public static function list(int $companyId, string $from, string $to): array
    {
        $stmt = db()->prepare('SELECT t.*, s.sale_no FROM tax_invoices t JOIN sales s ON s.id = t.sale_id WHERE t.company_id = ? AND t.invoice_date BETWEEN ? AND ? ORDER BY t.invoice_date DESC, t.id DESC LIMIT 500');
        $stmt->execute([$companyId, $from, $to]);
        return $stmt->fetchAll();
    }
}
