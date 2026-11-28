<?php
/** @var ?array $customer @var array $old @var array $errors @var array $groups @var bool $canManage @var bool $canReceive @var array $history @var array $ar @var array $user @var ?array $loyalty @var array $credit @var array $special */
$f = fn (string $k) => (string) ($old[$k] ?? '');
$isHo = $user['scope'] === 'company';
$outstanding = $customer ? $customer['outstanding'] : '0';
// Tagihan terbuka untuk pesan WhatsApp.
$openAr = array_values(array_map(fn ($x) => $x + ['open_amount' => bcsub($x['amount'], $x['paid_amount'], 2)], array_filter($ar['receivables'] ?? [], fn ($x) => $x['status'] === 'open')));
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
        <div class="field-row">
        <?= form_field('tax_id', 'NPWP (opsional)', 'text', $f('tax_id'), $errors['tax_id'] ?? null, ['maxlength' => 40]) ?>
        <?= form_field('birth_date', 'Tanggal lahir (voucher ulang tahun)', 'date', $f('birth_date'), $errors['birth_date'] ?? null, ['max' => today()]) ?>
        </div>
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
        <div class="actions-row" style="margin:0 0 12px">
            <a class="btn btn-ghost btn-sm" href="/app/customers/list/<?= (int) $customer['id'] ?>/statement" target="_blank" rel="noopener"><?= icon('files') ?> Rekening koran</a>
            <?php if ($customer['email']): ?><form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>/statement" data-confirm="Kirim rekening koran ke <?= e($customer['email']) ?>?"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Kirim email</button></form><?php endif; ?>
            <?php if ($customer['phone'] && (float) $outstanding > 0): ?><a class="btn btn-ghost btn-sm" target="_blank" rel="noopener" href="https://wa.me/<?= e(Receipt::waNumber((string) $customer['phone'])) ?>?text=<?= rawurlencode(Statements::message($customer, $openAr, $user['company_name'])) ?>">WhatsApp</a><?php endif; ?>
        </div>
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

<?php if ($customer && $isHo):
    $pAcc = Portal::account((int) $user['company_id'], (int) $customer['id']); $pOn = Settings::get((int) $user['company_id'], 'portal_enabled') === '1';
    $pLink = $_SESSION['portal_link'] ?? null; unset($_SESSION['portal_link']); ?>
<section class="panel" id="portal">
    <div class="panel-head"><h2>Portal pelanggan</h2><span class="muted small">pelanggan memesan sendiri dengan harga khususnya, melihat tagihan dan sisa limit</span></div>
    <?php if (!$pOn): ?>
    <p class="muted">Portal belum aktif untuk perusahaan ini.</p>
    <?php if ($canManage): ?><form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="portal_enable"><button class="btn btn-ghost btn-sm" type="submit">Aktifkan portal pelanggan</button></form><?php endif; ?>
    <?php else: ?>
    <p><?php if ($pAcc && $pAcc['is_active']): ?>Login: <b class="mono" translate="no"><?= e($pAcc['login']) ?></b> · <?= $pAcc['password_hash'] ? 'aktif, login terakhir ' . e(format_datetime($pAcc['last_login_at'])) : 'menunggu aktivasi' ?><?php else: ?>Belum punya akses portal.<?php endif; ?></p>
    <?php if ($pLink): ?><p class="note-box"><?= icon('swap') ?><span>Tautan aktivasi (berlaku <?= Portal::TOKEN_HOURS ?> jam, hanya tampil sekali): <code class="mono" translate="no"><?= e($pLink) ?></code></span></p><?php endif; ?>
    <?php if ($canManage): ?>
    <div class="btn-row">
        <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="portal_invite"><button class="btn btn-ghost btn-sm" type="submit"><?= $pAcc && $pAcc['is_active'] ? 'Kirim ulang tautan / reset password' : 'Buat akses portal' ?></button></form>
        <?php if ($pAcc && $pAcc['is_active']): ?><form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="portal_disable"><button class="btn btn-ghost btn-sm danger" type="submit">Nonaktifkan akses</button></form><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($customer): $editPrice = $canManage && $user['scope'] === 'company'; ?>
<section class="panel" id="harga">
    <div class="panel-head"><h2>Harga khusus</h2><span class="muted small">berlaku otomatis di POS dan pesanan untuk pelanggan ini</span></div>
    <?php if ($special): ?><div class="table-wrap"><table class="table compact">
        <thead><tr><th>Barang</th><th class="num">Harga dasar</th><th class="num">Harga khusus</th><th></th></tr></thead>
        <tbody><?php foreach ($special as $sp): ?><tr><td><?= e($sp['name']) ?> <?= e((string) $sp['color_name']) ?><small class="block mono muted"><?= e($sp['sku']) ?></small></td>
            <td class="num"><?= rp($sp['base_price']) ?></td><td class="num"><b><?= rp($sp['price']) ?></b><?= $sp['sell_mode'] === 'length' ? '/m' : '' ?></td>
            <td><?php if ($editPrice): ?><form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="price_delete"><input type="hidden" name="id" value="<?= (int) $sp['id'] ?>"><button class="btn btn-ghost btn-sm danger" type="submit">Hapus</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody>
    </table></div><?php else: ?><p class="muted">Belum ada harga khusus.</p><?php endif; ?>
    <?php if ($editPrice): ?>
    <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>" class="field-row" style="margin-top:10px">
        <?= csrf_field() ?><input type="hidden" name="action" value="price">
        <?= form_field('price_sku', 'SKU', 'text', '', null, ['required' => true, 'class' => 'upper mono', 'maxlength' => 50]) ?>
        <?= form_field('price_value', 'Harga khusus (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric']) ?>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan harga</button>
    </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($customer): $canTopup = $user['branch'] && Company::kind($user['branch']['type']) === 'store' && Auth::can('finance.cash.manage'); ?>
<section class="panel" id="saldo">
    <div class="panel-head"><h2>Saldo pelanggan</h2><b><?= rp($customer['credit_balance'] ?? 0) ?></b></div>
    <div class="dash-cols even">
        <div><?php if ($credit): ?><ul class="doc-list"><?php foreach ($credit as $l): ?><li><span><?= e(StoreCredit::KINDS[$l['kind']] ?? $l['kind']) ?><small><?= e(format_datetime($l['created_at'])) ?> · <?= e((string) $l['doc_no']) ?><?= $l['method'] ? ' · ' . e(Pos::PAYMENT_LABELS[$l['method']] ?? $l['method']) : '' ?></small></span>
            <b class="<?= (float) $l['amount'] < 0 ? 'neg' : 'pos' ?>"><?= (float) $l['amount'] > 0 ? '+' : '' ?><?= rp($l['amount']) ?></b></li><?php endforeach; ?></ul><?php else: ?><p class="muted">Belum ada mutasi saldo.</p><?php endif; ?></div>
        <?php if ($canTopup): ?>
        <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>" class="stack-form" data-confirm="Isi ulang saldo <?= e($customer['name']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="topup">
            <?= form_field('topup_amount', 'Nominal isi ulang (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 13]) ?>
            <?= form_select('topup_method', 'Dibayar dengan', Pos::PAYMENT_METHODS, 'cash') ?>
            <?= form_field('topup_note', 'Catatan', 'text', '', null, ['maxlength' => 255]) ?>
            <button class="btn btn-primary" type="submit">Isi ulang saldo</button>
        </form>
        <?php else: ?><p class="small muted">Isi ulang dilakukan di kasir cabang (shift berjalan). Saldo dipakai sebagai metode bayar "Saldo" di POS.</p><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($loyalty): ?>
<section class="panel" id="poin">
    <div class="panel-head"><h2>Loyalitas</h2><span class="badge info"><?= e($loyalty['tier']) ?><?= $loyalty['multiplier'] > 1 ? ' · poin ×' . e((string) $loyalty['multiplier']) : '' ?></span></div>
    <div class="info-grid">
        <div><small>Saldo poin</small><b><?= Num::format((string) $loyalty['points']) ?></b><em class="small muted">senilai <?= rp($loyalty['value']) ?></em></div>
        <div><small>Belanja 12 bulan</small><b><?= rp($loyalty['spend']) ?></b></div>
        <div><small>Tingkat berikutnya</small><b><?= $loyalty['next_tier'] ? e($loyalty['next_tier']) : '—' ?></b><?php if ($loyalty['next_tier']): ?><em class="small muted">kurang <?= rp($loyalty['to_next']) ?></em><?php endif; ?></div>
        <div><small>Voucher aktif</small><b><?= $loyalty['vouchers'] ? e(implode(', ', array_column($loyalty['vouchers'], 'code'))) : '—' ?></b></div>
    </div>
    <div class="dash-cols even">
        <div>
        <?php if ($loyalty['ledger']): ?>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Keterangan</th><th class="num">Poin</th></tr></thead>
            <tbody><?php foreach ($loyalty['ledger'] as $l): ?><tr><td class="small nowrap"><?= e(format_datetime($l['created_at'])) ?></td><td class="small"><?= e(Loyalty::KINDS[$l['kind']] ?? $l['kind']) ?></td>
                <td class="small"><?= $l['sale_id'] ? '<a class="mono" href="/app/sales/history/' . (int) $l['sale_id'] . '">' . e($l['sale_no']) . '</a> ' : '' ?><?= e((string) $l['note']) ?><?= $l['expires_on'] ? '<small class="block muted">berlaku s.d. ' . e(format_date($l['expires_on'])) . '</small>' : '' ?></td>
                <td class="num <?= $l['points'] < 0 ? 'neg' : 'pos' ?>"><?= $l['points'] > 0 ? '+' : '' ?><?= Num::format((string) $l['points']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php else: ?><p class="muted">Belum ada mutasi poin.</p><?php endif; ?>
        </div>
        <?php if (Auth::can('customers.loyalty.manage')): ?>
        <form method="post" action="/app/customers/list/<?= (int) $customer['id'] ?>" class="stack-form" data-confirm="Sesuaikan poin <?= e($customer['name']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="points">
            <?= form_field('points', 'Poin (+ bonus / − koreksi)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 8, 'placeholder' => '100 atau -50']) ?>
            <?= form_field('points_note', 'Alasan', 'text', '', null, ['required' => true, 'minlength' => 5, 'maxlength' => 255]) ?>
            <button class="btn btn-ghost" type="submit">Simpan penyesuaian</button>
        </form>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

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
