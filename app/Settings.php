<?php
declare(strict_types=1);

/**
 * Pengaturan per perusahaan (System Settings): profil untuk struk, awalan nomor dokumen,
 * satuan & presisi panjang, dan kebijakan retur. Nilai yang belum disimpan memakai default.
 */
final class Settings
{
    /** key => [default, label] */
    public const DEFAULTS = [
        'address' => '',
        'onboarding_dismissed' => '0',
        // Portal pelanggan grosir: aktif, pemilik pesanan (admin HO), tolak pesanan bila ada tagihan lewat jatuh tempo.
        'portal_enabled' => '0',
        // Click & collect dari katalog publik.
        'collect_enabled' => '0',
        // Perangkat kasir: kecepatan port meteran kain digital (Web Serial).
        'meter_baud' => '9600',
        // Absensi: wajib absen sebelum buka shift kasir, toleransi terlambat (menit).
        'attendance_require_shift' => '0',
        'attendance_grace_min' => '5',
        'collect_owner' => '',
        'collect_pay' => '1',
        'collect_expiry_min' => '60',
        // Penyeimbangan stok antarcabang (hari cakupan stok).
        'rebalance_min_days' => '7',
        'rebalance_target_days' => '21',
        'rebalance_over_days' => '60',
        'portal_owner' => '',
        'portal_block_overdue' => '1',
        'archive_before' => '',
        'phone' => '',
        'email' => '',
        'tax_id' => '',
        'receipt_footer' => 'Terima kasih atas kunjungan Anda',
        'receipt_paper' => '80',
        'prefix_INV' => 'INV',
        'prefix_SO' => 'SO',
        'prefix_RTN' => 'RTN',
        'prefix_PO' => 'PO',
        'prefix_GRN' => 'GRN',
        'prefix_TRF' => 'TRF',
        'prefix_PRT' => 'PRT',
        'prefix_JHT' => 'JHT',
        'default_uom' => 'm',
        'length_decimals' => '3',
        'return_days' => '7',
        'order_expiry_days' => '3',
        'require_2fa' => '0',
        'costing_method' => 'average',
        'po_approval_limit' => '10000000',
        // Approval Settings (Fase 5). Kosong berarti tidak memerlukan persetujuan.
        'void_approval_limit' => '',
        'adjust_limit_m' => '',
        'adjust_limit_pcs' => '',
        'po_second_approval_limit' => '',
        'price_approval_pct' => '',
        // Cycle count (Fase 6): interval hitung per kelas ABC, dalam hari.
        'cycle_days_a' => '30',
        'cycle_days_b' => '60',
        'cycle_days_c' => '90',
        // Pemetaan akun untuk ekspor jurnal (Fase 6).
        'acct_cash' => '1101',
        'acct_bank' => '1102',
        'acct_receivable' => '1103',
        'acct_inventory' => '1104',
        'acct_payable' => '2101',
        'acct_customer_deposit' => '2102',
        'acct_sales' => '4101',
        'acct_sales_discount' => '4102',
        'acct_sales_return' => '4103',
        'acct_cogs' => '5101',
        'acct_inventory_adjustment' => '5102',
        'acct_cash_difference' => '5103',
        'acct_expense' => '6199',
        'acct_loyalty' => '6201',
        'acct_vat_out' => '2103',
        'acct_consignment' => '2104',
        'acct_exchange' => '1199',
        'acct_store_credit' => '2105',
        'acct_pph_final' => '6301',
        'acct_bank_fee' => '6401',
        'acct_other_income' => '4201',
        // Rekonsiliasi bank: toleransi potongan MDR (persen) untuk setelmen QRIS/kartu/e-wallet.
        'bank_mdr_pct' => '1',
        // Persetujuan dari HP: kirim tautan sekali pakai ke penyetuju.
        'quick_approval' => '0',
        // PPh Final UMKM (Finance › PPh Final): aktif, jenis wajib pajak (op/badan), tarif %.
        'pph_enabled' => '0',
        'pph_taxpayer' => 'badan',
        'pph_rate' => '0.5',
        // Katalog publik (Administration › Integrations): /katalog/{kode perusahaan}.
        'catalog_enabled' => '0',
        'catalog_show_prices' => '1',
        'catalog_show_stock' => 'level',
        'catalog_whatsapp' => '',
        'catalog_indexable' => '0',
        // Ringkasan harian pemilik (Reports › Ringkasan harian).
        'digest_enabled' => '0',
        'digest_emails' => '',
        'digest_whatsapp' => '',
        'digest_last' => '',
        // Keamanan: IP/CIDR yang boleh dipakai pengguna kantor pusat (kosong = tanpa batas).
        'security_ip_allowlist' => '',
        // Saran pembelian otomatis (Inventory › Demand Forecast): aktif dan hari dibuat (1 = Senin … 7 = Minggu).
        'auto_pr_enabled' => '0',
        'auto_pr_weekday' => '1',
        // PPN (Finance › Tax Invoices): status PKP, tarif, DPP nilai lain 11/12, harga termasuk PPN, kode satuan Coretax.
        'vat_pkp' => '0',
        'vat_rate' => '12',
        'vat_dpp_other' => '1',
        'vat_price_includes' => '1',
        'vat_unit_m' => 'UM.0013',
        'vat_unit_pcs' => 'UM.0018',
        // WhatsApp ke pelanggan (Administration › Integrations): jenis pesan yang dikirim lewat gateway.
        'wa_receipt' => '0',
        'wa_order_ready' => '0',
        'wa_birthday' => '0',
        'wa_reminder' => '0',
        'wa_approval' => '0',
        // Pengingat piutang (Finance › Receivables): aktif dan berapa hari sebelum jatuh tempo.
        'ar_reminder_enabled' => '0',
        'ar_reminder_days_before' => '3',
        // Kain sisa (Inventory › Remnants): batas panjang (m, 0 = nonaktif) dan diskon %.
        'remnant_max_length' => '1.5',
        'remnant_discount_pct' => '30',
        // Komisi staf (halaman Reports › Staff Performance).
        'commission_pct' => '0',
        'commission_bonus_pct' => '0',
        // Program loyalitas (halaman Customers › Loyalty).
        'loyalty_enabled' => '0',
        'loyalty_earn_per' => '10000',
        'loyalty_point_value' => '100',
        'loyalty_min_redeem' => '50',
        'loyalty_expiry_months' => '12',
        'birthday_voucher_value' => '50000',
        'birthday_voucher_days' => '14',
        'birthday_min_purchase' => '0',
    ];

    /** Kunci yang disimpan dari halamannya sendiri, bukan dari form System Settings. */
    public const SEPARATE_PREFIXES = ['cycle_days_', 'acct_', 'loyalty_', 'birthday_', 'commission_', 'remnant_', 'ar_', 'wa_', 'vat_', 'auto_pr_', 'security_', 'digest_', 'catalog_', 'pph_', 'quick_', 'onboarding_', 'archive_', 'bank_', 'portal_', 'rebalance_', 'collect_', 'meter_', 'attendance_'];

    public const ACCOUNTS = [
        'acct_cash' => 'Kas',
        'acct_bank' => 'Bank (QRIS, kartu, transfer, e-wallet)',
        'acct_receivable' => 'Piutang usaha',
        'acct_inventory' => 'Persediaan',
        'acct_payable' => 'Hutang usaha',
        'acct_customer_deposit' => 'Uang muka pelanggan',
        'acct_sales' => 'Penjualan',
        'acct_sales_discount' => 'Potongan penjualan',
        'acct_sales_return' => 'Retur penjualan',
        'acct_cogs' => 'Harga pokok penjualan',
        'acct_inventory_adjustment' => 'Selisih persediaan',
        'acct_cash_difference' => 'Selisih kas',
        'acct_expense' => 'Biaya operasional (bila kategori tanpa kode akun)',
        'acct_loyalty' => 'Biaya program loyalitas (poin ditukar)',
        'acct_vat_out' => 'PPN Keluaran (bila PKP)',
        'acct_consignment' => 'Hutang konsinyasi (barang titipan terjual)',
        'acct_exchange' => 'Kliring tukar barang',
        'acct_store_credit' => 'Saldo pelanggan (deposit)',
        'acct_pph_final' => 'Beban PPh Final UMKM',
        'acct_bank_fee' => 'Biaya bank & MDR',
        'acct_other_income' => 'Pendapatan lain (bunga bank)',
    ];

    /** Kunci yang diatur di Administration > Approval Settings, bukan di form System Settings. */
    public const APPROVAL_KEYS = ['po_approval_limit', 'po_second_approval_limit', 'void_approval_limit', 'adjust_limit_m', 'adjust_limit_pcs', 'price_approval_pct'];

    public const DOC_TYPES = [
        'INV' => 'Penjualan (struk)',
        'SO' => 'Sales order',
        'RTN' => 'Retur penjualan',
        'PO' => 'Purchase order',
        'GRN' => 'Penerimaan barang (GRN)',
        'TRF' => 'Transfer stok',
        'PRT' => 'Retur pembelian',
        'JHT' => 'Order jahit',
    ];

    public const LENGTH_DECIMALS = [
        '1' => '1 desimal (10 cm)',
        '2' => '2 desimal (1 cm)',
        '3' => '3 desimal (1 mm)',
    ];

    /** @var array<int, array<string,string>> */
    private static array $cache = [];

    /** @return array<string,string> semua pengaturan perusahaan, digabung dengan default */
    public static function all(int $companyId): array
    {
        if (!isset(self::$cache[$companyId])) {
            $stmt = db()->prepare('SELECT setting_key, value FROM company_settings WHERE company_id = ?');
            $stmt->execute([$companyId]);
            $saved = [];
            foreach ($stmt->fetchAll() as $row) {
                if (array_key_exists($row['setting_key'], self::DEFAULTS)) {
                    $saved[$row['setting_key']] = (string) $row['value'];
                }
            }
            self::$cache[$companyId] = $saved + self::DEFAULTS;
        }
        return self::$cache[$companyId];
    }

    public static function get(int $companyId, string $key): string
    {
        return self::all($companyId)[$key] ?? (self::DEFAULTS[$key] ?? '');
    }

    public static function int(int $companyId, string $key): int
    {
        return (int) self::get($companyId, $key);
    }

    /** Desimal maksimum input panjang: meter mengikuti pengaturan, yard paling banyak 2. */
    public static function lengthDecimals(int $companyId, string $uom): int
    {
        $d = max(1, min(3, self::int($companyId, 'length_decimals')));
        return $uom === 'yd' ? min(2, $d) : $d;
    }

    /**
     * Validasi input form pengaturan. Nama perusahaan disimpan di tabel companies.
     * @return array{0: array<string,string>, 1: array<string,string>} [nilai bersih, error per field]
     */
    public static function validate(array $in): array
    {
        $v = [];
        $errors = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (in_array($key, self::APPROVAL_KEYS, true) || self::isSeparate($key)) {
                continue;
            }
            // Field yang tidak dikirim (form versi lama) memakai default, bukan dianggap kosong.
            $v[$key] = trim((string) ($in[$key] ?? $default));
        }
        $v['company_name'] = trim((string) ($in['company_name'] ?? ''));
        if ($v['company_name'] === '' || mb_strlen($v['company_name']) > 160) {
            $errors['company_name'] = 'Nama perusahaan wajib diisi, maksimal 160 karakter.';
        }
        if (mb_strlen($v['address']) > 255) {
            $errors['address'] = 'Alamat maksimal 255 karakter.';
        }
        if ($v['phone'] !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $v['phone'])) {
            $errors['phone'] = 'Nomor telepon tidak valid.';
        }
        if ($v['email'] !== '' && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 160)) {
            $errors['email'] = 'Alamat email tidak valid.';
        }
        if (mb_strlen($v['tax_id']) > 40) {
            $errors['tax_id'] = 'NPWP maksimal 40 karakter.';
        }
        if (!isset(Receipt::PAPERS[$v['receipt_paper']])) {
            $errors['receipt_paper'] = 'Pilih lebar kertas struk.';
        }
        if (mb_strlen($v['receipt_footer']) > 200) {
            $errors['receipt_footer'] = 'Catatan struk maksimal 200 karakter.';
        }
        $seen = [];
        foreach (array_keys(self::DOC_TYPES) as $type) {
            $k = "prefix_$type";
            $v[$k] = strtoupper($v[$k]);
            if (!preg_match('/^[A-Z][A-Z0-9]{1,5}$/D', $v[$k])) {
                $errors[$k] = 'Awalan 2–6 karakter: huruf besar dan angka, diawali huruf.';
            } elseif (isset($seen[$v[$k]])) {
                $errors[$k] = 'Awalan harus berbeda untuk setiap jenis dokumen.';
            }
            $seen[$v[$k]] = true;
        }
        if (!in_array($v['default_uom'], ['m', 'yd'], true)) {
            $errors['default_uom'] = 'Pilih satuan meter atau yard.';
        }
        if (!isset(self::LENGTH_DECIMALS[$v['length_decimals']])) {
            $errors['length_decimals'] = 'Pilih presisi panjang.';
        }
        if (!in_array($v['costing_method'], ['average', 'roll'], true)) {
            $errors['costing_method'] = 'Pilih metode HPP.';
        }
        if (!in_array($v['require_2fa'], ['0', '1'], true)) {
            $errors['require_2fa'] = 'Pilihan tidak valid.';
        }
        if (!preg_match('/^\d{1,2}$/D', $v['order_expiry_days']) || (int) $v['order_expiry_days'] > 90) {
            $errors['order_expiry_days'] = 'Isi 0–90 hari (0 = tidak dibatalkan otomatis).';
        } else {
            $v['order_expiry_days'] = (string) (int) $v['order_expiry_days'];
        }
        if (!preg_match('/^\d{1,3}$/D', $v['return_days']) || (int) $v['return_days'] > 365) {
            $errors['return_days'] = 'Isi 0–365 hari.';
        } else {
            $v['return_days'] = (string) (int) $v['return_days'];
        }
        return [$v, $errors];
    }

    public static function isSeparate(string $key): bool
    {
        foreach (self::SEPARATE_PREFIXES as $p) {
            if (str_starts_with($key, $p)) {
                return true;
            }
        }
        return false;
    }

    /** Validasi pemetaan akun: kode akun 1–20 karakter (angka, huruf, titik, tanda hubung). */
    public static function validateAccounts(array $in): array
    {
        $v = [];
        $errors = [];
        foreach (array_keys(self::ACCOUNTS) as $k) {
            // Akun yang tidak dikirim form (mis. akun baru) tidak diubah.
            if (!array_key_exists($k, $in)) {
                continue;
            }
            $v[$k] = trim((string) $in[$k]);
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-]{0,19}$/D', $v[$k])) {
                $errors[$k] = 'Kode akun 1–20 karakter: huruf, angka, titik, atau tanda hubung.';
            }
        }
        return [$v, $errors];
    }

    /**
     * Validasi Approval Settings. Batas PO wajib diisi; batas void dan koreksi stok boleh kosong (tanpa persetujuan).
     * @return array{0: array<string,string>, 1: array<string,string>}
     */
    public static function validateApprovals(array $in): array
    {
        $v = [];
        $errors = [];
        foreach (self::APPROVAL_KEYS as $key) {
            $v[$key] = str_replace('.', '', trim((string) ($in[$key] ?? '')));
        }
        if (!preg_match('/^\d{1,13}$/D', $v['po_approval_limit'])) {
            $errors['po_approval_limit'] = 'Isi nominal rupiah, misalnya 10000000.';
        } else {
            $v['po_approval_limit'] = (string) (int) $v['po_approval_limit'];
        }
        if ($v['po_second_approval_limit'] !== '' && !preg_match('/^\d{1,13}$/D', $v['po_second_approval_limit'])) {
            $errors['po_second_approval_limit'] = 'Isi nominal rupiah, atau kosongkan untuk menonaktifkan.';
        } elseif ($v['po_second_approval_limit'] !== '') {
            $v['po_second_approval_limit'] = (string) (int) $v['po_second_approval_limit'];
        }
        if ($v['void_approval_limit'] !== '' && !preg_match('/^\d{1,13}$/D', $v['void_approval_limit'])) {
            $errors['void_approval_limit'] = 'Isi nominal rupiah (0 = semua void perlu persetujuan), atau kosongkan.';
        } elseif ($v['void_approval_limit'] !== '') {
            $v['void_approval_limit'] = (string) (int) $v['void_approval_limit'];
        }
        // Batas meter memakai koma desimal seperti input panjang lainnya; titik ribuan tidak dipakai di sini.
        $v['adjust_limit_m'] = str_replace(',', '.', trim((string) ($in['adjust_limit_m'] ?? '')));
        if ($v['adjust_limit_m'] !== '') {
            $m = Num::parse($v['adjust_limit_m'], 3);
            if ($m === null || bccomp($m, '100000', 3) > 0) {
                $errors['adjust_limit_m'] = 'Isi panjang dalam meter, misalnya 5 atau 2,5, atau kosongkan.';
            } else {
                $v['adjust_limit_m'] = rtrim(rtrim($m, '0'), '.') ?: '0';
            }
        }
        if ($v['adjust_limit_pcs'] !== '' && !preg_match('/^\d{1,7}$/D', $v['adjust_limit_pcs'])) {
            $errors['adjust_limit_pcs'] = 'Isi jumlah pcs, atau kosongkan.';
        } elseif ($v['adjust_limit_pcs'] !== '') {
            $v['adjust_limit_pcs'] = (string) (int) $v['adjust_limit_pcs'];
        }
        $v['price_approval_pct'] = str_replace(',', '.', trim((string) ($in['price_approval_pct'] ?? '')));
        if ($v['price_approval_pct'] !== '' && (!is_numeric($v['price_approval_pct']) || (float) $v['price_approval_pct'] < 0 || (float) $v['price_approval_pct'] > 100)) {
            $errors['price_approval_pct'] = 'Isi persen 0–100, atau kosongkan.';
        } elseif ($v['price_approval_pct'] !== '') {
            $v['price_approval_pct'] = (string) (float) $v['price_approval_pct'];
        }
        return [$v, $errors];
    }

    /** Simpan pengaturan dan nama perusahaan. Mengembalikan daftar key yang berubah (untuk audit log). */
    public static function save(int $companyId, array $values, int $userId): array
    {
        $old = self::all($companyId);
        $stmt = db()->prepare('SELECT name FROM companies WHERE id = ?');
        $stmt->execute([$companyId]);
        $oldName = (string) $stmt->fetchColumn();

        $changed = [];
        $now = now();
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if (isset($values['company_name']) && $values['company_name'] !== $oldName) {
                $pdo->prepare('UPDATE companies SET name = ?, updated_at = ? WHERE id = ?')->execute([$values['company_name'], $now, $companyId]);
                $changed[] = 'company_name';
            }
            $up = $pdo->prepare('INSERT INTO company_settings (company_id, setting_key, value, updated_by, updated_at) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)');
            // Hanya kunci yang dikirim form ini; pengaturan lain (misalnya Approval Settings) tidak tersentuh.
            foreach (array_keys(self::DEFAULTS) as $key) {
                if (array_key_exists($key, $values) && $values[$key] !== $old[$key]) {
                    $up->execute([$companyId, $key, $values[$key], $userId, $now]);
                    $changed[] = $key;
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        unset(self::$cache[$companyId]);
        return $changed;
    }
}
