<?php /** @var ?string $error @var string $login @var string $base @var array $company */ ?>
<section class="panel portal-auth">
    <h1>Masuk ke portal pelanggan</h1>
    <p class="muted">Pesan kain dengan harga khusus Anda, lihat stok per cabang, status pesanan, dan tagihan.</p>
    <?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e($base) ?>" novalidate data-validate>
        <?= csrf_field() ?>
        <?= form_field('login', 'Email atau nomor HP', 'text', $login, null, ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none']) ?>
        <?= form_field('password', 'Password', 'password', '', null, ['required' => true, 'autocomplete' => 'current-password']) ?>
        <button class="btn btn-primary btn-block" type="submit">Login</button>
    </form>
    <p class="muted small">Belum punya akses atau lupa password? Hubungi toko; kami kirim tautan aktivasi.</p>
</section>
