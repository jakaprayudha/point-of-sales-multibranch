<?php
/** @var array $t @var array $pickable @var bool $canManage @var array $user */
$id = (int) $t['id'];
$action = "/app/transfers/requests/$id";
$src = Transfer::atSource($user, $t);
$dst = Transfer::atDestination($user, $t);
$s = $t['status'];
$canReceive = Auth::can('transfers.receiving.manage') || Auth::hasPermission('transfers.receiving.manage');
$timeline = [
    ['Diajukan', $t['created_at'], $t['requested_by_name']],
    [$s === 'rejected' ? 'Ditolak' : 'Disetujui', $t['approved_at'], $t['approved_by_name']],
    ['Picking', $t['picked_at'], $t['picked_by_name']],
    ['Dikirim', $t['dispatched_at'], $t['dispatched_by_name']],
    ['Diterima', $t['received_at'], $t['received_by_name']],
];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/transfers/requests">← Transfer Requests</a></p>
        <h1 class="mono"><?= e($t['transfer_no']) ?></h1>
        <p class="muted"><b><?= e($t['from_name']) ?></b> → <b><?= e($t['to_name']) ?></b> · <?= status_badge(Transfer::STATUS, $s) ?></p>
    </div>
    <div class="title-actions">
        <?php if (in_array($s, ['picked', 'dispatched', 'received', 'discrepancy'], true)): ?>
        <a class="btn btn-ghost" href="<?= $action ?>/print?doc=packing" target="_blank"><?= icon('files') ?> Packing list</a>
        <a class="btn btn-ghost" href="<?= $action ?>/print?doc=delivery" target="_blank"><?= icon('truck') ?> Surat jalan</a>
        <?php endif; ?>
    </div>
</div>

<ol class="timeline">
    <?php foreach ($timeline as [$label, $at, $by]): ?>
    <li class="<?= $at ? 'done' : '' ?>"><b><?= e($label) ?></b><small><?= $at ? e(format_datetime($at)) . ($by ? ' · ' . e($by) : '') : '—' ?></small></li>
    <?php endforeach; ?>
</ol>
<?php if ($t['note']): ?><div class="notice info"><?= icon('files') ?><span><?= e($t['note']) ?></span></div><?php endif; ?>
<?php if ($t['reject_reason']): ?><div class="notice error"><?= icon('alert') ?><span><?= $s === 'rejected' ? 'Ditolak' : 'Dibatalkan' ?>: <?= e($t['reject_reason']) ?></span></div><?php endif; ?>
<?php if ($t['shipping_ref']): ?><div class="notice info"><?= icon('truck') ?><span>Pengiriman: <?= e($t['shipping_ref']) ?></span></div><?php endif; ?>
<?php if ($t['receive_note']): ?><div class="notice <?= $s === 'discrepancy' ? 'error' : 'info' ?>"><?= icon('check') ?><span><?= e($t['receive_note']) ?></span></div><?php endif; ?>

<?php if (in_array($s, ['approved', 'picked'], true) && $src && $canManage): ?>
<!-- Picking: pilih roll (FIFO tercentang otomatis) dan jumlah pcs -->
<form method="post" action="<?= $action ?>" class="panel" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="pick">
    <div class="panel-head"><h2>Picking di <?= e($t['from_name']) ?></h2><span class="muted small">Roll terlama dicentang lebih dulu (FIFO). Isi "potong" untuk mengirim sebagian roll; potongan menjadi roll baru.</span></div>
    <?php foreach ($t['lines'] as $l): $lid = (int) $l['id']; $picked = array_map(fn ($r) => (int) $r['roll_id'], $l['rolls']); ?>
    <div class="pick-line">
        <div class="pick-head"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><b><?= e(variant_label($l)) ?></b> <small class="mono muted"><?= e($l['sku']) ?></small>
            <span class="pill-count">diminta <?= qty_text($l['requested_qty'], $l['sell_mode']) ?></span></div>
        <?php if ($l['sell_mode'] === 'length'):
            $rolls = $pickable[$lid] ?? [];
            // FIFO: centang roll terlama sampai jumlah diminta terpenuhi (bila belum pernah picking).
            $auto = [];
            if (!$picked) {
                $acc = '0';
                foreach ($rolls as $r) {
                    if (bccomp($acc, $l['requested_qty'], 3) >= 0) break;
                    $auto[] = (int) $r['id'];
                    $acc = bcadd($acc, $r['remaining_length'], 3);
                }
            } ?>
            <?php if (!$rolls): ?><p class="warn-text small">Tidak ada roll tersedia di lokasi asal.</p><?php else: ?>
            <div class="pick-rolls" data-pick-sum data-need="<?= e($l['requested_qty']) ?>">
                <?php foreach ($rolls as $r): $on = in_array((int) $r['id'], $picked ?: $auto, true); ?>
                <label class="pick-roll"><input type="checkbox" name="rolls[<?= $lid ?>][]" value="<?= (int) $r['id'] ?>" data-len="<?= e($r['remaining_length']) ?>"<?= $on ? ' checked' : '' ?>>
                    <span class="mono"><?= e($r['roll_code']) ?></span><b><?= Num::length($r['remaining_length']) ?> m</b><small><?= e($r['batch'] ?? '') ?><?= $r['bin_location'] ? ' · ' . e($r['bin_location']) : '' ?> · <?= e(format_date($r['received_at'])) ?></small>
                    <span class="pick-cut">potong <input name="cut[<?= $lid ?>][<?= (int) $r['id'] ?>]" inputmode="decimal" placeholder="utuh" aria-label="Potong roll <?= e($r['roll_code']) ?> (meter)"> m</span></label>
                <?php endforeach; ?>
                <p class="small muted">Dipilih: <b data-pick-total>0</b> m dari diminta <?= Num::length($l['requested_qty']) ?> m</p>
            </div>
            <?php endif; ?>
        <?php else: $can = $pickable[$lid] ?? '0'; ?>
            <label class="inline-qty">Kirim <input name="pcs[<?= $lid ?>]" inputmode="numeric" value="<?= e((string) (int) (Num::isZero($l['sent_qty']) ? min((float) $l['requested_qty'], max(0, (float) $can)) : $l['sent_qty'])) ?>"> pcs <small class="muted">tersedia <?= Num::format($can) ?> pcs</small></label>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div class="actions-row"><button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $s === 'picked' ? 'Simpan ulang picking' : 'Selesai Picking' ?></button></div>
</form>
<?php endif; ?>

<?php if ($s === 'dispatched' && $dst && $canReceive): ?>
<!-- Penerimaan di lokasi tujuan -->
<form method="post" action="<?= $action ?>" class="panel" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="receive">
    <div class="panel-head"><h2>Terima di <?= e($t['to_name']) ?></h2><span class="muted small">Ukur ulang bila perlu. Kosongkan = sesuai kiriman. Isi 0 untuk roll yang tidak datang.</span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang / roll</th><th class="num">Dikirim</th><th class="num">Diterima</th><th>Alasan selisih</th></tr></thead>
        <tbody>
        <?php foreach ($t['lines'] as $l): $lid = (int) $l['id']; ?>
        <tr class="group-row"><td colspan="2"><b><?= e(variant_label($l)) ?></b> <small class="mono muted"><?= e($l['sku']) ?></small></td>
            <td class="num"><?php if ($l['sell_mode'] === 'unit'): ?><input class="qty-in" name="pcs[<?= $lid ?>]" inputmode="numeric" placeholder="<?= e(Num::format($l['sent_qty'])) ?>" aria-label="Diterima <?= e($l['sku']) ?>"><?php endif; ?></td>
            <td><input class="reason-in" name="reason[<?= $lid ?>]" maxlength="200" placeholder="Wajib bila ada selisih" aria-label="Alasan selisih <?= e($l['sku']) ?>"></td></tr>
        <?php if ($l['sell_mode'] === 'unit'): ?>
        <tr><td class="muted small">pcs</td><td class="num"><?= Num::format($l['sent_qty']) ?> pcs</td><td></td><td></td></tr>
        <?php endif; ?>
        <?php foreach ($l['rolls'] as $r): ?>
        <tr><td class="mono small"><?= e($r['roll_code']) ?></td><td class="num"><?= Num::length($r['sent_length']) ?> m</td>
            <td class="num"><input class="qty-in" name="roll_len[<?= (int) $r['roll_id'] ?>]" inputmode="decimal" placeholder="<?= e(Num::length($r['sent_length'])) ?>" aria-label="Panjang diterima <?= e($r['roll_code']) ?>"></td><td></td></tr>
        <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?= form_field('note', 'Catatan penerimaan', 'text', '', null, ['maxlength' => 255]) ?>
    <div class="actions-row"><button class="btn btn-primary" type="submit" data-confirm="Terima transfer? Stok lokasi tujuan bertambah sesuai jumlah diterima."><?= icon('check') ?> Terima Barang</button></div>
</form>
<?php else: ?>
<section class="panel">
    <div class="panel-head"><h2>Barang</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Barang</th><th class="num">Diminta</th><th class="num">Dikirim</th><th class="num">Diterima</th><th>Roll</th></tr></thead>
        <tbody>
        <?php foreach ($t['lines'] as $l): $diff = $l['received_qty'] !== null && bccomp($l['received_qty'], $l['sent_qty'], 3) !== 0; ?>
        <tr class="<?= $diff ? 'diff-row' : '' ?>">
            <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $l['variant_id'], variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div>
                <?= $l['reason'] ? '<small class="block warn-text">' . e($l['reason']) . '</small>' : '' ?></td>
            <td class="num"><?= qty_text($l['requested_qty'], $l['sell_mode']) ?></td>
            <td class="num"><?= Num::isZero($l['sent_qty']) ? '—' : qty_text($l['sent_qty'], $l['sell_mode']) ?></td>
            <td class="num"><?= $l['received_qty'] === null ? '—' : qty_text($l['received_qty'], $l['sell_mode']) ?></td>
            <td><div class="roll-chips"><?php foreach ($l['rolls'] as $r): ?><a class="tag<?= $r['received_length'] !== null && bccomp($r['received_length'], $r['sent_length'], 3) !== 0 ? ' warn' : '' ?>" href="/app/inventory/rolls/<?= (int) $r['roll_id'] ?>"><span class="mono"><?= e($r['roll_code']) ?></span> <?= Num::length($r['sent_length']) ?><?= $r['received_length'] !== null && bccomp($r['received_length'], $r['sent_length'], 3) !== 0 ? ' → ' . Num::length($r['received_length']) : '' ?> m</a><?php endforeach; ?></div></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<?php endif; ?>

<?php if ($canManage || $canReceive): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Tindakan</h2></div>
    <?php $any = false; ?>
    <?php if ($s === 'submitted' && $src && $canManage): $any = true; ?>
    <div class="btn-row">
        <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Setujui</button></form>
    </div>
    <form method="post" action="<?= $action ?>" class="inline-form" novalidate data-validate>
        <?= csrf_field() ?><input type="hidden" name="action" value="reject">
        <label class="grow"><span>Alasan penolakan</span><input name="reason" required minlength="5" maxlength="200"></label>
        <button class="btn btn-ghost danger btn-sm" type="submit">Tolak</button>
    </form>
    <?php endif; ?>
    <?php if ($s === 'picked' && $src && $canManage): $any = true; ?>
    <form method="post" action="<?= $action ?>" class="inline-form" data-confirm="Kirim barang sekarang? Stok keluar dari <?= e($t['from_name']) ?> dan tercatat dalam perjalanan.">
        <?= csrf_field() ?><input type="hidden" name="action" value="dispatch">
        <label class="grow"><span>Kendaraan / kurir / no. resi</span><input name="shipping_ref" maxlength="120" placeholder="Contoh: L 300 D 1234 AB · Pak Budi"></label>
        <button class="btn btn-primary" type="submit"><?= icon('truck') ?> Kirim</button>
    </form>
    <?php endif; ?>
    <?php if ($s === 'discrepancy' && $user['scope'] === 'company' && $canReceive): $any = true; ?>
    <form method="post" action="<?= $action ?>" class="inline-form" novalidate data-validate>
        <?= csrf_field() ?><input type="hidden" name="action" value="close">
        <label class="grow"><span>Catatan persetujuan selisih</span><input name="note" required minlength="5" maxlength="180" placeholder="Contoh: roll hilang diklaim ke ekspedisi"></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> Setujui selisih</button>
    </form>
    <?php elseif ($s === 'discrepancy'): $any = true; ?><p class="muted">Selisih penerimaan menunggu persetujuan kantor pusat.</p><?php endif; ?>
    <?php if (in_array($s, ['submitted', 'approved', 'picked'], true) && $canManage && ($src || (int) $t['requested_by'] === (int) $user['id'])): $any = true; ?>
    <form method="post" action="<?= $action ?>" class="inline-form" novalidate data-validate data-confirm="Batalkan transfer ini?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
        <label class="grow"><span>Alasan pembatalan</span><input name="reason" required minlength="5" maxlength="200"></label>
        <button class="btn btn-ghost danger btn-sm" type="submit">Batalkan</button>
    </form>
    <?php endif; ?>
    <?php if (!$any): ?><p class="muted"><?= in_array($s, ['received', 'rejected', 'cancelled'], true) ? 'Transfer sudah selesai.' : 'Menunggu tindakan dari ' . ($s === 'dispatched' ? e($t['to_name']) : e($t['from_name'])) . '.' ?></p><?php endif; ?>
</section>
<?php endif; ?>
<script nonce="<?= csp_nonce() ?>">
document.querySelectorAll('[data-pick-sum]').forEach(function (box) {
    var out = box.querySelector('[data-pick-total]');
    function sum() {
        var t = 0;
        box.querySelectorAll('input[type=checkbox]:checked').forEach(function (c) {
            var cut = c.closest('.pick-roll').querySelector('.pick-cut input');
            var v = cut && cut.value.trim() !== '' ? parseFloat(cut.value.replace(',', '.')) : NaN;
            t += !isNaN(v) && v > 0 && v < parseFloat(c.dataset.len) ? v : (parseFloat(c.dataset.len) || 0);
        });
        out.textContent = t.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 3 });
    }
    box.addEventListener('change', sum);
    box.addEventListener('input', sum);
    sum();
});
</script>
