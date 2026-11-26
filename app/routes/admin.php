<?php
declare(strict_types=1);

/**
 * Administration: Users & Roles dan System Settings (tingkat perusahaan, dikelola Admin HO).
 * Dimuat dari routes/app.php. @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth
 */

/** Pengguna perusahaan dengan akses menu ini. Mengembalikan [user, module, companyId, canManage]. */
$adminContext = function (string $item) use ($requireAuth, $appPage): array {
    $user = $requireAuth();
    $module = Modules::find('admin', $item);
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    if ($user['company_id'] === null) {
        $appPage('company-only', $module['label'], compact('user', 'module'));
    }
    return [$user, $module, (int) $user['company_id'], Auth::can("admin.$item.manage")];
};

/** Data form pengguna dari POST. */
$userInput = function (): array {
    $branchIds = is_array($_POST['branch_ids'] ?? null) ? array_values(array_unique(array_map('intval', $_POST['branch_ids']))) : [];
    return [
        'name' => input('name'),
        'username' => mb_strtolower(input('username')),
        'email' => mb_strtolower(input('email')),
        'role_id' => (string) (int) input('role_id'),
        'branch_ids' => array_values(array_filter($branchIds, fn ($id) => $id > 0)),
        'password' => (string) ($_POST['password'] ?? ''),
        'must_change' => ($_POST['must_change'] ?? '') === '1' ? '1' : '',
    ];
};

// ---------------------------------------------------------------- Users & Roles
if ($path === '/app/admin/users' || preg_match('#^/app/admin/users/(new|\d+|roles/new|roles/\d+)$#', $path, $um)) {
    [$user, $module, $companyId, $canManage] = $adminContext('users');
    Company::ensureSystemRoles($companyId);
    $sub = $um[1] ?? null;
    $actorId = (int) $user['id'];

    $roles = Users::roles($companyId);
    $roleOptions = [];
    foreach ($roles as $r) {
        $roleOptions[(int) $r['id']] = $r;
    }
    $stmt = db()->prepare('SELECT id, code, name, type, is_active FROM branches WHERE company_id = ? ORDER BY is_active DESC, type = \'branch\' DESC, name');
    $stmt->execute([$companyId]);
    $locations = $stmt->fetchAll();

    // ------------------------------------------------ Peran: buat / ubah / hapus
    if ($sub !== null && str_starts_with($sub, 'roles/')) {
        $roleId = $sub === 'roles/new' ? null : (int) substr($sub, 6);
        $role = $roleId ? Users::findRole($companyId, $roleId) : null;
        if ($roleId && !$role) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $locked = $role && Users::isLocked($role);
        $errors = [];
        $old = $role
            ? ['name' => $role['name'], 'description' => (string) $role['description'], 'scope' => $role['scope'], 'discount_limit' => rtrim(rtrim((string) $role['discount_limit'], '0'), '.') ?: '0', 'permissions' => $role['permissions']]
            : ['name' => '', 'description' => '', 'scope' => 'branch', 'discount_limit' => '0', 'permissions' => []];

        if ($method === 'POST' && $canManage && !$locked) {
            if (input('action') === 'delete' && $role) {
                $err = Users::deleteRole($companyId, $role);
                if ($err) {
                    flash('error', $err);
                    redirect("/app/admin/users/roles/{$role['id']}");
                }
                Audit::log('company.role_deleted', $companyId, $actorId, 'role', (string) $role['id'], ['name' => $role['name']]);
                flash('success', "Peran {$role['name']} dihapus.");
                redirect('/app/admin/users?tab=roles');
            }
            $groups = is_array($_POST['groups'] ?? null) ? array_map('strval', $_POST['groups']) : [];
            $levels = is_array($_POST['perm'] ?? null) ? array_map('strval', $_POST['perm']) : [];
            $old = [
                'name' => input('name'), 'description' => input('description'), 'scope' => input('scope'),
                'discount_limit' => str_replace(',', '.', input('discount_limit')) ?: '0',
                'permissions' => Users::normalizePermissions($groups, $levels),
            ];
            $errors = Users::validateRole($companyId, $old, $role ? (int) $role['id'] : null);
            if (!$errors) {
                $savedId = Users::saveRole($companyId, $role, $old);
                Audit::log($role ? 'company.role_updated' : 'company.role_created', $companyId, $actorId, 'role', (string) $savedId,
                    ['name' => $old['name'], 'discount_limit' => $old['discount_limit'], 'permissions' => $old['permissions']]
                    + ($role ? ['old_permissions' => $role['permissions'], 'old_discount_limit' => $role['discount_limit']] : []));
                flash('success', $role ? "Peran {$old['name']} diperbarui. Perubahan berlaku pada permintaan berikutnya setiap pengguna." : "Peran {$old['name']} dibuat. Tetapkan ke pengguna dari tab Pengguna.");
                redirect('/app/admin/users?tab=roles');
            }
        }
        $catalog = Users::permissionCatalog();
        $module = $module + ['crumb' => $role ? $role['name'] : 'Peran baru'];
        $appPage('role-form', $role ? $role['name'] : 'Peran Baru', compact('user', 'module', 'role', 'old', 'errors', 'catalog', 'canManage', 'locked'), $errors ? 422 : 200);
    }

    // ------------------------------------------------ Pengguna baru
    if ($sub === 'new') {
        if (!$canManage) {
            $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
        }
        $errors = [];
        $old = ['must_change' => '1', 'role_id' => '', 'branch_ids' => $user['branch'] ? [(int) $user['branch']['id']] : []];
        if ($method === 'POST') {
            $old = $userInput();
            $errors = Users::validate($companyId, $old, null, true);
            if (!$errors) {
                $newId = Users::create($companyId, $old, $actorId);
                $roleName = $roleOptions[(int) $old['role_id']]['name'];
                Audit::log('company.user_created', $companyId, $actorId, 'user', (string) $newId,
                    ['username' => $old['username'], 'role' => $roleName, 'branch_ids' => $old['branch_ids']]);
                flash('success', "Pengguna {$old['name']} ({$old['username']}) dibuat sebagai $roleName. Sampaikan password awal melalui jalur yang aman."
                    . ($old['must_change'] === '1' ? ' Pengguna wajib menggantinya saat login pertama.' : ''));
                redirect("/app/admin/users/$newId");
            }
        }
        $module = $module + ['crumb' => 'Pengguna baru'];
        $appPage('user-form', 'Pengguna Baru', compact('user', 'module', 'old', 'errors', 'roleOptions', 'locations', 'canManage') + ['target' => null], $errors ? 422 : 200);
    }

    // ------------------------------------------------ Detail / ubah pengguna
    if ($sub !== null) {
        $target = Users::find($companyId, (int) $sub);
        if (!$target) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', compact('user', 'module'), 404);
        }
        $isSelf = (int) $target['id'] === $actorId;
        $isHo = $target['role_code'] === 'ho_admin';
        $errors = [];
        $old = $target + ['role_id' => (string) $target['role_id']];
        $old['role_id'] = (string) $target['role_id'];

        if ($method === 'POST' && $canManage) {
            $action = input('action');
            if ($action === 'save') {
                $old = $userInput();
                // Pengguna tidak dapat mengubah peran dan lokasinya sendiri agar tidak terkunci dari menu ini.
                if ($isSelf) {
                    $old['role_id'] = (string) $target['role_id'];
                    $old['branch_ids'] = $target['branch_ids'];
                }
                $errors = Users::validate($companyId, $old, (int) $target['id'], false);
                $newRole = $roleOptions[(int) $old['role_id']] ?? null;
                if (!$errors && $isHo && $target['is_active'] && $newRole['code'] !== 'ho_admin' && Users::otherActiveHoAdmins($companyId, (int) $target['id']) === 0) {
                    $errors['role_id'] = 'Perusahaan harus memiliki minimal satu Admin HO aktif.';
                }
                if (!$errors) {
                    $changed = Users::update($companyId, $target, $old);
                    Audit::log('company.user_updated', $companyId, $actorId, 'user', (string) $target['id'], [
                        'username' => $old['username'],
                        'role' => $newRole['name'],
                        'old_role' => $target['role_names'],
                        'branch_ids' => $newRole['scope'] === 'branch' ? $old['branch_ids'] : [],
                        'old_branch_ids' => $target['branch_ids'],
                    ]);
                    flash('success', "Data {$old['name']} disimpan." . ($changed ? ' Peran atau lokasi berubah, sesi pengguna diakhiri agar akses baru berlaku.' : ''));
                    redirect("/app/admin/users/{$target['id']}");
                }
            }
            if ($action === 'toggle') {
                if ($isSelf) {
                    flash('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
                } elseif ($target['is_active'] && $isHo && Users::otherActiveHoAdmins($companyId, (int) $target['id']) === 0) {
                    flash('error', 'Perusahaan harus memiliki minimal satu Admin HO aktif.');
                } else {
                    $active = !$target['is_active'];
                    Users::setActive($companyId, (int) $target['id'], $active);
                    Audit::log($active ? 'company.user_activated' : 'company.user_deactivated', $companyId, $actorId, 'user', (string) $target['id']);
                    flash('success', $active ? "Akun {$target['username']} diaktifkan kembali." : "Akun {$target['username']} dinonaktifkan dan sesinya diakhiri.");
                }
                redirect("/app/admin/users/{$target['id']}");
            }
            if ($action === 'reset') {
                if (!$target['is_active']) {
                    flash('error', "Akun {$target['username']} sedang nonaktif. Aktifkan dulu sebelum mengirim link reset.");
                } else {
                    $sent = PasswordReset::send($target);
                    Audit::log('company.password_reset_sent', $companyId, $actorId, 'user', (string) $target['id'], ['email_sent' => $sent]);
                    flash($sent ? 'success' : 'error', $sent
                        ? "Link reset password dikirim ke {$target['email']}. Link berlaku 60 menit."
                        : 'Email gagal dikirim. Atur password sementara di bawah, atau hubungi vendor untuk memeriksa pengaturan email.');
                }
                redirect("/app/admin/users/{$target['id']}");
            }
            if ($action === 'set_password' && !$isSelf) {
                $password = (string) ($_POST['new_password'] ?? '');
                if ($err = Auth::passwordError($password, $password, $target['email'])) {
                    $errors['new_password'] = $err;
                } else {
                    Users::setPassword($companyId, (int) $target['id'], $password, true);
                    Audit::log('company.user_password_set', $companyId, $actorId, 'user', (string) $target['id']);
                    flash('success', "Password sementara untuk {$target['username']} disimpan. Pengguna wajib menggantinya saat login, dan sesi lamanya diakhiri.");
                    redirect("/app/admin/users/{$target['id']}");
                }
            }
        }

        $stmt = db()->prepare('SELECT action, meta, created_at, user_id, (SELECT name FROM users x WHERE x.id = a.user_id) AS actor
            FROM audit_logs a WHERE company_id = ? AND ((entity_type = \'user\' AND entity_id = ?) OR (user_id = ? AND action LIKE \'auth.%\'))
            ORDER BY id DESC LIMIT 15');
        $stmt->execute([$companyId, (string) $target['id'], $target['id']]);
        $activity = $stmt->fetchAll();
        $module = $module + ['crumb' => $target['name']];
        $appPage('user-form', $target['name'], compact('user', 'module', 'old', 'errors', 'roleOptions', 'locations', 'canManage', 'target', 'isSelf', 'activity'), $errors ? 422 : 200);
    }

    // ------------------------------------------------ Daftar pengguna / peran
    $tab = ($_GET['tab'] ?? '') === 'roles' ? 'roles' : 'users';
    $filter = [
        'q' => trim((string) ($_GET['q'] ?? '')),
        'role' => (int) ($_GET['role'] ?? 0),
        'branch' => (int) ($_GET['branch'] ?? 0),
        'status' => (string) ($_GET['status'] ?? ''),
    ];
    $users = $tab === 'users' ? Users::list($companyId, $filter) : [];
    $appPage('users', $module['label'], compact('user', 'module', 'tab', 'filter', 'users', 'roles', 'roleOptions', 'locations', 'canManage'));
}

// ---------------------------------------------------------------- System Settings
if ($path === '/app/admin/settings') {
    [$user, $module, $companyId, $canManage] = $adminContext('settings');
    $stmt = db()->prepare('SELECT name, code FROM companies WHERE id = ?');
    $stmt->execute([$companyId]);
    $company = $stmt->fetch();
    $values = Settings::all($companyId) + ['company_name' => $company['name']];
    $errors = [];

    if ($method === 'POST' && $canManage) {
        [$values, $errors] = Settings::validate($_POST);
        if (!$errors) {
            $changed = Settings::save($companyId, $values, (int) $user['id']);
            if ($changed) {
                Audit::log('company.settings_updated', $companyId, (int) $user['id'], 'company', (string) $companyId, ['changed' => $changed]);
            }
            flash('success', $changed ? 'Pengaturan disimpan.' : 'Tidak ada perubahan.');
            redirect('/app/admin/settings');
        }
    }
    // Contoh nomor dokumen berikutnya dengan awalan yang tersimpan.
    $sampleBranch = $user['branch']['code'] ?? 'CABANG';
    $appPage('settings', $module['label'], compact('user', 'module', 'company', 'values', 'errors', 'canManage', 'sampleBranch'), $errors ? 422 : 200);
}
