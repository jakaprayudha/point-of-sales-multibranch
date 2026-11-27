<?php /** @var array $pending @var array $history @var array $bins @var bool $canManage @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('warehouse') ?></span>
    <div>
        <p class="eyebrow">Warehouse</p>
        <h1>Putaway · <?= e($user['branch']['name']) ?></h1>
        <p class="muted">Pindahkan roll dari area penerimaan ke lokasi simpan (rak/bin). Scan kode roll, lalu scan atau ketik kode lokasi. Di ponsel, tombol kamera di samping kolom dapat dipakai untuk scan.<?php if (Warehouse::hasRegistry((int) $user['branch']['id'])): ?> Hanya rak terdaftar di <a href="/app/warehouse/bins">Bin Locations</a> yang diterima.<?php endif; ?></p>
    </div>
</div>
<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Belum ditempatkan</h2><span class="pill-count"><?= count($pending) ?> roll</span></div>
        <?php if (!$pending): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Semua roll sudah di lokasi simpan</h3></div>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Roll</th><th>Barang</th><th class="num">Panjang</th><th>Diterima</th></tr></thead>
            <tbody>
            <?php foreach ($pending as $r): ?>
            <tr><td><a class="mono" href="/app/inventory/rolls/<?= (int) $r['id'] ?>"><?= e($r['roll_code']) ?></a></td><td><?= e(variant_label($r)) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
                <td class="num"><?= Num::length($r['remaining_length']) ?> m</td><td class="small"><?= e(format_date($r['received_at'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($bins): ?>
        <p class="form-section">Isi lokasi simpan</p>
        <div class="bin-grid">
            <?php foreach ($bins as $b): ?><div class="bin"><b class="mono"><?= e($b['bin_location']) ?></b><small><?= (int) $b['n'] ?> roll · <?= Num::length($b['len']) ?> m</small></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Scan putaway</h2></div>
        <?php if ($canManage): ?>
        <form method="post" action="/app/warehouse/putaway" novalidate data-validate class="stack-form">
            <?= csrf_field() ?>
            <?= form_field('roll_code', 'Kode roll', 'text', '', null, ['required' => true, 'autofocus' => true, 'class' => 'upper mono', 'autocomplete' => 'off', 'placeholder' => 'Scan label roll', 'data-scan' => true]) ?>
            <?= form_field('bin', 'Lokasi simpan', 'text', (string) ($_GET['bin'] ?? ''), null, ['required' => true, 'class' => 'upper mono', 'maxlength' => 40, 'autocomplete' => 'off', 'placeholder' => 'A-01-03', 'data-scan' => true], 'Kode lokasi terakhir diingat agar scan beberapa roll ke rak yang sama lebih cepat.') ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Simpan</button>
        </form>
        <?php else: ?><p class="muted">Anda hanya dapat melihat data putaway.</p><?php endif; ?>
        <?php if ($history): ?>
        <p class="form-section">Riwayat terakhir</p>
        <ul class="activity">
            <?php foreach ($history as $h): ?>
            <li><span class="dot" aria-hidden="true"></span><div><b class="mono"><?= e($h['roll_code']) ?> → <?= e($h['to_value']) ?></b><small>dari <?= e($h['from_value'] ?? '—') ?> · <?= e(format_datetime($h['created_at'])) ?> · <?= e($h['user_name'] ?? '') ?></small></div></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>

<script src="<?= e(asset('js/scan.js')) ?>" defer></script>
