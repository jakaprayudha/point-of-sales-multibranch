<?php
declare(strict_types=1);

/**
 * Operasi tingkat perusahaan: lokasi (cabang dan gudang), admin lokasi, dan peran bawaan.
 * Cabang dipakai untuk penjualan; gudang dipakai untuk pembelian dan stok.
 */
final class Company
{
    public const BRANCH_TYPES = [
        'branch' => 'Cabang',
        'central_warehouse' => 'Gudang pusat',
        'regional_warehouse' => 'Gudang regional',
    ];

    /** Fungsi tiap jenis lokasi, ditampilkan di form dan halaman detail. */
    public const TYPE_PURPOSE = [
        'branch' => 'Penjualan: POS, pesanan, retur, pelanggan, dan kas kasir.',
        'central_warehouse' => 'Pembelian dan stok utama: PO, penerimaan barang, stok per roll, dan distribusi ke cabang.',
        'regional_warehouse' => 'Stok wilayah: penerimaan, penyimpanan, opname, dan distribusi ke cabang sekitar.',
    ];

    public const KIND_LABELS = ['store' => 'Cabang', 'warehouse' => 'Gudang'];

    /** Admin Cabang: penjualan di cabangnya. */
    public const BRANCH_ADMIN_PERMISSIONS = [
        'overview.cabang.view', 'overview.attendance.manage',
        'products.catalog.view', 'products.variants.view', 'products.barcode.view',
        'sales.*',
        'customers.*',
        'finance.cash.manage',
        'finance.receivables.manage',
        'finance.expenses.manage', 'finance.closing.manage', 'finance.deposits.manage',
        'transfers.*',
        'inventory.overview.view', 'inventory.ledger.view', 'inventory.rolls.view', 'inventory.reservations.view', 'inventory.opname.manage', 'inventory.remnants.view',
        'purchasing.requests.manage',
        'reports.sales.view', 'reports.inventory.view', 'reports.staff.view',
        'inventory.forecast.view',
    ];

    /** Kasir: POS dan shift kasir. Void dan retur diproses Admin Cabang. */
    public const CASHIER_PERMISSIONS = [
        'overview.cabang.view', 'overview.attendance.view',
        'products.catalog.view', 'products.variants.view',
        'sales.pos.manage', 'sales.history.view', 'sales.orders.view', 'sales.returns.view', 'sales.sync.view', 'sales.tailoring.manage',
        'finance.cash.manage', 'finance.closing.view',
        'customers.list.view', 'customers.loyalty.view', 'reports.staff.view',
    ];

    /** Sales: pelanggan dan pesanan. */
    public const SALES_PERMISSIONS = [
        'overview.cabang.view', 'overview.attendance.view',
        'products.catalog.view', 'products.variants.view',
        'sales.orders.manage', 'sales.history.view', 'sales.tailoring.manage',
        'customers.*',
        'reports.staff.view',
    ];

    /** Admin Gudang: pembelian dan stok di gudangnya. */
    public const WAREHOUSE_ADMIN_PERMISSIONS = [
        'overview.cabang.view', 'overview.attendance.manage',
        'products.catalog.view', 'products.variants.view', 'products.barcode.view',
        'purchasing.*',
        'inventory.*',
        'warehouse.*',
        'transfers.*',
        'reports.inventory.view',
        'finance.expenses.manage',
    ];

    /** Jenis lokasi: 'store' (cabang penjualan) atau 'warehouse' (gudang). */
    public static function kind(string $type): string
    {
        return $type === 'branch' ? 'store' : 'warehouse';
    }

    /** Peran admin yang sesuai untuk jenis lokasi. */
    public static function adminRoleFor(string $type): string
    {
        return self::kind($type) === 'store' ? 'branch_admin' : 'warehouse_admin';
    }

    /** Peran bawaan perusahaan (PRD bab 14): code => [nama, cakupan, permission, batas diskon %, deskripsi]. */
    public static function systemRoles(): array
    {
        $allViews = [];
        foreach (Modules::clientGroups() as $g) {
            foreach (array_keys(Modules::all()[$g][1]) as $item) {
                $allViews[] = "$g.$item.view";
            }
        }
        return [
            'ho_admin' => ['HO Admin', 'company', array_map(fn ($g) => "$g.*", Modules::clientGroups()), 100, 'Master data dan operasional pusat, akses penuh perusahaan.'],
            'branch_admin' => ['Admin Cabang', 'branch', self::BRANCH_ADMIN_PERMISSIONS, 10, 'Operasional penjualan cabang, termasuk void dan retur.'],
            'warehouse_admin' => ['Admin Gudang', 'branch', self::WAREHOUSE_ADMIN_PERMISSIONS, 0, 'Pembelian dan stok di gudang.'],
            'cashier' => ['Kasir', 'branch', self::CASHIER_PERMISSIONS, 5, 'POS dan shift kasir.'],
            'sales' => ['Sales', 'branch', self::SALES_PERMISSIONS, 0, 'Pelanggan dan pesanan.'],
            'auditor' => ['Auditor', 'company', $allViews, 0, 'Hanya lihat seluruh data perusahaan, tanpa dapat mengubah atau bertransaksi.'],
        ];
    }

    /** Pastikan semua peran bawaan ada (perusahaan lama dibuat sebelum peran baru ditambahkan). */
    public static function ensureSystemRoles(int $companyId): void
    {
        foreach (array_keys(self::systemRoles()) as $code) {
            self::ensureRole($companyId, $code);
        }
    }

    /** Ambil ID peran bawaan perusahaan; buat bila belum ada (untuk perusahaan lama). */
    public static function ensureRole(int $companyId, string $code): int
    {
        $stmt = db()->prepare('SELECT id FROM roles WHERE company_id = ? AND code = ?');
        $stmt->execute([$companyId, $code]);
        $id = (int) $stmt->fetchColumn();
        if ($id > 0) {
            return $id;
        }
        [$name, $scope, $permissions, $discount, $description] = self::systemRoles()[$code];
        db()->prepare('INSERT INTO roles (company_id, code, name, description, scope, discount_limit, is_system, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)')
            ->execute([$companyId, $code, $name, $description, $scope, $discount, now()]);
        $id = (int) db()->lastInsertId();
        $grant = db()->prepare('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)');
        foreach ($permissions as $permission) {
            $grant->execute([$id, $permission]);
        }
        return $id;
    }

    /** @return array<string,string> error per field */
    public static function validateBranch(int $companyId, array $d): array
    {
        $errors = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 120) {
            $errors['name'] = 'Nama cabang wajib diisi, maksimal 120 karakter.';
        }
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,29}$/D', $d['code'])) {
            $errors['code'] = 'Kode 2–30 karakter: huruf besar, angka, atau tanda hubung.';
        } else {
            $stmt = db()->prepare('SELECT 1 FROM branches WHERE company_id = ? AND code = ?');
            $stmt->execute([$companyId, $d['code']]);
            if ($stmt->fetchColumn()) {
                $errors['code'] = 'Kode cabang sudah dipakai di perusahaan ini.';
            }
        }
        if (!isset(self::BRANCH_TYPES[$d['type']])) {
            $errors['type'] = 'Pilih tipe lokasi.';
        }
        if (mb_strlen($d['region']) > 80) {
            $errors['region'] = 'Wilayah maksimal 80 karakter.';
        }
        if (mb_strlen($d['address']) > 255) {
            $errors['address'] = 'Alamat maksimal 255 karakter.';
        }
        if ($d['phone'] !== '' && !preg_match('/^\+?[0-9 ().-]{6,30}$/D', $d['phone'])) {
            $errors['phone'] = 'Nomor telepon tidak valid.';
        }
        if ($d['opened_at'] !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $d['opened_at']);
            if (!$date || $date->format('Y-m-d') !== $d['opened_at']) {
                $errors['opened_at'] = 'Tanggal tidak valid.';
            }
        }
        return $errors;
    }

    public static function createBranch(int $companyId, array $d, int $createdBy): int
    {
        $now = now();
        db()->prepare('INSERT INTO branches (company_id, code, name, type, region, address, phone, opened_at, is_active, created_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)')
            ->execute([$companyId, $d['code'], $d['name'], $d['type'], $d['region'] ?: null, $d['address'] ?: null,
                $d['phone'] ?: null, $d['opened_at'] ?: null, $createdBy, $now, $now]);
        return (int) db()->lastInsertId();
    }

    /**
     * Buat admin lokasi yang hanya dapat mengakses lokasi tersebut.
     * Cabang mendapat Admin Cabang (penjualan); gudang mendapat Admin Gudang (pembelian & stok).
     */
    public static function createBranchAdmin(int $companyId, array $branch, array $d, int $createdBy): int
    {
        $branchId = (int) $branch['id'];
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $roleId = self::ensureRole($companyId, self::adminRoleFor($branch['type']));
            $userId = Platform::insertUser($companyId, $d['name'], $d['username'], $d['email'], $d['password'], $d['must_change'] === '1', $createdBy);
            $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
            $pdo->prepare('INSERT INTO user_branches (user_id, branch_id) VALUES (?, ?)')->execute([$userId, $branchId]);
            $pdo->commit();
            return $userId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Cabang milik perusahaan, atau false bila tidak ditemukan. */
    public static function findBranch(int $companyId, int $branchId): array|false
    {
        $stmt = db()->prepare('SELECT * FROM branches WHERE id = ? AND company_id = ?');
        $stmt->execute([$branchId, $companyId]);
        return $stmt->fetch();
    }
}
