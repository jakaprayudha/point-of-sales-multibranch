<?php
declare(strict_types=1);

/** Wizard awal perusahaan baru: langkah dihitung dari data, bukan dicentang manual. */
final class Onboarding
{
    public const PROFILE_KEYS = ['address', 'phone', 'email', 'tax_id', 'receipt_footer'];

    /** @return array<string, array{title:string, desc:string, href:string, done:bool, cta:string}> */
    public static function steps(int $companyId): array
    {
        $n = function (string $sql) use ($companyId): int {
            $s = db()->prepare($sql);
            $s->execute([$companyId]);
            return (int) $s->fetchColumn();
        };
        $stores = $n("SELECT COUNT(*) FROM branches WHERE company_id = ? AND type IN ('branch', 'store') AND is_active = 1");
        $locations = $n('SELECT COUNT(*) FROM branches WHERE company_id = ? AND is_active = 1');
        $staff = $n('SELECT COUNT(DISTINCT ub.user_id) FROM user_branches ub JOIN branches b ON b.id = ub.branch_id WHERE b.company_id = ?');
        $products = $n('SELECT EXISTS (SELECT 1 FROM products WHERE company_id = ?)');
        $stock = $n('SELECT EXISTS (SELECT 1 FROM inventory_movements WHERE company_id = ?)');
        $sales = $n('SELECT EXISTS (SELECT 1 FROM sales WHERE company_id = ?)');
        return [
            'profile' => ['title' => 'Profil perusahaan', 'desc' => 'Nama, alamat, telepon, dan NPWP untuk struk dan dokumen.',
                'href' => '/app/setup?step=profile', 'done' => Settings::get($companyId, 'address') !== '', 'cta' => 'Isi profil'],
            'locations' => ['title' => 'Cabang dan gudang', 'desc' => 'Minimal satu cabang penjualan. Tambahkan gudang bila stok disimpan terpisah.',
                'href' => '/app/admin/branches#tambah', 'done' => $stores > 0, 'cta' => $locations ? 'Tambah lokasi' : 'Buka cabang'],
            'users' => ['title' => 'Admin cabang dan kasir', 'desc' => 'Akun untuk orang yang bekerja di cabang. Peran menentukan menu yang terlihat.',
                'href' => '/app/admin/users/new', 'done' => $staff > 0, 'cta' => 'Tambah pengguna'],
            'products' => ['title' => 'Produk dan harga', 'desc' => 'Impor dari Excel (paling cepat) atau isi satu per satu di katalog.',
                'href' => '/app/admin/import?type=products', 'done' => $products > 0, 'cta' => 'Impor produk'],
            'stock' => ['title' => 'Stok awal', 'desc' => 'Roll kain dan stok pcs yang ada sekarang di tiap lokasi.',
                'href' => '/app/admin/import?type=stock', 'done' => $stock > 0, 'cta' => 'Impor stok awal'],
            'sale' => ['title' => 'Transaksi pertama', 'desc' => 'Buka shift kasir di cabang dan coba satu penjualan di POS.',
                'href' => '/app/sales/pos', 'done' => $sales > 0, 'cta' => 'Buka POS'],
        ];
    }

    /** Wizard ditawarkan bila ada langkah yang belum selesai dan belum ditutup. */
    public static function pending(int $companyId): bool
    {
        if (Settings::get($companyId, 'onboarding_dismissed') === '1') {
            return false;
        }
        foreach (self::steps($companyId) as $s) {
            if (!$s['done']) {
                return true;
            }
        }
        return false;
    }

    /** Simpan profil dari wizard: hanya kunci profil, kunci lain tidak tersentuh. */
    public static function saveProfile(int $companyId, array $in, int $userId): array
    {
        $current = Settings::all($companyId);
        $merged = $current;
        foreach (array_merge(self::PROFILE_KEYS, ['company_name']) as $k) {
            if (array_key_exists($k, $in)) {
                $merged[$k] = $in[$k];
            }
        }
        [$values, $errors] = Settings::validate($merged);
        $errors = array_intersect_key($errors, array_flip(array_merge(self::PROFILE_KEYS, ['company_name'])));
        if ($errors) {
            return [[], $errors, $values];
        }
        $only = array_intersect_key($values, array_flip(array_merge(self::PROFILE_KEYS, ['company_name'])));
        return [Settings::save($companyId, $only, $userId), [], $values];
    }
}
