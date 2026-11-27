<?php
/** @var array $old @var ?string $error @var array $user */
$vars = Catalog::variantsById((int) $user['company_id'], array_map(fn ($l) => (int) ($l['variant_id'] ?? 0), $old['lines']));
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/requests">← Purchase Request</a></p>
        <h1>Purchase Request · <?= e($user['branch']['name']) ?></h1>
        <p class="muted">Barang akan dikirim supplier ke lokasi ini. Stok yang tampil adalah stok tersedia di lokasi ini.</p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="/app/purchasing/requests/new" novalidate>
    <?= csrf_field() ?>
    <section class="panel">
        <div class="field-row">
            <?= form_field('needed_by', 'Dibutuhkan sebelum', 'date', $old['needed_by']) ?>
            <?= form_field('note', 'Catatan', 'text', $old['note'], null, ['maxlength' => 255, 'placeholder' => 'Alasan atau kebutuhan khusus']) ?>
        </div>
    </section>
    <section class="panel doc-lines" data-doc-lines data-mode="qty" data-branch="<?= (int) $user['branch']['id'] ?>">
        <div class="panel-head"><h2>Barang</h2></div>
        <div class="line-search"><input data-line-search placeholder="Cari SKU, produk, atau warna" autocomplete="off"><div class="line-results" data-line-results hidden></div></div>
        <table class="table"><thead><tr><th>Barang</th><th class="num">Jumlah</th><th></th></tr></thead>
            <tbody data-line-rows>
            <?php foreach ($old['lines'] as $i => $l): $v = $vars[(int) $l['variant_id']] ?? null; if (!$v) continue; ?>
            <tr><td><span class="sw" style="background:<?= e($v['color_hex'] ?: '#ccc') ?>"></span> <?= e(variant_label($v)) ?> <small class="mono muted"><?= e($v['sku']) ?></small><input type="hidden" name="lines[<?= $i ?>][variant_id]" value="<?= (int) $v['id'] ?>" data-variant></td>
                <td class="num"><span class="qty-cell"><input name="lines[<?= $i ?>][qty]" value="<?= e((string) ($l['qty'] ?? '')) ?>" inputmode="decimal" class="num-in"> <?= $v['sell_mode'] === 'length' ? 'm' : 'pcs' ?></span></td>
                <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        <p class="muted small" data-line-empty>Belum ada barang.</p>
        <template data-line-template><tr><td><span class="sw" style="background:__hex__"></span> __label__ <small class="mono muted">__sku__</small><input type="hidden" name="lines[__i__][variant_id]" value="__vid__" data-variant></td>
            <td class="num"><span class="qty-cell"><input name="lines[__i__][qty]" inputmode="decimal" class="num-in" required> __unit__</span></td>
            <td class="right"><button type="button" class="icon-btn sm danger" data-remove-line aria-label="Hapus">×</button></td></tr></template>
    </section>
    <div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Ajukan PR</button><a class="btn btn-ghost" href="/app/purchasing/requests">Batal</a></div>
</form>
<script src="<?= e(asset('js/doc-lines.js')) ?>" defer></script>
