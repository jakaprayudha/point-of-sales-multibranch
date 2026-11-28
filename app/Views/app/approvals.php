<?php
/** @var array $user @var array $values @var array $errors @var array $roles @var array $pending @var bool $canManage */
$isHo = $user['scope'] === 'company';
$edit = $canManage && $isHo;
$totalPending = array_sum(array_map('count', $pending));
$v = fn (string $k) => (string) ($values[$k] ?? '');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Approval Settings</h1>
        <p class="muted">Persetujuan dua tingkat: lokasi mengajukan, kantor pusat menyetujui. Atur batasnya di sini dan proses dokumen yang menunggu.</p>
    </div>
</div>

<?php if ($isHo): ?>
<section class="panel" id="kotak">
    <div class="panel-head"><h2>Menunggu persetujuan</h2><span class="pill-count"><?= $totalPending ?> dokumen</span></div>
    <?php if (!$totalPending): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('check') ?></span><h3>Semua sudah diproses</h3><p class="muted">Tidak ada dokumen yang menunggu persetujuan kantor pusat.</p></div>
    <?php else: ?>
    <div class="approval-groups">
        <?php foreach (Approvals::KINDS as $kind => [$label, $ic, $rule]): if (empty($pending[$kind])) continue; ?>
        <div class="approval-group">
            <h3><span class="ico-tile sm"><?= icon($ic) ?></span><?= e($label) ?> <span class="badge warn"><?= count($pending[$kind]) ?></span></h3>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Dokumen</th><th>Lokasi</th><th>Diajukan</th><th>Keterangan</th><th class="num">Nilai</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($pending[$kind] as $p): ?>
                    <tr>
                        <td class="mono small"><a href="<?= e($p['href']) ?>"><?= e($p['no']) ?></a></td>
                        <td class="mono small"><?= e($p['where']) ?></td>
                        <td class="small nowrap"><?= e(format_datetime($p['at'])) ?><small class="block muted"><?= e($p['by'] ?? '—') ?></small></td>
                        <td class="small"><?= e((string) $p['note']) ?><?php if (!empty($p['blocked'])): ?><small class="block warn-text"><?= e($p['blocked']) ?></small><?php endif; ?></td>
                        <td class="num"><?= $p['amount'] !== null ? rp($p['amount']) : '—' ?></td>
                        <td class="nowrap">
                            <?php if ($kind === 'price' && $edit): ?>
                            <?php if ($p['requested_by'] === (int) $user['id']): ?><small class="muted">Menunggu pengguna lain</small><?php else: ?>
                            <form method="post" action="/app/admin/approvals" class="btn-row tight">
                                <?= csrf_field() ?><input type="hidden" name="action" value="price"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                <input name="note" class="input-sm" maxlength="255" placeholder="Catatan (wajib untuk tolak)" aria-label="Catatan">
                                <button class="btn btn-ghost btn-sm" name="decision" value="approve" type="submit">Setujui</button>
                                <button class="btn btn-ghost btn-sm danger" name="decision" value="reject" type="submit">Tolak</button>
                            </form>
                            <?php endif; ?>
                            <?php elseif ($kind === 'void' && $edit): ?>
                            <form method="post" action="<?= e($p['href']) ?>" class="btn-row tight">
                                <?= csrf_field() ?><input type="hidden" name="back" value="approvals">
                                <button class="btn btn-ghost btn-sm danger" name="action" value="void_approve" type="submit" data-confirm="Setujui void <?= e($p['no']) ?>? Stok dikembalikan."<?= !empty($p['blocked']) ? ' disabled' : '' ?>>Setujui</button>
                                <button class="btn btn-ghost btn-sm" name="action" value="void_reject" type="submit">Tolak</button>
                            </form>
                            <?php else: ?>
                            <a class="btn btn-ghost btn-sm" href="<?= e($p['href']) ?>">Tinjau</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<div class="dash-cols">
    <?php if ($canManage && $user['scope'] === 'company'): $qa = Settings::get((int) $user['company_id'], 'quick_approval') === '1'; ?>
    <section class="panel" id="hp">
        <div class="panel-head"><h2>Persetujuan dari HP</h2><span class="badge <?= $qa ? 'ok' : 'off' ?>"><?= $qa ? 'Aktif' : 'Nonaktif' ?></span></div>
        <form method="post" action="/app/admin/approvals" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="quick">
            <label class="check"><input type="checkbox" name="quick_approval" value="1"<?= $qa ? ' checked' : '' ?>> <span>Kirim tautan sekali pakai (berlaku 48 jam) ke email penyetuju, dan WhatsApp bila nomor diisi di Perangkat &amp; Sesi dan gateway aktif</span></label>
            <button class="btn btn-ghost btn-sm" type="submit">Simpan</button>
        </form>
        <p class="small muted">Berlaku untuk PO, void, dan Purchase Request. Tautan hanya untuk penyetuju yang dituju dan tidak bisa dipakai dua kali.</p>
    </section>
    <?php endif; ?>
    <section class="panel" id="aturan">
        <div class="panel-head"><h2>Batas persetujuan</h2></div>
        <form method="post" action="/app/admin/approvals" class="stack-form" novalidate data-validate>
            <fieldset class="plain"<?= $edit ? '' : ' disabled' ?>>
            <?= csrf_field() ?><input type="hidden" name="action" value="rules">
            <?= form_field('po_approval_limit', 'Purchase order di atas (Rp)', 'text', $v('po_approval_limit'), $errors['po_approval_limit'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 15], 'PO yang dibuat gudang di atas nilai ini menunggu persetujuan kantor pusat.') ?>
            <?= form_field('po_second_approval_limit', 'PO dua tingkat di atas (Rp)', 'text', $v('po_second_approval_limit'), $errors['po_second_approval_limit'] ?? null, ['inputmode' => 'numeric', 'maxlength' => 15, 'placeholder' => 'Kosong = satu persetujuan'], 'PO di atas nilai ini butuh dua Admin HO berbeda, termasuk PO yang dibuat kantor pusat.') ?>
            <?= form_field('void_approval_limit', 'Void transaksi di atas (Rp)', 'text', $v('void_approval_limit'), $errors['void_approval_limit'] ?? null, ['inputmode' => 'numeric', 'maxlength' => 15, 'placeholder' => 'Kosong = tanpa persetujuan'], 'Void oleh cabang di atas nilai ini diajukan ke kantor pusat. Isi 0 agar semua void perlu persetujuan; kosongkan bila tidak perlu.') ?>
            <?= form_field('adjust_limit_m', 'Koreksi / write-off roll lebih dari (meter)', 'text', $v('adjust_limit_m'), $errors['adjust_limit_m'] ?? null, ['inputmode' => 'decimal', 'maxlength' => 10, 'placeholder' => 'Kosong = tanpa batas'], 'Di atas batas ini, lokasi harus mengajukan stock opname yang diposting kantor pusat.') ?>
            <?= form_field('price_approval_pct', 'Perubahan harga jual lebih dari (%)', 'text', $v('price_approval_pct'), $errors['price_approval_pct'] ?? null, ['inputmode' => 'decimal', 'maxlength' => 6, 'placeholder' => 'Kosong = tanpa persetujuan'], 'Naik atau turun. Harga lama tetap berlaku sampai disetujui pengguna lain (bukan pengaju).') ?>
            <?= form_field('adjust_limit_pcs', 'Koreksi stok satuan lebih dari (pcs)', 'text', $v('adjust_limit_pcs'), $errors['adjust_limit_pcs'] ?? null, ['inputmode' => 'numeric', 'maxlength' => 7, 'placeholder' => 'Kosong = tanpa batas']) ?>
            <?php if ($edit): ?><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan aturan</button><?php endif; ?>
            </fieldset>
        </form>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Aturan tetap</h2></div>
        <ul class="rule-list">
            <li><?= icon('clipboard') ?><div><b>Purchase request</b><small>Semua PR dari cabang dan gudang disetujui kantor pusat sebelum dibuat PO.</small></div></li>
            <li><?= icon('check') ?><div><b>Posting stock opname</b><small>Lokasi menghitung dan mengajukan; selisih masuk ledger setelah kantor pusat memposting.</small></div></li>
            <li><?= icon('truck') ?><div><b>Transfer</b><small>Disetujui lokasi asal. Selisih saat penerimaan ditutup oleh kantor pusat.</small></div></li>
            <li><?= icon('swap') ?><div><b>Retur di luar batas hari</b><small>Hanya diproses pengguna kantor pusat (batas hari di System Settings).</small></div></li>
            <li><?= icon('users') ?><div><b>Limit kredit pelanggan</b><small>Hanya kantor pusat yang dapat mengubah limit kredit dan termin.</small></div></li>
        </ul>
    </section>
</div>

<section class="panel" id="diskon">
    <div class="panel-head"><h2>Batas diskon kasir per peran</h2><a class="btn btn-ghost btn-sm" href="/app/admin/users?tab=roles">Users &amp; Roles</a></div>
    <p class="muted small">Persentase maksimum diskon manual dari subtotal struk. Voucher tidak dihitung dalam batas ini. Pengguna dengan beberapa peran memakai batas terbesar. HO Admin selalu 100%.</p>
    <?php if (isset($errors['discount'])): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($errors['discount']) ?></span></div><?php endif; ?>
    <form method="post" action="/app/admin/approvals#diskon">
        <fieldset class="plain"<?= $edit ? '' : ' disabled' ?>>
        <?= csrf_field() ?><input type="hidden" name="action" value="discounts">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Peran</th><th>Cakupan</th><th class="num">Pengguna aktif</th><th class="num">Batas diskon (%)</th></tr></thead>
                <tbody>
                <?php foreach ($roles as $r): ?>
                <tr>
                    <td><b><?= e($r['name']) ?></b><?php if ($r['description']): ?><small class="block muted"><?= e($r['description']) ?></small><?php endif; ?></td>
                    <td><?= $r['scope'] === 'company' ? 'Kantor pusat' : 'Lokasi' ?></td>
                    <td class="num"><?= (int) $r['active_count'] ?></td>
                    <td class="num"><input class="pct-input" name="discount[<?= (int) $r['id'] ?>]" value="<?= e(rtrim(rtrim((string) $r['discount_limit'], '0'), '.') ?: '0') ?>" inputmode="decimal" maxlength="6" aria-label="Batas diskon <?= e($r['name']) ?>"></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($edit): ?><button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan batas diskon</button><?php endif; ?>
        </fieldset>
    </form>
</section>
