<?php
/** @var string $tab @var array $filter @var array $users @var array $roles @var array $roleOptions @var array $locations @var bool $canManage @var array $user */
$scopeBadge = fn (?string $s) => $s === 'company' ? '<span class="badge info">Seluruh perusahaan</span>' : '';
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Users &amp; Roles</h1>
        <p class="muted">Pengguna perusahaan, peran, dan hak akses per menu. Pengguna berperan lokasi hanya dapat membuka lokasi yang ditugaskan.</p>
    </div>
    <?php if ($canManage): ?>
    <div class="title-actions">
        <?php if ($tab === 'roles'): ?><a class="btn btn-primary" href="/app/admin/users/roles/new"><?= icon('plus') ?> Peran Baru</a>
        <?php else: ?><a class="btn btn-primary" href="/app/admin/users/new"><?= icon('plus') ?> Pengguna Baru</a><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<nav class="tabs" aria-label="Users &amp; Roles">
    <a href="/app/admin/users"<?= $tab === 'users' ? ' aria-current="page"' : '' ?>><?= icon('users') ?> Pengguna</a>
    <a href="/app/admin/users?tab=roles"<?= $tab === 'roles' ? ' aria-current="page"' : '' ?>><?= icon('shield') ?> Peran &amp; Hak Akses</a>
</nav>

<?php if ($tab === 'users'): ?>
<section class="panel">
    <form method="get" action="/app/admin/users" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nama, username, atau email"></label>
        <label><span>Peran</span><select name="role" data-autosubmit><option value="">Semua</option>
            <?php foreach ($roleOptions as $id => $r): ?><option value="<?= $id ?>"<?= $filter['role'] === $id ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Lokasi</span><select name="branch" data-autosubmit><option value="">Semua</option>
            <?php foreach ($locations as $b): ?><option value="<?= (int) $b['id'] ?>"<?= $filter['branch'] === (int) $b['id'] ? ' selected' : '' ?>><?= e($b['code'] . ' · ' . $b['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option><option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Aktif</option><option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($users) ?> pengguna</span>
    </form>
    <?php if (!$users): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('users') ?></span><h3>Tidak ada pengguna</h3><p class="muted">Tidak ada pengguna yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Pengguna</th><th>Peran</th><th>Lokasi</th><th>Status</th><th>Login terakhir</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
            <tr>
                <td><a class="person" href="/app/admin/users/<?= (int) $u['id'] ?>"><span class="avatar sm" aria-hidden="true"><?= e(initials($u['name'])) ?></span>
                    <div><b><?= e($u['name']) ?><?= (int) $u['id'] === (int) $user['id'] ? ' <small class="muted">(Anda)</small>' : '' ?></b><small class="mono"><?= e($u['username']) ?></small><small><?= e($u['email']) ?></small></div></a></td>
                <td><?= e($u['role_names'] ?: '—') ?></td>
                <td><?= $u['scope'] === 'company' ? $scopeBadge('company') : '<span class="mono small">' . e($u['branch_codes'] ?: '—') . '</span>' ?></td>
                <td>
                    <?php if (!$u['is_active']): ?><span class="badge off">Nonaktif</span>
                    <?php elseif ($u['must_change_password']): ?><span class="badge warn">Belum ganti password</span>
                    <?php else: ?><span class="badge ok">Aktif</span><?php endif; ?>
                </td>
                <td class="nowrap"><?= e(format_datetime($u['last_login_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php else: ?>
<section class="panel">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Peran</th><th>Cakupan</th><th class="num">Batas diskon</th><th class="num">Pengguna</th><th>Akses menu</th></tr></thead>
            <tbody>
            <?php foreach ($roles as $r):
                $groups = [];
                foreach ($r['permissions'] as $p) {
                    $g = strtok($p, '.');
                    $groups[$g] = true;
                }
                $catalog = Modules::all();
                $labels = array_map(fn ($g) => $catalog[$g][0] ?? $g, array_keys($groups));
            ?>
            <tr>
                <td><a href="/app/admin/users/roles/<?= (int) $r['id'] ?>"><b><?= e($r['name']) ?></b></a>
                    <?= $r['is_system'] ? ' <span class="badge off">Bawaan</span>' : '' ?>
                    <?php if ($r['description']): ?><small class="block muted"><?= e($r['description']) ?></small><?php endif; ?></td>
                <td><?= e(Users::SCOPES[$r['scope']] ?? $r['scope']) ?></td>
                <td class="num"><?= str_replace('.', ',', rtrim(rtrim((string) $r['discount_limit'], '0'), '.') ?: '0') ?>%</td>
                <td class="num"><?= (int) $r['active_count'] ?><?= (int) $r['user_count'] > (int) $r['active_count'] ? ' <small class="muted">(+' . ((int) $r['user_count'] - (int) $r['active_count']) . ' nonaktif)</small>' : '' ?></td>
                <td class="small"><?= e(implode(', ', $labels) ?: '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="note-box"><?= icon('shield') ?><span><b>Lihat</b> membuka menu dan data. <b>Kelola</b> juga mengizinkan transaksi dan perubahan, misalnya checkout POS, buka/tutup shift, void, retur, dan ubah master data. Batas diskon berlaku di POS. Pengguna dengan beberapa peran memakai batas terbesar.</span></p>
</section>
<?php endif; ?>
