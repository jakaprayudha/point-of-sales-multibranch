<?php
/** @var array $filter @var array $rows @var ?array $variant @var ?string $current @var bool $canManage @var array $user */
$card = $variant !== null || $filter['roll'] !== '';
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1><?= $variant ? 'Kartu Stok' : ($filter['roll'] !== '' ? 'Kartu Roll' : 'Stock Ledger') ?></h1>
        <p class="muted"><?= $variant ? e(variant_label($variant)) . ' · <span class="mono">' . e($variant['sku']) . '</span>' : 'Setiap perubahan stok tercatat dengan referensi dokumen asal. Koreksi dilakukan dengan baris baru, tidak pernah menghapus.' ?>
            · <?= $user['branch'] ? e($user['branch']['name']) : 'semua lokasi' ?></p>
    </div>
</div>

<section class="panel">
    <form method="get" action="/app/inventory/ledger" class="filters">
        <?php if ($variant): ?><input type="hidden" name="variant" value="<?= (int) $variant['id'] ?>"><?php endif; ?>
        <label><span>Kode roll</span><input type="search" name="roll" value="<?= e($filter['roll']) ?>" placeholder="RL-…" class="mono"></label>
        <label><span>Jenis</span><select name="type" data-autosubmit><option value="">Semua</option>
            <?php foreach (Stock::MOVEMENT_TYPES as $t => $label): ?><option value="<?= $t ?>"<?= $filter['type'] === $t ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($filter['from']) ?>"></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($filter['to']) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <?php if ($variant || $filter['roll'] !== ''): ?><a class="btn btn-ghost btn-sm" href="/app/inventory/ledger">Semua barang</a><?php endif; ?>
        <span class="filters-count"><?= count($rows) ?> baris<?= count($rows) >= 500 ? ' (500 terbaru)' : '' ?></span>
    </form>
    <?php if (!$rows): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('files') ?></span><h3>Belum ada pergerakan</h3><p class="muted">Tidak ada pergerakan stok yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Lokasi</th><?php if (!$variant): ?><th>Barang</th><?php endif; ?><th>Roll</th><th>Jenis</th><th class="num">Qty</th><?php if ($card): ?><th class="num">Saldo</th><?php endif; ?><th>Referensi</th><th>Oleh</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $m): $link = Stock::refLink($m['ref_type'], $m['ref_id'] !== null ? (int) $m['ref_id'] : null); $neg = bccomp($m['qty'], '0', 3) < 0; ?>
            <tr>
                <td class="nowrap small"><?= e(format_datetime($m['created_at'])) ?></td>
                <td class="mono small"><?= e($m['branch_code']) ?></td>
                <?php if (!$variant): ?><td><?= stock_card_link((int) $m['variant_id'], variant_label($m)) ?><small class="block mono muted"><?= e($m['sku']) ?></small></td><?php endif; ?>
                <td class="mono small"><?= $m['roll_id'] ? '<a href="/app/inventory/rolls/' . (int) $m['roll_id'] . '">' . e($m['roll_code']) . '</a>' : '—' ?></td>
                <td><?= e(Stock::MOVEMENT_TYPES[$m['type']] ?? $m['type']) ?></td>
                <td class="num <?= $neg ? 'neg' : 'pos' ?>"><?= ($neg ? '−' : '+') . ($m['uom'] === 'pcs' ? Num::format(ltrim($m['qty'], '-')) . ' pcs' : Num::length(ltrim($m['qty'], '-')) . ' m') ?></td>
                <?php if ($card): ?><td class="num"><b><?= $m['uom'] === 'pcs' ? Num::format($m['balance']) : Num::length($m['balance']) ?></b></td><?php endif; ?>
                <td class="small"><?= $link ? '<a href="' . $link . '">' . e($m['note'] ?: ucfirst((string) $m['ref_type']) . ' #' . $m['ref_id']) . '</a>' : e($m['note'] ?: ($m['ref_type'] ?? '—')) ?></td>
                <td class="small muted"><?= e($m['user_name'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($card && !$user['branch']): ?><p class="note-box"><?= icon('pin') ?><span>Saldo berjalan menggabungkan semua lokasi. Pilih satu lokasi di topbar untuk kartu stok per lokasi.</span></p><?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($variant && $variant['sell_mode'] === 'unit' && $canManage && $user['branch']): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Koreksi stok <?= e($user['branch']['name']) ?></h2><span class="muted small">Sistem: <?= Num::format($current) ?> pcs</span></div>
    <form method="post" action="/app/inventory/ledger" class="inline-form" novalidate data-validate data-confirm="Catat koreksi stok? Selisih masuk ledger sebagai penyesuaian.">
        <?= csrf_field() ?><input type="hidden" name="action" value="adjust_unit"><input type="hidden" name="variant_id" value="<?= (int) $variant['id'] ?>">
        <label><span>Jumlah fisik (pcs)</span><input name="qty" inputmode="numeric" required value="<?= e(Num::format($current)) ?>"></label>
        <label class="grow"><span>Alasan</span><input name="reason" required minlength="3" maxlength="200" placeholder="Contoh: hasil hitung ulang rak"></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> Simpan koreksi</button>
    </form>
    <p class="muted small">Untuk kain, koreksi panjang dilakukan per roll di Roll Management.</p>
</section>
<?php endif; ?>
