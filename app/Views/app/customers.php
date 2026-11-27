<?php /** @var array $customers @var array $filter @var array $groups @var bool $canManage */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Customers</p>
        <h1>Customer List</h1>
        <p class="muted">Pelanggan retail, grosir, dan reseller dengan kelompok harga, limit kredit, dan riwayat pembelian. POS tetap melayani pelanggan umum tanpa profil.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><?php if ($user['scope'] === 'company'): ?><a class="btn btn-ghost" href="/app/customers/merge"><?= icon('users') ?> Gabung data ganda</a><?php endif; ?><a class="btn btn-primary" href="/app/customers/list/new"><?= icon('plus') ?> Tambah Pelanggan</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/customers/list" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nama, kode, atau telepon"></label>
        <label><span>Jenis</span><select name="type" data-autosubmit><option value="">Semua</option>
            <?php foreach (Customers::TYPES as $k => $label): ?><option value="<?= $k ?>"<?= $filter['type'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>Kelompok</span><select name="group" data-autosubmit><option value="">Semua</option>
            <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>"<?= $filter['group'] === (int) $g['id'] ? ' selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Aktif &amp; nonaktif</option><option value="credit"<?= $filter['status'] === 'credit' ? ' selected' : '' ?>>Punya piutang</option><option value="inactive"<?= $filter['status'] === 'inactive' ? ' selected' : '' ?>>Nonaktif</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($customers) ?> pelanggan</span>
    </form>
    <?php if (!$customers): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('users') ?></span><h3>Belum ada pelanggan</h3><p class="muted">Tambahkan pelanggan untuk harga kelompok, penjualan tempo, dan riwayat pembelian.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Pelanggan</th><th>Jenis · kelompok</th><th class="num">Transaksi</th><th class="num">Total belanja</th><th class="num">Piutang / limit</th><th>Terakhir beli</th></tr></thead>
        <tbody>
        <?php foreach ($customers as $c): ?>
        <tr>
            <td><a href="/app/customers/list/<?= (int) $c['id'] ?>"><b><?= e($c['name']) ?></b></a><?= $c['is_active'] ? '' : ' <span class="badge off">Nonaktif</span>' ?><small class="block muted"><span class="mono"><?= e($c['code']) ?></span><?= $c['phone'] ? ' · ' . e($c['phone']) : '' ?></small></td>
            <td class="small"><?= e(Customers::TYPES[$c['type']] ?? $c['type']) ?><small class="block muted"><?= e($c['group_name'] ?? '—') ?></small></td>
            <td class="num"><?= (int) $c['trx'] ?></td>
            <td class="num"><?= rp($c['spent']) ?></td>
            <td class="num"><?= (float) $c['outstanding'] > 0 ? '<b>' . rp($c['outstanding']) . '</b>' : '—' ?><small class="block muted"><?= (float) $c['credit_limit'] > 0 ? 'limit ' . rp($c['credit_limit']) : 'tunai' ?></small></td>
            <td class="small"><?= e(format_date($c['last_purchase'])) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
