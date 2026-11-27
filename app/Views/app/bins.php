<?php
/** @var array $user @var array $bins @var bool $canManage */
$registered = array_filter($bins, fn ($b) => $b['registered']);
$unregistered = array_filter($bins, fn ($b) => !$b['registered']);
$zones = [];
foreach ($registered as $b) {
    $zones[$b['zone'] ?: '—'][] = $b;
}
$full = count(array_filter($registered, fn ($b) => $b['capacity_rolls'] && $b['rolls'] >= $b['capacity_rolls']));
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('grid') ?></span>
    <div>
        <p class="eyebrow">Warehouse</p>
        <h1>Bin Locations · <?= e($user['branch']['name']) ?></h1>
        <p class="muted">Master lokasi rak dengan zona dan kapasitas roll. Setelah ada rak terdaftar, putaway hanya menerima rak yang terdaftar dan aktif, dan menolak rak yang sudah penuh.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan rak">
    <div class="stat"><span class="ico-tile warehouse"><?= icon('grid') ?></span><div><small>Rak terdaftar</small><strong><?= count($registered) ?></strong><em><?= count($zones) ?> zona</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('roll') ?></span><div><small>Roll di rak</small><strong><?= Num::format(array_sum(array_column($bins, 'rolls'))) ?></strong><em><?= Num::length(array_reduce($bins, fn ($c, $b) => bcadd($c, (string) $b['meters'], 3), '0')) ?> m</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('alert') ?></span><div><small>Rak penuh</small><strong><?= $full ?></strong><em>sesuai kapasitas</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('pin') ?></span><div><small>Lokasi belum terdaftar</small><strong><?= count($unregistered) ?></strong><em>dipakai roll, tidak ada di master</em></div></div>
</section>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Okupansi rak</h2></div>
        <?php if (!$bins): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('grid') ?></span><h3>Belum ada rak</h3><p class="muted">Buat rak dari pola di samping, misalnya zona A dengan 5 rak × 3 tingkat.</p></div>
        <?php endif; ?>
        <?php foreach ($zones as $zone => $list): ?>
        <p class="form-section">Zona <?= e($zone) ?></p>
        <div class="bin-grid">
            <?php foreach ($list as $b): $pct = $b['capacity_rolls'] ? min(100, round($b['rolls'] / $b['capacity_rolls'] * 100)) : null; ?>
            <div class="bin<?= !$b['is_active'] ? ' off' : '' ?><?= $pct !== null && $pct >= 100 ? ' full' : '' ?>">
                <b class="mono"><?= e($b['code']) ?></b>
                <small><?= (int) $b['rolls'] ?><?= $b['capacity_rolls'] ? '/' . (int) $b['capacity_rolls'] : '' ?> roll · <?= Num::length($b['meters']) ?> m</small>
                <?php if ($pct !== null): ?><span class="meter" aria-label="Terisi <?= $pct ?>%"><i style="width:<?= $pct ?>%"></i></span><?php endif; ?>
                <?php if ($canManage): ?>
                <form method="post" action="/app/warehouse/bins"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <button class="link-btn small" type="submit"><?= $b['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button></form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
        <?php if ($unregistered): ?>
        <p class="form-section">Belum terdaftar</p>
        <div class="bin-grid">
            <?php foreach ($unregistered as $b): ?>
            <div class="bin warn"><b class="mono"><?= e($b['code']) ?></b><small><?= (int) $b['rolls'] ?> roll · <?= Num::length($b['meters']) ?> m</small></div>
            <?php endforeach; ?>
        </div>
        <p class="note-box"><?= icon('alert') ?><span>Daftarkan lokasi ini atau pindahkan rollnya lewat Putaway agar semua roll berada di rak terdaftar.</span></p>
        <?php endif; ?>
    </section>
    <?php if ($canManage): ?>
    <section class="panel">
        <div class="panel-head"><h2>Buat dari pola</h2></div>
        <form method="post" action="/app/warehouse/bins" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="generate">
            <div class="field-row">
                <?= form_field('zone', 'Zona', 'text', 'A', null, ['required' => true, 'maxlength' => 6, 'class' => 'upper mono']) ?>
                <?= form_field('racks', 'Jumlah rak', 'number', '5', null, ['required' => true, 'min' => 1, 'max' => 99]) ?>
                <?= form_field('levels', 'Tingkat', 'number', '3', null, ['required' => true, 'min' => 1, 'max' => 9]) ?>
            </div>
            <?= form_field('capacity', 'Kapasitas per rak (roll)', 'number', '12', null, ['min' => 1, 'max' => 9999], 'Hasil: A-01-1 … A-05-3. Kosongkan kapasitas bila tidak dibatasi.') ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buat rak</button>
        </form>
        <p class="form-section">Tambah / ubah satu rak</p>
        <form method="post" action="/app/warehouse/bins" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="save">
            <div class="field-row">
                <?= form_field('code', 'Kode rak', 'text', '', null, ['required' => true, 'maxlength' => 40, 'class' => 'upper mono', 'placeholder' => 'B-01-1']) ?>
                <?= form_field('zone', 'Zona', 'text', '', null, ['maxlength' => 40, 'class' => 'upper mono']) ?>
            </div>
            <?= form_field('capacity', 'Kapasitas (roll)', 'number', '', null, ['min' => 1, 'max' => 9999]) ?>
            <?= form_field('note', 'Catatan', 'text', '', null, ['maxlength' => 160, 'placeholder' => 'Contoh: khusus kain satin']) ?>
            <button class="btn btn-ghost btn-block" type="submit"><?= icon('check') ?> Simpan rak</button>
        </form>
    </section>
    <?php endif; ?>
</div>
