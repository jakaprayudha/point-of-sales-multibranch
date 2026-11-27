<?php /** @var array $report @var array $branch @var array $user */ $r = $report; ?>
<div class="actions"><button type="button" data-print>Cetak</button><a href="#" data-close>Tutup</a></div>
<div class="sheet">
    <div class="doc-head">
        <div><h1>LAPORAN TUTUP HARIAN</h1><p class="muted"><?= e($user['company_name']) ?> · <?= e($branch['name']) ?> (<?= e($branch['code']) ?>)</p></div>
        <div style="text-align:right"><p><b><?= e(format_date($r['date'])) ?></b></p><p class="muted">Dicetak <?= e(format_datetime(now())) ?></p></div>
    </div>
    <table class="totals" style="width:100%">
        <tr><td>Transaksi</td><td class="num"><?= (int) $r['sales']['trx'] ?></td></tr>
        <tr><td>Penjualan kotor</td><td class="num"><?= rp($r['sales']['gross']) ?></td></tr>
        <tr><td>Diskon & voucher</td><td class="num">− <?= rp($r['sales']['discount']) ?></td></tr>
        <tr><td>Penjualan bersih</td><td class="num"><?= rp($r['sales']['net']) ?></td></tr>
        <tr><td>Retur (<?= (int) $r['returns']['n'] ?>)</td><td class="num">− <?= rp($r['returns']['v']) ?></td></tr>
        <tr><td>Biaya operasional</td><td class="num">− <?= rp($r['expense_total']) ?></td></tr>
        <tr><td>Void (<?= (int) $r['voids']['n'] ?>, tidak dihitung)</td><td class="num"><?= rp($r['voids']['v']) ?></td></tr>
        <tr><td><b>Bersih</b></td><td class="num"><b><?= rp($r['net_after']) ?></b></td></tr>
    </table>
    <table><thead><tr><th>Metode bayar</th><th class="num">Nilai</th></tr></thead><tbody>
        <?php foreach ($r['methods'] as $m => $v): ?><tr><td><?= e(Pos::PAYMENT_LABELS[$m] ?? $m) ?></td><td class="num"><?= rp($v) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <table><thead><tr><th>Kasir</th><th class="num">Saldo awal</th><th class="num">Seharusnya</th><th class="num">Dihitung</th><th class="num">Selisih</th></tr></thead><tbody>
        <?php foreach ($r['shifts'] as $s): ?><tr><td><?= e($s['cashier']) ?></td><td class="num"><?= rp($s['opening_cash']) ?></td><td class="num"><?= rp($s['expected']) ?></td>
            <td class="num"><?= $s['status'] === 'open' ? 'berjalan' : rp($s['closing_cash']) ?></td><td class="num"><?= $s['status'] === 'open' ? '—' : rp($s['difference']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php if ($r['expenses']): ?><table><thead><tr><th>Biaya</th><th>Keterangan</th><th class="num">Nilai</th></tr></thead><tbody>
        <?php foreach ($r['expenses'] as $e): ?><tr><td><?= e($e['category']) ?></td><td><?= e($e['description']) ?></td><td class="num"><?= rp($e['amount']) ?></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
    <div class="signs"><div></div><div></div><div></div></div>
    <div class="signs" style="margin-top:4px"><small>Kasir</small><small>Admin Cabang</small><small>Kantor Pusat</small></div>
</div>
