<?php
/** @var ?array $customer @var array $old @var array $errors @var array $groups @var bool $canManage @var bool $canReceive @var array $history @var array $ar @var array $user */
$f = fn (string $k) => (string) ($old[$k] ?? '');
$isHo = $user['scope'] === 'company';
$outstanding = $customer ? $customer['outstanding'] : '0';
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/customers/list">← Customer List</a></p>
        <h1><?= $customer ? e($customer['name']) : 'Pelanggan Baru' ?></h1>
        <?php if ($customer): ?><p class="muted"><span class="mono"><?= e($customer['code']) ?></span> · <?= e(Customers::TYPES[$customer['type']] ?? '') ?><?= $customer['group_name'] ? ' · ' . e($customer['group_name']) : '' ?>
            · <span class="badge <?= $customer['is_active'] ? 'ok' : 'off' ?>"><?= $customer['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></p><?php endif; ?>
    </div>
</div>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>

<?php if ($customer): ?>
<section class="info-grid">
    <div><small>Piutang berjalan</small><b><?= rp($outstanding) ?></b></div>
    <div><small>Limit kredit</small><b><?= (float) $customer['credit_limit'] > 0 ? rp($customer['credit_limit']) : 'Tanpa tempo' ?></b></div>
    <div><small>Sisa limit</small><b><?= rp(max(0, (float) $customer['credit_limit'] - (float) $outstanding)) ?></b></div>
    <div><small>Termin</small><b><?= (int) $customer['payment_terms'] ?> hari</b></div>
</section>
<?php endif; ?>

<div class="split-layout">
    <form method="post" action="/app/customers/list/<?= $customer ? (int) $customer['id'] : 'new' ?>" class="panel" novalidate data-validate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <fieldset class="plain" <?= $canManage ? '' : 'disabled' ?>>
        <div class="field-row">
            <?= form_field('name', 'Nama pelanggan / toko', 'text', $f('name'), $errors['name'] ?? null, ['required' => true, 'maxlength' => 120]) ?>
            <?= form_field('code', 'Kode', 'text', $f('code'), $errors['code'] ?? null, ['maxlength' => 30, 'class' => 'upper', 'placeholder' => 'Otomatis'], $customer ? '' : 'Kosongkan untuk kode otomatis.') ?>
        </div>
        <div class="field-row">
            <?= form_select('type', 'Jenis pelanggan', Customers::TYPES, $f('type'), $errors['type'] ?? null) ?>
            <div class="field"><label for="f_group_id">Kelompok harga</label>
                <select id="f_group_id" name="group_id"><option value="">Tanpa kelompok</option>
                    <?php foreach ($groups as $g): if (!$g['is_active'] && (string) $g['id'] !== $f('group_id')) continue; ?><option value="<?= (int) $g['id'] ?>"<?= $f('group_id') === (string) $g['id'] ? ' selected' : '' ?>><?= e($g['name']) ?><?= (float) $g['discount_pct'] ? ' (diskon ' . str_replace('.', ',', rtrim(rtrim($g['discount_pct'], '0'), '.')) . '%)' : '' ?></option><?php endforeach; ?></select>
                <?php if (isset($errors['group_id'])): ?><p class="error"><?= e($errors['group_id']) ?></p><?php endif; ?></div>
        </div>
        <div class="field-row">
            <?= form_field('phone', 'Telepon / WhatsApp', 'tel', $f('phone'), $errors['phone'] ?? null, ['maxlength' => 30]) ?>
            <?= form_field('email', 'Email', 'email', $f('email'), $errors['email'] ?? null, ['maxlength' => 160]) ?>
        </div>
        <?= form_field('address', 'Alamat', 'text', $f('address'), $errors['address'] ?? null, ['maxlength' => 255]) ?>
        <?= form_field('tax_id', 'NPWP (opsional)', 'text', $f('tax_id'), $errors['tax_id'] ?? null, ['maxlength' => 40]) ?>
        <p class="form-section">Kredit</p>
        <div class="field-row">
            <?= form_field('credit_limit', 'Limit kredit (Rp)', 'text', $f('credit_limit'), $errors['credit_limit'] ?? null, $isHo ? ['inputmode' => 'numeric'] : ['readonly' => true], $isHo ? '0 = hanya tunai. Di atas 0 = boleh bayar tempo di POS.' : 'Diatur kantor pusat.') ?>
            <?= form_field('payment_terms', 'Termin (hari)', 'text', $f('payment_terms'), $errors['payment_terms'] ?? null, $isHo ? ['inputmode' => 'numeric', 'maxlength' => 3] : ['readonly' => true]) ?>
        </div>
        <?= form_field('note', 'Catatan', 'text', $f('note'), $errors['note'] ?? null, ['maxlength' => 255]) ?>
        </fieldset>
        <?php if ($canManage): ?><div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan</button></div><?php endif; ?>
    </form>

    <?php if ($customer): ?>
    <section class="panel" id="piutang">
        <div class="panel-head"><h2>Piutang</h2><b><?= rp($outstanding) ?></b></div>
        <?php if ($canReceive && (float) $outstanding > 0): ?>
        <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>" class="stack-form" novalidate data-validate data-confirm="Catat pembayaran piutang dari <?= e($customer['name']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="receive">
            <?= form_field('amount', 'Jumlah diterima (Rp)', 'text', (string) (int) $outstanding, null, ['required' => true, 'inputmode' => 'numeric']) ?>
            <?= form_select('method', 'Metode', Finance::RECEIVE_METHODS, 'cash') ?>
            <?= form_field('reference', 'Referensi', 'text', '', null, ['maxlength' => 60]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Terima Pembayaran</button>
            <p class="muted small">Dialokasikan ke tagihan dengan jatuh tempo paling awal.</p>
        </form>
        <?php endif; ?>
        <?php if ($ar['receivables']): ?>
        <ul class="doc-list">
            <?php foreach ($ar['receivables'] as $r): if ($r['status'] === 'void') continue; $late = $r['status'] === 'open' && $r['due_date'] < date('Y-m-d'); ?>
            <li><span><a class="mono" href="/app/sales/history/<?= (int) $r['sale_id'] ?>"><?= e($r['sale_no']) ?></a><small><?= e($r['branch_code']) ?> · jatuh tempo <?= e(format_date($r['due_date'])) ?></small></span>
                <span class="right"><b class="<?= $late ? 'warn-text' : '' ?>"><?= rp(bcsub($r['amount'], $r['paid_amount'], 2)) ?></b><small><?= $r['status'] === 'paid' ? 'lunas' : 'dari ' . rp($r['amount']) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?><p class="muted">Belum ada penjualan tempo.</p><?php endif; ?>
        <?php if ($ar['receipts']): ?>
        <p class="form-section">Pembayaran diterima</p>
        <ul class="doc-list"><?php foreach ($ar['receipts'] as $p): ?><li><span class="mono"><?= e($p['receipt_no']) ?><small><?= e(format_datetime($p['created_at'])) ?> · <?= e(Finance::RECEIVE_METHODS[$p['method']] ?? $p['method']) ?></small></span><b><?= rp($p['amount']) ?></b></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($canManage): ?>
        <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>" class="actions-row" data-confirm="<?= $customer['is_active'] ? 'Nonaktifkan pelanggan?' : 'Aktifkan pelanggan?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-ghost btn-sm <?= $customer['is_active'] ? 'danger' : '' ?>" type="submit"><?= icon('power') ?> <?= $customer['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>

<?php if ($history): ?>
<section class="panel">
    <div class="panel-head"><h2>Riwayat pembelian</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Transaksi</th><th>Tanggal</th><th>Cabang</th><th>Pembayaran</th><th class="num">Total</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($history as $h): ?><tr><td><a class="mono" href="/app/sales/history/<?= (int) $h['id'] ?>"><?= e($h['sale_no']) ?></a></td><td class="small"><?= e(format_datetime($h['created_at'])) ?></td>
            <td class="mono small"><?= e($h['branch_code']) ?></td><td class="small"><?= e(implode(', ', array_map(fn ($m) => Pos::PAYMENT_LABELS[$m] ?? $m, explode(',', (string) $h['methods'])))) ?></td>
            <td class="num"><?= rp($h['total']) ?></td><td><?= $h['status'] === 'void' ? '<span class="badge off">Void</span>' : '<span class="badge ok">Selesai</span>' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
