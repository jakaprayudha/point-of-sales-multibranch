<?php
declare(strict_types=1);

final class Lead
{
    public const BRANCH_RANGES = ['1' => '1 cabang', '2-5' => '2–5 cabang', '6-20' => '6–20 cabang', '21-50' => '21–50 cabang', '50+' => 'Lebih dari 50 cabang'];

    public const NEEDS = [
        'pos' => 'POS dan penjualan kain',
        'inventory' => 'Stok per roll dan inventory',
        'warehouse' => 'Gudang dan transfer stok',
        'purchasing' => 'Pembelian dan supplier',
        'reports' => 'Laporan multi-cabang',
        'all' => 'Seluruh operasional',
    ];

    /** field => [label, panjang maksimum, wajib] */
    private const TEXT_FIELDS = [
        'full_name' => ['Nama lengkap', 120, true],
        'company_name' => ['Nama perusahaan', 160, true],
        'job_title' => ['Jabatan', 100, true],
        'email' => ['Email bisnis', 160, true],
        'phone' => ['Nomor telepon / WhatsApp', 30, true],
        'branch_range' => ['Jumlah cabang', 20, true],
        'sku_estimate' => ['Perkiraan jumlah SKU', 40, false],
        'main_need' => ['Kebutuhan utama', 40, true],
        'notes' => ['Catatan tambahan', 2000, false],
    ];

    private const MAX_PER_HOUR = 5;

    /** @return array{0: array<string,string>, 1: array<string,string>} [data bersih, error per field] */
    public static function validate(array $input): array
    {
        $data = [];
        $errors = [];
        foreach (self::TEXT_FIELDS as $field => [$label, $max, $required]) {
            $raw = $input[$field] ?? '';
            $value = is_string($raw) && mb_check_encoding($raw, 'UTF-8') ? trim($raw) : '';
            $data[$field] = $value;
            if ($required && $value === '') {
                $errors[$field] = "$label wajib diisi.";
            } elseif (mb_strlen($value) > $max) {
                $errors[$field] = "$label maksimal $max karakter.";
            }
        }

        if (!isset($errors['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email belum valid.';
        }
        if (!isset($errors['phone'])) {
            $digits = strlen((string) preg_replace('/\D/', '', $data['phone']));
            if (!preg_match('/^\+?[0-9 ().-]+$/D', $data['phone']) || $digits < 8 || $digits > 15) {
                $errors['phone'] = 'Masukkan nomor yang valid, 8–15 angka.';
            }
        }
        if (!isset($errors['branch_range']) && !array_key_exists($data['branch_range'], self::BRANCH_RANGES)) {
            $errors['branch_range'] = 'Pilih jumlah cabang dari daftar.';
        }
        if (!isset($errors['main_need']) && !array_key_exists($data['main_need'], self::NEEDS)) {
            $errors['main_need'] = 'Pilih kebutuhan utama dari daftar.';
        }

        $data['consent'] = ($input['consent'] ?? '') === '1' ? '1' : '';
        if ($data['consent'] === '') {
            $errors['consent'] = 'Anda perlu menyetujui pemberitahuan privasi.';
        }

        return [$data, $errors];
    }

    public static function ipHash(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) config('app_key'));
    }

    public static function isRateLimited(string $ipHash): bool
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM leads WHERE ip_hash = ? AND created_at >= ?');
        $stmt->execute([$ipHash, date('Y-m-d H:i:s', time() - 3600)]);
        return (int) $stmt->fetchColumn() >= self::MAX_PER_HOUR;
    }

    public static function store(array $data, string $ipHash): string
    {
        $code = 'LD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $now = date('Y-m-d H:i:s');
        db()->prepare('INSERT INTO leads (lead_code, full_name, company_name, job_title, email, phone,
                branch_range, sku_estimate, main_need, notes, consent_at, ip_hash, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $code, $data['full_name'], $data['company_name'], $data['job_title'], $data['email'],
                $data['phone'], $data['branch_range'], $data['sku_estimate'] ?: null,
                $data['main_need'], $data['notes'] ?: null, $now, $ipHash, $now,
            ]);
        return $code;
    }

    /** Email hanya berisi ID lead; data pribadi tetap di database. */
    public static function notify(string $code): void
    {
        $to = (string) config('sales_email');
        if ($to === '') {
            return;
        }
        $from = str_replace(["\r", "\n"], '', (string) config('mail_from'));
        $sent = @mail(
            $to,
            "Lead demo baru: $code",
            "Ada permintaan demo baru dengan ID $code.\nBuka database lead untuk melihat detailnya.",
            ['Content-Type' => 'text/plain; charset=UTF-8'] + ($from !== '' ? ['From' => $from] : [])
        );
        if (!$sent) {
            error_log("Notifikasi lead $code gagal dikirim.");
        }
    }
}
