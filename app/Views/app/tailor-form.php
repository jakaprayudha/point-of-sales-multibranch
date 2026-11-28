<?php /** @var array $old */ $v = fn (string $k, string $d = '') => (string) ($old[$k] ?? $d); ?>
<div class="page-title"><span class="ico-tile lg store"><?= icon('clipboard') ?></span><div><p class="eyebrow">Sales</p><h1>Order Jahit Baru</h1><p class="muted">Tagih kain dan ongkos jahit di POS lebih dulu (atau nanti), lalu isi nomor struknya di sini.</p></div></div>
<form method="post" action="/app/sales/tailoring/new" class="panel stack-form" novalidate data-validate>
    <?= csrf_field() ?>
    <div class="form-grid">
        <?= form_field('customer_name', 'Nama pelanggan', 'text', $v('customer_name'), null, ['required' => true, 'maxlength' => 120]) ?>
        <?= form_field('customer_phone', 'HP / WhatsApp', 'tel', $v('customer_phone'), null, ['maxlength' => 30], 'Dikabari saat siap diambil.') ?>
        <?= form_field('item', 'Jenis jahitan', 'text', $v('item'), null, ['required' => true, 'maxlength' => 160, 'placeholder' => 'Kemeja lengan panjang, gamis, seragam…']) ?>
        <?= form_field('pieces', 'Jumlah (pcs)', 'text', $v('pieces', '1'), null, ['inputmode' => 'numeric', 'maxlength' => 5]) ?>
        <?= form_select('material', 'Asal kain', Tailor::MATERIALS, $v('material', 'shop')) ?>
        <?= form_field('material_note', 'Keterangan kain', 'text', $v('material_note'), null, ['maxlength' => 255, 'placeholder' => 'Katun combed putih 3 m']) ?>
        <?= form_field('service_fee', 'Ongkos jahit disepakati (Rp)', 'text', $v('service_fee', '0'), null, ['inputmode' => 'numeric', 'data-money' => true]) ?>
        <?= form_field('due_date', 'Tanggal jadi', 'date', $v('due_date'), null, ['min' => today()]) ?>
        <?= form_field('tailor', 'Penjahit / vendor', 'text', $v('tailor'), null, ['maxlength' => 80]) ?>
        <?= form_field('sale_nos', 'No. struk terkait (opsional)', 'text', $v('sale_nos'), null, ['maxlength' => 200, 'placeholder' => 'INV/BDG-01/2611/0012, …']) ?>
    </div>
    <label class="field"><span class="label">Ukuran</span><textarea name="measurements" rows="5" maxlength="4000" placeholder="Lingkar dada 98, panjang baju 72, lengan 60, …"><?= e($v('measurements')) ?></textarea></label>
    <?= form_field('note', 'Catatan', 'text', $v('note'), null, ['maxlength' => 255]) ?>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan order</button>
</form>
