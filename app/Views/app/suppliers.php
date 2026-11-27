<?php /** @var array $suppliers @var string $q @var string $status @var bool $canManage */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow">Purchasing</p>
        <h1>Suppliers</h1>
        <p class="muted">Data pemasok: kontak, termin pembayaran, rekening, produk yang disuplai, dan hutang berjalan.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/suppliers/new"><?= icon('plus') ?> Tambah Supplier</a></div><?php endif; ?>
</div>
<section class="panel">
    <form method="get" action="/app/purchasing/suppliers" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nama, kode, kontak, atau telepon"></label>
        <label><span>Status</span><select name="status" data-autosubmit><option value="">Semua</option><option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Aktif</option><option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Nonaktif</option></select></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Cari</button>
        <span class="filters-count"><?= count($suppliers) ?> supplier</span>
    </form>
    <?php if (!$suppliers): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('users') ?></span><h3>Belum ada supplier</h3><p class="muted">Tambahkan supplier sebelum membuat Purchase Order.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Supplier</th><th>Kontak</th><th class="num">Termin</th><th class="num">PO</th><th class="num">Hutang berjalan</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($suppliers as $s): ?>
        <tr>
            <td><a href="/app/purchasing/suppliers/<?= (int) $s['id'] ?>"><b><?= e($s['name']) ?></b></a><small class="block mono muted"><?= e($s['code']) ?></small></td>
            <td class="small"><?= e($s['contact_name'] ?? '—') ?><small class="block muted"><?= e($s['phone'] ?? '') ?></small></td>
            <td class="num"><?= (int) $s['payment_terms'] ?> hari</td>
            <td class="num"><?= (int) $s['po_count'] ?></td>
            <td class="num"><?= (float) $s['outstanding'] > 0 ? '<b>' . rp($s['outstanding']) . '</b>' : '—' ?></td>
            <td><span class="badge <?= $s['is_active'] ? 'ok' : 'off' ?>"><?= $s['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
