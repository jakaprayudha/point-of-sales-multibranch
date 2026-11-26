<?php /** @var array $categories @var array $parents @var ?array $editing @var array $errors @var bool $canManage */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('layers') ?></span>
    <div>
        <p class="eyebrow">Products</p>
        <h1>Categories</h1>
        <p class="muted">Kategori dan subkategori produk (dua tingkat). Dipakai untuk filter katalog, POS, dan laporan.</p>
    </div>
</div>
<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Daftar kategori</h2><span class="pill-count"><?= count($categories) ?> kategori</span></div>
        <?php if (!$categories): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('layers') ?></span><h3>Belum ada kategori</h3><p class="muted">Tambahkan kategori seperti Katun, Rayon, atau Aksesori.</p></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kategori</th><th class="num">Produk</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($categories as $c): ?>
                <tr>
                    <td><?= $c['depth'] ? '<span class="tree-indent" aria-hidden="true">└</span>' : '' ?><a class="row-link" href="/app/products/catalog?category=<?= (int) $c['id'] ?>&amp;status="><b><?= e($c['name']) ?></b></a><?= $c['depth'] ? '<small>Subkategori ' . e($c['parent_name']) . '</small>' : '' ?></td>
                    <td class="num"><?= (int) $c['products'] ?></td>
                    <td><span class="badge <?= $c['is_active'] ? 'ok' : 'off' ?>"><?= $c['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="actions-cell">
                        <?php if ($canManage): ?>
                        <a class="icon-btn sm" href="/app/products/categories?edit=<?= (int) $c['id'] ?>#form" title="Ubah" aria-label="Ubah <?= e($c['name']) ?>"><?= icon('tag') ?></a>
                        <form method="post" action="/app/products/categories" data-confirm="<?= e($c['is_active'] ? "Nonaktifkan kategori {$c['name']}? Produk di dalamnya tetap ada." : "Aktifkan kembali {$c['name']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="icon-btn sm <?= $c['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $c['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="<?= ($c['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e($c['name']) ?>"><?= icon('power') ?></button>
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
    <section class="panel" id="form">
        <div class="panel-head"><h2><?= $editing ? 'Ubah kategori' : 'Tambah kategori' ?></h2><?php if ($editing): ?><a class="link-btn" href="/app/products/categories">Batal</a><?php endif; ?></div>
        <form method="post" action="/app/products/categories" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <?= form_field('name', 'Nama kategori', 'text', (string) ($_POST['name'] ?? $editing['name'] ?? ''), $errors['name'] ?? null, ['required' => true, 'maxlength' => 80, 'autofocus' => (bool) $editing]) ?>
            <?= form_select('parent_id', 'Induk (opsional)', $parents, (string) ($_POST['parent_id'] ?? $editing['parent_id'] ?? ''), $errors['parent_id'] ?? null, 'Kategori utama') ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> <?= $editing ? 'Simpan Perubahan' : 'Tambah Kategori' ?></button>
        </form>
    </section>
    <?php endif; ?>
</div>
