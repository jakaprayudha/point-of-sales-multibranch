<?php
/** @var array $old @var ?string $error @var array $suppliers @var array $locations @var ?array $pr @var array $user */
$vars = Catalog::variantsById((int) $user['company_id'], array_map(fn ($l) => (int) ($l['variant_id'] ?? 0), $old['lines']));
$supplierSel = (string) ($old['supplier_id'] ?: ($_GET['supplier'] ?? ''));
$limit = Purchasing::approvalLimit((int) $user['company_id']);
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('receipt') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/orders">← Purchase Orders</a></p>
        <h1>Purchase Order Baru</h1>
        <p class="muted"><?= $pr ? 'Dari ' . e($pr['pr_no']) . ' (' . e($pr['branch_name']) . '). ' : '' ?><?= $user['scope'] === 'company' ? 'PO dari kantor pusat langsung disetujui.' : 'PO di atas ' . rp($limit) . ' menunggu persetujuan kantor pusat.' ?></p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if (!$suppliers): ?><div class="notice info"><?= icon('users') ?><span>Belum ada supplier aktif. <a href="/app/purchasing/suppliers/new">Tambah supplier</a> terlebih dahulu.</span></div><?php endif; ?>
<form method="post" action="/app/purchasing/orders/new" novalidate>
    <?= csrf_field() ?>
    <?php if ($pr): ?><input type="hidden" name="pr_id" value="<?= (int) $pr['id'] ?>"><?php endif; ?>
    <section class="panel">
        <div class="field-row three">
            <div class="field"><label for="f_supplier_id">Supplier</label>
                <select id="f_supplier_id" name="supplier_id" required><option value="">Pilih supplier…</option>
                    <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>" data-terms="<?= (int) $s['payment_terms'] ?>"<?= $supplierSel === (string) $s['id'] ? ' selected' : '' ?>><?= e($s['code'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="f_branch_id">Kirim ke</label>
                <select id="f_branch_id" name="branch_id" required><option value="">Pilih lokasi…</option>
                    <?php foreach ($locations as $b): ?><option value="<?= (int) $b['id'] ?>"<?= (string) $old['branch_id'] === (string) $b['id'] ? ' selected' : '' ?>><?= e($b['code'] . ' · ' . $b['name']) ?></option><?php endforeach; ?></select></div>
            <?= form_field('expected_date', 'Perkiraan datang', 'date', $old['expected_date']) ?>
        </div>
        <div class="field-row three">
            <?= form_field('payment_terms', 'Termin (hari)', 'text', $old['payment_terms'], null, ['inputmode' => 'numeric', 'maxlength' => 3, 'placeholder' => 'Ikut supplier'], 'Kosongkan untuk memakai termin supplier.') ?>
            <?= form_field('tax_pct', 'PPN (%)', 'text', $old['tax_pct'], null, ['inputmode' => 'decimal', 'maxlength' => 6, 'data-po-tax' => '1']) ?>
            <?= form_field('note', 'Catatan untuk supplier', 'text', $old['note'], null, ['maxlength' => 255]) ?>
        </div>
    </section>
    <section class="panel doc-lines" data-doc-lines data-mode="po">
        <div class="panel-head"><h2>Barang</h2><span class="muted small">Kain: jumlah dalam meter, harga per meter. Barang satuan per pcs.</span></div>
        <div class="line-search"><input data-line-search placeholder="Cari SKU, produk, atau warna" autocomplete="off"><div class="line-results" data-line-results hidden></div></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga beli</th><th class="num">Diskon %</th><th class="num">Subtotal</th><th></th></tr></thead>
            <tbody data-line-rows>
            <?php foreach ($old['lines'] as $i => $l): $v = $vars[(int) $l['variant_id']] ?? null; if (!$v) continue; $u = $v['sell_mode'] === 'length' ? 'm' : 'pcs'; ?>
            <tr><td><span class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></span> <?= e(variant_label($v)) ?> <small class="mono muted"><?= e($v['sku']) ?></small><input type="hidden" name="lines[<?= $i ?>][variant_id]" value="<?= (int) $v['id'] ?>" data-variant></td>
                <td class="num"><span class="qty-cell"><input name="lines[<?= $i ?>][qty]" value="<?= e((string) $l['qty']) ?>" inputmode="decimal" class="num-in" data-qty> <?= $u ?></span></td>
                <td class="num"><input name="lines[<?= $i ?>][unit_cost]" value="<?= e((string) ($l['unit_cost'] ?? '')) ?>" inputmode="numeric" class="num-in" data-cost></td>
                <td class="num"><input name="lines[<?= $i ?>][discount_pct]" value="<?= e((string) ($l['discount_pct'] ?? '0')) ?>" inputmode="decimal" class="num-in sm" data-disc></td>
                <td class="num" data-line-total>Rp 0</td>
                <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="muted small" data-line-empty>Belum ada barang.</p>
        <template data-line-template><tr><td><span class="sw" style="background:__hex__"></span> __label__ <small class="mono muted">__sku__</small><input type="hidden" name="lines[__i__][variant_id]" value="__vid__" data-variant></td>
            <td class="num"><span class="qty-cell"><input name="lines[__i__][qty]" inputmode="decimal" class="num-in" data-qty required> __unit__</span></td>
            <td class="num"><input name="lines[__i__][unit_cost]" value="__cost__" inputmode="numeric" class="num-in" data-cost placeholder="Rp/__unit__"></td>
            <td class="num"><input name="lines[__i__][discount_pct]" value="0" inputmode="decimal" class="num-in sm" data-disc></td>
            <td class="num" data-line-total>Rp 0</td>
            <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr></template>
        <table class="po-totals">
            <tr><td>Subtotal</td><td class="num" data-po-subtotal>Rp 0</td></tr>
            <tr><td>PPN</td><td class="num" data-po-taxamt>Rp 0</td></tr>
            <tr class="total"><td>Total</td><td class="num" data-po-total>Rp 0</td></tr>
        </table>
    </section>
    <div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Buat PO</button><a class="btn btn-ghost" href="/app/purchasing/orders">Batal</a></div>
</form>
<script src="<?= e(asset('js/doc-lines.js')) ?>" defer></script>
