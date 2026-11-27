<?php /** @var array $groups @var ?array $edit @var bool $canManage */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('layers') ?></span>
    <div>
        <p class="eyebrow">Customers</p>
        <h1>Customer Groups</h1>
        <p class="muted">Kelompok pelanggan untuk harga: diskon otomatis untuk semua barang, dan price list khusus kelompok di Pricing &amp; Promotions.</p>
    </div>
</div>
<div class="split-layout">
    <section class="panel">
        <?php if (!$groups): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('layers') ?></span><h3>Belum ada kelompok</h3><p class="muted">Contoh: Grosir, Reseller, Penjahit langganan.</p></div>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kelompok</th><th class="num">Diskon</th><th class="num">Anggota</th><th class="num">Price list</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($groups as $g): ?>
            <tr>
                <td><b><?= e($g['name']) ?></b><?= $g['description'] ? '<small class="block muted">' . e($g['description']) . '</small>' : '' ?></td>
                <td class="num"><?= (float) $g['discount_pct'] ? str_replace('.', ',', rtrim(rtrim($g['discount_pct'], '0'), '.')) . '%' : '—' ?></td>
                <td class="num"><a href="/app/customers/list?group=<?= (int) $g['id'] ?>"><?= (int) $g['members'] ?></a></td>
                <td class="num"><?= (int) $g['price_lists'] ?: '—' ?></td>
                <td><span class="badge <?= $g['is_active'] ? 'ok' : 'off' ?>"><?= $g['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                <td class="actions-cell"><?php if ($canManage): ?>
                    <a class="icon-btn sm" href="/app/customers/groups?edit=<?= (int) $g['id'] ?>" title="Ubah" aria-label="Ubah <?= e($g['name']) ?>"><?= icon('tag') ?></a>
                    <form method="post" action="/app/customers/groups"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                        <button class="icon-btn sm <?= $g['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $g['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="<?= $g['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> <?= e($g['name']) ?>"><?= icon('power') ?></button></form>
                <?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($canManage): ?>
    <section class="panel">
        <div class="panel-head"><h2><?= $edit ? 'Ubah ' . e($edit['name']) : 'Kelompok baru' ?></h2></div>
        <form method="post" action="/app/customers/groups" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= $edit ? (int) $edit['id'] : '' ?>">
            <?= form_field('name', 'Nama kelompok', 'text', $edit['name'] ?? '', null, ['required' => true, 'maxlength' => 80, 'placeholder' => 'Contoh: Grosir']) ?>
            <?= form_field('discount_pct', 'Diskon otomatis (%)', 'text', $edit ? rtrim(rtrim($edit['discount_pct'], '0'), '.') : '0', null, ['inputmode' => 'decimal', 'maxlength' => 6], 'Dipakai bila lebih murah dari harga lain yang berlaku.') ?>
            <?= form_field('description', 'Deskripsi', 'text', $edit['description'] ?? '', null, ['maxlength' => 255]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Simpan</button>
            <?php if ($edit): ?><a class="btn btn-ghost btn-block" href="/app/customers/groups">Batal</a><?php endif; ?>
        </form>
    </section>
    <?php endif; ?>
</div>
