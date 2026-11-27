<?php
/** @var array $opname @var bool $canManage @var array $user */
$o = $opname;
$editable = $o['status'] === 'counting' && $canManage && isset($user['branches'][(int) $o['branch_id']]);
$hideSystem = $o['blind'] && $o['status'] === 'counting';
$action = '/app/inventory/opname/' . (int) $o['id'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/inventory/opname">← Stock Opname</a></p>
        <h1 class="mono"><?= e($o['opname_no']) ?></h1>
        <p class="muted"><?= e($o['branch_name']) ?> · <?= e(Stock::OPNAME_SCOPES[$o['scope']] ?? $o['scope']) ?><?= $o['category_name'] ? ' · ' . e($o['category_name']) : '' ?><?= $o['blind'] ? ' · blind count' : '' ?>
            · <?= status_badge(Stock::OPNAME_STATUS, $o['status']) ?></p>
    </div>
    <?php if ($editable): ?><div class="title-actions"><a class="btn btn-primary" href="<?= $action ?>/scan"><?= icon('scan') ?> Mode scan (ponsel)</a></div><?php endif; ?>
</div>

<section class="info-grid">
    <div><small>Dibuat</small><b><?= e(format_datetime($o['created_at'])) ?> · <?= e($o['created_by_name']) ?></b></div>
    <div><small>Dihitung</small><b><?= $o['counted'] ?> dari <?= count($o['lines']) ?> baris</b></div>
    <div><small>Selisih</small><b><?= $hideSystem ? 'disembunyikan (blind)' : $o['diffs'] . ' baris' ?></b></div>
    <div><small><?= $o['posted_at'] ? 'Diposting' : ($o['submitted_at'] ? 'Diajukan' : 'Catatan') ?></small><b><?= $o['posted_at'] ? e(format_datetime($o['posted_at']) . ' · ' . $o['posted_by_name']) : ($o['submitted_at'] ? e(format_datetime($o['submitted_at']) . ' · ' . $o['submitted_by_name']) : e($o['note'] ?: '—')) ?></b></div>
</section>

<form method="post" action="<?= $action ?>" class="panel" novalidate>
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Hasil hitung</h2>
        <?php if ($editable): ?><span class="muted small">Kosongkan baris yang belum dihitung. Kain dalam meter, barang satuan dalam pcs.</span><?php endif; ?></div>
    <div class="table-wrap">
        <table class="table opname-table">
            <thead><tr><th>Barang</th><th>Roll</th><?php if (!$hideSystem): ?><th class="num">Sistem</th><?php endif; ?><th class="num">Fisik</th><?php if (!$hideSystem): ?><th class="num">Selisih</th><?php endif; ?><th>Alasan selisih</th></tr></thead>
            <tbody>
            <?php foreach ($o['lines'] as $l):
                $lid = (int) $l['id'];
                $counted = $l['counted_qty'];
                $diff = $counted !== null ? bcsub($counted, $l['system_qty'], 3) : null;
                $m = $l['sell_mode'];
                $fmt = fn ($v) => $m === 'length' ? Num::length($v) : Num::format($v);
            ?>
            <tr class="<?= $diff !== null && !Num::isZero($diff) && !$hideSystem ? 'diff-row' : '' ?>">
                <td><div class="person"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><div><?= e(variant_label($l)) ?><small class="mono"><?= e($l['sku']) ?></small></div></div></td>
                <td class="mono small"><?= $l['roll_id'] ? '<a href="/app/inventory/rolls/' . (int) $l['roll_id'] . '">' . e($l['roll_code']) . '</a>' : '—' ?></td>
                <?php if (!$hideSystem): ?><td class="num"><?= $fmt($l['system_qty']) ?> <small class="muted"><?= $m === 'length' ? 'm' : 'pcs' ?></small></td><?php endif; ?>
                <td class="num"><?php if ($editable): ?><input class="qty-in" name="count[<?= $lid ?>]" value="<?= $counted !== null ? e($m === 'length' ? rtrim(rtrim($counted, '0'), '.') : (string) (int) $counted) : '' ?>" inputmode="decimal" aria-label="Fisik <?= e($l['sku']) ?> <?= e($l['roll_code'] ?? '') ?>">
                    <?php else: ?><?= $counted !== null ? $fmt($counted) : '<span class="muted">—</span>' ?><?php endif; ?></td>
                <?php if (!$hideSystem): ?><td class="num <?= $diff !== null && bccomp($diff, '0', 3) < 0 ? 'neg' : ($diff !== null && bccomp($diff, '0', 3) > 0 ? 'pos' : '') ?>"><?= $diff === null || Num::isZero($diff) ? '—' : (bccomp($diff, '0', 3) > 0 ? '+' : '−') . $fmt(ltrim($diff, '-')) ?></td><?php endif; ?>
                <td><?php if ($editable): ?><input class="reason-in" name="reason[<?= $lid ?>]" value="<?= e($l['reason'] ?? '') ?>" maxlength="200" placeholder="Wajib bila ada selisih" aria-label="Alasan selisih <?= e($l['sku']) ?>">
                    <?php else: ?><span class="small"><?= e($l['reason'] ?? '') ?></span><?php endif; ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($editable): ?>
    <div class="actions-row">
        <button class="btn btn-ghost" type="submit" name="action" value="save"><?= icon('check') ?> Simpan hasil hitung</button>
        <button class="btn btn-primary" type="submit" name="action" value="submit" data-confirm="Ajukan opname untuk disetujui? Hasil hitung tidak dapat diubah setelah diajukan."><?= icon('arrow') ?> Ajukan Persetujuan</button>
    </div>
    <?php endif; ?>
</form>

<?php if ($canManage && in_array($o['status'], ['counting', 'submitted'], true)): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Persetujuan</h2></div>
    <?php if ($o['status'] === 'submitted'): ?>
        <?php if ($user['scope'] === 'company'): ?>
        <p class="muted">Posting menerapkan <?= $o['diffs'] ?> selisih ke stok sebagai "Penyesuaian opname" di ledger. Stok yang terjual selama penghitungan tetap tercatat benar.</p>
        <div class="btn-row">
            <form method="post" action="<?= $action ?>" data-confirm="Setujui dan posting penyesuaian stok?"><?= csrf_field() ?><input type="hidden" name="action" value="post"><button class="btn btn-primary" type="submit"><?= icon('check') ?> Setujui &amp; Posting</button></form>
            <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reopen"><button class="btn btn-ghost" type="submit">Kembalikan untuk hitung ulang</button></form>
        </div>
        <?php else: ?><p class="muted">Menunggu persetujuan kantor pusat.</p><?php endif; ?>
    <?php endif; ?>
    <form method="post" action="<?= $action ?>" data-confirm="Batalkan opname ini? Stok tidak berubah." class="actions-row"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-ghost danger btn-sm" type="submit">Batalkan opname</button></form>
</section>
<?php endif; ?>
