<?php
/**
 * @var ?array $target pengguna yang diubah (null = baru) @var array $old @var array $errors
 * @var array $roleOptions @var array $locations @var bool $canManage @var array $user
 */
$isNew = $target === null;
$isSelf = $isSelf ?? false;
$activity = $activity ?? [];
$action = $isNew ? '/app/admin/users/new' : '/app/admin/users/' . (int) $target['id'];
$selectedRole = $roleOptions[(int) ($old['role_id'] ?? 0)] ?? null;
$branchIds = array_map('intval', $old['branch_ids'] ?? []);
$readonly = !$canManage;
$formErrors = array_diff_key($errors, ['new_password' => 1]);
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/admin/users">← Users &amp; Roles</a></p>
        <h1><?= $isNew ? 'Pengguna Baru' : e($target['name']) ?></h1>
        <?php if (!$isNew): ?>
        <p class="muted"><span class="mono"><?= e($target['username']) ?></span> · <?= e($target['role_names'] ?: 'Tanpa peran') ?>
            · <span class="badge <?= $target['is_active'] ? 'ok' : 'off' ?>"><?= $target['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
            <?= $target['must_change_password'] ? ' <span class="badge warn">Belum ganti password</span>' : '' ?></p>
        <?php else: ?>
        <p class="muted">Buat akun lalu pilih peran. Peran menentukan menu yang dapat dibuka; lokasi menentukan data cabang atau gudang yang dapat dilihat.</p>
        <?php endif; ?>
    </div>
</div>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Data akun &amp; akses</h2></div>
        <?php if ($formErrors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
        <form method="post" action="<?= $action ?>" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="save">
            <fieldset class="plain" <?= $readonly ? 'disabled' : '' ?>>
            <?= form_field('name', 'Nama lengkap', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'off']) ?>
            <div class="field-row">
                <?= form_field('username', 'Username', 'text', $old['username'] ?? '', $errors['username'] ?? null, ['required' => true, 'maxlength' => 50, 'autocomplete' => 'off', 'spellcheck' => 'false', 'class' => 'lower']) ?>
                <?= form_field('email', 'Email', 'email', $old['email'] ?? '', $errors['email'] ?? null, ['required' => true, 'maxlength' => 160, 'autocomplete' => 'off']) ?>
            </div>

            <p class="form-section">Peran</p>
            <?php if ($isSelf): ?>
            <p class="note-box"><?= icon('shield') ?><span>Peran dan lokasi akun Anda sendiri tidak dapat diubah dari sini, agar Anda tidak kehilangan akses ke menu ini. Minta Admin HO lain bila perlu.</span></p>
            <input type="hidden" name="role_id" value="<?= (int) $old['role_id'] ?>">
            <?php else: ?>
            <div class="field">
                <label for="f_role_id">Peran</label>
                <select id="f_role_id" name="role_id" required data-role-select<?= isset($errors['role_id']) ? ' aria-invalid="true" aria-describedby="f_role_id-error"' : '' ?>>
                    <option value="">Pilih peran…</option>
                    <?php foreach ($roleOptions as $id => $r): ?>
                    <option value="<?= $id ?>" data-scope="<?= e($r['scope']) ?>" data-desc="<?= e(($r['description'] ?: '') . ' Batas diskon ' . str_replace('.', ',', rtrim(rtrim((string) $r['discount_limit'], '0'), '.') ?: '0') . '%.') ?>"<?= (int) ($old['role_id'] ?? 0) === $id ? ' selected' : '' ?>><?= e($r['name']) ?><?= $r['scope'] === 'company' ? ' — seluruh perusahaan' : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="hint" data-role-desc><?= $selectedRole ? e(($selectedRole['description'] ?: '') . ' Batas diskon ' . str_replace('.', ',', rtrim(rtrim((string) $selectedRole['discount_limit'], '0'), '.') ?: '0') . '%.') : 'Atur hak akses setiap peran di tab Peran &amp; Hak Akses.' ?></p>
                <?php if (isset($errors['role_id'])): ?><p class="error" id="f_role_id-error"><?= e($errors['role_id']) ?></p><?php endif; ?>
            </div>
            <?php endif; ?>

            <div data-locations<?= $selectedRole && $selectedRole['scope'] === 'company' ? ' hidden' : '' ?>>
                <p class="form-section">Lokasi yang ditugaskan</p>
                <?php if (!$locations): ?>
                <p class="muted">Belum ada cabang atau gudang. <a href="/app/admin/branches">Buka lokasi</a> terlebih dahulu.</p>
                <?php else: ?>
                <div class="loc-grid<?= isset($errors['branch_ids']) ? ' invalid' : '' ?>">
                    <?php foreach ($locations as $b): $kind = Company::kind($b['type']); ?>
                    <label class="loc-pick">
                        <input type="checkbox" name="branch_ids[]" value="<?= (int) $b['id'] ?>"<?= in_array((int) $b['id'], $branchIds, true) ? ' checked' : '' ?><?= $isSelf ? ' disabled' : '' ?>>
                        <span class="ico-tile sm <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span>
                        <span><b><?= e($b['name']) ?></b><small><span class="mono"><?= e($b['code']) ?></span> · <?= e(Company::KIND_LABELS[$kind]) ?><?= $b['is_active'] ? '' : ' · nonaktif' ?></small></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php if (isset($errors['branch_ids'])): ?><p class="error"><?= e($errors['branch_ids']) ?></p><?php endif; ?>
                <p class="hint">Peran penjualan (Kasir, Sales, Admin Cabang) bekerja di cabang. Peran stok (Admin Gudang) bekerja di gudang.</p>
                <?php endif; ?>
            </div>

            <?php if ($isNew): ?>
            <p class="form-section">Password awal</p>
            <?= form_field('password', 'Password awal', 'password', '', $errors['password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password'], 'Minimal 10 karakter, berisi huruf dan angka.') ?>
            <button type="button" class="link-btn" data-generate-password="f_password"><?= icon('lock') ?> Buat password acak</button>
            <label class="check">
                <input type="checkbox" name="must_change" value="1" <?= ($old['must_change'] ?? '') === '1' ? 'checked' : '' ?>>
                <span>Wajib ganti password saat login pertama <small>(disarankan)</small></span>
            </label>
            <?php endif; ?>
            </fieldset>
            <?php if ($canManage): ?>
            <button class="btn btn-primary" type="submit"><?= icon($isNew ? 'plus' : 'check') ?> <?= $isNew ? 'Buat Pengguna' : 'Simpan Perubahan' ?></button>
            <?php endif; ?>
        </form>
    </section>

    <?php if (!$isNew): ?>
    <section class="panel">
        <div class="panel-head"><h2>Akun</h2></div>
        <dl class="kv">
            <div><dt>Login terakhir</dt><dd><?= e(format_datetime($target['last_login_at'])) ?></dd></div>
            <div><dt>Password diganti</dt><dd><?= e(format_datetime($target['password_changed_at'])) ?></dd></div>
            <div><dt>Dibuat</dt><dd><?= e(format_datetime($target['created_at'])) ?></dd></div>
        </dl>
        <?php if ($canManage && !$isSelf): ?>
        <div class="stack-actions">
            <form method="post" action="<?= $action ?>" data-confirm="<?= e("Kirim link reset password ke {$target['email']}?") ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="reset">
                <button class="btn btn-ghost btn-block" type="submit" <?= $target['is_active'] ? '' : 'disabled' ?>><?= icon('mail') ?> Kirim link reset password</button>
            </form>
            <form method="post" action="<?= $action ?>" data-confirm="<?= e($target['is_active'] ? "Nonaktifkan {$target['username']}? Sesi yang sedang berjalan akan diakhiri." : "Aktifkan kembali {$target['username']}?") ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle">
                <button class="btn btn-ghost btn-block <?= $target['is_active'] ? 'danger' : '' ?>" type="submit"><?= icon('power') ?> <?= $target['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?></button>
            </form>
        </div>
        <p class="form-section">Password sementara</p>
        <form method="post" action="<?= $action ?>" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="set_password">
            <?= form_field('new_password', 'Password baru', 'password', '', $errors['new_password'] ?? null, ['required' => true, 'minlength' => 10, 'maxlength' => 72, 'autocomplete' => 'new-password'], 'Untuk pengguna tanpa email aktif. Pengguna wajib menggantinya saat login.') ?>
            <button type="button" class="link-btn" data-generate-password="f_new_password"><?= icon('lock') ?> Buat password acak</button>
            <button class="btn btn-ghost btn-block" type="submit"><?= icon('lock') ?> Atur Password Sementara</button>
        </form>
        <?php elseif ($isSelf): ?>
        <p class="muted small">Ini akun Anda. Ganti password melalui <a href="/app/account/password">menu akun</a>.</p>
        <?php endif; ?>

        <?php if ($activity): ?>
        <p class="form-section">Aktivitas akun</p>
        <ul class="activity">
            <?php foreach ($activity as $a): ?>
            <li><span class="dot" aria-hidden="true"></span><div><b><?= e(Audit::label($a['action'])) ?></b><small><?= e(format_datetime($a['created_at'])) ?><?= $a['actor'] && (int) $a['user_id'] !== (int) $target['id'] ? ' · oleh ' . e($a['actor']) : '' ?></small></div></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
