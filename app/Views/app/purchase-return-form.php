<?php
/** @var array $branch @var array $suppliers @var ?array $supplier @var array $rolls @var array $pcsItems @var string $openPayable @var ?string $error */
$statusLabel = fn ($s) => Stock::ROLL_STATUS[$s] ?? [$s, 'off'];
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/purchasing/returns">← Purchase Returns</a></p>
        <h1>Retur Pembelian · <?= e($branch['name']) ?></h1>
        <p class="muted">Pilih supplier, lalu centang roll yang dikembalikan (roll keluar utuh) atau isi jumlah barang satuan. Nilai retur memakai harga beli roll dari GRN, atau HPP terakhir untuk barang satuan.</p>
    </div>
</div>
<?php if ($error): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>

<form method="get" action="/app/purchasing/returns/new" class="panel filters">
    <label class="grow"><span>Supplier</span><select name="supplier_id" data-autosubmit><option value="">Pilih supplier…</option>
        <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $supplier && (int) $supplier['id'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?> · hutang <?= e(rp($s['outstanding'])) ?></option><?php endforeach; ?></select></label>
    <noscript><button class="btn btn-ghost btn-sm" type="submit">Pilih</button></noscript>
</form>

<?php if ($supplier): ?>
<form method="post" action="/app/purchasing/returns/new" class="panel" novalidate data-confirm="Catat retur ke <?= e($supplier['name']) ?>? Barang langsung keluar dari stok gudang.">
    <?= csrf_field() ?><input type="hidden" name="supplier_id" value="<?= (int) $supplier['id'] ?>">
    <div class="panel-head"><h2>Roll dari <?= e($supplier['name']) ?></h2><span class="muted small">Hutang terbuka <?= rp($openPayable) ?></span></div>
    <?php if (!$rolls): ?><p class="muted">Tidak ada roll dari supplier ini di gudang.</p><?php else: ?>
    <div class="table-wrap report-wrap"><table class="table">
        <thead><tr><th><span class="sr-only">Pilih</span></th><th>Roll</th><th>Barang</th><th>GRN</th><th>Status</th><th class="num">Sisa</th><th class="num">Harga beli</th><th class="num">Nilai</th></tr></thead>
        <tbody><?php foreach ($rolls as $r): $cost = $r['unit_cost'] ?? $r['cost_price'] ?? 0; ?>
        <tr><td><input type="checkbox" name="rolls[]" value="<?= (int) $r['id'] ?>"<?= $r['status'] === 'damaged' ? ' checked' : '' ?> aria-label="Retur <?= e($r['roll_code']) ?>"></td>
            <td class="mono small"><a href="/app/inventory/rolls/<?= (int) $r['id'] ?>"><?= e($r['roll_code']) ?></a><small class="block muted"><?= e($r['batch'] ?? '') ?></small></td>
            <td class="small"><?= e(variant_label($r)) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
            <td class="mono small"><?= e($r['grn_no'] ?? '—') ?></td><td><?= status_badge(Stock::ROLL_STATUS, $r['status']) ?></td>
            <td class="num"><?= Num::length($r['remaining_length']) ?> m</td><td class="num"><?= rp($cost) ?></td><td class="num"><?= rp((float) $cost * (float) $r['remaining_length']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if ($pcsItems): ?>
    <p class="form-section">Barang satuan (pcs)</p>
    <div class="target-grid">
        <?php foreach ($pcsItems as $p): ?>
        <label class="field"><span class="label"><?= e(variant_label($p)) ?> <small class="mono muted"><?= e($p['sku']) ?> · stok <?= Num::format($p['qty']) ?></small></span>
            <input name="pcs[<?= (int) $p['id'] ?>]" inputmode="numeric" placeholder="0"></label>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <p class="form-section">Retur</p>
    <div class="field-row">
        <?= form_select('reason', 'Alasan', Purchasing::RETURN_REASONS, input('reason') ?: 'damaged') ?>
        <?= form_select('settlement', 'Penyelesaian', Purchasing::SETTLEMENTS, input('settlement') ?: (bccomp($openPayable, '0', 2) > 0 ? 'payable' : 'refund')) ?>
        <?= form_select('refund_method', 'Cara uang kembali', Purchasing::PAY_METHODS, input('refund_method') ?: 'transfer', null, 'Bila uang kembali') ?>
    </div>
    <?= form_field('note', 'Catatan untuk supplier', 'text', input('note'), null, ['maxlength' => 255, 'placeholder' => 'Contoh: 2 roll bernoda, dikirim balik dengan ekspedisi yang sama']) ?>
    <div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Catat retur</button></div>
</form>
<?php endif; ?>
