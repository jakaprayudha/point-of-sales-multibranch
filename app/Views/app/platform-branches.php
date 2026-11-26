<?php /** @var array $companies @var array $branches @var array $filter */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('pin') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>Cabang</h1>
        <p class="muted">Cabang dan gudang di seluruh perusahaan klien. Halaman ini hanya untuk melihat; cabang dibuka dan dikelola oleh Admin HO masing-masing perusahaan.</p>
    </div>
</div>

<section class="panel">
    <form method="get" action="/app/platform/branches" class="filters">
        <label><span>Perusahaan</span>
            <select name="company" data-autosubmit>
                <option value="">Semua perusahaan</option>
                <?php foreach ($companies as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $filter['company'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label><span>Status</span>
            <select name="status" data-autosubmit>
                <option value="">Semua status</option>
                <option value="active"<?= $filter['status'] === 'active' ? ' selected' : '' ?>>Aktif</option>
                <option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option>
            </select>
        </label>
        <noscript><button class="btn btn-ghost btn-sm" type="submit">Terapkan</button></noscript>
        <span class="filters-count"><?= count($branches) ?> lokasi</span>
    </form>

    <?php if (!$branches): ?>
    <div class="empty compact">
        <span class="empty-ico"><?= icon('pin') ?></span>
        <h3>Tidak ada cabang</h3>
        <p class="muted">Belum ada cabang yang sesuai filter. Cabang dibuat oleh Admin HO setiap perusahaan.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Lokasi</th><th>Perusahaan</th><th>Wilayah</th><th>Admin cabang</th><th>Status</th><th>Dibuka</th></tr></thead>
            <tbody>
            <?php foreach ($branches as $b): ?>
            <tr>
                <td><div class="person"><span class="ico-tile sm"><?= icon($b['type'] === 'branch' ? 'store' : 'warehouse') ?></span>
                    <div><b><?= e($b['name']) ?></b><small><span class="mono"><?= e($b['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$b['type']] ?? $b['type']) ?></small></div></div></td>
                <td><?= e($b['company_name']) ?><small class="mono"><?= e($b['company_code']) ?></small></td>
                <td><?= e($b['region'] ?: '—') ?></td>
                <td><?= (int) $b['active_admins'] ?> aktif<small>dari <?= (int) $b['admins'] ?> akun</small></td>
                <td>
                    <?php if (!$b['company_active']): ?><span class="badge off">Perusahaan nonaktif</span>
                    <?php else: ?><span class="badge <?= $b['is_active'] ? 'ok' : 'off' ?>"><?= $b['is_active'] ? 'Aktif' : 'Nonaktif' ?></span><?php endif; ?>
                </td>
                <td class="nowrap"><?= e(format_date($b['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
