<?php
/** @var array $user @var bool $enabled @var ?string $secret @var ?string $uri @var ?array $codes @var ?string $error @var ?string $enabledAt @var int $recoveryLeft */
$required = $user['scope'] === 'company' && $user['company_id'] !== null && Settings::get((int) $user['company_id'], 'require_2fa') === '1';
?>
<div class="narrow-page">
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow">Akun</p>
        <h1>Login 2 langkah</h1>
        <p class="muted">Selain password, login meminta kode 6 digit dari aplikasi authenticator di ponsel (Google Authenticator, Microsoft Authenticator, Authy). Sangat disarankan untuk Admin HO dan Super Admin.</p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<?php if ($codes): ?>
<section class="panel">
    <div class="panel-head"><h2>Simpan kode cadangan</h2></div>
    <p class="muted">Setiap kode hanya dapat dipakai sekali bila ponsel hilang. Simpan di tempat aman; kode ini tidak ditampilkan lagi.</p>
    <ul class="recovery-codes" id="recovery-codes"><?php foreach ($codes as $c): ?><li class="mono"><?= e($c) ?></li><?php endforeach; ?></ul>
    <button type="button" class="btn btn-ghost btn-sm" data-copy="#recovery-codes">Salin semua</button>
</section>
<?php endif; ?>

<?php if ($enabled): ?>
<section class="panel">
    <div class="panel-head"><h2>Status</h2><span class="badge ok">Aktif</span></div>
    <p class="muted">Aktif sejak <?= e(format_datetime($enabledAt)) ?> · sisa <?= $recoveryLeft ?> kode cadangan.</p>
    <form method="post" action="/app/account/security" class="stack-form" novalidate>
        <?= csrf_field() ?>
        <?= form_field('password', 'Password', 'password', '', null, ['required' => true, 'autocomplete' => 'current-password']) ?>
        <?= form_field('code', 'Kode authenticator', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 20]) ?>
        <div class="btn-row">
            <button class="btn btn-ghost" name="action" value="recovery" type="submit">Buat ulang kode cadangan</button>
            <?php if (!$required): ?><button class="btn btn-ghost danger" name="action" value="disable" type="submit" data-confirm="Nonaktifkan login 2 langkah?">Nonaktifkan</button><?php endif; ?>
        </div>
    </form>
    <?php if ($required): ?><p class="small muted">Perusahaan mewajibkan login 2 langkah untuk pengguna kantor pusat.</p><?php endif; ?>
</section>
<?php elseif ($secret): ?>
<section class="panel">
    <div class="panel-head"><h2>1. Pindai QR</h2></div>
    <p class="muted">Di aplikasi authenticator, pilih tambah akun lalu pindai QR ini. Tidak bisa memindai? Ketik kunci manual di bawahnya.</p>
    <div class="qris-code" id="totp-qr" data-uri="<?= e($uri) ?>"></div>
    <p class="center mono small totp-key"><?= e(implode(' ', str_split($secret, 4))) ?></p>
    <div class="panel-head"><h2>2. Masukkan kode</h2></div>
    <form method="post" action="/app/account/security" class="stack-form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="confirm">
        <?= form_field('code', 'Kode 6 digit dari aplikasi', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 6, 'autofocus' => true]) ?>
        <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Aktifkan</button>
    </form>
</section>
<script src="<?= e(asset('js/qr.js')) ?>"></script>
<script nonce="<?= csp_nonce() ?>">(function () { var el = document.getElementById('totp-qr'); if (el && window.JoinnerQR) el.innerHTML = JoinnerQR.svg(el.dataset.uri, { ecc: 'M', scale: 5, label: 'QR login 2 langkah' }); })();</script>
<?php else: ?>
<section class="panel">
    <div class="panel-head"><h2>Status</h2><span class="badge off">Belum aktif</span></div>
    <?php if ($required): ?><div class="notice info"><?= icon('alert') ?><span>Perusahaan mewajibkan login 2 langkah untuk pengguna kantor pusat. Aktifkan sekarang untuk melanjutkan.</span></div><?php endif; ?>
    <form method="post" action="/app/account/security"><?= csrf_field() ?><input type="hidden" name="action" value="start">
        <button class="btn btn-primary" type="submit"><?= icon('shield') ?> Aktifkan login 2 langkah</button></form>
</section>
<?php endif; ?>
<section class="panel" id="passkey">
    <div class="panel-head"><h2>Passkey (login tanpa password)</h2></div>
    <p class="muted small">Login dengan sidik jari, wajah, atau PIN perangkat ini (atau kunci keamanan). Lebih aman dari password karena tidak bisa dicuri lewat situs palsu; login dengan passkey memenuhi kewajiban login 2 langkah.</p>
    <?php $pks = Passkey::list((int) $user['id']); if ($pks): ?>
    <ul class="plain-list"><?php foreach ($pks as $pk): ?>
        <li class="row-between"><span><b translate="no"><?= e($pk['name']) ?></b> <small class="muted">dibuat <?= e(format_date($pk['created_at'])) ?> · terakhir dipakai <?= e(format_datetime($pk['last_used_at'])) ?></small></span>
            <form method="post" action="/app/account/passkeys"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $pk['id'] ?>"><button class="link-btn" type="submit" data-confirm="Hapus passkey <?= e($pk['name']) ?>?">Hapus</button></form></li>
    <?php endforeach; ?></ul>
    <?php endif; ?>
    <div class="inline-form" id="passkey-add" hidden>
        <label class="sr-only" for="passkey-name">Nama passkey</label><input id="passkey-name" class="input-sm" maxlength="60" placeholder="Nama perangkat, mis. HP Andi">
        <button type="button" class="btn btn-primary btn-sm" data-passkey-register data-csrf="<?= e(csrf_token()) ?>"><?= icon('shield') ?> Tambah passkey</button>
    </div>
    <p class="muted small" id="passkey-unsupported">Browser ini belum mendukung passkey.</p>
    <p class="small" id="passkey-msg" role="status"></p>
</section>
<script src="<?= e(asset('js/passkey.js')) ?>" defer></script>
</div>
