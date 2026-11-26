<?php /** @var array $old @var ?string $error */ ?>
<span class="auth-icon"><?= icon('mail') ?></span>
<h1>Lupa password?</h1>
<p class="muted">Masukkan email akun Anda. Kami akan mengirim link untuk membuat password baru. Link berlaku 60 menit.</p>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/forgot-password" novalidate data-validate>
    <?= csrf_field() ?>
    <?= form_field('email', 'Email', 'email', $old['email'] ?? '', null, ['required' => true, 'autocomplete' => 'email', 'autofocus' => true]) ?>
    <button class="btn btn-primary btn-block" type="submit">Kirim Link Reset</button>
</form>
<p class="auth-alt"><a href="/app/login">← Kembali ke login</a></p>
