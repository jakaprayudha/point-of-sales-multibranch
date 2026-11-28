<?php /** @var array $lines @var array $stores @var int $branchId @var array $credit @var ?string $error @var string $base */
$total = array_sum(array_column($lines, 'total')); ?>
<h1>Keranjang</h1>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if (!$lines): ?><section class="panel empty"><p class="muted">Keranjang kosong.</p><a class="btn btn-primary" href="<?= e($base) ?>/katalog">Lihat katalog</a></section><?php else: ?>
<section class="panel">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th><th></th></tr></thead>
        <tbody><?php foreach ($lines as $l): ?>
        <tr><td translate="no"><?= e(trim($l['name'] . ' ' . ($l['color_name'] ?? '') . ' ' . ($l['pattern'] ?? ''))) ?><small class="block mono muted"><?= e($l['sku']) ?></small>
                <?php if ((float) $l['qty'] > $l['free']): ?><small class="block warn-text">Stok cabang ini <?= e(Num::format((string) round($l['free'], 2))) ?> — pilih cabang lain atau kurangi jumlah.</small><?php endif; ?></td>
            <td class="num"><?= e(Num::format((string) $l['qty'])) ?> <?= $l['sell_mode'] === 'length' ? 'm' : 'pcs' ?></td><td class="num"><?= rp($l['price']) ?></td><td class="num"><?= rp($l['total']) ?></td>
            <td><form method="post" action="<?= e($base) ?>/keranjang"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="variant" value="<?= (int) $l['id'] ?>"><button class="link-btn" type="submit">Hapus</button></form></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><td colspan="3">Perkiraan total</td><td class="num"><b><?= rp($total) ?></b></td><td></td></tr></tfoot>
    </table></div>
    <?php if ($credit['remaining'] !== null): ?><p class="muted small">Sisa limit kredit: <?= rp(max(0, $credit['remaining'])) ?>.</p><?php endif; ?>
    <form method="post" action="<?= e($base) ?>/keranjang" class="filters">
        <?= csrf_field() ?><input type="hidden" name="action" value="order">
        <label><span>Ambil di</span><select name="branch"><?php foreach ($stores as $id => $s): ?><option value="<?= (int) $id ?>"<?= $id === $branchId ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Tanggal ambil</span><input type="date" name="due_date" min="<?= e(today()) ?>"></label>
        <label class="grow"><span>Catatan</span><input name="note" maxlength="200" placeholder="Contoh: dikirim ke gudang kami"></label>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> Kirim pesanan</button>
    </form>
</section>
<?php endif; ?>
