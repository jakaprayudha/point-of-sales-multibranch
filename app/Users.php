<?php
declare(strict_types=1);

/**
 * Users & Roles tingkat perusahaan (Admin HO): pengguna, penugasan lokasi, dan peran dengan permission.
 * Permission berformat grup.item.view (lihat) atau grup.item.manage (kelola, termasuk lihat); grup.* = semua item grup.
 */
final class Users
{
    public const SCOPES = [
        'company' => 'Seluruh perusahaan',
        'branch' => 'Lokasi yang ditugaskan',
    ];

    // ------------------------------------------------------------------ Pengguna

    /** Daftar pengguna perusahaan. $f: q, role (id), branch (id), status (active|inactive). */
    public static function list(int $companyId, array $f): array
    {
        $where = ['u.company_id = ?'];
        $params = [$companyId];
        if (($f['q'] ?? '') !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ((int) ($f['role'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles x WHERE x.user_id = u.id AND x.role_id = ?)';
            $params[] = (int) $f['role'];
        }
        if ((int) ($f['branch'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM user_branches x WHERE x.user_id = u.id AND x.branch_id = ?)';
            $params[] = (int) $f['branch'];
        }
        if (in_array($f['status'] ?? '', ['active', 'inactive'], true)) {
            $where[] = 'u.is_active = ?';
            $params[] = $f['status'] === 'active' ? 1 : 0;
        }
        $stmt = db()->prepare('SELECT u.id, u.name, u.username, u.email, u.is_active, u.must_change_password, u.last_login_at, u.created_at,
                (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \', \') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_names,
                (SELECT MIN(r.scope) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS scope,
                (SELECT GROUP_CONCAT(b.code ORDER BY b.code SEPARATOR \', \') FROM user_branches ub JOIN branches b ON b.id = ub.branch_id WHERE ub.user_id = u.id) AS branch_codes
            FROM users u WHERE ' . implode(' AND ', $where) . ' ORDER BY u.is_active DESC, u.name LIMIT 500');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Pengguna perusahaan beserta peran (satu peran utama) dan lokasi yang ditugaskan. */
    public static function find(int $companyId, int $userId): ?array
    {
        $stmt = db()->prepare('SELECT id, company_id, name, username, email, is_active, must_change_password, last_login_at, created_at, password_changed_at
            FROM users WHERE id = ? AND company_id = ?');
        $stmt->execute([$userId, $companyId]);
        $u = $stmt->fetch();
        if (!$u) {
            return null;
        }
        $stmt = db()->prepare('SELECT r.id, r.code, r.name, r.scope FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.id');
        $stmt->execute([$userId]);
        $roles = $stmt->fetchAll();
        $u['role_id'] = $roles ? (int) $roles[0]['id'] : 0;
        $u['role_code'] = $roles[0]['code'] ?? null;
        $u['role_names'] = implode(', ', array_column($roles, 'name'));
        $u['scope'] = in_array('company', array_column($roles, 'scope'), true) ? 'company' : 'branch';
        $stmt = db()->prepare('SELECT branch_id FROM user_branches WHERE user_id = ?');
        $stmt->execute([$userId]);
        $u['branch_ids'] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        return $u;
    }

    /** Validasi data pengguna. $exceptId: ID pengguna yang sedang diubah. */
    public static function validate(int $companyId, array $d, ?int $exceptId, bool $withPassword): array
    {
        $errors = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 120) {
            $errors['name'] = 'Nama lengkap wajib diisi, maksimal 120 karakter.';
        }
        if ($err = Auth::usernameError($d['username'])) {
            $errors['username'] = $err;
        } elseif (self::taken('username', $d['username'], $exceptId)) {
            $errors['username'] = 'Username sudah dipakai.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 160) {
            $errors['email'] = 'Masukkan alamat email yang valid.';
        } elseif (self::taken('email', $d['email'], $exceptId)) {
            $errors['email'] = 'Email sudah dipakai akun lain.';
        }
        $role = self::findRole($companyId, (int) $d['role_id']);
        if (!$role) {
            $errors['role_id'] = 'Pilih peran.';
        } elseif ($role['scope'] === 'branch') {
            if (!$d['branch_ids']) {
                $errors['branch_ids'] = 'Peran ' . $role['name'] . ' hanya bekerja di lokasi yang ditugaskan. Pilih minimal satu lokasi.';
            } else {
                $in = implode(',', array_fill(0, count($d['branch_ids']), '?'));
                $stmt = db()->prepare("SELECT COUNT(*) FROM branches WHERE company_id = ? AND id IN ($in)");
                $stmt->execute(array_merge([$companyId], $d['branch_ids']));
                if ((int) $stmt->fetchColumn() !== count($d['branch_ids'])) {
                    $errors['branch_ids'] = 'Lokasi tidak valid.';
                }
            }
        }
        if ($withPassword && ($err = Auth::passwordError($d['password'], $d['password'], $d['email']))) {
            $errors['password'] = $err;
        }
        return $errors;
    }

    private static function taken(string $column, string $value, ?int $exceptId): bool
    {
        $stmt = db()->prepare("SELECT 1 FROM users WHERE $column = ? AND id <> ? LIMIT 1");
        $stmt->execute([$value, $exceptId ?? 0]);
        return (bool) $stmt->fetchColumn();
    }

    public static function create(int $companyId, array $d, int $createdBy): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $userId = Platform::insertUser($companyId, $d['name'], $d['username'], $d['email'], $d['password'], $d['must_change'] === '1', $createdBy);
            self::assign($companyId, $userId, (int) $d['role_id'], $d['branch_ids']);
            $pdo->commit();
            return $userId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Ubah data pengguna. Mengembalikan true bila peran atau lokasi berubah (sesi lama diakhiri). */
    public static function update(int $companyId, array $current, array $d): bool
    {
        $role = self::findRole($companyId, (int) $d['role_id']);
        $branchIds = $role['scope'] === 'branch' ? $d['branch_ids'] : [];
        $old = $current['branch_ids'];
        sort($old);
        sort($branchIds);
        $accessChanged = (int) $d['role_id'] !== $current['role_id'] || $old !== $branchIds;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET name = ?, username = ?, email = ?, session_version = session_version + ?, updated_at = ? WHERE id = ? AND company_id = ?')
                ->execute([$d['name'], $d['username'], $d['email'], $accessChanged ? 1 : 0, now(), $current['id'], $companyId]);
            if ($accessChanged) {
                self::assign($companyId, (int) $current['id'], (int) $d['role_id'], $branchIds);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        return $accessChanged;
    }

    /** Ganti peran dan lokasi pengguna. Peran cakupan perusahaan tidak memakai penugasan lokasi. */
    private static function assign(int $companyId, int $userId, int $roleId, array $branchIds): void
    {
        $pdo = db();
        $role = self::findRole($companyId, $roleId);
        $pdo->prepare('DELETE FROM user_roles WHERE user_id = ?')->execute([$userId]);
        $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
        $pdo->prepare('DELETE FROM user_branches WHERE user_id = ?')->execute([$userId]);
        if ($role['scope'] === 'branch') {
            $ins = $pdo->prepare('INSERT INTO user_branches (user_id, branch_id) VALUES (?, ?)');
            foreach (array_unique($branchIds) as $b) {
                $ins->execute([$userId, $b]);
            }
        }
    }

    public static function setActive(int $companyId, int $userId, bool $active): void
    {
        db()->prepare('UPDATE users SET is_active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ? AND company_id = ?')
            ->execute([$active ? 1 : 0, now(), $userId, $companyId]);
    }

    /** Password sementara dari Admin HO. Sesi pengguna diakhiri. */
    public static function setPassword(int $companyId, int $userId, string $password, bool $mustChange): void
    {
        $now = now();
        db()->prepare('UPDATE users SET password_hash = ?, must_change_password = ?, password_changed_at = ?, session_version = session_version + 1, updated_at = ?
            WHERE id = ? AND company_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $mustChange ? null : $now, $now, $userId, $companyId]);
    }

    /** Jumlah Admin HO aktif selain pengguna ini. */
    public static function otherActiveHoAdmins(int $companyId, int $exceptUserId): int
    {
        $stmt = db()->prepare("SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.company_id = ? AND u.is_active = 1 AND r.code = 'ho_admin' AND u.id <> ?");
        $stmt->execute([$companyId, $exceptUserId]);
        return (int) $stmt->fetchColumn();
    }

    // ------------------------------------------------------------------ Peran

    /** Peran perusahaan beserta jumlah pengguna dan permission. */
    public static function roles(int $companyId): array
    {
        $stmt = db()->prepare('SELECT r.*, (SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE ur.role_id = r.id) AS user_count,
                (SELECT COUNT(*) FROM user_roles ur JOIN users u ON u.id = ur.user_id WHERE ur.role_id = r.id AND u.is_active = 1) AS active_count
            FROM roles r WHERE r.company_id = ? ORDER BY r.is_system DESC, r.id');
        $stmt->execute([$companyId]);
        $roles = $stmt->fetchAll();
        $perm = db()->prepare('SELECT permission FROM role_permissions WHERE role_id = ? ORDER BY permission');
        foreach ($roles as &$r) {
            $perm->execute([$r['id']]);
            $r['permissions'] = $perm->fetchAll(PDO::FETCH_COLUMN);
        }
        return $roles;
    }

    public static function findRole(int $companyId, int $roleId): ?array
    {
        $stmt = db()->prepare('SELECT * FROM roles WHERE id = ? AND company_id = ?');
        $stmt->execute([$roleId, $companyId]);
        $role = $stmt->fetch();
        if (!$role) {
            return null;
        }
        $stmt = db()->prepare('SELECT permission FROM role_permissions WHERE role_id = ?');
        $stmt->execute([$roleId]);
        $role['permissions'] = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $role;
    }

    /** Peran HO Admin dikunci agar perusahaan selalu memiliki akun dengan akses penuh. */
    public static function isLocked(array $role): bool
    {
        return $role['code'] === 'ho_admin';
    }

    /** Menu yang dapat diberi permission: grup => [label, items => slug => [label, ready, lokasi]]. */
    public static function permissionCatalog(): array
    {
        $all = Modules::all();
        $out = [];
        foreach (Modules::clientGroups() as $g) {
            $items = [];
            foreach ($all[$g][1] as $slug => $def) {
                $items[$slug] = ['label' => $def[0], 'ready' => !empty($def[5]), 'location' => Modules::location($g, $slug)];
            }
            $out[$g] = ['label' => $all[$g][0], 'items' => $items];
        }
        return $out;
    }

    /**
     * Ubah input matriks menjadi daftar permission bersih.
     * $groups: grup yang dicentang "semua"; $levels: [grup.item => none|view|manage].
     */
    public static function normalizePermissions(array $groups, array $levels): array
    {
        $catalog = self::permissionCatalog();
        $out = [];
        foreach ($catalog as $g => $def) {
            if (in_array($g, $groups, true)) {
                $out[] = "$g.*";
                continue;
            }
            foreach (array_keys($def['items']) as $slug) {
                $level = $levels["$g.$slug"] ?? 'none';
                if (in_array($level, ['view', 'manage'], true)) {
                    $out[] = "$g.$slug.$level";
                }
            }
        }
        return $out;
    }

    /** Tingkat akses satu menu dalam daftar permission: none, view, manage (grup.* = manage). */
    public static function level(array $permissions, string $group, string $item): string
    {
        if (in_array("$group.*", $permissions, true) || in_array("$group.$item.manage", $permissions, true)) {
            return 'manage';
        }
        return in_array("$group.$item.view", $permissions, true) ? 'view' : 'none';
    }

    public static function validateRole(int $companyId, array $d, ?int $exceptId): array
    {
        $errors = [];
        if (mb_strlen($d['name']) < 2 || mb_strlen($d['name']) > 100) {
            $errors['name'] = 'Nama peran 2–100 karakter.';
        } else {
            $stmt = db()->prepare('SELECT 1 FROM roles WHERE company_id = ? AND name = ? AND id <> ?');
            $stmt->execute([$companyId, $d['name'], $exceptId ?? 0]);
            if ($stmt->fetchColumn()) {
                $errors['name'] = 'Nama peran sudah dipakai.';
            }
        }
        if (mb_strlen($d['description']) > 255) {
            $errors['description'] = 'Deskripsi maksimal 255 karakter.';
        }
        if (!isset(self::SCOPES[$d['scope']])) {
            $errors['scope'] = 'Pilih cakupan.';
        }
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $d['discount_limit']) || (float) $d['discount_limit'] > 100) {
            $errors['discount_limit'] = 'Isi 0–100 (persen).';
        }
        if (!$d['permissions']) {
            $errors['permissions'] = 'Pilih minimal satu menu.';
        }
        return $errors;
    }

    /** Simpan peran baru ($role null) atau ubah peran. Mengembalikan ID peran. */
    public static function saveRole(int $companyId, ?array $role, array $d): int
    {
        $pdo = db();
        $now = now();
        $pdo->beginTransaction();
        try {
            if ($role === null) {
                $base = 'custom_' . (trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($d['name'])), '_') ?: 'role');
                $code = substr($base, 0, 40);
                $check = $pdo->prepare('SELECT 1 FROM roles WHERE company_id = ? AND code = ?');
                for ($i = 2; $check->execute([$companyId, $code]) && $check->fetchColumn(); $i++) {
                    $code = substr($base, 0, 40) . "_$i";
                }
                $pdo->prepare('INSERT INTO roles (company_id, code, name, description, scope, discount_limit, is_system, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)')
                    ->execute([$companyId, $code, $d['name'], $d['description'] ?: null, $d['scope'], $d['discount_limit'], $now, $now]);
                $roleId = (int) $pdo->lastInsertId();
            } else {
                $roleId = (int) $role['id'];
                $pdo->prepare('UPDATE roles SET name = ?, description = ?, scope = ?, discount_limit = ?, updated_at = ? WHERE id = ? AND company_id = ?')
                    ->execute([$d['name'], $d['description'] ?: null, $d['scope'], $d['discount_limit'], $now, $roleId, $companyId]);
                $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
                // Cakupan berubah: sesi pengguna peran ini diakhiri agar lokasi yang bisa diakses dimuat ulang.
                if ($role['scope'] !== $d['scope']) {
                    $pdo->prepare('UPDATE users u JOIN user_roles ur ON ur.user_id = u.id SET u.session_version = u.session_version + 1 WHERE ur.role_id = ?')
                        ->execute([$roleId]);
                }
            }
            $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)');
            foreach (array_unique($d['permissions']) as $p) {
                $ins->execute([$roleId, $p]);
            }
            $pdo->commit();
            return $roleId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Hapus peran buatan sendiri yang tidak dipakai. Mengembalikan pesan error atau null. */
    public static function deleteRole(int $companyId, array $role): ?string
    {
        if ($role['is_system']) {
            return 'Peran bawaan tidak dapat dihapus.';
        }
        $stmt = db()->prepare('SELECT COUNT(*) FROM user_roles WHERE role_id = ?');
        $stmt->execute([$role['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            return 'Peran masih dipakai pengguna. Pindahkan pengguna ke peran lain terlebih dahulu.';
        }
        db()->prepare('DELETE FROM roles WHERE id = ? AND company_id = ? AND is_system = 0')->execute([$role['id'], $companyId]);
        return null;
    }
}
