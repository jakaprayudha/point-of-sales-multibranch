<?php
/** @var array $roll @var array $moves @var array $events @var string $sold @var string $reserved @var bool $canManage */
$st = $roll['status'];
$movable = in_array($st, ['available', 'partial'], true);
$flagged = in_array($st, ['damaged', 'quarantine'], true);
$rid = (int) $roll['id'];
$action = "/app/inventory/rolls/$rid";
$evLabels = ['received' => 'Diterima', 'status' => 'Status', 'putaway' => 'Putaway', 'adjust' => 'Koreksi panjang', 'write_off' => 'Write-off', 'opname' => 'Opname', 'transfer' => 'Transfer', 'split' => 'Dipotong'];
?>
<div class="page-title">
    <span class="sw lg" style="background:<?= e($roll['color_hex'] ?: '#ccc') ?>"></span>
    <div>
        <p class="eyebrow"><a href="/app/inventory/rolls">← Roll Management</a></p>
        <h1 class="mono"><?= e($roll['roll_code']) ?></h1>
        <p class="muted"><?= stock_card_link((int) $roll['variant_id'], variant_label($roll)) ?> · <span class="mono"><?= e($roll['sku']) ?></span> · <?= status_badge(Stock::ROLL_STATUS, $st) ?></p>
    </div>
    <div class="title-actions"><a class="btn btn-ghost" href="/app/products/barcode?tab=roll&amp;q=<?= urlencode($roll['roll_code']) ?>"><?= icon('qr') ?> Label</a></div>
</div>

<section class="info-grid">
    <div><small>Panjang awal</small><b><?= Num::length($roll['initial_length']) ?> m</b></div>
    <div><small>Sisa</small><b><?= Num::length($roll['remaining_length']) ?> m</b></div>
    <div><small>Terjual</small><b><?= Num::length($sold) ?> m</b></div>
    <div><small>Reservasi pesanan</small><b><?= Num::length($reserved) ?> m</b></div>
    <div><small>Lokasi</small><b><?= e($roll['branch_name']) ?><?= $roll['bin_location'] ? ' · <span class="mono">' . e($roll['bin_location']) . '</span>' : '' ?></b></div>
    <div><small>Batch</small><b><?= e($roll['batch'] ?: '—') ?></b></div>
    <div><small>Supplier · GRN</small><b><?= e($roll['supplier_name'] ?: '—') ?><?= $roll['grn_id'] ? ' · <a href="/app/warehouse/receiving/' . (int) $roll['grn_id'] . '">' . e($roll['grn_no']) . '</a>' : '' ?></b></div>
    <div><small>Diterima</small><b><?= e(format_datetime($roll['received_at'])) ?></b></div>
</section>
<?php if ($roll['note']): ?><div class="notice info"><?= icon('alert') ?><span><?= e($roll['note']) ?></span></div><?php endif; ?>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Kartu roll</h2><span class="muted small">Jumlah ledger = sisa roll</span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Waktu</th><th>Lokasi</th><th>Jenis</th><th class="num">Meter</th><th class="num">Saldo</th><th>Referensi</th></tr></thead>
                <tbody>
                <?php $bal = '0'; foreach ($moves as $m): $bal = bcadd($bal, $m['qty'], 3); $neg = bccomp($m['qty'], '0', 3) < 0; $link = Stock::refLink($m['ref_type'], $m['ref_id'] !== null ? (int) $m['ref_id'] : null); ?>
                <tr>
                    <td class="small nowrap"><?= e(format_datetime($m['created_at'])) ?></td>
                    <td class="mono small"><?= e($m['branch_code']) ?></td>
                    <td><?= e(Stock::MOVEMENT_TYPES[$m['type']] ?? $m['type']) ?></td>
                    <td class="num <?= $neg ? 'neg' : 'pos' ?>"><?= ($neg ? '−' : '+') . Num::length(ltrim($m['qty'], '-')) ?></td>
                    <td class="num"><b><?= Num::length($bal) ?></b></td>
                    <td class="small"><?= $link ? '<a href="' . $link . '">' . e($m['note'] ?: '#' . $m['ref_id']) . '</a>' : e($m['note'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($st === 'in_transit'): ?><p class="note-box"><?= icon('truck') ?><span>Roll sedang dikirim: sudah keluar dari ledger lokasi asal dan masuk ke lokasi tujuan saat diterima.</span></p><?php endif; ?>
        <?php if ($events): ?>
        <p class="form-section">Riwayat roll</p>
        <ul class="activity">
            <?php foreach ($events as $ev): ?>
            <li><span class="dot" aria-hidden="true"></span><div><b><?= e($evLabels[$ev['event']] ?? $ev['event']) ?><?php if ($ev['to_value'] !== null && $ev['event'] !== 'transfer'): ?>: <?= e(in_array($ev['event'], ['adjust', 'opname', 'write_off', 'split'], true) ? Num::length($ev['from_value']) . ' → ' . Num::length($ev['to_value']) . ' m' : (Stock::ROLL_STATUS[$ev['to_value']][0] ?? $ev['to_value'])) ?><?php endif; ?></b>
                <small><?= e(format_datetime($ev['created_at'])) ?><?= $ev['user_name'] ? ' · ' . e($ev['user_name']) : '' ?><?= $ev['note'] ? ' · ' . e($ev['note']) : '' ?></small></div></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>

    <?php if ($canManage && isset($user['branches'][(int) $roll['branch_id']])): ?>
    <section class="panel">
        <div class="panel-head"><h2>Tindakan</h2></div>
        <?php if ($st === 'reserved' || $st === 'in_transit'): ?>
        <p class="muted">Roll ini sedang dalam transfer. Kelola dari dokumen transfer.</p>
        <?php elseif (in_array($st, ['empty', 'lost'], true)): ?>
        <p class="muted">Roll sudah habis atau hilang. Gunakan koreksi panjang bila ternyata masih ada fisiknya.</p>
        <?php endif; ?>

        <?php if (!in_array($st, ['reserved', 'in_transit', 'empty', 'lost'], true)): ?>
        <form method="post" action="<?= $action ?>" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="bin">
            <label class="field"><span class="label">Lokasi simpan (putaway)</span><input name="bin" value="<?= e($roll['bin_location'] ?? '') ?>" class="upper mono" maxlength="40" placeholder="A-01-03" required></label>
            <button class="btn btn-ghost btn-block" type="submit"><?= icon('warehouse') ?> Pindahkan</button>
        </form>
        <?php endif; ?>

        <?php if ($movable || $flagged): ?>
        <p class="form-section">Status</p>
        <form method="post" action="<?= $action ?>" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?>
            <label class="field"><span class="label">Alasan</span><input name="reason" maxlength="200" <?= $flagged ? '' : 'required minlength="3"' ?> placeholder="<?= $flagged ? 'Opsional' : 'Contoh: noda di bagian tengah' ?>"></label>
            <div class="btn-row">
                <?php if ($flagged): ?><button class="btn btn-ghost" name="action" value="release" type="submit"><?= icon('check') ?> Kembalikan ke stok jual</button><?php endif; ?>
                <?php if ($st !== 'quarantine'): ?><button class="btn btn-ghost" name="action" value="quarantine" type="submit"><?= icon('clock') ?> Karantina</button><?php endif; ?>
                <?php if ($st !== 'damaged'): ?><button class="btn btn-ghost danger" name="action" value="damaged" type="submit"><?= icon('alert') ?> Tandai rusak</button><?php endif; ?>
            </div>
        </form>
        <?php endif; ?>

        <?php if (!in_array($st, ['reserved', 'in_transit'], true)): ?>
        <p class="form-section">Koreksi panjang</p>
        <form method="post" action="<?= $action ?>" class="stack-form" novalidate data-validate data-confirm="Catat koreksi panjang roll? Selisih masuk ledger sebagai penyesuaian.">
            <?= csrf_field() ?><input type="hidden" name="action" value="adjust">
            <label class="field"><span class="label">Panjang fisik (m)</span><input name="length" inputmode="decimal" required value="<?= e(Num::length($roll['remaining_length'])) ?>"></label>
            <label class="field"><span class="label">Alasan</span><input name="reason" required minlength="3" maxlength="200" placeholder="Contoh: hasil ukur ulang"></label>
            <button class="btn btn-ghost btn-block" type="submit"><?= icon('check') ?> Simpan koreksi</button>
        </form>
        <?php endif; ?>

        <?php if (($movable || $flagged) && !Num::isZero($roll['remaining_length'])): ?>
        <p class="form-section">Write-off</p>
        <form method="post" action="<?= $action ?>" class="stack-form" novalidate data-validate data-confirm="Write-off seluruh sisa <?= e(Num::length($roll['remaining_length'])) ?> m? Stok roll menjadi 0.">
            <?= csrf_field() ?><input type="hidden" name="action" value="write_off">
            <label class="field"><span class="label">Alasan</span><input name="reason" required minlength="3" maxlength="200" placeholder="Contoh: rusak terkena air"></label>
            <button class="btn btn-ghost btn-block danger" type="submit"><?= icon('alert') ?> Write-off roll</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
