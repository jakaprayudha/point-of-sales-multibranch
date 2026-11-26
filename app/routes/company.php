<?php
declare(strict_types=1);

/**
 * Halaman tingkat perusahaan: cabang, Admin Cabang, pindah cabang, Dashboard Cabang.
 * Dimuat dari routes/app.php. @var string $path @var string $method @var Closure $appPage @var Closure $requireAuth
 */

// Kembali ke halaman asal setelah aksi, hanya ke alamat di dalam aplikasi.
$back = function (string $fallback): never {
    $to = input('back');
    redirect(preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#', $to) ? $to : $fallback);
};

// ---------------------------------------------------------------- Pindah cabang aktif
if ($path === '/app/branch/switch' && $method === 'POST') {
    $user = $requireAuth();
    $branchId = (int) input('branch_id');
    if (Auth::switchBranch($branchId)) {
        $name = $branchId ? $user['branches'][$branchId]['name'] : 'Semua lokasi';
        flash('success', "Sekarang melihat data: $name.");
    } else {
        flash('error', 'Anda tidak memiliki akses ke lokasi tersebut.');
    }
    $back('/app/dashboard');
}

// ---------------------------------------------------------------- Dashboard Cabang
if ($path === '/app/overview/cabang') {
    $user = $requireAuth();
    $module = Modules::find('overview', 'cabang');
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    $branch = null;
    $admins = [];
    if ($user['branch']) {
        $branch = Company::findBranch((int) $user['company_id'], (int) $user['branch']['id']);
        $stmt = db()->prepare("SELECT u.name, u.username, u.is_active, u.last_login_at,
                (SELECT GROUP_CONCAT(r.name SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_names
            FROM users u JOIN user_branches ub ON ub.user_id = u.id WHERE ub.branch_id = ? ORDER BY u.name");
        $stmt->execute([$user['branch']['id']]);
        $admins = $stmt->fetchAll();
    }
    $appPage('branch-dashboard', 'Dashboard Lokasi', compact('user', 'module', 'branch', 'admins'));
}

// ---------------------------------------------------------------- Branches & Warehouses
if ($path === '/app/admin/branches' || preg_match('#^/app/admin/branches/(\d+)$#', $path, $bm)) {
    $user = $requireAuth();
    $module = Modules::find('admin', 'branches');
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', compact('user', 'module'), 403);
    }
    // Vendor tidak berada di dalam perusahaan; cabang dikelola Admin HO masing-masing perusahaan.
    if ($user['company_id'] === null) {
        $appPage('company-only', $module['label'], compact('user', 'module'));
    }
    $companyId = (int) $user['company_id'];
    $canManage = Auth::can('admin.branches.manage');
    $pdo = db();

    // ------------------------------------------------ Daftar cabang + buka cabang baru
    if ($path === '/app/admin/branches') {
        $errors = [];
        $old = ['type' => 'branch'];

        if ($method === 'POST' && $canManage) {
            $action = input('action');
            if ($action === 'create') {
                $old = [
                    'name' => input('name'), 'code' => strtoupper(input('code')), 'type' => input('type'),
                    'region' => input('region'), 'address' => input('address'), 'phone' => input('phone'),
                    'opened_at' => input('opened_at'),
                ];
                $errors = Company::validateBranch($companyId, $old);
                if (!$errors) {
                    $branchId = Company::createBranch($companyId, $old, (int) $user['id']);
                    Audit::log('company.branch_created', $companyId, (int) $user['id'], 'branch', (string) $branchId, ['code' => $old['code']]);
                    $isStore = Company::kind($old['type']) === 'store';
                    flash('success', ($isStore ? 'Cabang ' : 'Gudang ') . $old['name'] . ' berhasil dibuka. Lanjutkan dengan membuat '
                        . ($isStore ? 'Admin Cabang.' : 'Admin Gudang.'));
                    redirect("/app/admin/branches/$branchId#tambah");
                }
            }
            if ($action === 'toggle' && ($branch = Company::findBranch($companyId, (int) input('id')))) {
                $active = $branch['is_active'] ? 0 : 1;
                $pdo->prepare('UPDATE branches SET is_active = ?, updated_at = ? WHERE id = ?')->execute([$active, now(), $branch['id']]);
                Audit::log($active ? 'company.branch_activated' : 'company.branch_deactivated', $companyId, (int) $user['id'], 'branch', (string) $branch['id']);
                flash('success', $active
                    ? "{$branch['name']} diaktifkan kembali."
                    : "{$branch['name']} dinonaktifkan. Admin di lokasi ini tidak dapat login.");
                $back('/app/admin/branches');
            }
        }

        $stmt = $pdo->prepare('SELECT b.*, COUNT(u.id) AS admins, COALESCE(SUM(u.is_active), 0) AS active_admins
            FROM branches b
            LEFT JOIN user_branches ub ON ub.branch_id = b.id
            LEFT JOIN users u ON u.id = ub.user_id
            WHERE b.company_id = ?
            GROUP BY b.id ORDER BY b.is_active DESC, b.type = \'branch\', b.name');
        $stmt->execute([$companyId]);
        $branches = $stmt->fetchAll();
        $stmt = $pdo->prepare('SELECT DISTINCT region FROM branches WHERE company_id = ? AND region IS NOT NULL ORDER BY region');
        $stmt->execute([$companyId]);
        $regions = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $appPage('branches', $module['label'], compact('user', 'module', 'branches', 'regions', 'errors', 'old', 'canManage'), $errors ? 422 : 200);
    }

    // ------------------------------------------------ Detail cabang + Admin Cabang
    $branch = Company::findBranch($companyId, (int) $bm[1]);
    if (!$branch) {
        $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => $module], 404);
    }
    $branchId = (int) $branch['id'];
    $errors = [];
    $old = ['must_change' => '1'];

    $findAdmin = function (int $id) use ($pdo, $branchId, $companyId): array|false {
        $stmt = $pdo->prepare('SELECT u.id, u.name, u.username, u.email, u.is_active FROM users u
            JOIN user_branches ub ON ub.user_id = u.id
            WHERE u.id = ? AND ub.branch_id = ? AND u.company_id = ?');
        $stmt->execute([$id, $branchId, $companyId]);
        return $stmt->fetch();
    };

    if ($method === 'POST' && $canManage) {
        $action = input('action');
        if ($action === 'create') {
            $old = [
                'name' => input('name'), 'username' => mb_strtolower(input('username')), 'email' => mb_strtolower(input('email')),
                'password' => (string) ($_POST['password'] ?? ''),
                'must_change' => ($_POST['must_change'] ?? '') === '1' ? '1' : '',
            ];
            $old['password_confirmation'] = $old['password'];
            $errors = Platform::validateUser($old);
            if (!$branch['is_active']) {
                $errors['branch'] = 'Lokasi nonaktif. Aktifkan lokasi ini sebelum menambah admin.';
            }
            if (!$errors) {
                $newId = Company::createBranchAdmin($companyId, $branch, $old, (int) $user['id']);
                $isStore = Company::kind($branch['type']) === 'store';
                Audit::log($isStore ? 'company.branch_admin_created' : 'company.warehouse_admin_created', $companyId, (int) $user['id'],
                    'user', (string) $newId, ['branch_id' => $branchId, 'username' => $old['username']]);
                flash('success', ($isStore ? 'Admin Cabang ' : 'Admin Gudang ') . "{$old['name']} ({$old['username']}) berhasil dibuat untuk {$branch['name']}. Sampaikan password awal melalui jalur yang aman."
                    . ($old['must_change'] === '1' ? ' Pengguna wajib menggantinya saat login pertama.' : ''));
                redirect("/app/admin/branches/$branchId");
            }
        }
        if ($action === 'toggle' && ($admin = $findAdmin((int) input('id')))) {
            $active = $admin['is_active'] ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?')
                ->execute([$active, now(), $admin['id']]);
            Audit::log($active ? 'company.user_activated' : 'company.user_deactivated', $companyId, (int) $user['id'], 'user', (string) $admin['id']);
            flash('success', $active ? "Akun {$admin['username']} diaktifkan kembali." : "Akun {$admin['username']} dinonaktifkan dan sesinya diakhiri.");
            redirect("/app/admin/branches/$branchId");
        }
        if ($action === 'reset' && ($admin = $findAdmin((int) input('id')))) {
            if (!$admin['is_active']) {
                flash('error', "Akun {$admin['username']} sedang nonaktif. Aktifkan dulu sebelum mengirim link reset.");
            } else {
                $sent = PasswordReset::send($admin);
                Audit::log('company.password_reset_sent', $companyId, (int) $user['id'], 'user', (string) $admin['id'], ['email_sent' => $sent]);
                flash($sent ? 'success' : 'error', $sent
                    ? "Link reset password dikirim ke {$admin['email']}. Link berlaku 60 menit."
                    : 'Email gagal dikirim. Hubungi vendor untuk memeriksa pengaturan email.');
            }
            redirect("/app/admin/branches/$branchId");
        }
    }

    $stmt = $pdo->prepare('SELECT u.id, u.name, u.username, u.email, u.is_active, u.must_change_password, u.last_login_at
        FROM users u JOIN user_branches ub ON ub.user_id = u.id
        WHERE ub.branch_id = ? AND u.company_id = ? ORDER BY u.created_at DESC');
    $stmt->execute([$branchId, $companyId]);
    $admins = $stmt->fetchAll();

    $module = $module + ['crumb' => $branch['name']];
    $appPage('branch-detail', $branch['name'], compact('user', 'module', 'branch', 'admins', 'errors', 'old', 'canManage'), $errors ? 422 : 200);
}
