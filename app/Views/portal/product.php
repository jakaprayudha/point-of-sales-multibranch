<?php /** @var array $prod @var array $prices @var array $avail @var array $stores @var int $branchId @var ?string $error @var string $base */
$len = $prod['sell_mode'] === 'length'; ?>
<p><a href="<?= e($base) ?>/katalog">← Katalog</a></p>
<h1 translate="no"><?= e($prod['name']) ?></h1>
<p class="muted"><?= e(trim(($prod['material'] ?? '') . ($prod['width_cm'] ? ' · lebar ' . (float) $prod['width_cm'] . ' cm' : ''), ' ·')) ?></p>
<form method="get" action="<?= e($base) ?>/p/<?= (int) $prod['id'] ?>" class="inline-form"><label>Ambil di <select name="cabang" data-autosubmit><?php foreach ($stores as $id => $s): ?><option value="<?= (int) $id ?>"<?= $id === $branchId ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label> <button class="btn btn-ghost btn-sm" type="submit">Ganti</button></form>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e($base) ?>/p/<?= (int) $prod['id'] ?>" class="panel">
    <?= csrf_field() ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Warna / motif</th><th class="num">Harga Anda</th><th>Stok di cabang</th><th class="num"><?= $len ? 'Meter' : 'Pcs' ?></th></tr></thead>
        <tbody><?php foreach ($prod['variants'] as $v): $vid = (int) $v['id']; [$lvl, $cls] = PublicCatalog::level($avail[$vid], $prod['sell_mode']); ?>
        <tr><td translate="no"><?php if ($v['color_hex']): ?><span class="sw" style="background:<?= e($v['color_hex']) ?>"></span> <?php endif; ?><?= e(trim(($v['color_name'] ?? '') . ' ' . ($v['pattern'] ?? '')) ?: $v['sku']) ?><small class="block mono muted"><?= e($v['sku']) ?></small></td>
            <td class="num"><?= rp($prices[$vid]) ?><small class="block muted">per <?= $len ? 'meter' : 'pcs' ?></small></td>
            <td><span class="badge <?= $cls ?>"><?= e($lvl) ?></span></td>
            <td class="num"><input name="qty[<?= $vid ?>]" inputmode="decimal" class="num-input" size="6" value="<?= e((string) ($cart[$vid] ?? '')) ?>" aria-label="Jumlah <?= e($v['sku']) ?>"<?= $avail[$vid] <= 0 ? ' disabled' : '' ?>></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <button class="btn btn-primary" type="submit"><?= icon('plus') ?> Masukkan ke keranjang</button>
    <p class="muted small">Harga khusus pelanggan sudah diterapkan. Harga akhir dikunci saat pesanan dibuat; potongan per jumlah berlaku otomatis.</p>
</form>
