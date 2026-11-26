<?php
/** @var array $module @var array $companies @var array $admins @var array $errors @var array $old @var int $filter */
$activeCompanies = [];
foreach ($companies as $c) {
    if ($c['is_active']) $activeCompanies[$c['id']] = $c['name'] . ' (' . $c['code'] . ')';
}
$filterName = '';
foreach ($companies as $c) if ((int) $c['id'] === $filter) $filterName = $c['name'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>Admin Head Office</h1>
        <p class="muted">Akun pengelola kantor pusat untuk setiap perusahaan klien. Admin HO dapat mengakses semua modul operasional perusahaannya, tetapi tidak dapat membuka menu Platform.</p>
    </div>
</div>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head">
            <h2><?= $filterName !== '' ? 'Admin HO · ' . e($filterName) : 'Semua Admin HO' ?></h2>
            <form method="get" action="/app/platform/admins" class="filter">
                <label class="sr-only" for="filter-company">Filter perusahaan</label>
                <select id="filter-company" name="company" data-autosubmit>
                    <option value="">Semua perusahaan</option>
                    <?php foreach ($companies as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $filter ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <noscript><button class="btn btn-ghost btn-sm" type="submit">Terapkan</button></noscript>
            </form>
        </div>
        <?php if (!$admins): ?>
        <div class="empty compact">
            <span class="empty-ico"><?= icon('users') ?></span>
            <h3>Belum ada Admin HO</h3>
            <p class="muted"><?= $companies ? 'Buat Admin HO pertama melalui form di samping.' : 'Tambahkan perusahaan klien terlebih dahulu.' ?></p>
            <?php if (!$companies): ?><a class="btn btn-primary" href="/app/platform/companies#tambah"><?= icon('plus') ?> Tambah Perusahaan</a><?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Nama</th><th>Perusahaan</th><th>Status</th><th>Login terakhir</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($admins as $a): ?>
                <tr>
                    <td>
                        <div class="person"><span class="avatar sm" aria-hidden="true"><?= e(initials($a['name'])) ?></span>
                        <div><b><?= e($a['name']) ?></b><small class="mono"><?= e($a['username']) ?></small><small><?= e($a['email']) ?></small></div></div>
                    </td>
                    <td><?= e($a['company_name']) ?><small class="mono"><?= e($a['company_code']) ?></small></td>
                    <td>
                        <?php if (!$a['company_active']): ?><span class="badge off">Perusahaan nonaktif</span>
                        <?php elseif (!$a['is_active']): ?><span class="badge off">Nonaktif</span>
                        <?php elseif ($a['must_change_password']): ?><span class="badge warn">Belum ganti password</span>
                        <?php else: ?><span class="badge ok">Aktif</span><?php endif; ?>
                    </td>
                    <td class="nowrap"><?= e(format_datetime($a['last_login_at'])) ?></td>
                    <td class="actions-cell">
                        <form method="post" action="/app/platform/admins" data-confirm="<?= e("Kirim link reset password ke {$a['email']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button class="icon-btn sm" type="submit" title="Kirim link reset password" aria-label="Kirim link reset password ke <?= e($a['username']) ?>" <?= $a['is_active'] ? '' : 'disabled' ?>><?= icon('mail') ?></button>
                        </form>
                        <form method="post" action="/app/platform/admins" data-confirm="<?= e($a['is_active'] ? "Nonaktifkan {$a['username']}? Sesi yang sedang berjalan akan diakhiri." : "Aktifkan kembali {$a['username']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                            <button class="icon-btn sm <?= $a['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $a['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" aria-label="<?= ($a['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e($a['username']) ?>"><?= icon('power') ?></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <section class="panel" id="tambah">
        <div class="panel-head"><h2>Buat Admin HO</h2></div>
        <?php if (!$activeCompanies): ?>
        <p class="muted">Belum ada perusahaan aktif. Tambahkan perusahaan klien terlebih dahulu.</p>
        <a class="btn btn-primary btn-block" href="/app/platform/companies#tambah"><?= icon('plus') ?> Tambah Perusahaan</a>
        <?php else: ?>
        <?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
        <form method="post" action="/app/platform/admins#tambah" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <?= form_select('company_id', 'Perusahaan', $activeCompanies, (string) ($old['company_id'] ?? ''), $errors['company_id'] ?? null) ?>
            <?= form_field('name', 'Nama lengkap', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'off']) ?>
            <?= form_field('username', 'Username', 'text', $old['username'] ?? '', $errors['username'] ?? null, ['required' => true, 'maxlength' => 50, 'autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'lower'], 'Huruf kecil, angka, titik, garis bawah, atau tanda hubung.') ?>
            <?= form_field('email', 'Email', 'email', $old['email'] ?? '', $errors['email'] ?? null, ['required' => true, 'maxlength' => 160, 'autocomplete' => 'off'], 'Untuk menerima link reset password.') ?>
            <?= form_field('password', 'Password awal', 'password', '', $errors['password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password'], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
            <button type="button" class="link-btn" data-generate-password="f_password"><?= icon('lock') ?> Buat password acak</button>
            <label class="check">
                <input type="checkbox" name="must_change" value="1" <?= ($old['must_change'] ?? '') === '1' ? 'checked' : '' ?>>
                <span>Wajib ganti password saat login pertama <small>(disarankan)</small></span>
            </label>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buat Admin HO</button>
        </form>
        <?php endif; ?>
    </section>
</div>
