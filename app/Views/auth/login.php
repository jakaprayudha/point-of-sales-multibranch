<?php /** @var array $old @var ?string $error @var bool $canRegister */ ?>
<h1>Masuk ke Joinner POS</h1>
<p class="muted">Gunakan username atau email, beserta password akun Anda.</p>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/login" novalidate data-validate>
    <?= csrf_field() ?>
    <?= form_field('login', 'Username atau email', 'text', $old['login'] ?? '', null, ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'autofocus' => true]) ?>
    <?= form_field('password', 'Password', 'password', '', null, ['required' => true, 'autocomplete' => 'current-password']) ?>
    <div class="row-between"><span></span><a href="/app/forgot-password">Lupa password?</a></div>
    <button class="btn btn-primary btn-block" type="submit">Login</button>
</form>
<div class="passkey-login" id="passkey-add" hidden>
    <button type="button" class="btn btn-ghost btn-block" data-passkey-login><?= icon('shield') ?> Masuk dengan passkey</button>
    <p class="small" id="passkey-msg" role="status"></p>
</div>
<script src="<?= e(asset('js/passkey.js')) ?>" defer></script>
<p class="muted small center" translate="no"><?= Lang::current() === 'en' ? '<a href="/app/login?lang=id">Bahasa Indonesia</a> · English' : 'Bahasa Indonesia · <a href="/app/login?lang=en">English</a>' ?></p>
<?php if ($canRegister): ?>
<p class="auth-alt">Belum ada akun? <a href="/app/register">Daftarkan Super Admin</a></p>
<?php endif; ?>
