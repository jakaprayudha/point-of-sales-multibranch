<?php
/** @var ?array $role @var array $old @var array $errors @var array $catalog @var bool $canManage @var bool $locked */
$isNew = $role === null;
$disabled = $locked || !$canManage;
$perms = $old['permissions'];
$whereLabel = ['store' => 'Cabang', 'warehouse' => 'Gudang', 'both' => 'Cabang & gudang'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/admin/users?tab=roles">← Peran &amp; Hak Akses</a></p>
        <h1><?= $isNew ? 'Peran Baru' : e($role['name']) ?></h1>
        <p class="muted"><?= $isNew ? 'Pilih menu yang dapat dibuka peran ini. Kelola mencakup lihat.' : ($role['is_system'] ? 'Peran bawaan. Hak akses dapat disesuaikan dengan kebutuhan perusahaan.' : 'Peran buatan perusahaan.') ?></p>
    </div>
</div>

<?php if ($locked): ?>
<div class="notice info"><?= icon('shield') ?><span>HO Admin selalu memiliki akses penuh ke seluruh menu perusahaan dan tidak dapat diubah, agar perusahaan tidak terkunci dari menu administrasi.</span></div>
<?php endif; ?>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($errors['permissions'] ?? 'Periksa kembali kolom yang ditandai.') ?></span></div><?php endif; ?>

<form method="post" action="<?= $isNew ? '/app/admin/users/roles/new' : '/app/admin/users/roles/' . (int) $role['id'] ?>" novalidate data-validate class="role-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <fieldset class="plain" <?= $disabled ? 'disabled' : '' ?>>
    <section class="panel">
        <div class="panel-head"><h2>Identitas peran</h2></div>
        <div class="field-row">
            <?= form_field('name', 'Nama peran', 'text', $old['name'], $errors['name'] ?? null, ['required' => true, 'maxlength' => 100, 'placeholder' => 'Contoh: Kepala Cabang']) ?>
            <?= form_field('discount_limit', 'Batas diskon POS (%)', 'text', $old['discount_limit'], $errors['discount_limit'] ?? null, ['required' => true, 'inputmode' => 'decimal', 'maxlength' => 6], 'Diskon transaksi maksimum dari subtotal. 0 = tidak boleh memberi diskon.') ?>
        </div>
        <?= form_field('description', 'Deskripsi (opsional)', 'text', $old['description'], $errors['description'] ?? null, ['maxlength' => 255, 'placeholder' => 'Tugas utama peran ini']) ?>
        <div class="field">
            <span class="label">Cakupan data</span>
            <div class="choice-row">
                <?php foreach (Users::SCOPES as $k => $label): ?>
                <label class="choice"><input type="radio" name="scope" value="<?= $k ?>"<?= $old['scope'] === $k ? ' checked' : '' ?>>
                    <span><b><?= e($label) ?></b><small><?= $k === 'company' ? 'Melihat semua cabang dan gudang, termasuk tampilan gabungan kantor pusat.' : 'Hanya cabang/gudang yang ditugaskan ke pengguna.' ?></small></span></label>
                <?php endforeach; ?>
            </div>
            <?php if (isset($errors['scope'])): ?><p class="error"><?= e($errors['scope']) ?></p><?php endif; ?>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Hak akses menu</h2><span class="muted small">Lihat = buka menu &amp; data · Kelola = juga transaksi dan perubahan</span></div>
        <div class="table-wrap">
            <table class="table perm-table" data-perm-matrix>
                <thead><tr><th>Menu</th><th>Lokasi</th><th class="center">Tidak</th><th class="center">Lihat</th><th class="center">Kelola</th></tr></thead>
                <?php foreach ($catalog as $g => $def): $full = in_array("$g.*", $perms, true); ?>
                <tbody data-group="<?= e($g) ?>">
                    <tr class="perm-group">
                        <th colspan="2"><?= e($def['label']) ?></th>
                        <td colspan="3" class="right"><label class="check inline"><input type="checkbox" name="groups[]" value="<?= e($g) ?>" data-group-all<?= $full ? ' checked' : '' ?>><span>Akses penuh grup</span></label></td>
                    </tr>
                    <?php foreach ($def['items'] as $slug => $it): $lvl = Users::level($perms, $g, $slug); $key = "$g.$slug"; ?>
                    <tr<?= $it['ready'] ? '' : ' class="perm-soon"' ?>>
                        <td><?= e($it['label']) ?><?= $it['ready'] ? '' : ' <small class="muted">· segera</small>' ?></td>
                        <td class="small muted"><?= e($whereLabel[$it['location']] ?? 'Kantor pusat') ?></td>
                        <?php foreach (['none' => 'Tidak', 'view' => 'Lihat', 'manage' => 'Kelola'] as $lv => $lvLabel): ?>
                        <td class="center"><input type="radio" name="perm[<?= e($key) ?>]" value="<?= $lv ?>" aria-label="<?= e($it['label'] . ': ' . $lvLabel) ?>"<?= $lvl === $lv ? ' checked' : '' ?><?= $full ? ' disabled' : '' ?>></td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    </section>
    </fieldset>

    <?php if (!$disabled): ?>
    <div class="actions-row">
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isNew ? 'Buat Peran' : 'Simpan Peran' ?></button>
        <a class="btn btn-ghost" href="/app/admin/users?tab=roles">Batal</a>
    </div>
    <?php endif; ?>
</form>

<?php if (!$isNew && !$role['is_system'] && $canManage): ?>
<form method="post" action="/app/admin/users/roles/<?= (int) $role['id'] ?>" class="actions-row" data-confirm="<?= e("Hapus peran {$role['name']}?") ?>">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete">
    <button class="btn btn-ghost danger" type="submit"><?= icon('alert') ?> Hapus Peran</button>
</form>
<?php endif; ?>
