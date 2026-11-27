<?php /** @var array $spec @var array $head @var string $title */
$numeric = ['int', 'money', 'm', 'qty', 'pct']; ?>
<div class="actions">
    <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    <a href="javascript:window.close()">Tutup</a>
    <span>Pilih "Simpan sebagai PDF" di dialog cetak untuk mengunduh PDF.</span>
</div>
<div class="sheet">
    <div class="head">
        <div><h1><?= e($head[0]) ?></h1><p><?= e($head[1]) ?></p></div>
        <p><?= e($head[2]) ?></p>
    </div>
    <?php if (!$spec['rows']): ?>
    <p>Tidak ada data untuk filter ini.</p>
    <?php else: ?>
    <table>
        <thead><tr><?php foreach ($spec['columns'] as $c): ?><th<?= in_array($c[2], $numeric, true) ? ' class="num"' : '' ?>><?= e($c[1]) ?><?= $c[2] === 'money' ? ' (Rp)' : '' ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($spec['rows'] as $row): ?>
        <tr<?= !empty($row['_group']) ? ' class="group-row"' : '' ?>><?php foreach ($spec['columns'] as $c): ?><td class="<?= in_array($c[2], $numeric, true) ? 'num' : ($c[2] === 'mono' ? 'mono' : '') ?>"><?= e(report_text($c, $row)) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
        <?php if (!empty($spec['totals'])): ?>
        <tfoot><tr><?php foreach ($spec['columns'] as $i => $c): ?><td class="<?= in_array($c[2], $numeric, true) ? 'num' : '' ?>"><?= $i === 0 ? 'Total' : (array_key_exists($c[0], $spec['totals']) ? e(report_text($c, $spec['totals'] + ['_mode' => 'length'])) : '') ?></td><?php endforeach; ?></tr></tfoot>
        <?php endif; ?>
    </table>
    <?php endif; ?>
    <?php if ($spec['note']): ?><p class="note"><?= e($spec['note']) ?></p><?php endif; ?>
</div>
