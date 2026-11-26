<?php
/** @var array $companies @var array $roleOptions @var array $users @var array $filter */
$back = (string) ($_SERVER['REQUEST_URI'] ?? '/app/platform/users');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>Semua Pengguna</h1>
        <p class="muted">Seluruh akun di platform. Anda dapat mengirim link reset password atau menonaktifkan akun perusahaan klien. Akun vendor tidak dapat diubah dari halaman ini.</p>
    </div>
    <div class="title-actions"><a class="btn btn-primary" href="/app/platform/admins#tambah"><?= icon('plus') ?> Buat Admin HO</a></div>
</div>

<section class="panel">
    <form method="get" action="/app/platform/users" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nama, username, atau email"></label>
        <label><span>Perusahaan</span>
            <select name="company" data-autosubmit>
                <option value="">Semua</option>
                <option value="vendor"<?= $filter['company'] === 'vendor' ? ' selected' : '' ?>>Akun vendor</option>
                <?php foreach ($companies as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $c['id'] === $filter['company'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label><span>Peran</span>
            <select name="role" data-autosubmit>
                <option value="">Semua</option>
                <?php foreach ($roleOptions as $code => $name): ?><option value="<?= $code ?>"<?= $filter['role'] === $code ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label><span>Status</span>
            <select name="status" data-autosubmit>
                <option value="">Semua</option>
                <option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Aktif</option>
                <option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option>
            </select>
        </label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($users) ?> akun</span>
    </form>

    <?php if (!$users): ?>
    <div class="empty compact">
        <span class="empty-ico"><?= icon('users') ?></span>
        <h3>Tidak ada pengguna</h3>
        <p class="muted">Tidak ada akun yang sesuai filter.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Nama</th><th>Perusahaan</th><th>Peran</th><th>Status</th><th>Login terakhir</th><th><span class="sr-only">Aksi</span></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $isVendorRow = $u['company_id'] === null; ?>
            <tr>
                <td><div class="person"><span class="avatar sm<?= $isVendorRow ? ' vendor' : '' ?>" aria-hidden="true"><?= e(initials($u['name'])) ?></span>
                    <div><b><?= e($u['name']) ?></b><small class="mono"><?= e((string) $u['username']) ?></small><small><?= e($u['email']) ?></small></div></div></td>
                <td><?= $isVendorRow ? '<span class="muted">Vendor</span>' : e($u['company_name']) ?></td>
                <td><?= e((string) $u['role_names']) ?><?php if ($u['branch_names']): ?><small><?= icon('pin', 'ico tiny') ?> <?= e($u['branch_names']) ?></small><?php endif; ?></td>
                <td>
                    <?php if (!$isVendorRow && !$u['company_active']): ?><span class="badge off">Perusahaan nonaktif</span>
                    <?php elseif (!$u['is_active']): ?><span class="badge off">Nonaktif</span>
                    <?php elseif ($u['must_change_password']): ?><span class="badge warn">Belum ganti password</span>
                    <?php else: ?><span class="badge ok">Aktif</span><?php endif; ?>
                </td>
                <td class="nowrap"><?= e(format_datetime($u['last_login_at'])) ?></td>
                <td class="actions-cell">
                    <?php if (!$isVendorRow): ?>
                    <form method="post" action="/app/platform/users" data-confirm="<?= e("Kirim link reset password ke {$u['email']}?") ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                        <button class="icon-btn sm" type="submit" title="Kirim link reset password" aria-label="Kirim link reset password ke <?= e((string) $u['username']) ?>" <?= $u['is_active'] ? '' : 'disabled' ?>><?= icon('mail') ?></button>
                    </form>
                    <form method="post" action="/app/platform/users" data-confirm="<?= e($u['is_active'] ? "Nonaktifkan {$u['username']}? Sesi yang sedang berjalan akan diakhiri." : "Aktifkan kembali {$u['username']}?") ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                        <button class="icon-btn sm <?= $u['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $u['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" aria-label="<?= ($u['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e((string) $u['username']) ?>"><?= icon('power') ?></button>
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
