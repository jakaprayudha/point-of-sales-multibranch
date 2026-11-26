<?php
/** @var array $user */
$first = explode(' ', trim($user['name']))[0];
$hour = (int) date('G');
$greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
$bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = $hari[(int) date('w')] . ', ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y');

$steps = [
    [true, 'Akun Super Admin dibuat', 'Anda memiliki akses ke seluruh modul.', null],
    [false, 'Lengkapi profil perusahaan', 'Nama, alamat, dan format nomor dokumen.', '/app/admin/settings'],
    [false, 'Tambah cabang dan gudang', 'Struktur wilayah, cabang, dan lokasi stok.', '/app/admin/branches'],
    [false, 'Tambah pengguna dan peran', 'Undang tim dan atur hak aksesnya.', '/app/admin/users'],
    [false, 'Siapkan produk dan varian', 'Master kain, warna, motif, UOM, dan barcode.', '/app/products/catalog'],
];
$done = count(array_filter($steps, fn ($s) => $s[0]));

$all = Modules::all();
$byPhase = [];
foreach ($all as $g => [, $items]) {
    foreach ($items as $slug => $it) {
        $byPhase[$it[2]][] = $it[0];
    }
}
?>
<div class="page-title">
    <div>
        <p class="eyebrow"><?= e($today) ?></p>
        <h1><?= e($greeting) ?>, <?= e($first) ?></h1>
        <p class="muted">Ringkasan <?= e($user['company_name']) ?>. Data penjualan dan stok akan tampil setelah modul transaksi aktif.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan">
    <?php foreach ([['Penjualan hari ini', 'chart'], ['Transaksi', 'receipt'], ['Total stok', 'roll'], ['Transfer tertunda', 'truck']] as [$label, $ic]): ?>
    <div class="stat">
        <span class="ico-tile"><?= icon($ic) ?></span>
        <div><small><?= $label ?></small><strong>—</strong><em>Belum ada data</em></div>
    </div>
    <?php endforeach; ?>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head">
            <h2>Langkah awal</h2>
            <span class="pill-count"><?= $done ?>/<?= count($steps) ?> selesai</span>
        </div>
        <div class="progress" role="progressbar" aria-valuenow="<?= $done ?>" aria-valuemin="0" aria-valuemax="<?= count($steps) ?>" aria-label="Progres setup"><i style="width:<?= round($done / count($steps) * 100) ?>%"></i></div>
        <ol class="steps">
            <?php foreach ($steps as [$ok, $title, $desc, $href]): ?>
            <li class="<?= $ok ? 'done' : '' ?>">
                <span class="step-dot"><?= $ok ? icon('check') : '' ?></span>
                <div><b><?= e($title) ?></b><small><?= e($desc) ?></small></div>
                <?php if ($href): ?><a class="btn btn-ghost btn-sm" href="<?= e($href) ?>">Buka</a><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Tahap pengembangan</h2></div>
        <ol class="phases">
            <?php foreach (Modules::PHASES as $n => $name): ?>
            <li class="<?= $n === 1 ? 'current' : '' ?>">
                <span class="phase-no"><?= $n ?></span>
                <div><b><?= e($name) ?></b><small><?= count($byPhase[$n] ?? []) ?> menu · <?= e(implode(', ', array_slice($byPhase[$n] ?? [], 0, 3))) ?><?= count($byPhase[$n] ?? []) > 3 ? ', …' : '' ?></small></div>
                <?php if ($n === 1): ?><span class="tag teal">Berjalan</span><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>
</div>

<section class="panel">
    <div class="panel-head">
        <h2>Semua modul</h2>
        <p class="muted small">Sebagai Super Admin, Anda dapat membuka seluruh modul.</p>
    </div>
    <div class="module-grid">
        <?php foreach ($all as $g => [$groupLabel, $items]):
            $visible = array_filter($items, fn ($_, $slug) => Auth::can("$g.$slug.view"), ARRAY_FILTER_USE_BOTH);
            if (!$visible) continue;
            $first = reset($visible);
        ?>
        <div class="module-card">
            <div class="module-card-head"><span class="ico-tile sm"><?= icon($first[1]) ?></span><h3><?= e($groupLabel) ?></h3></div>
            <ul>
                <?php foreach ($visible as $slug => [$label, , $phase]): ?>
                <li><a href="<?= e(Modules::href($g, $slug)) ?>"><span><?= e($label) ?></span><span class="tag">F<?= $phase ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endforeach; ?>
    </div>
</section>
