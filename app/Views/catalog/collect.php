<?php /** @var array $meta @var array $lines @var array $stores @var int $branch @var ?string $error @var bool $pay */
$total = array_sum(array_column($lines, 'total')); ?>
<p><a href="/katalog/<?= e($meta['slug']) ?>">← Semua produk</a></p>
<h1>Pesan &amp; ambil di toko</h1>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if (!$lines): ?>
<section class="panel empty"><p class="muted">Keranjang kosong. Pilih produk, isi jumlah, lalu tekan "Masukkan keranjang".</p></section>
<?php else: ?>
<div class="table-wrap catalog-table"><table class="table">
    <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th><th></th></tr></thead>
    <tbody><?php foreach ($lines as $l): ?>
    <tr><td><?= e(trim($l['name'] . ' ' . ($l['color_name'] ?? '') . ' ' . ($l['pattern'] ?? ''))) ?><small class="block mono muted"><?= e($l['sku']) ?></small></td>
        <td class="num"><?= e(Num::format((string) $l['qty'])) ?> <?= $l['sell_mode'] === 'length' ? 'm' : 'pcs' ?></td><td class="num"><?= rp($l['unit_price']) ?></td><td class="num"><?= rp($l['total']) ?></td>
        <td><form method="post" action="/katalog/<?= e($meta['slug']) ?>/ambil"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="variant" value="<?= (int) $l['id'] ?>"><button class="link-btn" type="submit">Hapus</button></form></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="3">Perkiraan total</td><td class="num"><b><?= rp($total) ?></b></td><td></td></tr></tfoot>
</table></div>
<form method="post" action="/katalog/<?= e($meta['slug']) ?>/ambil" class="panel stack-form" novalidate data-validate>
    <?= csrf_field() ?>
    <?= form_field('name', 'Nama', 'text', (string) ($_POST['name'] ?? ''), null, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'name']) ?>
    <?= form_field('phone', 'Nomor HP / WhatsApp', 'tel', (string) ($_POST['phone'] ?? ''), null, ['required' => true, 'maxlength' => 20, 'autocomplete' => 'tel', 'placeholder' => '0812…'], 'Kami kabari saat pesanan siap diambil.') ?>
    <label class="field"><span class="label">Ambil di</span><select name="branch"><?php foreach ($stores as $id => $s): ?><option value="<?= (int) $id ?>"<?= $id === $branch ? ' selected' : '' ?>><?= e($s['name'] . ($s['address'] ? ' — ' . $s['address'] : '')) ?></option><?php endforeach; ?></select></label>
    <?= form_field('due_date', 'Tanggal ambil (opsional)', 'date', (string) ($_POST['due_date'] ?? ''), null, ['min' => today()]) ?>
    <p class="muted small"><?= $pay ? 'Setelah pesanan dibuat, bayar dengan QRIS dalam ' . (int) (Settings::get((int) $meta['company']['id'], 'collect_expiry_min') ?: 60) . ' menit agar barang kami sisihkan. Harga final dikunci saat pesanan dibuat.' : 'Pembayaran di toko saat mengambil barang. Barang kami sisihkan untuk Anda.' ?></p>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Buat pesanan</button>
</form>
<?php endif; ?>
