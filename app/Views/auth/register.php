<?php /** @var array $old @var array $errors @var bool $setupReady */ ?>
<span class="auth-badge"><?= icon('shield') ?> Setup awal</span>
<h1>Daftarkan Super Admin</h1>
<p class="muted">Super Admin adalah akun vendor dengan akses penuh, termasuk membuat perusahaan klien dan Admin Head Office. Pendaftaran hanya dapat dilakukan sekali.</p>

<?php if (!$setupReady): ?>
<div class="notice error" role="alert"><?= icon('lock') ?><span>Pendaftaran belum dapat dilakukan karena kode setup belum diatur. Isi <code>setup_key</code> di file <code>config/config.php</code> pada server, lalu muat ulang halaman ini.</span></div>
<?php else: ?>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
<form method="post" action="/app/register" novalidate data-validate>
    <?= csrf_field() ?>
    <?= form_field('setup_key', 'Kode setup', 'text', '', $errors['setup_key'] ?? null, ['required' => true, 'autocomplete' => 'off', 'spellcheck' => 'false'], 'Lihat nilai <code>setup_key</code> di file <code>config/config.php</code> pada server.') ?>

    <p class="form-section">Akun Super Admin</p>
    <?= form_field('name', 'Nama lengkap', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'name']) ?>
    <?= form_field('username', 'Username', 'text', $old['username'] ?? '', $errors['username'] ?? null, ['required' => true, 'maxlength' => 50, 'autocomplete' => 'username', 'spellcheck' => 'false', 'class' => 'lower'], 'Huruf kecil, angka, titik, garis bawah, atau tanda hubung.') ?>
    <?= form_field('email', 'Email', 'email', $old['email'] ?? '', $errors['email'] ?? null, ['required' => true, 'maxlength' => 160, 'autocomplete' => 'email'], 'Untuk menerima link reset password. Pastikan alamatnya benar.') ?>
    <?= form_field('password', 'Password', 'password', '', $errors['password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password', 'data-strength' => true], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
    <div class="strength" aria-hidden="true"><i></i><span></span></div>
    <?= form_field('password_confirmation', 'Ulangi password', 'password', '', null, ['required' => true, 'maxlength' => 72, 'autocomplete' => 'new-password']) ?>

    <button class="btn btn-primary btn-block" type="submit">Buat Akun Super Admin</button>
</form>
<?php endif; ?>
<p class="auth-alt">Sudah punya akun? <a href="/app/login">Login</a></p>
