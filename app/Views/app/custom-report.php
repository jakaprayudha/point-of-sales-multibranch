<?php /** @var array $user @var bool $canManage @var ?array $saved @var array $form @var ?array $result @var ?string $error @var bool $edit @var bool $mine @var array $locations @var array $categories */
$v = fn (string $k, string $d = '') => (string) ($form[$k] ?? $d);
$chosen = array_map('strval', (array) ($form['columns'] ?? []));
$days = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu']; ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div><p class="eyebrow">Laporan kustom</p><h1 translate="no"><?= e($saved['name'] ?? 'Laporan baru') ?></h1>
        <?php if ($result): ?><p class="muted"><?= e($result['title']) ?> · <?= e(t('Periode {from} – {to}', ['from' => format_date($result['f']['from']), 'to' => format_date($result['f']['to'])])) ?></p><?php endif; ?></div>
    <?php if ($saved && !$edit): ?><div class="title-actions export-actions">
        <a class="btn btn-ghost btn-sm" href="/app/reports/custom/<?= (int) $saved['id'] ?>?export=xlsx"><?= icon('files') ?> XLSX</a>
        <a class="btn btn-ghost btn-sm" href="/app/reports/custom/<?= (int) $saved['id'] ?>?export=csv"><?= icon('files') ?> CSV</a>
        <?php if ($canManage): ?>
        <form method="post" action="/app/reports/custom/<?= (int) $saved['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="send"><button class="btn btn-ghost btn-sm" type="submit"<?= $saved['emails'] || $saved['phones'] ? '' : ' disabled' ?>>Kirim sekarang</button></form>
        <?php if ($mine): ?><a class="btn btn-ghost btn-sm" href="/app/reports/custom/<?= (int) $saved['id'] ?>?edit=1">Ubah</a><?php endif; ?>
        <?php endif; ?>
    </div><?php endif; ?>
</div>
<?php if ($edit && $canManage): ?>
<form method="post" action="/app/reports/custom/<?= $saved ? (int) $saved['id'] : 'new' ?>" class="panel stack-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <div class="form-grid">
        <?= form_field('name', 'Nama laporan', 'text', $v('name'), null, ['required' => true, 'maxlength' => 100, 'placeholder' => 'Mis. Top 20 kain bulan ini']) ?>
        <?= form_select('base', 'Laporan dasar', CustomReports::allowedBases($user), $v('base')) ?>
        <?= form_select('range', 'Periode', CustomReports::RANGES, $v('range', 'mtd')) ?>
        <?= form_select('branch', 'Lokasi', ['0' => 'Semua lokasi saya'] + array_map(fn ($b) => $b['name'], $locations), $v('branch', '0')) ?>
        <?= form_select('category', 'Kategori', ['0' => 'Semua'] + $categories, $v('category', '0')) ?>
        <?= form_field('q', 'Kata kunci (opsional)', 'text', $v('q'), null, ['maxlength' => 60]) ?>
        <?= form_field('limit', 'Jumlah baris maksimal', 'text', $v('limit', '100'), null, ['inputmode' => 'numeric', 'maxlength' => 4]) ?>
    </div>
    <?php if ($result): ?>
    <fieldset class="plain"><legend class="label">Kolom (kosongkan semua = semua kolom) dan urutan</legend>
        <div class="collect-qty"><?php foreach ($result['all_columns'] as [$k, $label]): ?>
            <label class="check"><input type="checkbox" name="columns[]" value="<?= e($k) ?>"<?= in_array($k, $chosen, true) ? ' checked' : '' ?>> <span><?= e($label) ?></span></label>
        <?php endforeach; ?></div>
        <div class="filters"><?= form_select('sort', 'Urutkan menurut', ['' => 'Urutan bawaan'] + array_column($result['all_columns'], 1, 0), $v('sort')) ?>
            <?= form_select('dir', 'Arah', ['desc' => 'Terbesar dulu', 'asc' => 'Terkecil dulu'], $v('dir', 'desc')) ?></div>
    </fieldset>
    <?php endif; ?>
    <fieldset class="plain"><legend class="label">Pengiriman otomatis</legend>
        <div class="form-grid">
            <?= form_select('schedule', 'Jadwal', CustomReports::SCHEDULES, $v('schedule', 'none')) ?>
            <?= form_field('schedule_day', 'Hari (mingguan: 1=Senin…7=Minggu) / tanggal (bulanan: 1–28)', 'text', $v('schedule_day', '1'), null, ['inputmode' => 'numeric', 'maxlength' => 2]) ?>
            <?= form_field('schedule_hour', 'Jam kirim (0–23)', 'text', $v('schedule_hour', '7'), null, ['inputmode' => 'numeric', 'maxlength' => 2]) ?>
            <?= form_field('emails', 'Email penerima', 'text', $v('emails'), null, ['maxlength' => 500, 'placeholder' => 'pemilik@toko.id, akuntan@toko.id']) ?>
            <?= form_field('phones', 'WhatsApp penerima', 'text', $v('phones'), null, ['maxlength' => 300, 'placeholder' => '0812…, 0813…']) ?>
        </div>
    </fieldset>
    <p class="muted small">Ganti laporan dasar lalu simpan untuk memilih kolomnya. Email berisi tabel (50 baris pertama) dan tautan; WhatsApp berisi 10 baris teratas dan tautan.</p>
    <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan laporan</button>
    <?php if ($saved && $mine): ?></form><form method="post" action="/app/reports/custom/<?= (int) $saved['id'] ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm danger" type="submit" data-confirm="Hapus laporan ini?">Hapus laporan</button><?php endif; ?>
</form>
<?php endif; ?>
<?php if ($error): ?><div class="notice error"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($result): ?><section class="panel"><?= report_table($result['spec']) ?></section><?php endif; ?>
