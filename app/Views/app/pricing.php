<?php /** @var string $tab @var array $lists @var array $vouchers @var array $stores @var array $groups @var bool $canManage @var array $priceHistory @var array $promos @var array $categories */
$today = date('Y-m-d');
$period = fn ($a, $b) => ($a ? format_date($a) : 'kapan saja') . ' – ' . ($b ? format_date($b) : 'seterusnya'); ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('percent') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Pricing &amp; Promotions</h1>
        <p class="muted">Price list per cabang, kelompok pelanggan, periode, dan minimum kuantitas; diskon kategori; serta voucher. POS memakai harga terendah yang berlaku dan menyimpannya sebagai snapshot.</p>
    </div>
    <?php if ($canManage): ?><div class="title-actions"><?php if ($tab === 'lists'): ?><a class="btn btn-primary" href="/app/admin/pricing/new"><?= icon('plus') ?> Price List Baru</a><?php endif; ?></div><?php endif; ?>
</div>
<nav class="tabs" aria-label="Pricing">
    <a href="/app/admin/pricing"<?= $tab === 'lists' ? ' aria-current="page"' : '' ?>><?= icon('tag') ?> Price list</a>
    <a href="/app/admin/pricing?tab=vouchers"<?= $tab === 'vouchers' ? ' aria-current="page"' : '' ?>><?= icon('percent') ?> Voucher</a>
    <a href="/app/admin/pricing?tab=promos"<?= $tab === 'promos' ? ' aria-current="page"' : '' ?>><?= icon('layers') ?> Promo otomatis</a>
</nav>

<?php if ($tab === 'lists'): ?>
<section class="panel">
    <?php if (!$lists): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('tag') ?></span><h3>Belum ada price list</h3><p class="muted">Contoh: harga grosir untuk kelompok Grosir, promo akhir tahun diskon 15% kategori Katun, atau harga khusus pembelian minimal 50 m.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Price list</th><th>Berlaku untuk</th><th>Periode</th><th class="num">Item</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($lists as $l): $running = $l['is_active'] && (!$l['starts_on'] || $l['starts_on'] <= $today) && (!$l['ends_on'] || $l['ends_on'] >= $today); ?>
        <tr>
            <td><a href="/app/admin/pricing/<?= (int) $l['id'] ?>"><b><?= e($l['name']) ?></b></a></td>
            <td class="small"><?= e($l['branch_name'] ?? 'Semua cabang') ?> · <?= e($l['group_name'] ?? 'semua pelanggan') ?></td>
            <td class="small"><?= e($period($l['starts_on'], $l['ends_on'])) ?></td>
            <td class="num"><?= (int) $l['items'] ?></td>
            <td><?= !$l['is_active'] ? '<span class="badge off">Nonaktif</span>' : ($running ? '<span class="badge ok">Berlaku</span>' : '<span class="badge warn">Di luar periode</span>') ?></td>
            <td class="actions-cell"><?php if ($canManage): ?><form method="post" action="/app/admin/pricing"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_list"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                <button class="icon-btn sm <?= $l['is_active'] ? 'danger' : 'success' ?>" type="submit" title="<?= $l['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>" aria-label="<?= $l['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> <?= e($l['name']) ?>"><?= icon('power') ?></button></form><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <p class="note-box"><?= icon('shield') ?><span>Urutan harga: harga dasar varian, diskon kelompok pelanggan, lalu price list yang cocok (cabang, kelompok, periode, minimum qty). Yang termurah dipakai. Voucher memotong total setelah itu. Batas diskon peran hanya berlaku untuk diskon manual kasir.</span></p>
</section>
<?php if ($priceHistory): ?>
<section class="panel">
    <div class="panel-head"><h2>Histori perubahan harga</h2></div>
    <ul class="activity">
        <?php foreach ($priceHistory as $h): $m = json_decode((string) $h['meta'], true) ?: []; ?>
        <li><span class="dot" aria-hidden="true"></span><div><b><?= e(Audit::label($h['action'])) ?><?= isset($m['sku']) ? ' · ' . e($m['sku']) . ': ' . rp($m['from'] ?? 0) . ' → ' . rp($m['to'] ?? 0) : (isset($m['name']) ? ' · ' . e($m['name']) : '') ?></b>
            <small><?= e(format_datetime($h['created_at'])) ?> · <?= e($h['user_name'] ?? '') ?></small></div></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php elseif ($tab === 'vouchers'): ?>
<div class="split-layout">
    <section class="panel">
        <?php if (!$vouchers): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('percent') ?></span><h3>Belum ada voucher</h3></div>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Kode</th><th>Potongan</th><th>Syarat</th><th>Periode</th><th class="num">Dipakai</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($vouchers as $v): ?>
            <tr>
                <td><b class="mono"><?= e($v['code']) ?></b><?= $v['description'] ? '<small class="block muted">' . e($v['description']) . '</small>' : '' ?></td>
                <td><?= $v['kind'] === 'percent' ? str_replace('.', ',', rtrim(rtrim($v['value'], '0'), '.')) . '%' . ($v['max_discount'] ? ' <small class="muted">maks ' . rp($v['max_discount']) . '</small>' : '') : rp($v['value']) ?></td>
                <td class="small"><?= (float) $v['min_purchase'] ? 'min. ' . rp($v['min_purchase']) : '—' ?></td>
                <td class="small"><?= e($period($v['starts_on'], $v['ends_on'])) ?></td>
                <td class="num"><?= (int) $v['used_count'] ?><?= $v['usage_limit'] !== null ? ' / ' . (int) $v['usage_limit'] : '' ?></td>
                <td class="actions-cell"><span class="badge <?= $v['is_active'] ? 'ok' : 'off' ?>"><?= $v['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
                    <?php if ($canManage): ?><form method="post" action="/app/admin/pricing"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_voucher"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                    <button class="icon-btn sm" type="submit" aria-label="Ubah status <?= e($v['code']) ?>"><?= icon('power') ?></button></form><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($canManage): ?>
    <section class="panel">
        <div class="panel-head"><h2>Voucher baru</h2></div>
        <form method="post" action="/app/admin/pricing" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="voucher">
            <?= form_field('code', 'Kode voucher', 'text', '', null, ['required' => true, 'maxlength' => 30, 'class' => 'upper mono', 'placeholder' => 'LEBARAN10']) ?>
            <?= form_field('description', 'Deskripsi', 'text', '', null, ['maxlength' => 160]) ?>
            <div class="field-row">
                <?= form_select('kind', 'Jenis', Pricing::VOUCHER_KINDS, 'percent') ?>
                <?= form_field('value', 'Nilai', 'text', '', null, ['required' => true, 'inputmode' => 'decimal', 'placeholder' => '10 atau 25000']) ?>
            </div>
            <div class="field-row">
                <?= form_field('max_discount', 'Maks. potongan (Rp)', 'text', '', null, ['inputmode' => 'numeric', 'placeholder' => 'Opsional']) ?>
                <?= form_field('min_purchase', 'Min. belanja (Rp)', 'text', '0', null, ['inputmode' => 'numeric']) ?>
            </div>
            <div class="field-row">
                <?= form_field('starts_on', 'Mulai', 'date', '') ?>
                <?= form_field('ends_on', 'Sampai', 'date', '') ?>
            </div>
            <?= form_field('usage_limit', 'Batas pemakaian', 'text', '', null, ['inputmode' => 'numeric', 'placeholder' => 'Tanpa batas']) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('plus') ?> Buat Voucher</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php elseif ($tab === 'promos'): ?>
<div class="split-layout">
    <section class="panel">
        <?php if (!$promos): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('layers') ?></span><h3>Belum ada promo otomatis</h3><p class="muted">Promo dihitung otomatis di POS tanpa kode: beli X dapat Y, paket kain + aksesoris, atau happy hour.</p></div>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Promo</th><th>Aturan</th><th>Berlaku</th><th class="num">Dipakai</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($promos as $p): ?>
            <tr>
                <td><b><?= e($p['name']) ?></b><small class="block muted"><?= e(Promotions::KINDS[$p['kind']] ?? $p['kind']) ?></small></td>
                <td class="small"><?= e(Promotions::describe($p, $categories)) ?></td>
                <td class="small"><?= e($p['branch_name'] ?? 'Semua cabang') ?><?= $p['days'] ? ' · ' . e(implode(', ', array_map(fn ($d) => Promotions::DAYS[(int) $d], explode(',', $p['days'])))) : '' ?>
                    <?= $p['time_from'] ? ' · ' . e(substr($p['time_from'], 0, 5) . '–' . substr($p['time_to'], 0, 5)) : '' ?><small class="block muted"><?= e($period($p['starts_on'], $p['ends_on'])) ?></small></td>
                <td class="num"><?= (int) $p['used'] ?><small class="block muted"><?= rp($p['given']) ?></small></td>
                <td class="actions-cell"><span class="badge <?= $p['is_active'] ? 'ok' : 'off' ?>"><?= $p['is_active'] ? 'Aktif' : 'Nonaktif' ?></span>
                    <?php if ($canManage): ?><form method="post" action="/app/admin/pricing"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_promo"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button class="icon-btn sm" type="submit" aria-label="Ubah status <?= e($p['name']) ?>"><?= icon('power') ?></button></form><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
        <p class="note-box"><?= icon('shield') ?><span>Satu barang di keranjang mendapat satu promo: paket diproses lebih dulu, lalu beli X dapat Y (unit termurah yang didiskon), lalu happy hour. Promo memotong sebelum diskon kasir dan voucher, dan tidak dihitung dalam batas diskon peran.</span></p>
    </section>
    <?php if ($canManage): ?>
    <section class="panel">
        <div class="panel-head"><h2>Promo baru</h2></div>
        <form method="post" action="/app/admin/pricing" class="stack-form" novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="promo">
            <?= form_field('name', 'Nama promo', 'text', '', null, ['required' => true, 'maxlength' => 80, 'placeholder' => 'Beli 3 m gratis 1 m']) ?>
            <?= form_select('kind', 'Jenis', Promotions::KINDS, 'bxgy') ?>
            <p class="form-section">Barang (komponen 1)</p>
            <div class="field-row">
                <?= form_select('category_id', 'Kategori', $categories, '', null, 'Semua barang') ?>
                <?= form_field('product_code', 'atau kode produk', 'text', '', null, ['maxlength' => 40, 'class' => 'upper mono']) ?>
            </div>
            <div class="field-row">
                <?= form_field('buy', 'Beli X / jumlah komponen 1', 'text', '', null, ['inputmode' => 'decimal'], 'meter atau pcs') ?>
                <?= form_field('get', 'Dapat Y / jumlah komponen 2', 'text', '', null, ['inputmode' => 'decimal']) ?>
            </div>
            <p class="form-section">Komponen 2 (khusus paket)</p>
            <div class="field-row">
                <?= form_select('b_category_id', 'Kategori', $categories, '', null, 'Semua barang') ?>
                <?= form_field('b_product_code', 'atau kode produk', 'text', '', null, ['maxlength' => 40, 'class' => 'upper mono']) ?>
            </div>
            <p class="form-section">Potongan</p>
            <div class="field-row">
                <?= form_field('pct', 'Diskon (%)', 'text', '100', null, ['inputmode' => 'decimal'], 'Beli X dapat Y: 100 = gratis') ?>
                <?= form_field('amount', 'atau potongan per paket (Rp)', 'text', '', null, ['inputmode' => 'numeric']) ?>
            </div>
            <p class="form-section">Waktu & cabang</p>
            <?= form_select('branch_id', 'Cabang', array_column($stores, 'name', 'id'), '', null, 'Semua cabang') ?>
            <fieldset class="plain"><legend class="small">Hari (kosong = setiap hari)</legend>
                <div class="chips"><?php foreach (Promotions::DAYS as $d => $label): ?><label class="check"><input type="checkbox" name="days[]" value="<?= $d ?>"> <span><?= $label ?></span></label><?php endforeach; ?></div></fieldset>
            <div class="field-row">
                <?= form_field('time_from', 'Jam mulai', 'time', '', null, [], 'Wajib untuk happy hour') ?>
                <?= form_field('time_to', 'Jam selesai', 'time') ?>
            </div>
            <div class="field-row">
                <?= form_field('starts_on', 'Mulai tanggal', 'date') ?>
                <?= form_field('ends_on', 'Sampai tanggal', 'date') ?>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Simpan promo</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>
