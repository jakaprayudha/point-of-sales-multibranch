<?php /** @var ?string $error */ ?>
<h1>Verifikasi 2 langkah</h1>
<p class="muted">Buka aplikasi authenticator di ponsel Anda, lalu masukkan kode 6 digit untuk Joinner POS. Tidak membawa ponsel? Gunakan salah satu kode cadangan.</p>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/login/2fa" novalidate data-validate>
    <?= csrf_field() ?>
    <?= form_field('code', 'Kode authenticator atau kode cadangan', 'text', '', null, ['required' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'autofocus' => true, 'maxlength' => 20, 'class' => 'otp-input']) ?>
    <button class="btn btn-primary btn-block" type="submit">Verifikasi</button>
</form>
<p class="auth-alt"><a href="/app/login">Kembali ke login</a></p>
