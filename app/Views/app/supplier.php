<?php
/** @var ?array $supplier @var array $old @var array $errors @var bool $canManage @var bool $canPay @var array $ap @var array $products */
$f = fn (string $k) => (string) ($old[$k] ?? '');
$open = array_filter($ap['payables'], fn ($p) => $p['status'] === 'open');
$outstanding = array_reduce($open, fn ($c, $p) => bcadd($c, bcsub($p['amount'], $p['paid_amount'], 2), 2), '0');
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('users') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/suppliers">← Suppliers</a></p>
        <h1><?= $supplier ? e($supplier['name']) : 'Supplier Baru' ?></h1>
        <?php if ($supplier): ?><p class="muted"><span class="mono"><?= e($supplier['code']) ?></span> · <span class="badge <?= $supplier['is_active'] ? 'ok' : 'off' ?>"><?= $supplier['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></p><?php endif; ?>
    </div>
    <?php if ($supplier && Auth::can('purchasing.orders.manage') && $supplier['is_active']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/purchasing/orders/new?supplier=<?= (int) $supplier['id'] ?>"><?= icon('plus') ?> Buat PO</a></div><?php endif; ?>
</div>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Periksa kembali kolom yang ditandai.</span></div><?php endif; ?>

<div class="split-layout">
    <form method="post" action="/app/purchasing/suppliers/<?= $supplier ? (int) $supplier['id'] : 'new' ?>" class="panel" novalidate data-validate>
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <fieldset class="plain" <?= $canManage ? '' : 'disabled' ?>>
        <div class="field-row">
            <?= form_field('code', 'Kode supplier', 'text', $f('code'), $errors['code'] ?? null, ['required' => true, 'maxlength' => 30, 'class' => 'upper', 'placeholder' => 'SUP-001']) ?>
            <?= form_field('name', 'Nama supplier', 'text', $f('name'), $errors['name'] ?? null, ['required' => true, 'maxlength' => 160]) ?>
        </div>
        <div class="field-row">
            <?= form_field('contact_name', 'Nama kontak', 'text', $f('contact_name'), $errors['contact_name'] ?? null, ['maxlength' => 120]) ?>
            <?= form_field('phone', 'Telepon', 'tel', $f('phone'), $errors['phone'] ?? null, ['maxlength' => 30]) ?>
        </div>
        <div class="field-row">
            <?= form_field('email', 'Email', 'email', $f('email'), $errors['email'] ?? null, ['maxlength' => 160]) ?>
            <?= form_field('payment_terms', 'Termin pembayaran (hari)', 'text', $f('payment_terms'), $errors['payment_terms'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 3]) ?>
        </div>
        <?= form_field('address', 'Alamat', 'text', $f('address'), $errors['address'] ?? null, ['maxlength' => 255]) ?>
        <p class="form-section">Rekening</p>
        <div class="field-row three">
            <?= form_field('bank_name', 'Bank', 'text', $f('bank_name'), $errors['bank_name'] ?? null, ['maxlength' => 60]) ?>
            <?= form_field('bank_account', 'No. rekening', 'text', $f('bank_account'), $errors['bank_account'] ?? null, ['maxlength' => 40, 'class' => 'mono']) ?>
            <?= form_field('bank_holder', 'Atas nama', 'text', $f('bank_holder'), $errors['bank_holder'] ?? null, ['maxlength' => 120]) ?>
        </div>
        <?= form_field('note', 'Catatan', 'text', $f('note'), $errors['note'] ?? null, ['maxlength' => 255]) ?>
        </fieldset>
        <?php if ($canManage): ?><div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan</button></div><?php endif; ?>
    </form>

    <?php if ($supplier): ?>
    <section class="panel" id="hutang">
        <div class="panel-head"><h2>Hutang</h2><b><?= rp($outstanding) ?></b></div>
        <?php if ($canPay && bccomp($outstanding, '0', 2) > 0): ?>
        <form method="post" action="/app/purchasing/suppliers/<?= (int) $supplier['id'] ?>" class="stack-form" novalidate data-validate data-confirm="Catat pembayaran ke <?= e($supplier['name']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="pay">
            <?= form_field('amount', 'Jumlah dibayar (Rp)', 'text', (string) (int) $outstanding, null, ['required' => true, 'inputmode' => 'numeric']) ?>
            <?= form_select('method', 'Metode', Purchasing::PAY_METHODS, 'transfer') ?>
            <?= form_field('reference', 'Referensi (no. bukti transfer)', 'text', '', null, ['maxlength' => 60]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Catat Pembayaran</button>
            <p class="muted small">Dialokasikan otomatis ke tagihan dengan jatuh tempo paling awal.</p>
        </form>
        <?php endif; ?>
        <?php if ($ap['payables']): ?>
        <ul class="doc-list">
            <?php foreach ($ap['payables'] as $p): $late = $p['status'] === 'open' && $p['due_date'] < date('Y-m-d'); ?>
            <li><span><?php if ($p['grn_id']): ?><a class="mono" href="/app/warehouse/receiving/<?= (int) $p['grn_id'] ?>"><?= e($p['grn_no']) ?></a><?php else: ?><a class="mono" href="/app/purchasing/consignment"><?= e((string) $p['settlement_no']) ?></a><?php endif; ?><small><?= $p['po_no'] ? e($p['po_no']) . ' · ' : '' ?>jatuh tempo <?= e(format_date($p['due_date'])) ?></small></span>
                <span class="right"><b class="<?= $late ? 'warn-text' : '' ?>"><?= rp(bcsub($p['amount'], $p['paid_amount'], 2)) ?></b><small><?= $p['status'] === 'paid' ? 'lunas' : 'dari ' . rp($p['amount']) ?></small></span></li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?><p class="muted">Belum ada tagihan. Hutang dibuat otomatis dari penerimaan barang (GRN).</p><?php endif; ?>
        <?php if ($ap['payments']): ?>
        <p class="form-section">Pembayaran</p>
        <ul class="doc-list">
            <?php foreach ($ap['payments'] as $p): ?><li><span class="mono"><?= e($p['payment_no']) ?><small><?= e(format_datetime($p['created_at'])) ?> · <?= e(Purchasing::PAY_LABELS[$p['method']] ?? $p['method']) ?><?= $p['reference'] ? ' · ' . e($p['reference']) : '' ?></small></span><b><?= rp($p['amount']) ?></b></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if ($canManage): ?>
        <form method="post" action="/app/purchasing/suppliers/<?= (int) $supplier['id'] ?>" class="actions-row" data-confirm="<?= $supplier['is_active'] ? 'Nonaktifkan supplier? Tidak dapat dipilih untuk PO baru.' : 'Aktifkan kembali supplier?' ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn btn-ghost btn-sm <?= $supplier['is_active'] ? 'danger' : '' ?>" type="submit"><?= icon('power') ?> <?= $supplier['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>

<?php if ($products): ?>
<section class="panel">
    <div class="panel-head"><h2>Produk yang disuplai</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Harga beli terakhir</th><th class="num">Total diterima</th><th>PO terakhir</th></tr></thead>
        <tbody><?php foreach ($products as $p): ?><tr><td><?= stock_card_link((int) $p['id'], variant_label($p)) ?><small class="block mono muted"><?= e($p['sku']) ?></small></td>
            <td class="num"><?= rp($p['last_cost']) ?></td><td class="num"><?= qty_text($p['received'], $p['sell_mode']) ?></td><td><?= e(format_date($p['last_order'])) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
