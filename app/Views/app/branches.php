<?php
/** @var array $branches @var array $regions @var array $errors @var array $old @var bool $canManage @var array $user */
$groups = ['store' => [], 'warehouse' => []];
foreach ($branches as $b) {
    $groups[Company::kind($b['type'])][] = $b;
}
$groupInfo = [
    'store' => ['Cabang', 'store', 'Lokasi penjualan: POS, pesanan, retur, pelanggan, dan kas kasir.'],
    'warehouse' => ['Gudang', 'warehouse', 'Lokasi pembelian dan stok: PO, penerimaan barang, stok per roll, opname, dan pengiriman ke cabang.'],
];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('pin') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Cabang &amp; Gudang</h1>
        <p class="muted">Cabang dipakai untuk penjualan, gudang dipakai untuk pembelian dan stok. Setiap lokasi menyimpan datanya sendiri dan memiliki admin sendiri.</p>
    </div>
</div>

<div class="split-layout">
    <div class="stack">
        <?php foreach ($groups as $kind => $list): [$title, $ic, $desc] = $groupInfo[$kind]; ?>
        <section class="panel">
            <div class="panel-head">
                <div class="head-with-icon"><span class="ico-tile sm <?= $kind ?>"><?= icon($ic) ?></span><div><h2><?= $title ?></h2><p class="muted small"><?= $desc ?></p></div></div>
                <span class="pill-count"><?= count($list) ?> lokasi</span>
            </div>
            <?php if (!$list): ?>
            <p class="muted empty-line">Belum ada <?= strtolower($title) ?>.<?php if ($canManage): ?> <a href="#tambah" data-pick-type="<?= $kind === 'store' ? 'branch' : 'central_warehouse' ?>">Buka <?= strtolower($title) ?> baru</a><?php endif; ?></p>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th><?= $title ?></th><th>Wilayah</th><th><?= $kind === 'store' ? 'Admin Cabang' : 'Admin Gudang' ?></th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                    <tbody>
                    <?php foreach ($list as $b): ?>
                    <tr>
                        <td>
                            <div class="person"><span class="ico-tile sm <?= $kind ?>"><?= icon($ic) ?></span>
                            <div><a class="row-link" href="/app/admin/branches/<?= (int) $b['id'] ?>"><b><?= e($b['name']) ?></b></a><small><span class="mono"><?= e($b['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$b['type']] ?? $b['type']) ?></small></div></div>
                        </td>
                        <td><?= e($b['region'] ?: '—') ?></td>
                        <td><?= (int) $b['active_admins'] ?><small>dari <?= (int) $b['admins'] ?> akun</small></td>
                        <td><span class="badge <?= $b['is_active'] ? 'ok' : 'off' ?>"><?= $b['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                        <td class="actions-cell">
                            <?php if ($b['is_active']): ?>
                            <form method="post" action="/app/branch/switch">
                                <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="/app/overview/cabang">
                                <button class="btn btn-ghost btn-sm" type="submit" title="Lihat data lokasi ini"><?= icon('arrow') ?> Masuk</button>
                            </form>
                            <?php endif; ?>
                            <a class="icon-btn sm" href="/app/admin/branches/<?= (int) $b['id'] ?>" title="Detail dan admin" aria-label="Detail <?= e($b['name']) ?>"><?= icon('users') ?></a>
                            <?php if ($canManage): ?>
                            <form method="post" action="/app/admin/branches" data-confirm="<?= e($b['is_active'] ? "Nonaktifkan {$b['name']}? Admin di lokasi ini tidak dapat login." : "Aktifkan kembali {$b['name']}?") ?>">
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                <button class="icon-btn sm <?= $b['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $b['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="<?= ($b['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e($b['name']) ?>"><?= icon('power') ?></button>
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
        <?php endforeach; ?>
    </div>

    <?php if ($canManage): ?>
    <section class="panel" id="tambah">
        <div class="panel-head"><h2>Buka lokasi baru</h2></div>
        <?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
        <form method="post" action="/app/admin/branches#tambah" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <fieldset class="type-cards">
                <legend>Jenis lokasi</legend>
                <?php foreach (Company::BRANCH_TYPES as $value => $label): $k = Company::kind($value); ?>
                <label class="type-card">
                    <input type="radio" name="type" value="<?= $value ?>" <?= ($old['type'] ?? 'branch') === $value ? 'checked' : '' ?>>
                    <span class="ico-tile sm <?= $k ?>"><?= icon($k === 'store' ? 'store' : 'warehouse') ?></span>
                    <span><b><?= e($label) ?></b><small><?= e(Company::TYPE_PURPOSE[$value]) ?></small></span>
                </label>
                <?php endforeach; ?>
                <?php if (isset($errors['type'])): ?><p class="error"><?= e($errors['type']) ?></p><?php endif; ?>
            </fieldset>
            <?= form_field('name', 'Nama lokasi', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'placeholder' => 'Contoh: Cabang Bandung']) ?>
            <?= form_field('code', 'Kode', 'text', $old['code'] ?? '', $errors['code'] ?? null, ['required' => true, 'maxlength' => 30, 'class' => 'upper', 'autocomplete' => 'off', 'spellcheck' => 'false', 'placeholder' => 'BDG-01'], 'Unik di perusahaan ini. Huruf besar, angka, atau tanda hubung.') ?>
            <?= form_field('region', 'Wilayah (opsional)', 'text', $old['region'] ?? '', $errors['region'] ?? null, ['maxlength' => 80, 'list' => 'region-list', 'placeholder' => 'Contoh: Jawa Barat']) ?>
            <datalist id="region-list"><?php foreach ($regions as $r): ?><option value="<?= e($r) ?>"><?php endforeach; ?></datalist>
            <?= form_field('address', 'Alamat (opsional)', 'text', $old['address'] ?? '', $errors['address'] ?? null, ['maxlength' => 255]) ?>
            <?= form_field('phone', 'Telepon (opsional)', 'tel', $old['phone'] ?? '', $errors['phone'] ?? null, ['maxlength' => 30]) ?>
            <?= form_field('opened_at', 'Tanggal buka (opsional)', 'date', $old['opened_at'] ?? '', $errors['opened_at'] ?? null) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buka Lokasi</button>
        </form>
    </section>
    <?php endif; ?>
</div>
