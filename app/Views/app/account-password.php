<?php /** @var array $errors @var bool $forced @var array $user */ ?>
<div class="narrow-page">
    <div class="page-title">
        <span class="ico-tile lg"><?= icon('lock') ?></span>
        <div>
            <p class="eyebrow">Akun</p>
            <h1>Ganti password</h1>
            <p class="muted">Setelah diganti, sesi login di perangkat lain akan berakhir.</p>
        </div>
    </div>
    <?php if ($forced): ?>
    <div class="notice info" role="status"><?= icon('shield') ?><span>Password akun Anda dibuat oleh administrator. Demi keamanan, buat password baru sebelum melanjutkan.</span></div>
    <?php endif; ?>
    <section class="panel">
        <form method="post" action="/app/account/password" novalidate data-validate>
            <?= csrf_field() ?>
            <input type="text" name="username" value="<?= e($user['username'] ?: $user['email']) ?>" autocomplete="username" hidden>
            <?= form_field('current_password', 'Password saat ini', 'password', '', $errors['current_password'] ?? null, ['required' => true, 'autocomplete' => 'current-password']) ?>
            <?= form_field('password', 'Password baru', 'password', '', $errors['password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password', 'data-strength' => true], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
            <div class="strength" aria-hidden="true"><i></i><span></span></div>
            <?= form_field('password_confirmation', 'Ulangi password baru', 'password', '', null, ['required' => true, 'maxlength' => 72, 'autocomplete' => 'new-password']) ?>
            <button class="btn btn-primary" type="submit">Simpan Password</button>
        </form>
    </section>
</div>
