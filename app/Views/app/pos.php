<?php
/** @var array $user @var array $branch @var ?array $shift @var bool $hasProducts @var int $discountLimit */
?>
<?php if (!$hasProducts): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('package') ?></span>
    <h1 class="h2">Belum ada produk</h1>
    <p class="muted">POS membutuhkan produk dan stok roll di cabang ini.<?= Auth::hasPermission('products.catalog.manage') ? ' Isi data demo untuk langsung mencoba transaksi.' : ' Minta Admin HO mengisi katalog produk.' ?></p>
    <?php if (Auth::hasPermission('products.catalog.manage')): ?>
    <form method="post" action="/app/products/catalog" data-confirm="Buat produk, varian, dan roll demo di semua lokasi aktif?">
        <?= csrf_field() ?><input type="hidden" name="action" value="seed_demo">
        <button class="btn btn-primary" type="submit"><?= icon('package') ?> Isi Data Demo</button>
    </form>
    <?php endif; ?>
</section>

<?php elseif (!$shift): ?>
<div class="narrow-page">
    <div class="page-title">
        <span class="ico-tile lg store"><?= icon('cash') ?></span>
        <div>
            <p class="eyebrow">POS · <?= e($branch['name']) ?></p>
            <h1>Buka shift kasir</h1>
            <p class="muted">Masukkan uang tunai di laci kasir sebelum mulai berjualan. Saldo ini dipakai untuk rekonsiliasi saat shift ditutup.</p>
        </div>
    </div>
    <section class="panel">
        <form method="post" action="/app/finance/cash" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="open"><input type="hidden" name="back" value="/app/sales/pos">
            <?= form_field('opening_cash', 'Saldo awal kas (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'placeholder' => '500000', 'autofocus' => true, 'data-money' => true]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Buka Shift</button>
        </form>
    </section>
</div>

<?php else: ?>
<?php if ($order): ?>
<div class="notice info order-banner"><?= icon('clipboard') ?><span>Memproses pesanan <b class="mono"><?= e($order['order_no']) ?></b> · <?= e($order['customer_name']) ?>
    · uang muka Rp <?= Num::format($order['dp_amount']) ?>. Barang pesanan sudah ada di keranjang dari roll yang direservasi. <a href="/app/sales/pos">Batal proses</a></span></div>
<?php endif; ?>
<?php if ($js = Lang::jsDict()): ?><script type="application/json" id="i18n-js"><?= json_encode($js, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script><?php endif; ?>
<div class="pos" id="pos"
     data-order='<?= $order ? e(json_encode(['id' => (int) $order['id'], 'no' => $order['order_no'], 'customer' => $order['customer_name'], 'dp' => (int) $order['dp_amount'], 'cart' => $order['cart']], JSON_UNESCAPED_UNICODE)) : '' ?>'
     data-csrf="<?= e(csrf_token()) ?>" data-meter-baud="<?= (int) (Settings::get((int) $user['company_id'], 'meter_baud') ?: 9600) ?>" data-display="<?= e(CustomerDisplay::token()) ?>"
     data-qris="<?= Payments::enabled() ? Payments::provider() : '' ?>"
     data-branch-id="<?= (int) $branch['id'] ?>" data-branch-code="<?= e($branch['code']) ?>" data-user-id="<?= (int) $user['id'] ?>"
     data-discount-limit="<?= $discountLimit ?>"
     data-length-decimals="<?= Settings::lengthDecimals((int) $user['company_id'], 'm') ?>"     data-methods='<?= e(json_encode(Pos::PAYMENT_METHODS + [Pos::CREDIT => 'Tempo'] + (Loyalty::enabled((int) $user['company_id']) ? [Loyalty::METHOD => 'Poin'] : []) + [StoreCredit::METHOD => 'Saldo'], JSON_UNESCAPED_UNICODE)) ?>'>

    <header class="pos-bar">
        <div class="pos-where"><span class="ico-tile sm store"><?= icon('store') ?></span>
            <div><b><?= e($branch['name']) ?></b><small>Shift dibuka <?= e(format_datetime($shift['opened_at'])) ?> · <?= e($user['name']) ?></small></div></div>
        <a class="net-status" id="pos-net" href="/app/sales/sync" data-state="online" aria-live="polite"><i aria-hidden="true"></i><span id="pos-net-text">Online</span></a>
        <div class="pos-keys" aria-hidden="true"><kbd>F2</kbd> cari <kbd>Enter</kbd> tambah <kbd>F9</kbd> bayar</div>
        <button type="button" class="btn btn-ghost btn-sm" id="display-open" title="Buka layar untuk pelanggan (monitor kedua atau tablet)"><?= icon('chart') ?> Layar pelanggan</button>
        <a class="btn btn-ghost btn-sm" href="/app/sales/history"><?= icon('receipt') ?> Riwayat</a>
        <a class="btn btn-ghost btn-sm" href="/app/finance/cash"><?= icon('cash') ?> Tutup shift</a>
    </header>

    <div class="pos-grid">
        <!-- Kiri: cari barang dan pilih roll -->
        <section class="pos-left">
            <div class="pos-search">
                <?= icon('scan') ?>
                <label class="sr-only" for="pos-q">Scan barcode atau cari barang</label>
                <input id="pos-q" type="search" autocomplete="off" placeholder="Scan barcode / kode roll, atau cari nama, SKU, warna" autofocus>
                <kbd>F2</kbd>
            </div>
            <div class="pos-results" id="pos-results" role="listbox" aria-label="Hasil pencarian" hidden></div>

            <div class="pos-item" id="pos-item" hidden>
                <div class="pos-item-head">
                    <span class="pos-swatch" id="it-swatch"></span>
                    <div><b id="it-name"></b><small id="it-meta"></small></div>
                    <span class="pos-price" id="it-price"></span>
                </div>
                <p class="pos-label" id="it-variants-label">Warna / motif</p>
                <div class="pos-variants" id="it-variants"></div>

                <div id="it-length">
                    <p class="pos-label">Roll sumber <small>di <?= e($branch['name']) ?></small></p>
                    <div class="pos-rolls" id="it-rolls" role="radiogroup" aria-label="Roll sumber"></div>
                </div>

                <div class="pos-qty-row">
                    <div class="pos-qty">
                        <label class="pos-label" for="it-qty" id="it-qty-label">Panjang</label>
                        <div class="pos-qty-input">
                            <button type="button" class="qty-step" data-step="-1" aria-label="Kurangi"><?= icon('minus') ?></button>
                            <input id="it-qty" inputmode="decimal" autocomplete="off" value="1">
                            <button type="button" class="qty-step" data-step="1" aria-label="Tambah"><?= icon('plus') ?></button>
                        </div>
                    </div>
                    <div class="pos-uom" id="it-uom" role="radiogroup" aria-label="Satuan">
                        <label><input type="radio" name="uom" value="m"<?= Settings::get((int) $user['company_id'], 'default_uom') !== 'yd' ? ' checked' : '' ?>><span>Meter</span></label>
                        <label><input type="radio" name="uom" value="yd"<?= Settings::get((int) $user['company_id'], 'default_uom') === 'yd' ? ' checked' : '' ?>><span>Yard</span></label>
                        <button type="button" class="btn btn-ghost btn-sm" id="it-whole" title="Jual seluruh sisa roll terpilih">Satu roll</button>
                        <button type="button" class="btn btn-ghost btn-sm" id="it-meter" hidden title="Baca panjang dari meteran kain digital (USB/serial)">Meteran</button>
                    </div>
                </div>
                <p class="pos-alloc" id="it-alloc" aria-live="polite"></p>
                <p class="pos-meter muted small" id="it-meter-read" hidden aria-live="polite"></p>
                <div class="pos-add">
                    <span id="it-line-total" class="pos-line-total">Rp 0</span>
                    <button type="button" class="btn btn-primary" id="it-add"><?= icon('plus') ?> Tambah ke keranjang</button>
                </div>
            </div>

            <div class="pos-hint" id="pos-hint">
                <span class="empty-ico"><?= icon('scan') ?></span>
                <b>Scan atau cari barang</b>
                <p class="muted">Contoh: ketik <code>katun</code>, <code>navy</code>, atau scan kode roll seperti <code>RL-<?= e($branch['code']) ?>-0001</code>.</p>
            </div>
        </section>

        <!-- Kanan: keranjang dan pembayaran -->
        <section class="pos-right" aria-label="Keranjang">
            <div class="cart-head"><h2>Keranjang</h2><button type="button" class="link-btn" id="cart-clear" hidden>Kosongkan</button></div>
            <ul class="cart" id="cart"></ul>
            <p class="cart-empty muted" id="cart-empty">Belum ada barang.</p>

            <div class="cart-fields">
                <label class="cust-field"><span>Pelanggan <small class="muted">· cari nama, kode, atau telepon</small></span>
                    <input id="customer" maxlength="120" placeholder="Walk-in customer" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="cust-results">
                    <span class="cust-results" id="cust-results" role="listbox" hidden></span></label>
                <div class="cust-chip" id="cust-chip" hidden></div>
                <label><span>Diskon (Rp)<?= $discountLimit < 100 ? " · maks $discountLimit%" : '' ?></span><input id="discount" inputmode="numeric" value="0" data-money></label>
                <label><span>Voucher</span><span class="voucher-row"><input id="voucher" maxlength="30" placeholder="Kode voucher" autocomplete="off" class="upper"><button type="button" class="btn btn-ghost btn-sm" id="voucher-apply">Pakai</button></span></label>
            </div>

            <dl class="sum">
                <div><dt>Subtotal</dt><dd id="sum-subtotal">Rp 0</dd></div>
                <div><dt>Diskon</dt><dd id="sum-discount">Rp 0</dd></div>
                <div id="sum-promo-row" hidden><dt id="sum-promo-label">Promo</dt><dd id="sum-promo">Rp 0</dd></div>
                <div id="sum-voucher-row" hidden><dt id="sum-voucher-label">Voucher</dt><dd id="sum-voucher">Rp 0</dd></div>
                <div class="sum-total"><dt>Total</dt><dd id="sum-total">Rp 0</dd></div>
            </dl>

            <div class="pay">
                <p class="pos-label">Pembayaran</p>
                <div class="pay-methods" id="pay-methods"></div>
                <ul class="pay-rows" id="pay-rows"></ul>
                <div class="pay-quick" id="pay-quick"></div>
                <dl class="sum pay-sum">
                    <div><dt>Dibayar</dt><dd id="sum-paid">Rp 0</dd></div>
                    <div class="sum-change"><dt id="sum-change-label">Kembalian</dt><dd id="sum-change">Rp 0</dd></div>
                </dl>
                <p class="pos-error" id="pos-error" role="alert" hidden></p>
                <button type="button" class="btn btn-primary btn-block pay-btn" id="pay-btn" disabled><?= icon('check') ?> Bayar <kbd>F9</kbd></button>
            </div>
        </section>
    </div>

    <div class="modal" id="qris" hidden role="dialog" aria-modal="true" aria-labelledby="qris-title">
        <div class="modal-card qris-card">
            <h2 id="qris-title">QRIS · <span id="qris-amount"></span></h2>
            <p class="muted small">Minta pelanggan memindai dengan aplikasi bank atau e-wallet. Nominal sudah tercantum di QR.</p>
            <div class="qris-code" id="qris-code" aria-live="polite"></div>
            <p class="qris-status" id="qris-status" role="status">Menunggu pembayaran…</p>
            <p class="muted small" id="qris-ref"></p>
            <div class="btn-row">
                <button type="button" class="btn btn-ghost" id="qris-close">Tutup</button>
                <button type="button" class="btn btn-ghost" id="qris-sim" hidden>Simulasikan lunas (mode uji)</button>
            </div>
        </div>
    </div>
    <div class="modal" id="done" hidden role="dialog" aria-modal="true" aria-labelledby="done-title">
        <div class="modal-card">
            <span class="ico-tile ok lg"><?= icon('check') ?></span>
            <h2 id="done-title">Transaksi berhasil</h2>
            <p class="muted" id="done-no"></p>
            <p class="notice info" id="done-offline" hidden><?= icon('clock') ?><span>Tersimpan di perangkat karena koneksi putus. Transaksi dikirim otomatis saat online; nomor struk resmi dibuat saat itu.</span></p>
            <dl class="sum">
                <div class="sum-total"><dt>Total</dt><dd id="done-total"></dd></div>
                <div class="sum-change"><dt>Kembalian</dt><dd id="done-change"></dd></div>
            </dl>
            <div class="modal-actions">
                <a class="btn btn-ghost" id="done-print" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak struk</a>
                <button type="button" class="btn btn-ghost" id="done-bt" hidden><?= icon('receipt') ?> Printer Bluetooth</button>
                <button type="button" class="btn btn-primary" id="done-new"><?= icon('plus') ?> Transaksi baru</button>
            </div>
        </div>
    </div>
</div>
<?php if (Payments::enabled()): ?><script src="<?= e(asset('js/qr.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/meter.js')) ?>" defer></script>
<script src="<?= e(asset('js/btprint.js')) ?>" defer></script>
<script src="<?= e(asset('js/pos.js')) ?>" defer></script>
<?php endif; ?>
