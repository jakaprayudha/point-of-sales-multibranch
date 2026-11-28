<?php
/** @var ?array $existing @var array $form @var array $result @var array $categories @var bool $canManage @var array $stock @var array $locations */
$errors = $result['errors'];
$ro = !$canManage;
$val = fn (string $k) => (string) ($form[$k] ?? '');
$lockedMode = $existing && $existing['locked_mode'];
$variants = $form['variants'] ?: [['is_active' => '1']];
$rowErrors = $form['row_errors'] ?? [];
?>
<div class="page-title">
    <?php if ($existing && $existing['photo_path']): ?><img class="thumb lg" src="/app/files/product/<?= (int) $existing['id'] ?>" alt="" width="56" height="56">
    <?php else: ?><span class="ico-tile lg"><?= icon('package') ?></span><?php endif; ?>
    <div>
        <p class="eyebrow"><a href="/app/products/catalog">← Product Catalog</a></p>
        <h1><?= $existing ? e($existing['name']) : 'Produk baru' ?></h1>
        <p class="muted"><?= $existing ? '<span class="mono">' . e($existing['code']) . '</span> · ' . e(Catalog::SELL_MODES[$existing['sell_mode']]) : 'Isi data produk dan minimal satu varian (warna/motif) dengan SKU dan harga.' ?></p>
    </div>
</div>
<?php if ($ro): ?><div class="notice info"><?= icon('lock') ?><span>Hanya Admin HO yang dapat mengubah data produk.</span></div><?php endif; ?>
<?php if ($errors || $result['row_errors']): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($errors['variants'] ?? 'Periksa kembali kolom yang ditandai.') ?></span></div><?php endif; ?>

<form method="post" action="" enctype="multipart/form-data" class="stack" id="product-form" novalidate>
    <?= csrf_field() ?>
    <fieldset class="split-layout plain"<?= $ro ? ' disabled' : '' ?>>
        <section class="panel">
            <div class="panel-head"><h2>Data produk</h2></div>
            <?= form_field('name', 'Nama produk', 'text', $val('name'), $errors['name'] ?? null, ['required' => true, 'maxlength' => 120, 'placeholder' => 'Contoh: Katun Premium']) ?>
            <?= form_field('code', 'Kode produk', 'text', $val('code'), $errors['code'] ?? null, ['required' => true, 'maxlength' => 40, 'class' => 'upper', 'autocomplete' => 'off', 'placeholder' => 'KT-001', 'data-product-code' => true], 'Dipakai sebagai awalan SKU varian.') ?>
            <?= form_select('category_id', 'Kategori', $categories, $val('category_id'), $errors['category_id'] ?? null, 'Tanpa kategori') ?>
            <?= form_field('brand', 'Brand (opsional)', 'text', $val('brand'), $errors['brand'] ?? null, ['maxlength' => 80]) ?>
            <?= form_field('material', 'Bahan / komposisi (opsional)', 'text', $val('material'), $errors['material'] ?? null, ['maxlength' => 120, 'placeholder' => '100% katun']) ?>
            <?= form_field('width_cm', 'Lebar kain, cm (opsional)', 'text', $val('width_cm') !== '' ? rtrim(rtrim($val('width_cm'), '0'), '.') : '', $errors['width_cm'] ?? null, ['inputmode' => 'decimal', 'placeholder' => '150']) ?>
            <?= form_field('gsm', 'Berat GSM (opsional)', 'text', $val('gsm') !== '' ? rtrim(rtrim($val('gsm'), '0'), '.') : '', $errors['gsm'] ?? null, ['inputmode' => 'decimal', 'placeholder' => '120']) ?>
            <?= form_field('supplier_name', 'Supplier utama (opsional)', 'text', $val('supplier_name'), $errors['supplier_name'] ?? null, ['maxlength' => 120], 'Akan terhubung ke data supplier pada modul Purchasing.') ?>
            <?= form_select('consignment_supplier_id', 'Barang titipan (konsinyasi) dari', array_column(Purchasing::suppliers((int) $user['company_id']), 'name', 'id'), $val('consignment_supplier_id'), $errors['consignment_supplier_id'] ?? null, 'Bukan barang titipan (milik sendiri)') ?>
            <div class="field"><label for="f_description">Deskripsi (opsional)</label><textarea id="f_description" name="description" rows="3" maxlength="1000"><?= e($val('description')) ?></textarea></div>
        </section>
        <div class="stack">
            <section class="panel">
                <div class="panel-head"><h2>Mode jual</h2></div>
                <fieldset class="type-cards">
                    <legend class="sr-only">Mode jual</legend>
                    <?php foreach (Catalog::SELL_MODES as $k => $label): ?>
                    <label class="type-card<?= $lockedMode && $val('sell_mode') !== $k ? ' off' : '' ?>"><input type="radio" name="sell_mode" value="<?= $k ?>" <?= $val('sell_mode') === $k ? 'checked' : '' ?> <?= $lockedMode && $val('sell_mode') !== $k ? 'disabled' : '' ?>>
                        <span class="ico-tile sm"><?= icon($k === 'length' ? 'roll' : 'package') ?></span><span><b><?= $k === 'length' ? 'Kain' : 'Satuan' ?></b><small><?= e($label) ?></small></span></label>
                    <?php endforeach; ?>
                    <?php if (isset($errors['sell_mode'])): ?><p class="error"><?= e($errors['sell_mode']) ?></p><?php endif; ?>
                    <?php if ($lockedMode): ?><p class="hint">Terkunci karena produk sudah punya stok atau transaksi.</p><?php endif; ?>
                </fieldset>
                <label class="check"><input type="checkbox" name="is_active" value="1" <?= (int) ($form['is_active'] ?? 1) ? 'checked' : '' ?>><span>Produk aktif <small>(nonaktif: tidak muncul di POS dan pesanan)</small></span></label>
            </section>
            <section class="panel">
                <div class="panel-head"><h2>Foto produk</h2></div>
                <div class="photo-box">
                    <?php if ($existing && $existing['photo_path']): ?><img src="/app/files/product/<?= (int) $existing['id'] ?>" alt="Foto <?= e($existing['name']) ?>" id="photo-preview">
                    <?php else: ?><span class="photo-ph" id="photo-ph"><?= icon('package') ?></span><img alt="" id="photo-preview" hidden><?php endif; ?>
                </div>
                <div class="field"><label for="f_photo">Unggah foto (JPG, PNG, atau WebP, maks. 2 MB)</label><input type="file" id="f_photo" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-input<?= isset($errors['photo']) ? ' aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors['photo'])): ?><p class="error"><?= e($errors['photo']) ?></p><?php endif; ?></div>
                <?php if ($existing && $existing['photo_path']): ?><label class="check"><input type="checkbox" name="remove_photo" value="1"><span>Hapus foto</span></label><?php endif; ?>
            </section>
        </div>
    </fieldset>

    <section class="panel">
        <div class="panel-head">
            <h2>Varian <small class="muted">warna, motif, dan grade dengan SKU sendiri</small></h2>
            <?php if (!$ro): ?><button type="button" class="btn btn-ghost btn-sm" data-add-variant><?= icon('plus') ?> Tambah varian</button><?php endif; ?>
        </div>
        <fieldset class="plain"<?= $ro ? ' disabled' : '' ?>>
        <div class="table-wrap">
            <table class="table variant-table">
                <thead><tr><th>Warna</th><th>Motif</th><th>Grade</th><th>SKU</th><th>Barcode</th><th class="num">Harga <span data-uom-label><?= $val('sell_mode') === 'unit' ? '/pcs' : '/m' ?></span></th><th class="num">Harga roll utuh <small class="muted">/m</small></th><th>Aktif</th></tr></thead>
                <tbody id="variant-rows">
                <?php foreach ($variants as $i => $v): $rowErr = $rowErrors[$i] ?? []; ?>
                <tr class="<?= $rowErr ? 'row-error' : '' ?>">
                    <td><input type="hidden" name="variants[<?= $i ?>][id]" value="<?= e((string) ($v['id'] ?? '')) ?>">
                        <span class="color-cell"><input type="color" value="<?= e(($v['color_hex'] ?? '') ?: '#CCCCCC') ?>" data-color-picker aria-label="Pilih warna">
                        <input type="hidden" name="variants[<?= $i ?>][color_hex]" value="<?= e((string) ($v['color_hex'] ?? '')) ?>" data-color-hex>
                        <input name="variants[<?= $i ?>][color_name]" value="<?= e((string) ($v['color_name'] ?? '')) ?>" maxlength="60" placeholder="Navy" aria-label="Nama warna" data-color-name></span>
                        <?php if ($rowErr): ?><p class="error"><?= e(implode('; ', $rowErr)) ?>.</p><?php endif; ?></td>
                    <td><input name="variants[<?= $i ?>][pattern]" value="<?= e((string) ($v['pattern'] ?? '')) ?>" maxlength="60" placeholder="Polos" aria-label="Motif"></td>
                    <td><input name="variants[<?= $i ?>][grade]" value="<?= e((string) ($v['grade'] ?? '')) ?>" maxlength="40" placeholder="A" class="narrow" aria-label="Grade"></td>
                    <td><input name="variants[<?= $i ?>][sku]" value="<?= e((string) ($v['sku'] ?? '')) ?>" maxlength="50" class="upper mono" placeholder="KT-001-NVY" aria-label="SKU" data-sku></td>
                    <td><input name="variants[<?= $i ?>][barcode]" value="<?= e((string) ($v['barcode'] ?? '')) ?>" maxlength="60" class="mono" placeholder="Otomatis" aria-label="Barcode"></td>
                    <td class="num"><input name="variants[<?= $i ?>][price]" value="<?= e(isset($v['price']) && $v['price'] !== '' ? (string) (is_numeric($v['price']) ? (int) $v['price'] : $v['price']) : '') ?>" inputmode="numeric" class="num-input" placeholder="40000" aria-label="Harga"></td>
                    <td class="num"><input name="variants[<?= $i ?>][roll_price]" value="<?= e(isset($v['roll_price']) && $v['roll_price'] !== '' && $v['roll_price'] !== null ? (string) (is_numeric($v['roll_price']) ? (int) $v['roll_price'] : $v['roll_price']) : '') ?>" inputmode="numeric" class="num-input" placeholder="—" aria-label="Harga per meter bila membeli roll utuh"></td>
                    <td><input type="hidden" name="variants[<?= $i ?>][is_active]" value="0"><input type="checkbox" name="variants[<?= $i ?>][is_active]" value="1" <?= ($v['is_active'] ?? '1') ? 'checked' : '' ?> aria-label="Varian aktif"></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($pendingPrices)): $skuById = array_column($existing['variants'] ?? [], 'sku', 'id'); ?>
        <div class="note-box"><?= icon('clock') ?><span>Menunggu persetujuan:
            <?php foreach ($pendingPrices as $vid => $fields): foreach ($fields as $field => $pr): ?>
            <b class="mono"><?= e($skuById[$vid] ?? '') ?></b> <?= e(PriceApproval::FIELDS[$field]) ?> → <?= rp($pr['new_price']) ?>;
            <?php endforeach; endforeach; ?> harga lama tetap berlaku sampai disetujui.</span></div>
        <?php endif; ?>
        <?php if (($priceLimit ?? null) !== null && $existing): ?>
        <label class="field"><span class="label">Alasan perubahan harga (bila di atas <?= e(rtrim(rtrim(number_format($priceLimit, 2, ',', ''), '0'), ',')) ?>%)</span>
            <input name="price_reason" maxlength="255" value="<?= e((string) ($form['price_reason'] ?? '')) ?>" placeholder="Contoh: harga beli naik dari supplier"></label>
        <?php endif; ?>
        <p class="hint">Barcode kosong dibuat otomatis (EAN-13 internal). Varian tidak dihapus; nonaktifkan bila tidak dijual lagi agar riwayat tetap utuh.</p>
        </fieldset>
    </section>

    <?php if ($existing && $locations): ?>
    <section class="panel">
        <div class="panel-head"><h2>Stok per lokasi</h2><span class="muted small">Stok bertambah melalui penerimaan barang di gudang (modul Inventory & Warehouse).</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Varian</th><?php foreach ($locations as $loc): ?><th class="num"><?= e($loc['name']) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($existing['variants'] as $v): ?>
                <tr><td><span class="color"><i class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></i><?= e(trim($v['color_name'] . ' ' . $v['pattern'])) ?></span><small class="mono"><?= e($v['sku']) ?></small></td>
                    <?php foreach ($locations as $lid => $loc): $s = $stock[(int) $v['id']][$lid] ?? null; ?>
                    <td class="num nowrap"><?= $s ? ($existing['sell_mode'] === 'length' ? Num::length($s[0]) . ' m<small>' . $s[1] . ' roll</small>' : Num::format($s[0]) . ' pcs') : '<span class="muted">—</span>' ?></td>
                    <?php endforeach; ?></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!$ro): ?>
    <div class="form-actions">
        <a class="btn btn-ghost" href="/app/products/catalog">Batal</a>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Produk</button>
    </div>
    <?php endif; ?>
</form>
<template id="variant-template">
    <tr>
        <td><input type="hidden" name="variants[__i__][id]" value="">
            <span class="color-cell"><input type="color" value="#CCCCCC" data-color-picker aria-label="Pilih warna"><input type="hidden" name="variants[__i__][color_hex]" value="" data-color-hex>
            <input name="variants[__i__][color_name]" maxlength="60" placeholder="Navy" aria-label="Nama warna" data-color-name></span></td>
        <td><input name="variants[__i__][pattern]" maxlength="60" placeholder="Polos" aria-label="Motif"></td>
        <td><input name="variants[__i__][grade]" maxlength="40" placeholder="A" class="narrow" aria-label="Grade"></td>
        <td><input name="variants[__i__][sku]" maxlength="50" class="upper mono" placeholder="KT-001-NVY" aria-label="SKU" data-sku></td>
        <td><input name="variants[__i__][barcode]" maxlength="60" class="mono" placeholder="Otomatis" aria-label="Barcode"></td>
        <td class="num"><input name="variants[__i__][price]" inputmode="numeric" class="num-input" placeholder="40000" aria-label="Harga"></td>
        <td class="num"><input name="variants[__i__][roll_price]" inputmode="numeric" class="num-input" placeholder="—" aria-label="Harga per meter bila membeli roll utuh"></td>
        <td><input type="hidden" name="variants[__i__][is_active]" value="0"><input type="checkbox" name="variants[__i__][is_active]" value="1" checked aria-label="Varian aktif"></td>
    </tr>
</template>
<script src="<?= e(asset('js/product.js')) ?>" defer></script>
