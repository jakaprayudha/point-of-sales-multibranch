<?php
/** @var array $branch @var ?array $po @var ?string $error @var array $old @var array $suppliers @var array $openPos @var array $oldVariants */
$oldLines = is_array($old['lines'] ?? null) ? $old['lines'] : [];
$val = function (string $key, int $i, string $default = '') use ($oldLines): string {
    return e((string) ($oldLines[$i][$key] ?? $default));
};
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('package') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/warehouse/receiving">← Receiving</a></p>
        <h1>Terima Barang · <?= e($branch['name']) ?></h1>
        <p class="muted"><?= $po ? 'Dari ' . e($po['po_no']) . ' · ' . e($po['supplier_name']) . '. Isi yang benar-benar datang; sisanya tetap terbuka di PO.' : 'Penerimaan tanpa PO. Pilih PO bila barang berasal dari pesanan pembelian.' ?></p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<?php if (!$po && $openPos): ?>
<section class="panel">
    <form method="get" action="/app/warehouse/receiving/new" class="filters">
        <label class="grow"><span>Terima dari PO</span><select name="po" data-autosubmit><option value="">Pilih PO…</option>
            <?php foreach ($openPos as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e($p['po_no'] . ' · ' . $p['supplier_name']) ?></option><?php endforeach; ?></select></label>
    </form>
</section>
<?php endif; ?>

<form method="post" action="/app/warehouse/receiving/new<?= $po ? '?po=' . (int) $po['id'] : '' ?>" novalidate>
    <?= csrf_field() ?>
    <?php if ($po): ?><input type="hidden" name="po_id" value="<?= (int) $po['id'] ?>"><?php endif; ?>
    <section class="panel">
        <div class="field-row three">
            <?php if (!$po): ?>
            <div class="field"><label for="f_supplier_id">Supplier (opsional)</label>
                <select id="f_supplier_id" name="supplier_id"><option value="">Tanpa supplier</option>
                    <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"<?= (string) ($old['supplier_id'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>><?= e($s['code'] . ' · ' . $s['name']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?= form_field('supplier_ref', 'No. surat jalan supplier', 'text', (string) ($old['supplier_ref'] ?? ''), null, ['maxlength' => 60]) ?>
            <?= form_field('note', 'Catatan / kondisi barang', 'text', (string) ($old['note'] ?? ''), null, ['maxlength' => 255]) ?>
        </div>
        <div class="field-row three">
            <?= form_field('landed_cost', 'Biaya tambahan: ongkir, bea (Rp)', 'text', (string) ($old['landed_cost'] ?? ''), null, ['inputmode' => 'numeric', 'maxlength' => 15, 'placeholder' => '0'], 'Dibagi ke barang sesuai nilai dan masuk HPP; tidak menambah hutang supplier.') ?>
            <div class="field"><label for="f_landed_method">Dibayar dengan</label>
                <select id="f_landed_method" name="landed_method"><?php foreach (Purchasing::PAY_METHODS as $k => $l): ?><option value="<?= $k ?>"<?= ($old['landed_method'] ?? 'transfer') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        </div>
    </section>

    <section class="panel doc-lines" data-doc-lines data-mode="grn" data-branch="<?= (int) $branch['id'] ?>">
        <div class="panel-head"><h2>Barang diterima</h2><span class="muted small">Kain: satu panjang roll per baris (contoh 50,25). Roll rusak dicatat terpisah dan tidak masuk stok jual.</span></div>
        <?php if (!$po): ?>
        <div class="line-search"><input data-line-search placeholder="Cari atau scan SKU / barcode untuk menambah barang" autocomplete="off"><div class="line-results" data-line-results hidden></div></div>
        <?php endif; ?>
        <div class="table-wrap">
            <table class="table grn-table">
                <thead><tr><th>Barang</th><?= $po ? '<th class="num">Sisa PO</th>' : '' ?><th>Batch / lot</th><th>Diterima</th><th>Rusak / ditolak</th><th class="num">Harga beli</th><th></th></tr></thead>
                <tbody data-line-rows>
                <?php if ($po): foreach ($po['lines'] as $i => $l): $left = bcsub($l['qty'], $l['received_qty'], 3); if (bccomp($left, '0', 3) <= 0) continue; $isLen = $l['sell_mode'] === 'length'; ?>
                <tr>
                    <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= e(variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div>
                        <input type="hidden" name="lines[<?= $i ?>][variant_id]" value="<?= (int) $l['variant_id'] ?>" data-variant><input type="hidden" name="lines[<?= $i ?>][po_line_id]" value="<?= (int) $l['id'] ?>"></td>
                    <td class="num"><?= qty_text($left, $l['sell_mode']) ?></td>
                    <td><input name="lines[<?= $i ?>][batch]" value="<?= $val('batch', $i) ?>" maxlength="40" class="mono" placeholder="Lot"></td>
                    <?php if ($isLen): ?>
                    <td><textarea name="lines[<?= $i ?>][rolls]" rows="3" placeholder="50,25&#10;48&#10;51,5"><?= $val('rolls', $i) ?></textarea></td>
                    <td><textarea name="lines[<?= $i ?>][damaged_rolls]" rows="2" placeholder="Roll rusak"><?= $val('damaged_rolls', $i) ?></textarea></td>
                    <?php else: ?>
                    <td><input name="lines[<?= $i ?>][qty]" value="<?= $val('qty', $i) ?>" inputmode="numeric" placeholder="pcs"></td>
                    <td><input name="lines[<?= $i ?>][damaged_qty]" value="<?= $val('damaged_qty', $i) ?>" inputmode="numeric" placeholder="0"></td>
                    <?php endif; ?>
                    <td class="num"><?= rp(Num::round(bcdiv(bcmul($l['unit_cost'], bcsub('100', $l['discount_pct'], 2), 6), '100', 6), 0)) ?><small class="block muted">/<?= $isLen ? 'm' : 'pcs' ?></small></td>
                    <td></td>
                </tr>
                <?php endforeach; else: foreach ($oldLines as $i => $l): $v = $oldVariants[(int) ($l['variant_id'] ?? 0)] ?? null; if (!$v) continue; $isLen = $v['sell_mode'] === 'length'; ?>
                <tr>
                    <td><div class="person"><span class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></span><div><?= e(variant_label($v)) ?><small class="mono"><?= e($v['sku']) ?></small></div></div><input type="hidden" name="lines[<?= $i ?>][variant_id]" value="<?= (int) $v['id'] ?>" data-variant></td>
                    <td><input name="lines[<?= $i ?>][batch]" value="<?= $val('batch', $i) ?>" maxlength="40" class="mono" placeholder="Lot"></td>
                    <?php if ($isLen): ?>
                    <td><textarea name="lines[<?= $i ?>][rolls]" rows="3"><?= $val('rolls', $i) ?></textarea></td>
                    <td><textarea name="lines[<?= $i ?>][damaged_rolls]" rows="2"><?= $val('damaged_rolls', $i) ?></textarea></td>
                    <?php else: ?>
                    <td><input name="lines[<?= $i ?>][qty]" value="<?= $val('qty', $i) ?>" inputmode="numeric"></td>
                    <td><input name="lines[<?= $i ?>][damaged_qty]" value="<?= $val('damaged_qty', $i) ?>" inputmode="numeric"></td>
                    <?php endif; ?>
                    <td class="num"><input name="lines[<?= $i ?>][unit_cost]" value="<?= $val('unit_cost', $i) ?>" inputmode="numeric" class="num-in"></td>
                    <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus baris">×</button></td>
                </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <p class="muted small" data-line-empty<?= $po || $oldVariants ? ' hidden' : '' ?>>Belum ada barang. Cari atau scan barang yang diterima.</p>
        <template data-line-template><tr>
            <td><div class="person"><span class="sw" style="background:__hex__"></span><div>__label__<small class="mono">__sku__</small></div></div><input type="hidden" name="lines[__i__][variant_id]" value="__vid__" data-variant></td>
            <td><input name="lines[__i__][batch]" maxlength="40" class="mono" placeholder="Lot"></td>
            <td><textarea data-only="length" name="lines[__i__][rolls]" rows="3" placeholder="50,25&#10;48&#10;51,5"></textarea><input data-only="unit" name="lines[__i__][qty]" inputmode="numeric" placeholder="pcs"></td>
            <td><textarea data-only="length" name="lines[__i__][damaged_rolls]" rows="2" placeholder="Roll rusak"></textarea><input data-only="unit" name="lines[__i__][damaged_qty]" inputmode="numeric" placeholder="0"></td>
            <td class="num"><input name="lines[__i__][unit_cost]" value="__cost__" inputmode="numeric" class="num-in" placeholder="Rp / __unit__"></td>
            <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus baris">×</button></td>
        </tr></template>
    </section>
    <div class="actions-row">
        <button class="btn btn-primary" type="submit" data-confirm="Posting penerimaan? Roll baru dibuat dan stok bertambah."><?= icon('check') ?> Posting GRN</button>
        <a class="btn btn-ghost" href="/app/warehouse/receiving">Batal</a>
    </div>
</form>
<script src="<?= e(asset('js/doc-lines.js')) ?>" defer></script>
