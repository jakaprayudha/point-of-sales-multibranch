<?php /** @var array $st @var string $company @var bool $public */ $c = $st['customer']; ?>
<?php if (!$public): ?><div class="actions"><button type="button" data-print>Cetak / PDF</button><a href="#" data-close>Tutup</a></div><?php endif; ?>
<div class="sheet">
    <div class="doc-head">
        <div><h1><?= $public ? 'TAGIHAN' : 'REKENING KORAN PIUTANG' ?></h1><p class="muted"><?= e($company) ?></p></div>
        <div style="text-align:right"><p><b><?= e($c['name']) ?></b> <span class="muted">(<?= e($c['code']) ?>)</span></p>
            <p class="muted"><?= $public ? 'Per ' . e(format_date(today())) : e(format_date($st['from'])) . ' – ' . e(format_date($st['to'])) ?></p></div>
    </div>
    <?php if (!$public): ?>
    <table><thead><tr><th>Tanggal</th><th>Keterangan</th><th>Jatuh tempo</th><th class="num">Tagihan</th><th class="num">Bayar</th><th class="num">Saldo</th></tr></thead><tbody>
        <tr><td><?= e(format_date($st['from'])) ?></td><td>Saldo awal</td><td></td><td></td><td></td><td class="num"><?= rp($st['opening']) ?></td></tr>
        <?php foreach ($st['lines'] as $l): ?>
        <tr><td><?= e(format_date(substr($l['at'], 0, 10))) ?></td><td><?= $l['kind'] === 'invoice' ? 'Penjualan tempo ' . e($l['ref']) : 'Pembayaran ' . e($l['ref']) ?></td>
            <td><?= $l['due_date'] ? e(format_date($l['due_date'])) : '' ?></td><td class="num"><?= (float) $l['debit'] ? rp($l['debit']) : '' ?></td>
            <td class="num"><?= (float) $l['credit'] ? rp($l['credit']) : '' ?></td><td class="num"><?= rp($l['balance']) ?></td></tr>
        <?php endforeach; ?>
        <tr><td colspan="5"><b>Saldo akhir</b></td><td class="num"><b><?= rp($st['closing']) ?></b></td></tr>
    </tbody></table>
    <?php endif; ?>
    <table><thead><tr><th>Tagihan terbuka</th><th>Jatuh tempo</th><th class="num">Sisa</th><th>Status</th></tr></thead><tbody>
        <?php if (!$st['open']): ?><tr><td colspan="4">Tidak ada tagihan terbuka. Terima kasih.</td></tr><?php endif; ?>
        <?php foreach ($st['open'] as $o): ?><tr><td><?= e($o['sale_no']) ?></td><td><?= e(format_date($o['due_date'])) ?></td><td class="num"><?= rp($o['open_amount']) ?></td>
            <td><?= $o['late'] > 0 ? 'lewat ' . (int) $o['late'] . ' hari' : ($o['late'] == 0 ? 'jatuh tempo hari ini' : 'belum jatuh tempo') ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <table class="totals" style="width:100%">
        <tr><td>Belum jatuh tempo</td><td class="num"><?= rp($st['aging']['current']) ?></td></tr>
        <tr><td>Lewat 1–30 hari</td><td class="num"><?= rp($st['aging']['d30']) ?></td></tr>
        <tr><td>Lewat 31–60 hari</td><td class="num"><?= rp($st['aging']['d60']) ?></td></tr>
        <tr><td>Lewat &gt; 60 hari</td><td class="num"><?= rp($st['aging']['d90']) ?></td></tr>
        <tr><td><b>Total tagihan</b></td><td class="num"><b><?= rp($st['outstanding']) ?></b></td></tr>
    </table>
    <p class="muted">Pembayaran dapat dilakukan di kasir cabang atau transfer ke rekening perusahaan. Abaikan bila sudah membayar.</p>
</div>
