<?php /** @var array $module @var array $companies @var array $errors @var array $old */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('store') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>Perusahaan Klien</h1>
        <p class="muted">Setiap perusahaan memiliki data, cabang, dan pengguna sendiri. Admin Head Office dibuat per perusahaan.</p>
    </div>
</div>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Daftar perusahaan</h2><span class="pill-count"><?= count($companies) ?> perusahaan</span></div>
        <?php if (!$companies): ?>
        <div class="empty compact">
            <span class="empty-ico"><?= icon('store') ?></span>
            <h3>Belum ada perusahaan klien</h3>
            <p class="muted">Tambahkan perusahaan pertama melalui form di samping.</p>
        </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Perusahaan</th><th>Cabang</th><th>Pengguna</th><th>Status</th><th>Dibuat</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                <?php foreach ($companies as $c): ?>
                <tr>
                    <td><b><?= e($c['name']) ?></b><small class="mono"><?= e($c['code']) ?></small></td>
                    <td><a href="/app/platform/branches?company=<?= (int) $c['id'] ?>"><?= (int) $c['branches'] ?> lokasi</a></td>
                    <td><a href="/app/platform/users?company=<?= (int) $c['id'] ?>"><?= (int) $c['active_admins'] ?> aktif</a><small>dari <?= (int) $c['admins'] ?> akun</small></td>
                    <td><span class="badge <?= $c['is_active'] ? 'ok' : 'off' ?>"><?= $c['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="nowrap"><?= e(format_datetime($c['created_at'])) ?></td>
                    <td class="actions-cell">
                        <a class="icon-btn sm" href="/app/platform/admins?company=<?= (int) $c['id'] ?>#tambah" title="Buat Admin HO" aria-label="Buat Admin HO untuk <?= e($c['name']) ?>"><?= icon('plus') ?></a>
                        <form method="post" action="/app/platform/companies" data-confirm="<?= e($c['is_active'] ? "Nonaktifkan {$c['name']}? Semua penggunanya tidak dapat login." : "Aktifkan kembali {$c['name']}?") ?>">
                            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="icon-btn sm <?= $c['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $c['is_active'] ? 'Nonaktifkan perusahaan' : 'Aktifkan perusahaan' ?>" aria-label="<?= ($c['is_active'] ? 'Nonaktifkan ' : 'Aktifkan ') . e($c['name']) ?>"><?= icon('power') ?></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <section class="panel" id="tambah">
        <div class="panel-head"><h2>Tambah perusahaan</h2></div>
        <?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
        <form method="post" action="/app/platform/companies#tambah" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <?= form_field('name', 'Nama perusahaan', 'text', $old['name'] ?? '', $errors['name'] ?? null, ['required' => true, 'maxlength' => 160]) ?>
            <?= form_field('code', 'Kode perusahaan', 'text', $old['code'] ?? '', $errors['code'] ?? null, ['required' => true, 'maxlength' => 30, 'class' => 'upper', 'autocomplete' => 'off', 'spellcheck' => 'false'], 'Singkat dan unik, misalnya <code>KAIN-NUSA</code>. Huruf besar, angka, atau tanda hubung.') ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Tambah Perusahaan</button>
        </form>
        <p class="note-box"><?= icon('shield') ?><span>Peran <b>HO Admin</b> dibuat otomatis untuk perusahaan baru, dengan akses ke semua modul operasional perusahaan tersebut.</span></p>
    </section>
</div>
