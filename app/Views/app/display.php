<?php /** @var string $token */ ?>
<div class="display" id="display" data-token="<?= e($token) ?>">
    <header class="display-head"><b id="d-store">Selamat datang</b><span id="d-customer"></span></header>
    <section class="display-idle" id="d-idle"><p>Selamat datang</p><small>Belanjaan Anda akan tampil di sini.</small></section>
    <section class="display-cart" id="d-cart" hidden>
        <ul id="d-lines"></ul>
        <dl class="display-sum">
            <div><dt>Subtotal</dt><dd id="d-subtotal"></dd></div>
            <div id="d-disc-row" hidden><dt>Potongan</dt><dd id="d-discount"></dd></div>
            <div class="display-total"><dt>Total</dt><dd id="d-total"></dd></div>
            <div id="d-paid-row" hidden><dt>Dibayar</dt><dd id="d-paid"></dd></div>
            <div id="d-change-row" hidden><dt>Kembalian</dt><dd id="d-change"></dd></div>
        </dl>
    </section>
    <section class="display-qris" id="d-qris" hidden><h2>Scan QRIS</h2><div id="d-qr"></div><p id="d-amount"></p></section>
    <section class="display-done" id="d-done" hidden><p>Terima kasih!</p><small id="d-done-change"></small></section>
</div>
