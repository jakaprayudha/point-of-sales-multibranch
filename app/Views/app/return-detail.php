<?php /** @var array $ret */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/sales/returns">← Retur Penjualan</a></p>
        <h1 class="mono-title"><?= e($ret['return_no']) ?></h1>
        <p class="muted"><?= e(format_datetime($ret['created_at'])) ?> · <?= e($ret['branch_name']) ?> · oleh <?= e($ret['created_by_name']) ?> · Transaksi asal
            <a class="mono" href="/app/sales/history/<?= (int) $ret['sale_id'] ?>"><?= e($ret['sale_no']) ?></a></p>
    </div>
    <div class="title-actions"><a class="btn btn-primary" href="/app/sales/returns/<?= (int) $ret['id'] ?>/print?print=1" target="_blank" rel="noopener"><?= icon('receipt') ?> Cetak Bukti Retur</a></div>
</div>
<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Barang diretur</h2><span class="badge <?= $ret['item_condition'] === 'good' ? 'ok' : 'warn' ?>"><?= e(Sales::CONDITIONS[$ret['item_condition']] ?? '') ?></span></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Barang</th><th class="num">Jumlah</th><th class="num">Nilai</th></tr></thead>
                <tbody>
                <?php foreach ($ret['lines'] as $l): ?>
                <tr>
                    <td><b><?= e($l['description']) ?></b><small class="mono"><?= e($l['sku']) ?></small>
                        <?php if ($l['rolls']): ?><small><?= icon('roll', 'ico tiny') ?> <?= e($l['rolls']) ?> m<?= $ret['item_condition'] === 'good' ? ' (kembali ke roll)' : '' ?></small><?php endif; ?></td>
                    <td class="num nowrap"><?= $l['uom'] === 'pcs' ? Num::format($l['base_qty']) . ' pcs' : Num::length($l['base_qty']) . ' m' ?></td>
                    <td class="num nowrap">Rp <?= Num::format($l['amount']) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Pengembalian dana</h2></div>
        <dl class="kv">
            <div><dt>Alasan</dt><dd><?= e(Sales::RETURN_REASONS[$ret['reason']] ?? $ret['reason']) ?></dd></div>
            <div><dt>Nilai barang</dt><dd>Rp <?= Num::format($ret['gross_amount']) ?></dd></div>
            <?php if (bccomp($ret['gross_amount'], $ret['refund_amount'], 2) !== 0): ?><div><dt>Porsi diskon</dt><dd>− Rp <?= Num::format(bcsub($ret['gross_amount'], $ret['refund_amount'], 2)) ?></dd></div><?php endif; ?>
            <div class="kv-strong"><dt>Dikembalikan</dt><dd>Rp <?= Num::format($ret['refund_amount']) ?></dd></div>
            <div><dt>Melalui</dt><dd><?= e(Pos::PAYMENT_LABELS[$ret['refund_method']] ?? $ret['refund_method']) ?><?= $ret['exchange_closed_at'] ? ' (dicairkan dari kredit tukar)' : '' ?></dd></div>
        </dl>
        <?php if ($ret['refund_method'] === Pos::EXCHANGE): ?>
            <?php if ($ret['exchange_sale_id']): ?>
            <p class="notice success"><?= icon('check') ?><span>Kredit tukar dipakai di <a href="/app/sales/history/<?= (int) $ret['exchange_sale_id'] ?>">transaksi pengganti</a>.</span></p>
            <?php elseif (Auth::can('sales.returns.manage')): ?>
            <div class="actions-row">
                <a class="btn btn-primary" href="/app/sales/pos?exchange=<?= (int) $ret['id'] ?>"><?= icon('scan') ?> Pilih barang pengganti di POS</a>
                <form method="post" action="/app/sales/returns/<?= (int) $ret['id'] ?>" data-confirm="Batalkan tukar dan kembalikan Rp <?= Num::format($ret['refund_amount']) ?> tunai?"><?= csrf_field() ?><input type="hidden" name="action" value="exchange_cash"><button class="btn btn-ghost" type="submit">Batal tukar, kembalikan tunai</button></form>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
