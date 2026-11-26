<?php
/** @var array $old */
/** @var array $errors */
/** @var string $formError */
$input = function (string $name, string $label, string $type = 'text', array $attr = [], bool $required = true) use ($old, $errors) {
    $err = $errors[$name] ?? null;
    echo '<div class="field"><label for="' . $name . '">' . e($label) . ($required ? ' <span aria-hidden="true">*</span>' : ' <small>(opsional)</small>') . '</label>';
    echo '<input id="' . $name . '" name="' . $name . '" type="' . $type . '" value="' . e($old[$name] ?? '') . '"' . ($required ? ' required' : '');
    foreach ($attr as $k => $v) {
        echo ' ' . $k . '="' . e((string) $v) . '"';
    }
    if ($err) {
        echo ' aria-invalid="true" aria-describedby="' . $name . '-error"';
    }
    echo '>';
    if ($err) {
        echo '<p class="error" id="' . $name . '-error">' . e($err) . '</p>';
    }
    echo '</div>';
};
$select = function (string $name, string $label, array $options) use ($old, $errors) {
    $err = $errors[$name] ?? null;
    echo '<div class="field"><label for="' . $name . '">' . e($label) . ' <span aria-hidden="true">*</span></label>';
    echo '<select id="' . $name . '" name="' . $name . '" required' . ($err ? ' aria-invalid="true" aria-describedby="' . $name . '-error"' : '') . '><option value="">Pilih…</option>';
    foreach ($options as $value => $text) {
        echo '<option value="' . e((string) $value) . '"' . (($old[$name] ?? '') === (string) $value ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    echo '</select>';
    if ($err) {
        echo '<p class="error" id="' . $name . '-error">' . e($err) . '</p>';
    }
    echo '</div>';
};
?>
<?php
[$eyebrow, $heading, $intro] = ['Demo', 'Minta Demo Joinner POS', 'Isi data singkat berikut. Tim kami akan menghubungi Anda untuk menjadwalkan demo.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap demo-layout">
        <div>
        <?php if ($formError !== '' || $errors): ?>
        <div class="alert" role="alert"><?= e($formError !== '' ? $formError : 'Periksa kembali kolom yang ditandai.') ?></div>
        <?php endif; ?>
        <form class="card form" method="post" action="/demo" id="demo-form">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="grid cols-2">
                <?php
                $input('full_name', 'Nama lengkap', 'text', ['maxlength' => 120, 'autocomplete' => 'name']);
                $input('company_name', 'Nama perusahaan', 'text', ['maxlength' => 160, 'autocomplete' => 'organization']);
                $input('job_title', 'Jabatan', 'text', ['maxlength' => 100, 'autocomplete' => 'organization-title']);
                $input('email', 'Email bisnis', 'email', ['maxlength' => 160, 'autocomplete' => 'email']);
                $input('phone', 'Nomor telepon / WhatsApp', 'tel', ['maxlength' => 30, 'autocomplete' => 'tel']);
                $select('branch_range', 'Jumlah cabang', Lead::BRANCH_RANGES);
                $input('sku_estimate', 'Perkiraan jumlah SKU', 'text', ['maxlength' => 40, 'inputmode' => 'numeric'], false);
                $select('main_need', 'Kebutuhan utama', Lead::NEEDS);
                ?>
            </div>
            <div class="field">
                <label for="notes">Catatan tambahan <small>(opsional)</small></label>
                <textarea id="notes" name="notes" rows="4" maxlength="2000"><?= e($old['notes'] ?? '') ?></textarea>
                <?php if (isset($errors['notes'])): ?><p class="error"><?= e($errors['notes']) ?></p><?php endif; ?>
            </div>
            <div class="field">
                <label class="check">
                    <input type="checkbox" name="consent" value="1" required <?= ($old['consent'] ?? '') === '1' ? 'checked' : '' ?>>
                    <span>Saya menyetujui data ini digunakan untuk menindaklanjuti permintaan demo sesuai <a href="/privacy" target="_blank">Kebijakan Privasi</a>. *</span>
                </label>
                <?php if (isset($errors['consent'])): ?><p class="error"><?= e($errors['consent']) ?></p><?php endif; ?>
            </div>
            <button class="btn btn-primary btn-lg" type="submit">Kirim Permintaan Demo</button>
        </form>
        </div>
        <aside class="demo-aside">
            <h2 class="h3">Yang akan Anda lihat</h2>
            <ul class="check-list">
                <li><?= icon('check') ?>Penjualan kain per meter dengan pemilihan roll</li>
                <li><?= icon('check') ?>Stok per roll, batch, dan lokasi</li>
                <li><?= icon('check') ?>Transfer gudang ke cabang</li>
                <li><?= icon('check') ?>Dashboard kantor pusat</li>
            </ul>
            <p class="note">Kolom bertanda * wajib diisi. Data Anda hanya digunakan untuk menindaklanjuti permintaan demo.</p>
        </aside>
    </div>
</section>
