<?php
/** @var array $branch @var ?array $shift @var ?array $sale @var array $lines @var ?string $blocker @var ?string $errors @var array $found @var string $q */
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/returns">← Retur Penjualan</a></p>
        <h1>Retur baru</h1>
        <p class="muted">Batas retur <?= Settings::int((int) $user['company_id'], 'return_days') ?> hari sejak transaksi. Kain potong dihitung dalam meter. Dana dikembalikan proporsional, termasuk potongan diskon transaksi.</p>
    </div>
</div>

<?php if (!$shift): ?>
<div class="notice info"><?= icon('cash') ?><span>Buka shift kasir terlebih dahulu, karena pengembalian dana dicatat di shift. <a href="/app/finance/cash">Buka shift</a></span></div>
<?php endif; ?>

<?php if (!$sale): ?>
<section class="panel">
    <form method="get" action="/app/sales/returns/new" class="filters">
        <label class="grow"><span>Cari transaksi asal</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="No. transaksi (INV/...) atau nama pelanggan" autofocus></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Cari</button>
    </form>
    <?php if ($q !== '' && !$found): ?><p class="muted">Transaksi tidak ditemukan di <?= e($branch['name']) ?>.</p><?php endif; ?>
    <?php if ($found): ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>No. transaksi</th><th>Waktu</th><th>Pelanggan</th><th class="num">Total</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($found as $f): ?>
            <tr><td class="mono"><?= e($f['sale_no']) ?></td><td><?= e(format_datetime($f['created_at'])) ?></td><td><?= e($f['customer_name'] ?: 'Walk-in') ?></td>
                <td class="num">Rp <?= Num::format($f['total']) ?></td><td class="actions-cell"><a class="btn btn-ghost btn-sm" href="/app/sales/returns/new?sale=<?= (int) $f['id'] ?>">Pilih</a></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php else: ?>
<?php if ($errors): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($errors) ?></span></div><?php endif; ?>
<?php if ($blocker): ?><div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($blocker) ?></span></div><?php endif; ?>
<form method="post" action="/app/sales/returns/new?sale=<?= (int) $sale['id'] ?>" class="split-layout" data-confirm="Simpan retur dan kembalikan dana ke pelanggan?">
    <?= csrf_field() ?><input type="hidden" name="sale_id" value="<?= (int) $sale['id'] ?>">
    <section class="panel">
        <div class="panel-head">
            <h2>Barang dari <a class="mono" href="/app/sales/history/<?= (int) $sale['id'] ?>"><?= e($sale['sale_no']) ?></a></h2>
            <span class="muted small"><?= e(format_datetime($sale['created_at'])) ?> · <?= e($sale['customer_name'] ?: 'Walk-in') ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="num">Terjual</th><th class="num">Bisa diretur</th><th class="num">Jumlah retur</th></tr></thead>
                <tbody>
                <?php foreach ($lines as $l): $isLen = $l['sell_mode'] === 'length'; $left = (float) $l['returnable']; ?>
                <tr>
                    <td><b><?= e($l['description']) ?></b><small class="mono"><?= e($l['sku']) ?> · Rp <?= Num::format($l['line_total']) ?></small></td>
                    <td class="num nowrap"><?= $isLen ? Num::length($l['base_qty']) . ' m' : Num::format($l['base_qty']) . ' pcs' ?></td>
                    <td class="num nowrap"><?= $isLen ? Num::length($l['returnable']) . ' m' : Num::format($l['returnable']) . ' pcs' ?></td>
                    <td class="num">
                        <?php if ($left > 0): ?>
                        <span class="qty-cell">
                            <input name="qty[<?= (int) $l['id'] ?>]" inputmode="decimal" value="<?= e(($_POST['qty'][$l['id']] ?? '') ?: '') ?>" placeholder="0" aria-label="Jumlah retur <?= e($l['description']) ?>">
                            <small><?= $isLen ? 'm' : 'pcs' ?></small>
                            <button type="button" class="chip-btn" data-fill="<?= e($isLen ? number_format($left, 3, ',', '') : (string) (int) $left) ?>">Semua</button>
                        </span>
                        <?php else: ?><span class="muted">Sudah diretur</span><?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Detail retur</h2></div>
        <?= form_select('reason', 'Alasan retur', Sales::RETURN_REASONS, (string) ($_POST['reason'] ?? '')) ?>
        <fieldset class="type-cards">
            <legend>Kondisi barang</legend>
            <?php foreach (Sales::CONDITIONS as $k => $label): ?>
            <label class="type-card"><input type="radio" name="condition" value="<?= $k ?>" <?= ($_POST['condition'] ?? 'good') === $k ? 'checked' : '' ?>>
                <span class="ico-tile sm <?= $k === 'good' ? 'store' : 'warehouse' ?>"><?= icon($k === 'good' ? 'check' : 'alert') ?></span>
                <span><b><?= $k === 'good' ? 'Baik' : 'Rusak' ?></b><small><?= e($label) ?></small></span></label>
            <?php endforeach; ?>
        </fieldset>
        <?php $hasCredit = (bool) db()->query('SELECT COUNT(*) FROM receivables WHERE sale_id = ' . (int) $sale['id'] . " AND status = 'open'")->fetchColumn(); ?>
        <?= form_select('refund_method', 'Pengembalian dana melalui', Pos::PAYMENT_METHODS + ($hasCredit ? [Pos::CREDIT => 'Potong piutang pelanggan'] : []) + [Pos::EXCHANGE => 'Tukar barang (lanjut ke POS)'] + (!empty($sale['customer_id']) ? [StoreCredit::METHOD => 'Saldo pelanggan'] : []), (string) ($_POST['refund_method'] ?? ($hasCredit ? Pos::CREDIT : 'cash'))) ?>
        <button class="btn btn-primary btn-block" type="submit" <?= $blocker || !$shift ? 'disabled' : '' ?>><?= icon('check') ?> Simpan Retur</button>
    </section>
</form>
<?php endif; ?>
