<?php
declare(strict_types=1);

/** Operasi tingkat vendor: Super Admin, perusahaan klien, dan Admin Head Office. */
final class Platform
{
    /** Validasi data akun. @return array<string,string> error per field */
    public static function validateUser(array $d, bool $withPassword = true): array
    {
        $errors = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 120) {
            $errors['name'] = 'Nama lengkap wajib diisi, maksimal 120 karakter.';
        }
        if ($err = Auth::usernameError($d['username'])) {
            $errors['username'] = $err;
        } elseif (self::exists('username', $d['username'])) {
            $errors['username'] = 'Username sudah dipakai.';
        }
        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($d['email']) > 160) {
            $errors['email'] = 'Masukkan alamat email yang valid.';
        } elseif (self::exists('email', $d['email'])) {
            $errors['email'] = 'Email sudah dipakai akun lain.';
        }
        if ($withPassword && ($err = Auth::passwordError($d['password'], $d['password_confirmation'], $d['email']))) {
            $errors['password'] = $err;
        }
        return $errors;
    }

    private static function exists(string $column, string $value): bool
    {
        $stmt = db()->prepare("SELECT 1 FROM users WHERE $column = ? LIMIT 1");
        $stmt->execute([$value]);
        return (bool) $stmt->fetchColumn();
    }

    /** Buat Super Admin (akun vendor, tanpa perusahaan). Mengembalikan ID pengguna. */
    public static function createSuperAdmin(string $name, string $username, string $email, string $password): int
    {
        $pdo = db();
        $now = now();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT id FROM roles WHERE company_id IS NULL AND code = 'super_admin'");
            $stmt->execute();
            $roleId = (int) $stmt->fetchColumn();
            if ($roleId === 0) {
                $pdo->prepare('INSERT INTO roles (company_id, code, name, scope, is_system, created_at) VALUES (NULL, ?, ?, ?, 1, ?)')
                    ->execute(['super_admin', 'Super Admin', 'platform', $now]);
                $roleId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)')->execute([$roleId, 'platform.*']);
            }
            $userId = self::insertUser(null, $name, $username, $email, $password, false, null);
            $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
            $pdo->commit();
            return $userId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Buat perusahaan klien beserta peran HO Admin-nya. Mengembalikan ID perusahaan. */
    public static function createCompany(string $code, string $name, int $createdBy): int
    {
        $pdo = db();
        $now = now();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO companies (code, name, is_active, created_by, created_at, updated_at) VALUES (?, ?, 1, ?, ?, ?)')
                ->execute([$code, $name, $createdBy, $now, $now]);
            $companyId = (int) $pdo->lastInsertId();
            // HO Admin: semua modul operasional perusahaan (tanpa menu Platform). Admin Cabang: operasional cabangnya.
            foreach (array_keys(Company::systemRoles()) as $code) {
                Company::ensureRole($companyId, $code);
            }
            $pdo->commit();
            return $companyId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Buat Admin HO untuk perusahaan klien. Mengembalikan ID pengguna. */
    public static function createHoAdmin(int $companyId, string $name, string $username, string $email, string $password, bool $mustChange, int $createdBy): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $roleId = Company::ensureRole($companyId, 'ho_admin');
            $userId = self::insertUser($companyId, $name, $username, $email, $password, $mustChange, $createdBy);
            $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
            $pdo->commit();
            return $userId;
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    public static function insertUser(?int $companyId, string $name, string $username, string $email, string $password, bool $mustChange, ?int $createdBy): int
    {
        $now = now();
        db()->prepare('INSERT INTO users (company_id, name, username, email, password_hash, must_change_password, created_by,
                password_changed_at, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$companyId, $name, $username, mb_strtolower($email), password_hash($password, PASSWORD_DEFAULT),
                $mustChange ? 1 : 0, $createdBy, $mustChange ? null : $now, $now, $now]);
        return (int) db()->lastInsertId();
    }
}
