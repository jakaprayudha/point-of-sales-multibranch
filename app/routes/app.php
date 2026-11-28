<?php
declare(strict_types=1);

/** @var string $path */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

start_session();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
// Bahasa halaman login/lupa password untuk tamu (?lang=en), disimpan di cookie.
if (isset($_GET['lang'], Lang::LANGS[(string) $_GET['lang']]) && !Auth::check()) {
    setcookie('lang', (string) $_GET['lang'], ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => is_https(), 'httponly' => true]);
    $_COOKIE['lang'] = (string) $_GET['lang'];
}

$authPage = function (string $view, string $title, array $data = [], int $status = 200): never {
    render("auth/$view", ['title' => "$title — Joinner POS", 'path' => '', 'noindex' => true], $data, $status, 'auth/layout');
    exit;
};
$appPage = function (string $view, string $title, array $data = [], int $status = 200) use ($path): never {
    render("app/$view", ['title' => "$title — Joinner POS", 'path' => $path], $data, $status, 'app/layout');
    exit;
};
$guestOnly = function (): void {
    if (Auth::check()) {
        redirect('/app/dashboard');
    }
};
$requireAuth = function () use ($path): array {
    $user = Auth::user();
    if ($user === null) {
        $_SESSION['intended'] = $path;
        redirect('/app/login');
    }
    if ($user['must_change_password'] && $path !== '/app/account/password') {
        redirect('/app/account/password');
    }
    // Kebijakan perusahaan: pengguna kantor pusat wajib login 2 langkah.
    // Login dengan passkey (verifikasi pengguna di perangkat) juga memenuhi kebijakan ini.
    if ($user['scope'] === 'company' && $user['company_id'] !== null && !in_array($path, ['/app/account/security', '/app/account/passkeys', '/app/account/passkeys/options'], true)
        && Settings::get((int) $user['company_id'], 'require_2fa') === '1' && !Totp::enabled((int) $user['id']) && empty($_SESSION['passkey'])) {
        flash('info', 'Perusahaan mewajibkan login 2 langkah untuk pengguna kantor pusat. Aktifkan dulu untuk melanjutkan.');
        redirect('/app/account/security');
    }
    return $user;
};
$usersExist = fn (): bool => (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;

// Semua form wajib membawa token CSRF yang valid.
if ($method === 'POST' && !csrf_valid()) {
    if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        json_response(['error' => 'Sesi sudah berakhir. Muat ulang halaman.'], 419);
    }
    flash('error', 'Sesi form sudah berakhir. Silakan coba lagi.');
    redirect($path);
}

// ---- Passkey (WebAuthn): login tanpa password dan pengelolaan passkey akun.
if ($path === '/app/login/passkey/options' || $path === '/app/login/passkey') {
    if (Auth::check()) {
        json_response(['ok' => true, 'redirect' => '/app/dashboard']);
    }
    if ($path === '/app/login/passkey/options') {
        json_response(Passkey::loginOptions());
    }
    if ($method !== 'POST') {
        json_response(['error' => 'Metode tidak didukung.'], 405);
    }
    if (RateLimit::tooMany('passkey', ip_hash(), 20, 900)) {
        json_response(['error' => 'Terlalu banyak percobaan. Coba lagi nanti.'], 429);
    }
    try {
        $pkUser = Passkey::verifyLogin(json_input());
    } catch (PosError $ex) {
        RateLimit::hit('passkey', ip_hash());
        json_response(['error' => $ex->getMessage()], 422);
    }
    if (!Sessions::ipAllowed($pkUser['company_id'] !== null ? (int) $pkUser['company_id'] : null, Auth::profile($pkUser['id'])['scope'] ?? 'branch')) {
        json_response(['error' => 'Akun kantor pusat hanya dapat login dari jaringan yang diizinkan perusahaan.'], 403);
    }
    Auth::login($pkUser);
    $_SESSION['passkey'] = true;
    Audit::log('auth.login', $pkUser['company_id'], $pkUser['id'], null, null, ['passkey' => true]);
    $intended = $_SESSION['intended'] ?? '/app/dashboard';
    unset($_SESSION['intended']);
    json_response(['ok' => true, 'redirect' => is_string($intended) && preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#', $intended) ? $intended : '/app/dashboard']);
}
if ($path === '/app/account/passkeys/options' || $path === '/app/account/passkeys') {
    $user = $requireAuth();
    if ($path === '/app/account/passkeys/options') {
        json_response(Passkey::registerOptions($user));
    }
    if ($method === 'POST' && input('action') === 'delete') {
        Passkey::remove((int) $user['id'], (int) input('id'));
        Audit::log('auth.passkey_removed', $user['company_id'], (int) $user['id'], 'user', (string) $user['id']);
        flash('success', 'Passkey dihapus.');
        redirect('/app/account/security#passkey');
    }
    if ($method === 'POST') {
        try {
            $id = Passkey::register($user, json_input());
            Audit::log('auth.passkey_added', $user['company_id'], (int) $user['id'], 'user', (string) $user['id'], ['passkey' => $id]);
            flash('success', 'Passkey ditambahkan. Berikutnya Anda bisa login tanpa password.');
            json_response(['ok' => true]);
        } catch (PosError $ex) {
            json_response(['error' => $ex->getMessage()], 422);
        }
    }
    redirect('/app/account/security#passkey');
}

switch ($path) {
    case '/app':
        redirect(Auth::check() ? '/app/dashboard' : '/app/login');

    // ---------------------------------------------------------------- Register Super Admin
    case '/app/register':
        $guestOnly();
        if ($usersExist()) {
            $authPage('closed', 'Pendaftaran Ditutup');
        }
        $setupKey = (string) config('setup_key', '');
        $old = [];
        $errors = [];

        if ($method === 'POST') {
            $old = [
                'name' => input('name'),
                'username' => mb_strtolower(input('username')),
                'email' => mb_strtolower(input('email')),
                'password' => (string) ($_POST['password'] ?? ''),
                'password_confirmation' => (string) ($_POST['password_confirmation'] ?? ''),
            ];

            if (RateLimit::tooMany('register', ip_hash(), 10, 3600)) {
                flash('error', 'Terlalu banyak percobaan. Silakan coba lagi dalam satu jam.');
                redirect('/app/register');
            }
            if ($setupKey === '' || !hash_equals($setupKey, input('setup_key'))) {
                RateLimit::hit('register', ip_hash());
                $errors['setup_key'] = 'Kode setup tidak sesuai.';
            }
            $errors += Platform::validateUser($old);

            if (!$errors) {
                $pdo = db();
                // Kunci agar dua pendaftaran bersamaan tidak sama-sama menjadi Super Admin.
                $pdo->query("SELECT GET_LOCK('joinner_register', 10)");
                try {
                    if ($usersExist()) {
                        $authPage('closed', 'Pendaftaran Ditutup');
                    }
                    $userId = Platform::createSuperAdmin($old['name'], $old['username'], $old['email'], $old['password']);
                } finally {
                    $pdo->query("SELECT RELEASE_LOCK('joinner_register')");
                }

                Audit::log('auth.register_super_admin', null, $userId, 'user', (string) $userId);
                Auth::login(['id' => $userId, 'session_version' => 1]);
                flash('success', 'Akun Super Admin berhasil dibuat. Selamat datang di Joinner POS.');
                redirect('/app/dashboard');
            }
        }
        $authPage('register', 'Daftar Super Admin', ['old' => $old, 'errors' => $errors, 'setupReady' => $setupKey !== ''], $errors ? 422 : 200);

    // ---------------------------------------------------------------- Login
    case '/app/login':
        $guestOnly();
        $old = [];
        $error = null;
        if ($method === 'POST') {
            $login = mb_strtolower(input('login'));
            $password = (string) ($_POST['password'] ?? '');
            $old['login'] = $login;
            $key = $login . '|' . ip_hash();

            if (RateLimit::tooMany('login', $key, 5, 900) || RateLimit::tooMany('login_ip', ip_hash(), 30, 900)) {
                $error = 'Terlalu banyak percobaan login. Silakan coba lagi dalam 15 menit.';
            } elseif (($user = Auth::attempt($login, $password)) && !Sessions::ipAllowed($user['company_id'] !== null ? (int) $user['company_id'] : null, Auth::profile((int) $user['id'])['scope'] ?? 'branch')) {
                Audit::log('auth.login_ip_blocked', $user['company_id'], (int) $user['id'], 'user', (string) $user['id'], ['ip' => Sessions::mask((string) ($_SERVER['REMOTE_ADDR'] ?? ''))]);
                $error = 'Akun kantor pusat hanya dapat login dari jaringan yang diizinkan perusahaan.';
            } elseif ($user) {
                RateLimit::clear('login', $key);
                // Bahasa yang dipilih di halaman login menjadi bahasa akun.
                if (isset($_COOKIE['lang'], Lang::LANGS[(string) $_COOKIE['lang']])) {
                    db()->prepare('UPDATE users SET locale = ? WHERE id = ?')->execute([(string) $_COOKIE['lang'], (int) $user['id']]);
                }
                // Login 2 langkah: password benar, lanjut minta kode authenticator.
                if (Totp::enabled((int) $user['id'])) {
                    session_regenerate_id(true);
                    $_SESSION['2fa'] = ['uid' => (int) $user['id'], 'at' => time()];
                    redirect('/app/login/2fa');
                }
                Auth::login($user);
                Audit::log('auth.login', $user['company_id'], (int) $user['id']);
                $intended = $_SESSION['intended'] ?? '/app/dashboard';
                unset($_SESSION['intended']);
                // Hanya izinkan redirect ke halaman di dalam aplikasi.
                redirect(is_string($intended) && preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#', $intended) ? $intended : '/app/dashboard');
            } else {
                RateLimit::hit('login', $key);
                RateLimit::hit('login_ip', ip_hash());
                $error = 'Username/email atau password salah.';
            }
        }
        $authPage('login', 'Login', ['old' => $old, 'error' => $error, 'canRegister' => !$usersExist()], $error ? 422 : 200);

    case '/app/login/2fa':
        $guestOnly();
        $pending = $_SESSION['2fa'] ?? null;
        if (!is_array($pending) || time() - (int) $pending['at'] > 300) {
            unset($_SESSION['2fa']);
            flash('info', 'Waktu verifikasi habis. Silakan login kembali.');
            redirect('/app/login');
        }
        $error = null;
        if ($method === 'POST') {
            $uid = (int) $pending['uid'];
            if (RateLimit::tooMany('2fa', (string) $uid, 5, 900)) {
                $error = 'Terlalu banyak percobaan kode. Silakan coba lagi dalam 15 menit.';
            } elseif (Totp::check($uid, input('code'))) {
                RateLimit::clear('2fa', (string) $uid);
                unset($_SESSION['2fa']);
                $stmt = db()->prepare('SELECT id, company_id, session_version FROM users WHERE id = ? AND is_active = 1');
                $stmt->execute([$uid]);
                $user = $stmt->fetch() ?: redirect('/app/login');
                Auth::login($user);
                Audit::log('auth.login', $user['company_id'], $uid, null, null, ['2fa' => true]);
                $intended = $_SESSION['intended'] ?? '/app/dashboard';
                unset($_SESSION['intended']);
                redirect(is_string($intended) && preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#', $intended) ? $intended : '/app/dashboard');
            } else {
                RateLimit::hit('2fa', (string) $uid);
                $error = 'Kode tidak cocok. Gunakan kode 6 digit terbaru dari aplikasi authenticator, atau kode cadangan.';
            }
        }
        $authPage('two-factor', 'Verifikasi 2 Langkah', ['error' => $error], $error ? 422 : 200);

    // ---------------------------------------------------------------- Keamanan akun (2FA)
    case '/app/account/security':
        $user = $requireAuth();
        $uid = (int) $user['id'];
        $enabled = Totp::enabled($uid);
        $codes = null;
        $error = null;
        if ($method === 'POST') {
            $action = input('action');
            if ($action === 'start' && !$enabled) {
                $_SESSION['totp_setup'] = Totp::newSecret();
            } elseif ($action === 'confirm' && !$enabled && isset($_SESSION['totp_setup'])) {
                if (Totp::verify($_SESSION['totp_setup'], input('code'))) {
                    [$codes, $hashes] = Totp::recoveryCodes();
                    db()->prepare('UPDATE users SET totp_secret = ?, totp_enabled_at = ?, totp_recovery = ?, updated_at = ? WHERE id = ?')
                        ->execute([Totp::encrypt($_SESSION['totp_setup']), now(), json_encode($hashes), now(), $uid]);
                    unset($_SESSION['totp_setup']);
                    Audit::log('auth.2fa_enabled', $user['company_id'], $uid, 'user', (string) $uid);
                    $enabled = true;
                } else {
                    $error = 'Kode tidak cocok. Pastikan jam ponsel benar, lalu masukkan kode terbaru.';
                }
            } elseif (in_array($action, ['disable', 'recovery'], true) && $enabled) {
                $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
                $stmt->execute([$uid]);
                if (RateLimit::tooMany('2fa', (string) $uid, 5, 900)) {
                    $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
                } elseif (!password_verify((string) ($_POST['password'] ?? ''), (string) $stmt->fetchColumn()) || !Totp::check($uid, input('code'))) {
                    RateLimit::hit('2fa', (string) $uid);
                    $error = 'Password atau kode salah.';
                } elseif ($action === 'disable') {
                    if ($user['scope'] === 'company' && $user['company_id'] !== null && Settings::get((int) $user['company_id'], 'require_2fa') === '1') {
                        $error = 'Perusahaan mewajibkan login 2 langkah untuk pengguna kantor pusat.';
                    } else {
                        db()->prepare('UPDATE users SET totp_secret = NULL, totp_enabled_at = NULL, totp_recovery = NULL, updated_at = ? WHERE id = ?')->execute([now(), $uid]);
                        Audit::log('auth.2fa_disabled', $user['company_id'], $uid, 'user', (string) $uid);
                        flash('success', 'Login 2 langkah dinonaktifkan.');
                        redirect('/app/account/security');
                    }
                } else {
                    [$codes, $hashes] = Totp::recoveryCodes();
                    db()->prepare('UPDATE users SET totp_recovery = ? WHERE id = ?')->execute([json_encode($hashes), $uid]);
                    Audit::log('auth.2fa_recovery_regenerated', $user['company_id'], $uid, 'user', (string) $uid);
                }
            }
        }
        $secret = $_SESSION['totp_setup'] ?? null;
        $stmt = db()->prepare('SELECT totp_enabled_at, totp_recovery FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $info = $stmt->fetch();
        $appPage('account-security', 'Keamanan Akun', [
            'user' => $user, 'module' => ['groupLabel' => 'Akun', 'label' => 'Keamanan Akun'], 'enabled' => $enabled, 'secret' => $secret,
            'uri' => $secret ? Totp::uri($secret, (string) $user['email']) : null, 'codes' => $codes, 'error' => $error,
            'enabledAt' => $info['totp_enabled_at'], 'recoveryLeft' => count(json_decode((string) $info['totp_recovery'], true) ?: []),
        ], $error ? 422 : 200);

    case '/app/logout':
        if ($method !== 'POST') {
            redirect('/app/dashboard');
        }
        if ($user = Auth::user()) {
            Audit::log('auth.logout', $user['company_id'], (int) $user['id']);
        }
        Auth::logout();
        flash('success', 'Anda telah logout.');
        redirect('/app/login');

    // ---------------------------------------------------------------- Lupa & reset password
    case '/app/forgot-password':
        $guestOnly();
        $old = [];
        $error = null;
        if ($method === 'POST') {
            $email = mb_strtolower(input('email'));
            $old['email'] = $email;
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Masukkan alamat email yang valid.';
            } elseif (RateLimit::tooMany('forgot', $email, 3, 3600) || RateLimit::tooMany('forgot_ip', ip_hash(), 10, 3600)) {
                $error = 'Terlalu banyak permintaan. Silakan coba lagi dalam satu jam.';
            } else {
                RateLimit::hit('forgot', $email);
                RateLimit::hit('forgot_ip', ip_hash());

                $stmt = db()->prepare('SELECT id, company_id, name, email FROM users WHERE email = ? AND is_active = 1');
                $stmt->execute([$email]);
                if ($user = $stmt->fetch()) {
                    $sent = PasswordReset::send($user);
                    Audit::log('auth.password_reset_requested', $user['company_id'], (int) $user['id'], 'user', (string) $user['id'], ['email_sent' => $sent]);
                }
                // Pesan sama untuk email terdaftar maupun tidak, agar daftar akun tidak bocor.
                flash('success', 'Jika email tersebut terdaftar, link reset password sudah kami kirim. Periksa kotak masuk dan folder spam Anda.');
                redirect('/app/forgot-password');
            }
        }
        $authPage('forgot', 'Lupa Password', ['old' => $old, 'error' => $error], $error ? 422 : 200);

    case '/app/reset-password':
        $guestOnly();
        header('Referrer-Policy: no-referrer');
        // Token dipindahkan ke sesi agar tidak tertinggal di URL dan riwayat browser.
        if ($method === 'GET' && isset($_GET['token']) && is_string($_GET['token'])) {
            $_SESSION['reset_token'] = $_GET['token'];
            redirect('/app/reset-password');
        }
        $token = (string) ($_SESSION['reset_token'] ?? '');
        $stmt = db()->prepare('SELECT pr.id, pr.user_id, u.email, u.company_id FROM password_resets pr
            JOIN users u ON u.id = pr.user_id
            WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ? AND u.is_active = 1');
        $stmt->execute([hash('sha256', $token), now()]);
        $reset = $token !== '' ? $stmt->fetch() : false;
        if (!$reset) {
            unset($_SESSION['reset_token']);
            $authPage('reset-invalid', 'Link Tidak Berlaku', [], 410);
        }

        $error = null;
        if ($method === 'POST') {
            $password = (string) ($_POST['password'] ?? '');
            $error = Auth::passwordError($password, (string) ($_POST['password_confirmation'] ?? ''), $reset['email']);
            if ($error === null) {
                $pdo = db();
                $pdo->beginTransaction();
                // Tandai token terpakai lebih dulu; jika sudah dipakai request lain, batalkan.
                $used = $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ? AND used_at IS NULL');
                $used->execute([now(), $reset['id']]);
                if ($used->rowCount() !== 1) {
                    $pdo->rollBack();
                    unset($_SESSION['reset_token']);
                    $authPage('reset-invalid', 'Link Tidak Berlaku', [], 410);
                }
                // Naikkan session_version agar semua sesi lama otomatis logout.
                $pdo->prepare('UPDATE users SET password_hash = ?, password_changed_at = ?, must_change_password = 0, session_version = session_version + 1, updated_at = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), now(), now(), $reset['user_id']]);
                $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')->execute([$reset['user_id'], $reset['id']]);
                $pdo->commit();

                unset($_SESSION['reset_token']);
                Audit::log('auth.password_reset', $reset['company_id'], (int) $reset['user_id'], 'user', (string) $reset['user_id']);
                flash('success', 'Password berhasil diubah. Silakan login dengan password baru.');
                redirect('/app/login');
            }
        }
        $authPage('reset', 'Buat Password Baru', ['email' => $reset['email'], 'error' => $error], $error ? 422 : 200);

    // ---------------------------------------------------------------- Akun
    case '/app/account/password':
        $user = $requireAuth();
        $errors = [];
        if ($method === 'POST') {
            $current = (string) ($_POST['current_password'] ?? '');
            $password = (string) ($_POST['password'] ?? '');
            $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([$user['id']]);
            if (RateLimit::tooMany('change_password', (string) $user['id'], 5, 900)) {
                $errors['current_password'] = 'Terlalu banyak percobaan. Silakan coba lagi dalam 15 menit.';
            } elseif (!password_verify($current, (string) $stmt->fetchColumn())) {
                RateLimit::hit('change_password', (string) $user['id']);
                $errors['current_password'] = 'Password saat ini salah.';
            } elseif ($err = Auth::passwordError($password, (string) ($_POST['password_confirmation'] ?? ''), (string) $user['email'])) {
                $errors['password'] = $err;
            } elseif (hash_equals($current, $password)) {
                $errors['password'] = 'Password baru harus berbeda dari password saat ini.';
            }
            if (!$errors) {
                db()->prepare('UPDATE users SET password_hash = ?, must_change_password = 0, password_changed_at = ?,
                        session_version = session_version + 1, updated_at = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), now(), now(), $user['id']]);
                db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
                RateLimit::clear('change_password', (string) $user['id']);
                Audit::log('auth.password_changed', $user['company_id'], (int) $user['id'], 'user', (string) $user['id']);
                // Sesi lain berakhir; sesi ini diperbarui ke versi baru.
                $_SESSION['ver'] = (int) $user['session_version'] + 1;
                session_regenerate_id(true);
                flash('success', 'Password berhasil diubah.');
                redirect('/app/dashboard');
            }
        }
        $appPage('account-password', 'Ganti Password', [
            'user' => $user,
            'module' => ['groupLabel' => 'Akun', 'label' => 'Ganti Password'],
            'errors' => $errors,
            'forced' => (bool) $user['must_change_password'],
        ], $errors ? 422 : 200);

    // ---------------------------------------------------------------- Halaman aplikasi
    case '/app/dashboard':
        $user = $requireAuth();
        // Pengguna cabang langsung ke Dashboard Cabang.
        if ($user['scope'] === 'branch') {
            redirect('/app/overview/cabang');
        }
        $appPage('dashboard', 'Dashboard', ['user' => $user,
            'module' => Modules::find(Auth::isSuperAdmin() && $user['company_id'] === null ? 'platform' : 'overview', 'dashboard')]);
}

// Menu Platform (khusus Super Admin / vendor).
if (str_starts_with($path, '/app/platform/')) {
    $user = $requireAuth();
    if (!Auth::isSuperAdmin()) {
        $appPage('forbidden', 'Akses Ditolak', ['user' => $user, 'module' => null], 403);
    }
    require __DIR__ . '/platform.php';
}

// Cabang, Admin Cabang, pindah cabang, dan Dashboard Cabang.
require __DIR__ . '/company.php';

// Users & Roles dan System Settings.
require __DIR__ . '/admin.php';

// Menu Products: katalog, kategori, varian, barcode.
require __DIR__ . '/products.php';

// POS, shift kasir, pesanan, retur, dan riwayat penjualan.
require __DIR__ . '/pos.php';

// Inventory, Warehouse, dan Transfers.
require __DIR__ . '/stock.php';

// Purchasing, Customers, piutang/hutang, dan Pricing.
require __DIR__ . '/purchasing.php';

// Reports, Approval Settings, dan Audit Trail.
require __DIR__ . '/reports.php';
require __DIR__ . '/controls.php';

// Fase 6: forecast, rak, cycle count, wave picking, jurnal, integrasi.
require __DIR__ . '/enterprise.php';

// /app/{grup}/{item}
if (preg_match('#^/app/([a-z]+)/([a-z-]+)$#', $path, $m) && ($module = Modules::find($m[1], $m[2]))) {
    $user = $requireAuth();
    // Menu tersedia untuk peran ini, tetapi bukan di jenis lokasi yang sedang dipilih.
    if (Auth::hasPermission($module['permission']) && !Auth::locationAllows($module['permission'])) {
        $appPage('wrong-location', $module['label'], ['user' => $user, 'module' => $module], 403);
    }
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', ['user' => $user, 'module' => $module], 403);
    }
    $appPage('module', $module['label'], ['user' => $user, 'module' => $module]);
}

$user = $requireAuth();
$appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => null], 404);
