<?php /** @var array $branch @var ?array $shift */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('clipboard') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/orders">← Sales Orders</a></p>
        <h1>Pesanan baru</h1>
        <p class="muted">Stok direservasi saat pesanan disimpan; roll dipilih otomatis dari yang terlama. Harga dikunci sesuai harga hari ini.</p>
    </div>
</div>
<div class="split-layout" id="order-form" data-csrf="<?= e(csrf_token()) ?>" data-length-decimals="<?= Settings::lengthDecimals((int) $user['company_id'], 'm') ?>" data-default-uom="<?= e(Settings::get((int) $user['company_id'], 'default_uom')) ?>" data-shift="<?= $shift ? '1' : '0' ?>">
    <section class="panel">
        <div class="pos-search">
            <?= icon('search') ?>
            <label class="sr-only" for="of-q">Cari barang</label>
            <input id="of-q" type="search" autocomplete="off" placeholder="Cari nama, SKU, warna, atau scan barcode">
        </div>
        <div class="pos-results static" id="of-results" hidden></div>
        <div class="table-wrap of-lines">
            <table class="table">
                <thead><tr><th>Barang</th><th>Jumlah</th><th class="num">Harga</th><th class="num">Subtotal</th><th></th></tr></thead>
                <tbody id="of-lines"><tr class="of-empty"><td colspan="5" class="muted">Belum ada barang. Cari dan klik barang untuk menambahkan.</td></tr></tbody>
            </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Pelanggan</h2></div>
        <div class="field cust-field"><label for="of-cust">Pelanggan terdaftar (opsional)</label>
            <input id="of-cust" autocomplete="off" placeholder="Cari nama, kode, atau telepon" role="combobox" aria-expanded="false" aria-controls="of-cust-results">
            <div class="cust-results" id="of-cust-results" hidden role="listbox"></div>
            <div class="cust-chip" id="of-cust-chip" hidden></div></div>
        <div class="field"><label for="of-name">Nama pelanggan</label><input id="of-name" maxlength="120" required></div>
        <div class="field"><label for="of-phone">Telepon / WhatsApp (opsional)</label><input id="of-phone" type="tel" maxlength="30"></div>
        <div class="field"><label for="of-due">Tanggal ambil (opsional)</label><input id="of-due" type="date" min="<?= date('Y-m-d') ?>"></div>
        <div class="field"><label for="of-note">Catatan (opsional)</label><input id="of-note" maxlength="255" placeholder="Contoh: potong 2 bagian"></div>
        <dl class="sum"><div class="sum-total"><dt>Total pesanan</dt><dd id="of-total">Rp 0</dd></div></dl>
        <div class="field of-dp"><label for="of-dp">Uang muka (Rp)</label><input id="of-dp" inputmode="numeric" value="0"></div>
        <div class="field"><label for="of-dp-method">Metode pembayaran uang muka</label>
            <select id="of-dp-method"><?php foreach (Pos::PAYMENT_METHODS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <?php if (!$shift): ?><p class="hint">Uang muka memerlukan shift kasir terbuka. <a href="/app/finance/cash">Buka shift</a></p><?php endif; ?>
        <p class="pos-error" id="of-error" role="alert" hidden></p>
        <button class="btn btn-primary btn-block" id="of-save" type="button"><?= icon('check') ?> Simpan Pesanan</button>
    </section>
</div>
<script src="<?= e(asset('js/order.js')) ?>" defer></script>
