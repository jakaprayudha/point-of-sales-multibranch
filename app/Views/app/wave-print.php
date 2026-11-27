<?php /** @var array $wave @var array $user */ ?>
<div class="actions"><button type="button" onclick="window.print()">Cetak</button><a href="javascript:window.close()">Tutup</a></div>
<div class="sheet">
    <div class="doc-head">
        <div><h1>WAVE PICKING LIST</h1><p class="muted"><?= e($user['company_name']) ?> · <?= e($user['branch']['name']) ?></p></div>
        <div style="text-align:right"><p><b><?= count($wave['plan']) ?> transfer · <?= count($wave['picks']) ?> ambil</b></p><p class="muted">Dicetak <?= e(format_datetime(now())) ?> oleh <?= e($user['name']) ?></p></div>
    </div>
    <table>
        <thead><tr><th style="width:28px">✓</th><th>Rak</th><th>Roll / batch</th><th>Barang</th><th class="num">Ambil</th><th>Transfer</th></tr></thead>
        <tbody>
        <?php foreach ($wave['picks'] as $p): ?>
        <tr><td>☐</td><td class="mono"><?= e($p['bin']) ?></td><td class="mono"><?= e($p['roll'] ?? '—') ?><?= $p['batch'] ? '<br><small>' . e($p['batch']) . '</small>' : '' ?></td>
            <td><?= e($p['item']) ?><br><small class="mono"><?= e($p['sku']) ?></small></td><td class="num"><?= e($p['qty']) ?></td><td class="mono"><?= e($p['transfer']) ?> → <?= e($p['to']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($wave['short']): ?><p><b>Stok kurang:</b> <?= e(implode('; ', $wave['short'])) ?></p><?php endif; ?>
    <div class="signs"><div></div><div></div><div></div></div>
    <div class="signs" style="margin-top:4px"><small>Picker</small><small>Checker</small><small>Admin Gudang</small></div>
</div>
