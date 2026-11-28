<?php
/** @var array $company @var array $values @var array $errors @var bool $canManage @var string $sampleBranch */
$v = fn (string $k) => (string) ($values[$k] ?? '');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('grid') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>System Settings</h1>
        <p class="muted">Pengaturan yang berlaku untuk seluruh cabang dan gudang <?= e($company['name']) ?><?= $company['code'] ? ' (<span class="mono">' . e($company['code']) . '</span>)' : '' ?>.</p>
    </div>
</div>

<?php if ($canManage): ?><p class="muted small"><a href="/app/setup">Buka Panduan Awal</a> untuk langkah menyiapkan perusahaan baru.</p><?php endif; ?>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>
<?php if (!$canManage): ?><div class="notice info"><?= icon('shield') ?><span>Anda hanya dapat melihat pengaturan.</span></div><?php endif; ?>

<form method="post" action="/app/admin/settings" novalidate data-validate>
    <?= csrf_field() ?>
    <fieldset class="plain" <?= $canManage ? '' : 'disabled' ?>>
    <div class="settings-grid">
        <section class="panel">
            <div class="panel-head"><h2>Profil perusahaan</h2></div>
            <p class="muted small">Tampil di struk penjualan dan bukti retur. Alamat dan telepon struk diambil dari data masing-masing cabang.</p>
            <?= form_field('company_name', 'Nama perusahaan / toko', 'text', $v('company_name'), $errors['company_name'] ?? null, ['required' => true, 'maxlength' => 160]) ?>
            <?= form_field('address', 'Alamat kantor pusat', 'text', $v('address'), $errors['address'] ?? null, ['maxlength' => 255]) ?>
            <?= form_field('phone', 'Telepon', 'tel', $v('phone'), $errors['phone'] ?? null, ['maxlength' => 30, 'placeholder' => '061 1234567']) ?>
            <?= form_field('email', 'Email', 'email', $v('email'), $errors['email'] ?? null, ['maxlength' => 160]) ?>
            <?= form_field('tax_id', 'NPWP (opsional)', 'text', $v('tax_id'), $errors['tax_id'] ?? null, ['maxlength' => 40], 'Dicetak di struk bila diisi.') ?>
            <?= form_field('receipt_footer', 'Catatan kaki struk', 'text', $v('receipt_footer'), $errors['receipt_footer'] ?? null, ['maxlength' => 200]) ?>
                <?= form_select('receipt_paper', 'Lebar kertas struk', Receipt::PAPERS, $v('receipt_paper'), $errors['receipt_paper'] ?? null) ?>
                <?= form_select('costing_method', 'Metode HPP kain', ['average' => 'Rata-rata bergerak (moving average)', 'roll' => 'Per roll (harga beli roll yang dipotong, FIFO/spesifik)'], $v('costing_method'), $errors['costing_method'] ?? null) ?>
                <?= form_select('require_2fa', 'Login 2 langkah untuk pengguna kantor pusat', ['0' => 'Tidak wajib (disarankan)', '1' => 'Wajib'], $v('require_2fa'), $errors['require_2fa'] ?? null) ?>
        </section>

        <div>
            <section class="panel">
                <div class="panel-head"><h2>Nomor dokumen</h2></div>
                <p class="muted small">Format: AWALAN/KODE-CABANG/TAHUN-BULAN/URUT. Nomor urut tetap berlanjut bila awalan diubah, sehingga tidak ada nomor ganda.</p>
                <?php foreach (Settings::DOC_TYPES as $type => $label): $k = "prefix_$type"; ?>
                <?= form_field($k, $label, 'text', $v($k), $errors[$k] ?? null, ['required' => true, 'maxlength' => 6, 'class' => 'upper', 'data-prefix-sample' => $type],
                    'Contoh: <span class="mono" data-sample="' . $type . '">' . e(($v($k) ?: $type) . '/' . $sampleBranch . '/' . date('ym') . '/0001') . '</span>') ?>
                <?php endforeach; ?>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Satuan &amp; presisi</h2></div>
                <p class="muted small">Stok selalu disimpan dalam meter dengan 3 desimal (milimeter). 1 yard = 0,9144 meter.</p>
                <div class="field">
                    <label for="f_default_uom">Satuan panjang default di POS dan pesanan</label>
                    <select id="f_default_uom" name="default_uom">
                        <option value="m"<?= $v('default_uom') === 'm' ? ' selected' : '' ?>>Meter (m)</option>
                        <option value="yd"<?= $v('default_uom') === 'yd' ? ' selected' : '' ?>>Yard (yd)</option>
                    </select>
                    <?php if (isset($errors['default_uom'])): ?><p class="error"><?= e($errors['default_uom']) ?></p><?php endif; ?>
                </div>
                <div class="field">
                    <label for="f_length_decimals">Presisi input panjang</label>
                    <select id="f_length_decimals" name="length_decimals">
                        <?php foreach (Settings::LENGTH_DECIMALS as $d => $label): ?><option value="<?= $d ?>"<?= $v('length_decimals') === (string) $d ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                    <p class="hint">Jumlah desimal maksimum yang boleh diketik kasir untuk panjang dalam meter. Yard paling banyak 2 desimal.</p>
                    <?php if (isset($errors['length_decimals'])): ?><p class="error"><?= e($errors['length_decimals']) ?></p><?php endif; ?>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Kebijakan penjualan</h2></div>
                <?= form_field('return_days', 'Batas retur (hari sejak transaksi)', 'text', $v('return_days'), $errors['return_days'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 3], 'Lewat batas ini, retur hanya dapat diproses pengguna kantor pusat. Batas diskon, PO, void, dan koreksi stok diatur di <a href="/app/admin/approvals">Approval Settings</a>.') ?>
                <?= form_field('order_expiry_days', 'Batalkan pesanan tanpa uang muka setelah (hari lewat tanggal ambil)', 'text', $v('order_expiry_days'), $errors['order_expiry_days'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 2], 'Dijalankan cron harian; reservasi stok dilepas. Pesanan dengan uang muka tidak dibatalkan otomatis. Isi 0 untuk mematikan.') ?>
            </section>
        </div>
    </div>
    </fieldset>
    <?php if ($canManage): ?>
    <div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan Pengaturan</button></div>
    <?php endif; ?>
</form>
