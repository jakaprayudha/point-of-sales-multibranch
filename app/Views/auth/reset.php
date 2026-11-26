<?php /** @var string $email @var ?string $error */ ?>
<span class="auth-icon"><?= icon('lock') ?></span>
<h1>Buat password baru</h1>
<p class="muted">Untuk akun <strong><?= e($email) ?></strong>. Setelah diganti, semua sesi login lama akan berakhir.</p>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/reset-password" novalidate data-validate>
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($email) ?>" autocomplete="username" hidden>
    <?= form_field('password', 'Password baru', 'password', '', null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password', 'autofocus' => true, 'data-strength' => true], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
    <div class="strength" aria-hidden="true"><i></i><span></span></div>
    <?= form_field('password_confirmation', 'Ulangi password baru', 'password', '', null, ['required' => true, 'maxlength' => 72, 'autocomplete' => 'new-password']) ?>
    <button class="btn btn-primary btn-block" type="submit">Simpan Password Baru</button>
</form>
