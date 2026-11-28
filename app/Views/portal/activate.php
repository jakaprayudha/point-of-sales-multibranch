<?php /** @var ?array $acc @var ?string $error @var string $token @var string $base */ ?>
<section class="panel portal-auth">
<?php if (!$acc): ?>
    <h1>Tautan tidak berlaku</h1><p class="muted">Tautan aktivasi tidak valid, sudah dipakai, atau kedaluwarsa. Minta tautan baru ke toko.</p>
<?php else: ?>
    <h1>Buat password</h1>
    <p class="muted">Halo <?= e($acc['name']) ?>. Login nanti dengan <b translate="no"><?= e($acc['login']) ?></b>.</p>
    <?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
    <form method="post" action="<?= e($base) ?>/aktivasi/<?= e($token) ?>" novalidate data-validate>
        <?= csrf_field() ?>
        <?= form_field('password', 'Password baru', 'password', '', null, ['required' => true, 'autocomplete' => 'new-password', 'data-strength' => true]) ?>
        <?= form_field('password_confirm', 'Ulangi password', 'password', '', null, ['required' => true, 'autocomplete' => 'new-password']) ?>
        <button class="btn btn-primary btn-block" type="submit">Simpan password</button>
    </form>
<?php endif; ?>
</section>
