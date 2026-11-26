<?php
/** @var array $branch @var array $admins @var array $errors @var array $old @var bool $canManage */
$id = (int) $branch['id'];
$kind = Company::kind($branch['type']);
$adminLabel = $kind === 'store' ? 'Admin Cabang' : 'Admin Gudang';
$menus = [];
foreach (Modules::all() as $g => [, $items]) {
    foreach ($items as $slug => $it) {
        if (Modules::location($g, $slug) === $kind) $menus[] = $it[0];
    }
}
?>
<div class="page-title">
    <span class="ico-tile lg <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/admin/branches">← Cabang &amp; Gudang</a></p>
        <h1><?= e($branch['name']) ?></h1>
        <p class="muted"><span class="mono"><?= e($branch['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$branch['type']] ?? $branch['type']) ?>
            · <span class="badge <?= $branch['is_active'] ? 'ok' : 'off' ?>"><?= $branch['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></p>
    </div>
    <?php if ($branch['is_active']): ?>
    <form method="post" action="/app/branch/switch" class="title-actions">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= $id ?>"><input type="hidden" name="back" value="/app/overview/cabang">
        <button class="btn btn-primary" type="submit"><?= icon('arrow') ?> Masuk ke <?= $kind === 'store' ? 'Cabang' : 'Gudang' ?></button>
    </form>
    <?php endif; ?>
</div>

<section class="purpose <?= $kind ?>">
    <div><small>Fungsi lokasi</small><b><?= e(Company::TYPE_PURPOSE[$branch['type']] ?? '') ?></b></div>
    <ul class="chips"><?php foreach ($menus as $m): ?><li><?= e($m) ?></li><?php endforeach; ?><li>Transfer</li></ul>
</section>

<section class="info-grid">
    <div><small>Wilayah</small><b><?= e($branch['region'] ?: '—') ?></b></div>
    <div><small>Alamat</small><b><?= e($branch['address'] ?: '—') ?></b></div>
    <div><small>Telepon</small><b><?= e($branch['phone'] ?: '—') ?></b></div>
    <div><small>Tanggal buka</small><b><?= e(format_date($branch['opened_at'])) ?></b></div>
</section>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2><?= $adminLabel ?></h2><span class="pill-count"><?= count($admins) ?> akun</span></div>
        <?php if (!$admins): ?>
        <div class="empty compact">
            <span class="empty-ico"><?= icon('users') ?></span>
            <h3>Belum ada <?= $adminLabel ?></h3>
            <p class="muted"><?= $adminLabel ?> mengelola operasional harian lokasi ini dan hanya dapat melihat data lokasi ini.</p>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama</th><th>Status</th><th>Login terakhir</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($admins as $a): ?>
                <tr>
                    <td><div class="person"><span class="avatar sm" aria-hidden="true"><?= e(initials($a['name'])) ?></span>
                        <div><b><?= e($a['name']) ?></b><small class="mono"><?= e($a['username']) ?></small><small><?= e($a['email']) ?></small></div></div></td>
                    <td>
                        <?php if (!$a['is_active']): ?><span class="badge off">Nonaktif</span>
                        <?php elseif ($a['must_change_password']): ?><span class="badge warn">Belum ganti password</span>
                        <?php else: ?><span class="badge ok">Aktif</span><?php endif; ?>
                    </td>
                    <td class="nowrap"><?= e(format_datetime($a['last_login_at'])) ?></td>
                    <td class="actions-cell">
                        <?php if ($canManage): ?>
                        <form method="post" action="/app/admin/branches/<?= $id ?>" data-confirm="<?= e("Kirim link reset password ke {$a['email']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button class="icon-btn sm" type="submit" title="Kirim link reset password" aria-label="Kirim link reset password ke <?= e($a['username']) ?>" <?= $a['is_active'] ? '' : 'disabled' ?>><?= icon('mail') ?></button>
                        </form>
                        <form method="post" action="/app/admin/branches/<?= $id ?>" data-confirm="<?= e($a['is_active'] ? "Nonaktifkan {$a['username']}? Sesi yang sedang berjalan akan diakhiri." : "Aktifkan kembali {$a['username']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button class="icon-btn sm <?= $a['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $a['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" aria-label="<?= ($a['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e($a['username']) ?>"><?= icon('power') ?></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($canManage): ?>
    <section class="panel" id="tambah">
        <div class="panel-head"><h2>Buat <?= $adminLabel ?></h2></div>
        <?php if (!$branch['is_active']): ?>
        <p class="muted">Lokasi ini nonaktif. Aktifkan terlebih dahulu dari daftar Cabang &amp; Gudang.</p>
        <?php else: ?>
        <?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($errors['branch'] ?? 'Periksa kembali kolom yang ditandai.') ?></span></div><?php endif; ?>
        <form method="post" action="/app/admin/branches/<?= $id ?>#tambah" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <?= form_field('name', 'Nama lengkap', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'off']) ?>
            <?= form_field('username', 'Username', 'text', $old['username'] ?? '', $errors['username'] ?? null, ['required' => true, 'maxlength' => 50, 'autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'lower'], 'Huruf kecil, angka, titik, garis bawah, atau tanda hubung.') ?>
            <?= form_field('email', 'Email', 'email', $old['email'] ?? '', $errors['email'] ?? null, ['required' => true, 'maxlength' => 160, 'autocomplete' => 'off'], 'Untuk menerima link reset password.') ?>
            <?= form_field('password', 'Password awal', 'password', '', $errors['password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password'], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
            <button type="button" class="link-btn" data-generate-password="f_password"><?= icon('lock') ?> Buat password acak</button>
            <label class="check">
                <input type="checkbox" name="must_change" value="1" <?= ($old['must_change'] ?? '') === '1' ? 'checked' : '' ?>>
                <span>Wajib ganti password saat login pertama <small>(disarankan)</small></span>
            </label>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buat <?= $adminLabel ?></button>
        </form>
        <p class="note-box"><?= icon('shield') ?><span><?= $adminLabel ?> hanya dapat membuka data <b><?= e($branch['name']) ?></b>: <?= $kind === 'store' ? 'penjualan, pelanggan, kas kasir, dan transfer masuk' : 'pembelian, stok, operasi gudang, dan pengiriman ke cabang' ?>. Menu Administration tidak tersedia untuknya.</span></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
