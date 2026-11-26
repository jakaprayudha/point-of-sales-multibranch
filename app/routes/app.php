<?php
declare(strict_types=1);

/** @var string $path */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

start_session();
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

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
    return $user;
};
$usersExist = fn (): bool => (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;

// Semua form wajib membawa token CSRF yang valid.
if ($method === 'POST' && !csrf_valid()) {
    flash('error', 'Sesi form sudah berakhir. Silakan coba lagi.');
    redirect($path);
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
            $old = ['company' => input('company'), 'name' => input('name'), 'email' => mb_strtolower(input('email'))];
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirmation'] ?? '');

            if (RateLimit::tooMany('register', ip_hash(), 10, 3600)) {
                flash('error', 'Terlalu banyak percobaan. Silakan coba lagi dalam satu jam.');
                redirect('/app/register');
            }
            if ($setupKey === '' || !hash_equals($setupKey, input('setup_key'))) {
                RateLimit::hit('register', ip_hash());
                $errors['setup_key'] = 'Kode setup tidak sesuai.';
            }
            if ($old['company'] === '' || mb_strlen($old['company']) > 160) {
                $errors['company'] = 'Nama perusahaan wajib diisi, maksimal 160 karakter.';
            }
            if ($old['name'] === '' || mb_strlen($old['name']) > 120) {
                $errors['name'] = 'Nama lengkap wajib diisi, maksimal 120 karakter.';
            }
            if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 160) {
                $errors['email'] = 'Masukkan alamat email yang valid.';
            }
            if ($err = Auth::passwordError($password, $confirm, $old['email'])) {
                $errors['password'] = $err;
            }

            if (!$errors) {
                $pdo = db();
                // Kunci agar dua pendaftaran bersamaan tidak sama-sama menjadi Super Admin.
                $pdo->query("SELECT GET_LOCK('joinner_register', 10)");
                try {
                    if ($usersExist()) {
                        $authPage('closed', 'Pendaftaran Ditutup');
                    }
                    $now = now();
                    $pdo->beginTransaction();
                    $pdo->prepare('INSERT INTO companies (name, created_at, updated_at) VALUES (?, ?, ?)')
                        ->execute([$old['company'], $now, $now]);
                    $companyId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO roles (company_id, code, name, is_system, created_at) VALUES (?, ?, ?, 1, ?)')
                        ->execute([$companyId, 'super_admin', 'Super Admin', $now]);
                    $roleId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO role_permissions (role_id, permission) VALUES (?, ?)')->execute([$roleId, '*']);
                    $pdo->prepare('INSERT INTO users (company_id, name, email, password_hash, password_changed_at, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$companyId, $old['name'], $old['email'], password_hash($password, PASSWORD_DEFAULT), $now, $now, $now]);
                    $userId = (int) $pdo->lastInsertId();
                    $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
                    $pdo->commit();
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $ex;
                } finally {
                    $pdo->query("SELECT RELEASE_LOCK('joinner_register')");
                }

                Audit::log('auth.register_super_admin', $companyId, $userId, 'user', (string) $userId);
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
            $email = mb_strtolower(input('email'));
            $password = (string) ($_POST['password'] ?? '');
            $old['email'] = $email;
            $key = $email . '|' . ip_hash();

            if (RateLimit::tooMany('login', $key, 5, 900) || RateLimit::tooMany('login_ip', ip_hash(), 30, 900)) {
                $error = 'Terlalu banyak percobaan login. Silakan coba lagi dalam 15 menit.';
            } elseif ($user = Auth::attempt($email, $password)) {
                RateLimit::clear('login', $key);
                Auth::login($user);
                Audit::log('auth.login', (int) $user['company_id'], (int) $user['id']);
                $intended = $_SESSION['intended'] ?? '/app/dashboard';
                unset($_SESSION['intended']);
                // Hanya izinkan redirect ke halaman di dalam aplikasi.
                redirect(is_string($intended) && preg_match('#^/app(/[A-Za-z0-9/_-]*)?$#', $intended) ? $intended : '/app/dashboard');
            } else {
                RateLimit::hit('login', $key);
                RateLimit::hit('login_ip', ip_hash());
                $error = 'Email atau password salah.';
            }
        }
        $authPage('login', 'Login', ['old' => $old, 'error' => $error, 'canRegister' => !$usersExist()], $error ? 422 : 200);

    case '/app/logout':
        if ($method !== 'POST') {
            redirect('/app/dashboard');
        }
        if ($user = Auth::user()) {
            Audit::log('auth.logout', (int) $user['company_id'], (int) $user['id']);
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
                    $token = bin2hex(random_bytes(32));
                    $pdo = db();
                    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
                    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
                        ->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + 3600), now()]);

                    $link = url('/app/reset-password?token=' . $token);
                    $sent = Mailer::send(
                        $user['email'],
                        'Reset password Joinner POS',
                        "Halo {$user['name']},\n\nKami menerima permintaan untuk mereset password akun Joinner POS Anda.\n\nBuka link berikut untuk membuat password baru (berlaku 60 menit):\n$link\n\nJika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.\n\nJoinner POS",
                        reset_email_html($user['name'], $link)
                    );
                    Audit::log('auth.password_reset_requested', (int) $user['company_id'], (int) $user['id'], 'user', (string) $user['id'], ['email_sent' => $sent]);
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
                $pdo->prepare('UPDATE users SET password_hash = ?, password_changed_at = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), now(), now(), $reset['user_id']]);
                $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')->execute([$reset['user_id'], $reset['id']]);
                $pdo->commit();

                unset($_SESSION['reset_token']);
                Audit::log('auth.password_reset', (int) $reset['company_id'], (int) $reset['user_id'], 'user', (string) $reset['user_id']);
                flash('success', 'Password berhasil diubah. Silakan login dengan password baru.');
                redirect('/app/login');
            }
        }
        $authPage('reset', 'Buat Password Baru', ['email' => $reset['email'], 'error' => $error], $error ? 422 : 200);

    // ---------------------------------------------------------------- Halaman aplikasi
    case '/app/dashboard':
        $user = $requireAuth();
        $appPage('dashboard', 'Dashboard HO', ['user' => $user, 'module' => Modules::find('overview', 'dashboard')]);
}

// /app/{grup}/{item}
if (preg_match('#^/app/([a-z]+)/([a-z-]+)$#', $path, $m) && ($module = Modules::find($m[1], $m[2]))) {
    $user = $requireAuth();
    if (!Auth::can($module['permission'])) {
        $appPage('forbidden', 'Akses Ditolak', ['user' => $user, 'module' => $module], 403);
    }
    $appPage('module', $module['label'], ['user' => $user, 'module' => $module]);
}

$user = $requireAuth();
$appPage('not-found', 'Halaman Tidak Ditemukan', ['user' => $user, 'module' => null], 404);

/** Isi HTML email reset password. */
function reset_email_html(string $name, string $link): string
{
    $name = e($name);
    $link = e($link);
    return <<<HTML
<!doctype html><html lang="id"><body style="margin:0;background:#F7F8F6;font-family:Arial,Helvetica,sans-serif;color:#0F2433">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#FFFFFF;border:1px solid #DCE3E5;border-radius:12px">
<tr><td style="padding:24px 32px;background:#0F2433;border-radius:12px 12px 0 0;color:#FFFFFF;font-size:20px;font-weight:bold">Joinner <span style="color:#EADFC9">POS</span></td></tr>
<tr><td style="padding:32px">
<p style="margin:0 0 16px;font-size:16px">Halo {$name},</p>
<p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#4B5B6E">Kami menerima permintaan untuk mereset password akun Joinner POS Anda. Klik tombol di bawah untuk membuat password baru. Link berlaku selama 60 menit.</p>
<p style="margin:0 0 24px"><a href="{$link}" style="display:inline-block;padding:12px 24px;background:#0D5962;color:#FFFFFF;text-decoration:none;border-radius:8px;font-weight:bold">Buat Password Baru</a></p>
<p style="margin:0 0 8px;font-size:13px;color:#4B5B6E">Jika tombol tidak berfungsi, salin link ini ke browser:</p>
<p style="margin:0 0 24px;font-size:13px;word-break:break-all"><a href="{$link}" style="color:#0D5962">{$link}</a></p>
<p style="margin:0;font-size:13px;color:#4B5B6E">Jika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.</p>
</td></tr></table></td></tr></table></body></html>
HTML;
}
