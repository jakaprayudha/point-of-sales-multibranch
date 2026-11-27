<?php
/** @var array $user @var array $branch @var array $schedule @var array $intervals @var bool $canManage */
$due = array_filter($schedule, fn ($r) => $r['due']);
$byClass = ['A' => 0, 'B' => 0, 'C' => 0];
foreach ($schedule as $r) {
    $byClass[$r['class']]++;
}
$canCount = Auth::can('inventory.opname.manage');
?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('check') ?></span>
    <div>
        <p class="eyebrow">Warehouse</p>
        <h1>Cycle Count · <?= e($branch['name']) ?></h1>
        <p class="muted">Barang dikelompokkan ABC dari nilai penjualan 90 hari: A (80% nilai) dihitung paling sering. Jatuh tempo dihitung dari opname terakhir yang diposting. Opname siklus memakai blind count dan bisa dihitung dengan ponsel.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan cycle count">
    <div class="stat"><span class="ico-tile warehouse"><?= icon('alert') ?></span><div><small>Jatuh tempo hari ini</small><strong><?= count($due) ?> barang</strong><em>termasuk yang belum pernah dihitung</em></div></div>
    <?php foreach ($byClass as $c => $n): ?>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('layers') ?></span><div><small>Kelas <?= $c ?></small><strong><?= $n ?> barang</strong><em>setiap <?= (int) $intervals[$c] ?> hari</em></div></div>
    <?php endforeach; ?>
</section>

<form method="post" action="/app/warehouse/cycle" class="panel">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <div class="panel-head"><h2>Jadwal hitung</h2>
        <?php if ($canCount && $due): ?><button class="btn btn-primary btn-sm" type="submit"><?= icon('check') ?> Buat opname siklus dari yang dicentang</button><?php endif; ?></div>
    <?php if (!$schedule): ?><p class="muted">Tidak ada stok di lokasi ini.</p><?php else: ?>
    <div class="table-wrap report-wrap"><table class="table report-table">
        <thead><tr><th><span class="sr-only">Pilih</span></th><th>Barang</th><th>Kelas</th><th class="num">Stok</th><th>Hitung terakhir</th><th>Jatuh tempo</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($schedule as $r): ?>
        <tr>
            <td><?php if ($canCount && !$r['in_progress']): ?><input type="checkbox" name="variant[]" value="<?= (int) $r['id'] ?>"<?= $r['due'] ? ' checked' : '' ?> aria-label="Pilih <?= e($r['sku']) ?>"><?php endif; ?></td>
            <td><div class="person"><span class="sw" style="background:<?= e($r['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $r['id'], variant_label($r)) ?><small class="mono"><?= e($r['sku']) ?></small></div></div></td>
            <td><?= status_badge(Warehouse::ABC_LABELS, $r['class']) ?></td>
            <td class="num"><?= qty_text($r['on_hand'], $r['sell_mode']) ?></td>
            <td class="small nowrap"><?= $r['last_count'] ? e(format_date($r['last_count'])) : '<span class="muted">Belum pernah</span>' ?></td>
            <td class="small nowrap"><?= e(format_date($r['due_at'])) ?></td>
            <td><?php if ($r['in_progress']): ?><span class="badge info">Sedang dihitung</span>
                <?php elseif ($r['due']): ?><span class="badge warn"><?= $r['overdue'] ? 'Terlambat ' . $r['overdue'] . ' hari' : 'Jatuh tempo' ?></span>
                <?php else: ?><span class="badge ok">Terjadwal</span><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</form>

<?php if ($user['scope'] === 'company' && $canManage): ?>
<section class="panel narrow-panel">
    <div class="panel-head"><h2>Interval per kelas</h2></div>
    <form method="post" action="/app/warehouse/cycle" class="stack-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="intervals">
        <div class="field-row">
            <?php foreach (['a' => 'A', 'b' => 'B', 'c' => 'C'] as $k => $c): ?>
            <?= form_field("cycle_days_$k", "Kelas $c (hari)", 'number', (string) $intervals[$c], null, ['min' => 7, 'max' => 365, 'required' => true]) ?>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-ghost" type="submit"><?= icon('check') ?> Simpan interval</button>
    </form>
</section>
<?php endif; ?>
