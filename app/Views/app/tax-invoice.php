<?php /** @var array $inv @var array $cfg @var string $company */ ?>
<div class="actions"><button type="button" data-print>Cetak / PDF</button><a href="#" data-close>Tutup</a></div>
<div class="sheet">
    <div class="doc-head">
        <div><h1>FAKTUR PAJAK<?= $inv['nsfp'] ? '' : ' (DRAF)' ?></h1><p class="muted"><?= $inv['nsfp'] ? 'Nomor ' . e($inv['nsfp']) : 'Nomor faktur diberikan Coretax setelah diunggah' ?></p></div>
        <div style="text-align:right"><p><b><?= e(format_date($inv['invoice_date'])) ?></b></p><p class="muted">Ref. <?= e($inv['sale_no']) ?></p></div>
    </div>
    <table><tbody>
        <tr><td style="width:50%"><b>Penjual</b><br><?= e($company) ?><br>NPWP <?= e((string) Tax::tin($cfg['tax_id'])) ?><br><?= e($cfg['address']) ?></td>
            <td><b>Pembeli</b><br><?= e($inv['buyer_name']) ?><br>NPWP/NIK <?= e($inv['buyer_tin']) ?><br><?= e((string) $inv['buyer_address']) ?></td></tr>
    </tbody></table>
    <table><thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Harga</th><th class="num">Nilai</th></tr></thead><tbody>
        <?php foreach ($inv['lines'] as $l): ?><tr><td><?= e($l['description']) ?></td><td class="num"><?= e(rtrim(rtrim((string) $l['base_qty'], '0'), '.')) ?> <?= $l['sell_mode'] === 'length' ? 'm' : 'pcs' ?></td>
            <td class="num"><?= rp($l['unit_price']) ?></td><td class="num"><?= rp($l['line_total']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <table class="totals" style="width:100%">
        <tr><td>Total transaksi (setelah diskon)</td><td class="num"><?= rp($inv['total']) ?></td></tr>
        <tr><td>Dasar Pengenaan Pajak</td><td class="num"><?= rp($inv['dpp']) ?></td></tr>
        <?php if (bccomp((string) $inv['dpp_other'], (string) $inv['dpp'], 2) !== 0): ?><tr><td>DPP nilai lain (11/12)</td><td class="num"><?= rp($inv['dpp_other']) ?></td></tr><?php endif; ?>
        <tr><td><b>PPN <?= e($cfg['vat_rate']) ?>%</b></td><td class="num"><b><?= rp($inv['ppn']) ?></b></td></tr>
    </table>
</div>
