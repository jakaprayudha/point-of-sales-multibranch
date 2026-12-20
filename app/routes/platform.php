<?php
declare(strict_types=1);

/**
 * Halaman Platform (khusus Super Admin). Dimuat dari routes/app.php setelah pengecekan akses.
 * @var string $path @var string $method @var array $user @var Closure $appPage
 */

$pdo = db();

// ---------------------------------------------------------------- Perusahaan klien
if ($path === '/app/platform/companies') {
    $module = Modules::find('platform', 'companies');
    $errors = [];
    $old = [];

    if ($method === 'POST') {
        $action = input('action');

        if ($action === 'create') {
            $old = ['code' => strtoupper(input('code')), 'name' => input('name')];
            if (!preg_match('/^[A-Z0-9][A-Z0-9-]{1,29}$/D', $old['code'])) {
                $errors['code'] = 'Kode 2–30 karakter: huruf besar, angka, atau tanda hubung.';
            } else {
                $stmt = $pdo->prepare('SELECT 1 FROM companies WHERE code = ?');
                $stmt->execute([$old['code']]);
                if ($stmt->fetchColumn()) {
                    $errors['code'] = 'Kode perusahaan sudah dipakai.';
                }
            }
            if ($old['name'] === '' || mb_strlen($old['name']) > 160) {
                $errors['name'] = 'Nama perusahaan wajib diisi, maksimal 160 karakter.';
            }
            if (!$errors) {
                $companyId = Platform::createCompany($old['code'], $old['name'], (int) $user['id']);
                Audit::log('platform.company_created', $companyId, (int) $user['id'], 'company', (string) $companyId, ['code' => $old['code']]);
                flash('success', "Perusahaan {$old['name']} berhasil ditambahkan. Lanjutkan dengan membuat Admin Head Office.");
                redirect('/app/platform/admins?company=' . $companyId . '#tambah');
            }
        }

        if ($action === 'toggle') {
            $id = (int) input('id');
            $stmt = $pdo->prepare('SELECT id, name, is_active FROM companies WHERE id = ?');
            $stmt->execute([$id]);
            if ($company = $stmt->fetch()) {
                $active = $company['is_active'] ? 0 : 1;
                $pdo->prepare('UPDATE companies SET is_active = ?, updated_at = ? WHERE id = ?')->execute([$active, now(), $id]);
                Audit::log($active ? 'platform.company_activated' : 'platform.company_deactivated', $id, (int) $user['id'], 'company', (string) $id);
                flash('success', $active
                    ? "Perusahaan {$company['name']} diaktifkan kembali."
                    : "Perusahaan {$company['name']} dinonaktifkan. Semua penggunanya tidak dapat login.");
            }
            redirect('/app/platform/companies');
        }
    }

    $companies = $pdo->query('SELECT c.id, c.code, c.name, c.is_active, c.created_at,
            (SELECT COUNT(*) FROM branches b WHERE b.company_id = c.id) AS branches,
            COUNT(u.id) AS admins, COALESCE(SUM(u.is_active), 0) AS active_admins
        FROM companies c
        LEFT JOIN users u ON u.company_id = c.id
        GROUP BY c.id, c.code, c.name, c.is_active, c.created_at
        ORDER BY c.created_at DESC')->fetchAll();

    $appPage('platform-companies', 'Perusahaan Klien', compact('user', 'module', 'companies', 'errors', 'old'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Admin Head Office
if ($path === '/app/platform/admins') {
    $module = Modules::find('platform', 'admins');
    $errors = [];
    $old = ['must_change' => '1', 'company_id' => (string) ($_GET['company'] ?? '')];

    $findAdmin = function (int $id) use ($pdo): array|false {
        $stmt = $pdo->prepare('SELECT u.id, u.company_id, u.name, u.username, u.email, u.is_active FROM users u
            JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE u.id = ? AND r.code = \'ho_admin\' AND u.company_id IS NOT NULL');
        $stmt->execute([$id]);
        return $stmt->fetch();
    };

    if ($method === 'POST') {
        $action = input('action');

        if ($action === 'create') {
            $old = [
                'company_id' => input('company_id'),
                'name' => input('name'),
                'username' => mb_strtolower(input('username')),
                'email' => mb_strtolower(input('email')),
                'password' => (string) ($_POST['password'] ?? ''),
                'must_change' => ($_POST['must_change'] ?? '') === '1' ? '1' : '',
            ];
            $old['password_confirmation'] = $old['password'];

            $stmt = $pdo->prepare('SELECT id, name FROM companies WHERE id = ? AND is_active = 1');
            $stmt->execute([(int) $old['company_id']]);
            $company = $stmt->fetch();
            if (!$company) {
                $errors['company_id'] = 'Pilih perusahaan yang aktif.';
            }
            $errors += Platform::validateUser($old);

            if (!$errors) {
                $newId = Platform::createHoAdmin((int) $company['id'], $old['name'], $old['username'], $old['email'],
                    $old['password'], $old['must_change'] === '1', (int) $user['id']);
                Audit::log('platform.ho_admin_created', (int) $company['id'], (int) $user['id'], 'user', (string) $newId, ['username' => $old['username']]);
                flash('success', "Admin HO {$old['name']} ({$old['username']}) berhasil dibuat untuk {$company['name']}. Sampaikan password awal melalui jalur yang aman."
                    . ($old['must_change'] === '1' ? ' Pengguna wajib menggantinya saat login pertama.' : ''));
                redirect('/app/platform/admins');
            }
        }

        if ($action === 'toggle' && ($admin = $findAdmin((int) input('id')))) {
            $active = $admin['is_active'] ? 0 : 1;
            // Menaikkan session_version membuat sesi yang sedang berjalan langsung berakhir.
            $pdo->prepare('UPDATE users SET is_active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?')
                ->execute([$active, now(), $admin['id']]);
            Audit::log($active ? 'platform.user_activated' : 'platform.user_deactivated', (int) $admin['company_id'], (int) $user['id'], 'user', (string) $admin['id']);
            flash('success', $active ? "Akun {$admin['username']} diaktifkan kembali." : "Akun {$admin['username']} dinonaktifkan dan sesinya diakhiri.");
            redirect('/app/platform/admins');
        }

        if ($action === 'reset' && ($admin = $findAdmin((int) input('id')))) {
            if (!$admin['is_active']) {
                flash('error', "Akun {$admin['username']} sedang nonaktif. Aktifkan dulu sebelum mengirim link reset.");
            } else {
                $sent = PasswordReset::send($admin);
                Audit::log('platform.password_reset_sent', (int) $admin['company_id'], (int) $user['id'], 'user', (string) $admin['id'], ['email_sent' => $sent]);
                flash($sent ? 'success' : 'error', $sent
                    ? "Link reset password dikirim ke {$admin['email']}. Link berlaku 60 menit."
                    : 'Email gagal dikirim. Periksa pengaturan email di config.php.');
            }
            redirect('/app/platform/admins');
        }
    }

    $companies = $pdo->query('SELECT id, code, name, is_active FROM companies ORDER BY name')->fetchAll();
    $filter = (int) ($_GET['company'] ?? 0);
    $sql = 'SELECT u.id, u.name, u.username, u.email, u.is_active, u.must_change_password, u.last_login_at, u.created_at,
            c.name AS company_name, c.code AS company_code, c.is_active AS company_active
        FROM users u
        JOIN companies c ON c.id = u.company_id
        JOIN user_roles ur ON ur.user_id = u.id
        JOIN roles r ON r.id = ur.role_id AND r.code = \'ho_admin\'';
    $params = [];
    if ($filter > 0) {
        $sql .= ' WHERE c.id = ?';
        $params[] = $filter;
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY u.created_at DESC');
    $stmt->execute($params);
    $admins = $stmt->fetchAll();

    $appPage('platform-admins', 'Admin Head Office', compact('user', 'module', 'companies', 'admins', 'errors', 'old', 'filter'), $errors ? 422 : 200);
}

// ---------------------------------------------------------------- Cabang semua perusahaan (hanya lihat)
if ($path === '/app/platform/branches') {
    $module = Modules::find('platform', 'branches');
    $companies = $pdo->query('SELECT id, code, name FROM companies ORDER BY name')->fetchAll();
    $filter = ['company' => (int) ($_GET['company'] ?? 0), 'status' => (string) ($_GET['status'] ?? '')];

    $where = [];
    $params = [];
    if ($filter['company'] > 0) {
        $where[] = 'b.company_id = ?';
        $params[] = $filter['company'];
    }
    if ($filter['status'] === 'active' || $filter['status'] === 'inactive') {
        $where[] = 'b.is_active = ?';
        $params[] = $filter['status'] === 'active' ? 1 : 0;
    }
    $stmt = $pdo->prepare('SELECT b.id, b.code, b.name, b.type, b.region, b.is_active, b.created_at,
            c.name AS company_name, c.code AS company_code, c.is_active AS company_active,
            COUNT(u.id) AS admins, COALESCE(SUM(u.is_active), 0) AS active_admins
        FROM branches b
        JOIN companies c ON c.id = b.company_id
        LEFT JOIN user_branches ub ON ub.branch_id = b.id
        LEFT JOIN users u ON u.id = ub.user_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . '
        GROUP BY b.id ORDER BY c.name, b.name');
    $stmt->execute($params);
    $branches = $stmt->fetchAll();

    $appPage('platform-branches', 'Cabang', compact('user', 'module', 'companies', 'branches', 'filter'));
}

// ---------------------------------------------------------------- Semua pengguna
if ($path === '/app/platform/users') {
    $module = Modules::find('platform', 'users');

    if ($method === 'POST') {
        // Hanya akun perusahaan klien; akun vendor tidak dapat diubah dari sini.
        $stmt = $pdo->prepare('SELECT id, company_id, name, username, email, is_active FROM users WHERE id = ? AND company_id IS NOT NULL');
        $stmt->execute([(int) input('id')]);
        $target = $stmt->fetch();
        $action = input('action');
        if ($target && $action === 'toggle') {
            $active = $target['is_active'] ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_active = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?')
                ->execute([$active, now(), $target['id']]);
            Audit::log($active ? 'platform.user_activated' : 'platform.user_deactivated', (int) $target['company_id'], (int) $user['id'], 'user', (string) $target['id']);
            flash('success', $active ? "Akun {$target['username']} diaktifkan kembali." : "Akun {$target['username']} dinonaktifkan dan sesinya diakhiri.");
        } elseif ($target && $action === 'reset') {
            if (!$target['is_active']) {
                flash('error', "Akun {$target['username']} sedang nonaktif. Aktifkan dulu sebelum mengirim link reset.");
            } else {
                $sent = PasswordReset::send($target);
                Audit::log('platform.password_reset_sent', (int) $target['company_id'], (int) $user['id'], 'user', (string) $target['id'], ['email_sent' => $sent]);
                flash($sent ? 'success' : 'error', $sent ? "Link reset password dikirim ke {$target['email']}." : 'Email gagal dikirim. Periksa pengaturan email di config.php.');
            }
        }
        $qs = (string) parse_url(input('back'), PHP_URL_QUERY);
        redirect('/app/platform/users' . ($qs !== '' ? '?' . $qs : ''));
    }

    $companies = $pdo->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
    $roleOptions = ['super_admin' => 'Super Admin'] + array_map(fn ($r) => $r[0], Company::systemRoles());
    $filter = [
        'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
        'company' => (string) ($_GET['company'] ?? ''),
        'role' => (string) ($_GET['role'] ?? ''),
        'status' => (string) ($_GET['status'] ?? ''),
    ];
    $where = [];
    $params = [];
    if ($filter['q'] !== '') {
        $where[] = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $like, $like);
    }
    if ($filter['company'] === 'vendor') {
        $where[] = 'u.company_id IS NULL';
    } elseif ((int) $filter['company'] > 0) {
        $where[] = 'u.company_id = ?';
        $params[] = (int) $filter['company'];
    }
    if (isset($roleOptions[$filter['role']])) {
        $where[] = 'EXISTS (SELECT 1 FROM user_roles ur2 JOIN roles r2 ON r2.id = ur2.role_id WHERE ur2.user_id = u.id AND r2.code = ?)';
        $params[] = $filter['role'];
    }
    if ($filter['status'] === 'active' || $filter['status'] === 'inactive') {
        $where[] = 'u.is_active = ?';
        $params[] = $filter['status'] === 'active' ? 1 : 0;
    }
    $stmt = $pdo->prepare('SELECT u.id, u.company_id, u.name, u.username, u.email, u.is_active, u.must_change_password, u.last_login_at,
            c.name AS company_name, c.is_active AS company_active,
            (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR \', \') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_names,
            (SELECT GROUP_CONCAT(b.name ORDER BY b.name SEPARATOR \', \') FROM user_branches ub JOIN branches b ON b.id = ub.branch_id WHERE ub.user_id = u.id) AS branch_names
        FROM users u LEFT JOIN companies c ON c.id = u.company_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . '
        ORDER BY u.company_id IS NOT NULL, c.name, u.name LIMIT 500');
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    $appPage('platform-users', 'Semua Pengguna', compact('user', 'module', 'companies', 'roleOptions', 'users', 'filter'));
}

// ---------------------------------------------------------------- Audit log (akun & administrasi saja)
if ($path === '/app/platform/audit') {
    $module = Modules::find('platform', 'audit');
    $companies = $pdo->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
    $filter = [
        'company' => (string) ($_GET['company'] ?? ''),
        'category' => (string) ($_GET['category'] ?? ''),
        'from' => (string) ($_GET['from'] ?? ''),
        'to' => (string) ($_GET['to'] ?? ''),
        'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80),
    ];
    $pageNo = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 50;

    // Hanya kategori administratif. Aktivitas bisnis (penjualan, stok, dll.) tidak ditampilkan ke vendor.
    $where = ["(a.action LIKE 'auth.%' OR a.action LIKE 'platform.%' OR a.action LIKE 'company.%')"];
    $params = [];
    if (isset(Audit::CATEGORIES[$filter['category']])) {
        $where[] = 'a.action LIKE ?';
        $params[] = $filter['category'] . '.%';
    }
    if ($filter['company'] === 'vendor') {
        $where[] = 'a.company_id IS NULL';
    } elseif ((int) $filter['company'] > 0) {
        $where[] = 'a.company_id = ?';
        $params[] = (int) $filter['company'];
    }
    foreach (['from' => '>=', 'to' => '<'] as $key => $op) {
        $d = DateTime::createFromFormat('!Y-m-d', $filter[$key]);
        if ($d && $d->format('Y-m-d') === $filter[$key]) {
            if ($key === 'to') {
                $d->modify('+1 day');
            }
            $where[] = "a.created_at $op ?";
            $params[] = $d->format('Y-m-d H:i:s');
        } else {
            $filter[$key] = '';
        }
    }
    if ($filter['q'] !== '') {
        $where[] = '(actor.name LIKE ? OR actor.username LIKE ?)';
        $like = '%' . addcslashes($filter['q'], '%_\\') . '%';
        array_push($params, $like, $like);
    }
    $from = ' FROM audit_logs a
        LEFT JOIN users actor ON actor.id = a.user_id
        LEFT JOIN companies c ON c.id = a.company_id
        LEFT JOIN users tu ON a.entity_type = \'user\' AND tu.id = a.entity_id
        LEFT JOIN companies tc ON a.entity_type = \'company\' AND tc.id = a.entity_id
        LEFT JOIN branches tb ON a.entity_type = \'branch\' AND tb.id = a.entity_id
        WHERE ' . implode(' AND ', $where);

    $stmt = $pdo->prepare('SELECT COUNT(*)' . $from);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $pageNo = min($pageNo, $pages);

    $stmt = $pdo->prepare('SELECT a.id, a.action, a.entity_type, a.created_at, a.meta, a.user_agent,
            actor.name AS actor_name, actor.username AS actor_username, c.name AS company_name,
            COALESCE(tu.username, tc.name, tb.name) AS target_name' . $from . '
        ORDER BY a.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($pageNo - 1) * $perPage));
    $stmt->execute($params);
    $logs = $stmt->fetchAll();

    $appPage('platform-audit', 'Audit Log', compact('user', 'module', 'companies', 'logs', 'filter', 'pageNo', 'pages', 'total'));
}

// ---------------------------------------------------------------- System Health (server, backup, cron)
if ($path === '/app/platform/health') {
    $module = Modules::find('platform', 'health');
    if ($method === 'POST' && input('action') === 'backup') {
        $start = microtime(true);
        try {
            $b = System::backup((int) config('backup.keep', 14));
            System::record('backup', 'ok', basename($b['file']) . ' · ' . number_format($b['bytes'] / 1048576, 1) . " MB · {$b['tables']} tabel · {$b['rows']} baris", $start);
            Audit::log('platform.backup_created', null, (int) $user['id'], 'backup', basename($b['file']));
            flash('success', 'Backup dibuat: ' . basename($b['file']) . ' (' . number_format($b['bytes'] / 1048576, 2, ',', '.') . ' MB).');
        } catch (Throwable $ex) {
            System::record('backup', 'error', $ex->getMessage(), $start);
            flash('error', 'Backup gagal: ' . $ex->getMessage());
        }
        redirect('/app/platform/health');
    }
    if ($method === 'POST' && input('action') === 'offsite') {
        try {
            $latest = System::backups()[0] ?? throw new RuntimeException('Belum ada backup untuk dikirim.');
            $o = System::offsite(System::backupDir() . '/' . $latest['name']);
            Audit::log('platform.backup_offsite', null, (int) $user['id'], 'backup', $latest['name'], ['key' => $o['key']]);
            flash('success', "Backup dikirim ke offsite: {$o['key']}" . ($o['encrypted'] ? ' (terenkripsi).' : '.'));
        } catch (Throwable $ex) {
            flash('error', 'Backup offsite gagal: ' . $ex->getMessage());
        }
        redirect('/app/platform/health');
    }
    if ($method === 'POST' && input('action') === 'restore_check') {
        try {
            $r = System::weeklyRestoreCheck(true);
            Audit::log('platform.restore_checked', null, (int) $user['id'], 'backup', $r['file'], ['ok' => $r['ok'], 'rows' => $r['rows']]);
            flash($r['ok'] ? 'success' : 'error', $r['ok'] ? "Uji pulih {$r['file']}: {$r['tables']} tabel, " . number_format($r['rows'], 0, ',', '.') . ' baris cocok.' : 'Uji pulih gagal: ' . implode('; ', array_slice($r['mismatch'], 0, 3)));
        } catch (Throwable $ex) {
            flash('error', 'Uji pulih gagal: ' . $ex->getMessage());
        }
        redirect('/app/platform/health');
    }
    if ($method === 'POST' && input('action') === 'rotate_log') {
        $name = System::rotateLog();
        Audit::log('platform.log_rotated', null, (int) $user['id'], 'log', $name);
        flash('success', $name ? "Log diputar: $name. Log baru dimulai." : 'Log masih kosong.');
        redirect('/app/platform/health#log');
    }
    if (isset($_GET['log'])) {
        $file = System::logFile();
        if (!is_file($file)) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => $module], 404);
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="php-error-' . date('Ymd') . '.log"');
        readfile($file);
        exit;
    }
    if (isset($_GET['archive'])) {
        $name = basename((string) $_GET['archive']);
        $file = System::archiveDir() . '/' . $name;
        if (!preg_match('/^[A-Za-z0-9_.-]+\.csv\.gz$/D', $name) || !is_file($file)) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => $module], 404);
        }
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        readfile($file);
        exit;
    }
    // Unduh backup: hanya Super Admin, nama file divalidasi agar tidak keluar dari folder backup.
    if (isset($_GET['download'])) {
        $name = basename((string) $_GET['download']);
        $file = System::backupDir() . '/' . $name;
        if (!preg_match('/^[A-Za-z0-9_.-]+\.sql\.gz$/D', $name) || !is_file($file)) {
            $appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => $module], 404);
        }
        Audit::log('platform.backup_downloaded', null, (int) $user['id'], 'backup', $name);
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
    $checks = System::health();
    $backups = System::backups();
    $log = System::logTail(50);
    $archives = System::archives();
    $appPage('platform-health', 'System Health', compact('user', 'module', 'checks', 'backups', 'log', 'archives'));
}

$appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => null], 404);
