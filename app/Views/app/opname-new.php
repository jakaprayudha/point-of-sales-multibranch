<?php /** @var array $old @var ?string $error @var array $categories @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/inventory/opname">← Stock Opname</a></p>
        <h1>Opname Baru · <?= e($user['branch']['name']) ?></h1>
        <p class="muted">Sistem mengambil snapshot stok saat sesi dibuat. Kain dihitung per roll, barang satuan per varian. Transaksi tetap boleh berjalan; selisih dihitung terhadap snapshot.</p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/inventory/opname/new" class="panel narrow-panel" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <span class="label">Jenis opname</span>
        <div class="choice-row three">
            <?php foreach (Stock::OPNAME_SCOPES as $k => $label): ?>
            <label class="choice"><input type="radio" name="scope" value="<?= $k ?>"<?= $old['scope'] === $k ? ' checked' : '' ?> data-scope-pick>
                <span><b><?= e($label) ?></b><small><?= ['full' => 'Seluruh barang aktif di lokasi ini.', 'partial' => 'Satu kategori beserta subkategorinya.', 'cycle' => 'Barang tertentu yang dipilih.'][$k] ?></small></span></label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="field" data-scope-only="partial"<?= $old['scope'] === 'partial' ? '' : ' hidden' ?>>
        <label for="f_category_id">Kategori</label>
        <select id="f_category_id" name="category_id"><option value="">Pilih kategori…</option>
            <?php foreach ($categories as $id => $name): ?><option value="<?= $id ?>"<?= (string) $old['category_id'] === (string) $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select>
    </div>
    <div data-scope-only="cycle"<?= $old['scope'] === 'cycle' ? '' : ' hidden' ?>>
        <div class="doc-lines" data-doc-lines data-mode="pick" data-branch="<?= (int) $user['branch']['id'] ?>">
            <div class="line-search"><label class="field"><span class="label">Barang yang dihitung</span><input data-line-search placeholder="Cari SKU, produk, atau warna" autocomplete="off"></label><div class="line-results" data-line-results hidden></div></div>
            <table class="table compact"><tbody data-line-rows></tbody></table>
            <p class="muted small" data-line-empty>Belum ada barang dipilih.</p>
            <template data-line-template><tr><td><span class="sw" style="background:__hex__"></span> __label__ <small class="mono muted">__sku__</small><input type="hidden" name="variant_ids[]" value="__vid__" data-variant></td>
                <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr></template>
        </div>
    </div>
    <label class="check"><input type="checkbox" name="blind" value="1"<?= $old['blind'] === '1' ? ' checked' : '' ?>><span>Blind count <small>(stok sistem disembunyikan dari penghitung)</small></span></label>
    <?= form_field('note', 'Catatan (opsional)', 'text', $old['note'], null, ['maxlength' => 255, 'placeholder' => 'Contoh: opname akhir bulan']) ?>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Mulai Opname</button>
</form>
<script src="<?= e(asset('js/doc-lines.js')) ?>" defer></script>
<script nonce="<?= csp_nonce() ?>">
document.querySelectorAll('[data-scope-pick]').forEach(function (r) {
    r.addEventListener('change', function () {
        document.querySelectorAll('[data-scope-only]').forEach(function (el) { el.hidden = el.dataset.scopeOnly !== r.value; });
    });
});
</script>
