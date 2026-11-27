<?php
/** @var ?array $list @var array $old @var ?string $error @var array $stores @var array $groups @var array $categories @var bool $canManage @var array $user */
$items = $old['items'] ?? [];
// Data tampilan untuk item lama (dari DB) atau kiriman form yang gagal.
$vids = [];
foreach ($items as $it) {
    $t = (string) ($it['target'] ?? (isset($it['variant_id']) && $it['variant_id'] ? 'v' . $it['variant_id'] : (isset($it['category_id']) && $it['category_id'] ? 'c' . $it['category_id'] : '')));
    if (str_starts_with($t, 'v')) {
        $vids[] = (int) substr($t, 1);
    }
}
$vars = Catalog::variantsById((int) $user['company_id'], $vids);
$trim = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim((string) $v, '0'), '.');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('tag') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/admin/pricing">← Pricing &amp; Promotions</a></p>
        <h1><?= $list ? e($list['name']) : 'Price List Baru' ?></h1>
        <p class="muted">Isi harga khusus per varian (per meter untuk kain) atau diskon persen untuk satu kategori. Minimum qty dalam meter/pcs per baris transaksi.</p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/admin/pricing/<?= $list ? (int) $list['id'] : 'new' ?>" novalidate>
    <?= csrf_field() ?>
    <fieldset class="plain" <?= $canManage ? '' : 'disabled' ?>>
    <section class="panel">
        <div class="field-row">
            <?= form_field('name', 'Nama price list', 'text', (string) $old['name'], null, ['required' => true, 'maxlength' => 120, 'placeholder' => 'Contoh: Harga Grosir 2026']) ?>
            <div class="field"><label for="f_branch_id">Cabang</label><select id="f_branch_id" name="branch_id"><option value="">Semua cabang</option>
                <?php foreach ($stores as $b): ?><option value="<?= (int) $b['id'] ?>"<?= (string) $old['branch_id'] === (string) $b['id'] ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></div>
        </div>
        <div class="field-row three">
            <div class="field"><label for="f_customer_group_id">Kelompok pelanggan</label><select id="f_customer_group_id" name="customer_group_id"><option value="">Semua pelanggan</option>
                <?php foreach ($groups as $g): ?><option value="<?= (int) $g['id'] ?>"<?= (string) $old['customer_group_id'] === (string) $g['id'] ? ' selected' : '' ?>><?= e($g['name']) ?></option><?php endforeach; ?></select></div>
            <?= form_field('starts_on', 'Mulai berlaku', 'date', (string) $old['starts_on']) ?>
            <?= form_field('ends_on', 'Sampai', 'date', (string) $old['ends_on']) ?>
        </div>
        <label class="check"><input type="checkbox" name="is_active" value="1"<?= !empty($old['is_active']) ? ' checked' : '' ?>><span>Aktif</span></label>
    </section>
    <section class="panel doc-lines" data-doc-lines data-mode="price">
        <div class="panel-head"><h2>Harga</h2></div>
        <div class="field-row">
            <div class="line-search"><label class="field"><span class="label">Harga khusus varian</span><input data-line-search placeholder="Cari SKU, produk, atau warna" autocomplete="off"></label><div class="line-results" data-line-results hidden></div></div>
            <div class="field"><span class="label">Diskon kategori</span><span class="voucher-row"><select data-cat-select><option value="">Pilih kategori…</option>
                <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"><?= e($name) ?></option><?php endforeach; ?></select><button type="button" class="btn btn-ghost btn-sm" data-add-cat>Tambah</button></span></div>
        </div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Varian / kategori</th><th class="num">Harga dasar</th><th class="num">Min. qty</th><th class="num">Harga khusus</th><th class="num">atau diskon %</th><th></th></tr></thead>
            <tbody data-line-rows>
            <?php foreach (array_values($items) as $i => $it):
                $target = (string) ($it['target'] ?? (!empty($it['variant_id']) ? 'v' . $it['variant_id'] : (!empty($it['category_id']) ? 'c' . $it['category_id'] : '')));
                $isVar = str_starts_with($target, 'v');
                $v = $isVar ? ($vars[(int) substr($target, 1)] ?? null) : null;
                $label = $isVar ? ($v ? variant_label($v) : 'Varian') : 'Kategori: ' . ($categories[(int) substr($target, 1)] ?? ($it['category_name'] ?? ''));
            ?>
            <tr><td><?= $isVar && $v ? '<span class="sw" style="background:' . e($v['color_hex'] ?: '#ccc') . '"></span> ' : '' ?><?= e($label) ?> <?= $v ? '<small class="mono muted">' . e($v['sku']) . '</small>' : '' ?><input type="hidden" name="items[<?= $i ?>][target]" value="<?= e($target) ?>"></td>
                <td class="num muted"><?= $v ? rp($v['price']) : '—' ?></td>
                <td class="num"><input name="items[<?= $i ?>][min_qty]" value="<?= e($trim($it['min_qty'] ?? '0')) ?>" inputmode="decimal" class="num-in sm"></td>
                <td class="num"><?php if ($isVar): ?><input name="items[<?= $i ?>][price]" value="<?= e($it['price'] !== null && $it['price'] !== '' ? (string) (int) $it['price'] : '') ?>" inputmode="numeric" class="num-in"><?php else: ?>—<?php endif; ?></td>
                <td class="num"><input name="items[<?= $i ?>][discount_pct]" value="<?= e($trim($it['discount_pct'] ?? '')) ?>" inputmode="decimal" class="num-in sm"></td>
                <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="muted small" data-line-empty>Belum ada harga. Cari varian atau pilih kategori.</p>
        <template data-line-template><tr><td><span class="sw" style="background:__hex__"></span> __label__ <small class="mono muted">__sku__</small><input type="hidden" name="items[__i__][target]" value="__target__" data-variant></td>
            <td class="num muted">__price__</td>
            <td class="num"><input name="items[__i__][min_qty]" value="0" inputmode="decimal" class="num-in sm"></td>
            <td class="num"><input data-only="length" name="items[__i__][price]" inputmode="numeric" class="num-in" placeholder="Rp/m"><input data-only="unit" name="items[__i__][price]" inputmode="numeric" class="num-in" placeholder="Rp/pcs"></td>
            <td class="num"><input name="items[__i__][discount_pct]" inputmode="decimal" class="num-in sm" placeholder="%"></td>
            <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr></template>
    </section>
    </fieldset>
    <?php if ($canManage): ?><div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Price List</button><a class="btn btn-ghost" href="/app/admin/pricing">Batal</a></div><?php endif; ?>
</form>
<script src="<?= e(asset('js/doc-lines.js')) ?>" defer></script>
