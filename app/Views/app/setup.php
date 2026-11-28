<?php
/** @var array $user @var array $steps @var string $current @var array $values @var array $errors @var bool $dismissed */
$v = fn (string $k) => (string) ($values[$k] ?? '');
$done = count(array_filter($steps, fn ($s) => $s['done']));
$keys = array_keys($steps);
$pos = array_search($current, $keys, true);
$s = $steps[$current];
$tips = [
    'profile' => 'Alamat dan telepon di struk diambil dari data cabang masing-masing; profil ini untuk dokumen kantor pusat.',
    'locations' => 'Setiap lokasi punya stok sendiri. Kode lokasi (misalnya BDG-01) dipakai di nomor dokumen dan file impor stok.',
    'users' => 'Pilih peran Admin Cabang, Kasir, atau Sales lalu tetapkan lokasinya. Pengguna wajib ganti password saat login pertama.',
    'products' => 'Unduh template, isi di Excel, lalu unggah. Pratinjau menunjukkan kesalahan per baris sebelum data disimpan.',
    'stock' => 'Kain dicatat per roll (panjang dan harga beli); barang pcs per jumlah. Kode lokasi harus sama dengan langkah 2.',
    'sale' => 'Admin cabang atau kasir membuka shift dengan modal laci, lalu memindai barang. Transaksi uji bisa di-void dari riwayat.',
];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow">Mulai</p>
        <h1>Panduan Awal</h1>
        <p class="muted">Enam langkah agar <?= e((string) $user['company_name']) ?> siap berjualan. Status tiap langkah dicek otomatis dari data.</p>
    </div>
    <div class="title-actions">
        <form method="post" action="/app/setup"><?= csrf_field() ?><input type="hidden" name="action" value="<?= $dismissed ? 'resume' : 'dismiss' ?>">
            <button class="btn btn-ghost btn-sm" type="submit"><?= $dismissed ? 'Tampilkan lagi di dashboard' : 'Sembunyikan dari dashboard' ?></button></form>
    </div>
</div>

<div class="setup-wrap">
    <section class="panel">
        <div class="panel-head"><h2>Langkah</h2><span class="pill-count"><?= $done ?>/<?= count($steps) ?> selesai</span></div>
        <div class="progress" role="progressbar" aria-valuenow="<?= $done ?>" aria-valuemin="0" aria-valuemax="<?= count($steps) ?>" aria-label="Progres panduan awal"><i style="width:<?= round($done / count($steps) * 100) ?>%"></i></div>
        <ol class="steps setup-steps">
            <?php foreach ($steps as $k => $st): ?>
            <li class="<?= $st['done'] ? 'done' : '' ?><?= $k === $current ? ' current' : '' ?>"><span class="step-dot"><?= $st['done'] ? icon('check') : '' ?></span>
                <div><a href="/app/setup?step=<?= e($k) ?>"<?= $k === $current ? ' aria-current="step"' : '' ?>><b><?= e($st['title']) ?></b></a><small><?= e($st['done'] ? 'Selesai' : $st['desc']) ?></small></div></li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="panel setup-step">
        <p class="eyebrow">Langkah <?= $pos + 1 ?> dari <?= count($steps) ?><?= $s['done'] ? ' · selesai' : '' ?></p>
        <h2><?= e($s['title']) ?></h2>
        <p><?= e($s['desc']) ?></p>
        <?php if ($current === 'profile'): ?>
        <form method="post" action="/app/setup?step=profile" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <?= form_field('company_name', 'Nama perusahaan / toko', 'text', $v('company_name'), $errors['company_name'] ?? null, ['required' => true, 'maxlength' => 160]) ?>
            <?= form_field('address', 'Alamat kantor pusat', 'text', $v('address'), $errors['address'] ?? null, ['required' => true, 'maxlength' => 255]) ?>
            <?= form_field('phone', 'Telepon', 'tel', $v('phone'), $errors['phone'] ?? null, ['maxlength' => 30, 'placeholder' => '061 1234567']) ?>
            <?= form_field('email', 'Email', 'email', $v('email'), $errors['email'] ?? null, ['maxlength' => 160]) ?>
            <?= form_field('tax_id', 'NPWP (opsional)', 'text', $v('tax_id'), $errors['tax_id'] ?? null, ['maxlength' => 40], 'Dicetak di struk bila diisi.') ?>
            <?= form_field('receipt_footer', 'Catatan kaki struk', 'text', $v('receipt_footer'), $errors['receipt_footer'] ?? null, ['maxlength' => 200]) ?>
            <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan profil</button>
            <a class="btn btn-ghost" href="/app/admin/settings">Pengaturan lengkap</a>
        </form>
        <?php else: ?>
        <p><a class="btn btn-primary" href="<?= e($s['href']) ?>"><?= e($s['cta']) ?></a>
            <?php if ($current === 'products'): ?><a class="btn btn-ghost" href="/app/admin/import?type=products&amp;template=xlsx">Unduh template</a> <a class="btn btn-ghost" href="/app/products/catalog/new">Isi manual</a><?php endif; ?>
            <?php if ($current === 'stock'): ?><a class="btn btn-ghost" href="/app/admin/import?type=stock&amp;template=xlsx">Unduh template</a><?php endif; ?></p>
        <?php endif; ?>
        <p class="note-box"><?= icon('alert') ?><span><?= e($tips[$current]) ?></span></p>
        <div class="setup-nav">
            <?php if ($pos > 0): ?><a class="btn btn-ghost btn-sm" href="/app/setup?step=<?= e($keys[$pos - 1]) ?>">← Sebelumnya</a><?php endif; ?>
            <?php if ($pos < count($keys) - 1): ?><a class="btn btn-ghost btn-sm" href="/app/setup?step=<?= e($keys[$pos + 1]) ?>">Berikutnya →</a><?php endif; ?>
        </div>
    </section>
</div>
