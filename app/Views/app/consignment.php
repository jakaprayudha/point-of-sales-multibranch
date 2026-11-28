<?php /** @var array $user @var array $suppliers @var ?array $sel @var ?array $pending @var string $to @var array $history @var bool $edit @var array $aging */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('layers') ?></span>
    <div>
        <p class="eyebrow">Purchasing</p>
        <h1>Barang Titipan (Konsinyasi)</h1>
        <p class="muted">Produk yang ditandai "titipan" di data produk tetap milik supplier: diterima tanpa hutang, lalu ditagihkan sebesar harga pokok barang yang sudah laku (dikurangi retur pelanggan). Tagihan menjadi hutang supplier di Payables.</p>
    </div>
</div>
<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Supplier penitip</h2></div>
        <?php if (!$suppliers): ?><p class="muted">Belum ada produk titipan. Tandai di halaman produk: "Barang titipan (konsinyasi) dari".</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Supplier</th><th class="num">Produk</th><th>Ditagih s.d.</th><th class="num">Belum ditagih</th></tr></thead>
            <tbody><?php foreach ($suppliers as $s): ?><tr<?= $sel && (int) $sel['id'] === (int) $s['id'] ? ' class="selected"' : '' ?>>
                <td><a href="/app/purchasing/consignment?supplier=<?= (int) $s['id'] ?>"><b><?= e($s['name']) ?></b></a><small class="block mono muted"><?= e($s['code']) ?></small></td>
                <td class="num"><?= (int) $s['products'] ?></td><td class="small"><?= $s['last_to'] ? e(format_date($s['last_to'])) : '—' ?></td><td class="num"><b><?= rp($s['pending']) ?></b></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($history): ?>
        <p class="form-section">Riwayat tagihan</p>
        <ul class="doc-list"><?php foreach ($history as $h): ?><li><span class="mono"><?= e($h['settlement_no']) ?><small><?= e($h['supplier_name']) ?> · s.d. <?= e(format_date($h['period_to'])) ?> · <?= (int) $h['line_count'] ?> baris</small></span>
            <span class="right"><b><?= rp($h['amount']) ?></b><small><?= $h['payable_status'] === 'paid' ? 'lunas' : 'dibayar ' . rp($h['paid_amount'] ?? 0) ?></small></span></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php if ($sel): ?>
    <section class="panel">
        <div class="panel-head"><h2><?= e($sel['name']) ?></h2></div>
        <form method="get" action="/app/purchasing/consignment" class="filters"><input type="hidden" name="supplier" value="<?= (int) $sel['id'] ?>">
            <label><span>Terjual s.d.</span><input type="date" name="to" value="<?= e($to) ?>" max="<?= e(today()) ?>" data-autosubmit></label></form>
        <dl class="kv">
            <div><dt>Terjual (<?= count($pending['sold']) ?> baris, harga pokok)</dt><dd><?= rp($pending['sold_value']) ?></dd></div>
            <div><dt>Diretur pelanggan (<?= count($pending['returns']) ?>)</dt><dd>− <?= rp($pending['return_value']) ?></dd></div>
            <div class="kv-strong"><dt>Tagihan</dt><dd><?= rp($pending['amount']) ?></dd></div>
        </dl>
        <?php if ($pending['sold']): ?>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Transaksi</th><th>Barang</th><th class="num">Jumlah</th><th class="num">Pokok</th></tr></thead>
            <tbody><?php foreach (array_slice($pending['sold'], 0, 100) as $l): ?><tr><td class="mono small"><?= e($l['sale_no']) ?><small class="block"><?= e(format_date(substr($l['created_at'], 0, 10))) ?></small></td>
                <td class="small"><?= e($l['description']) ?></td><td class="num"><?= e(rtrim(rtrim((string) $l['base_qty'], '0'), '.')) ?></td><td class="num"><?= rp($l['value']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($edit && bccomp($pending['amount'], '0', 2) > 0): ?>
        <form method="post" action="/app/purchasing/consignment" data-confirm="Buat tagihan konsinyasi Rp <?= Num::format($pending['amount']) ?> untuk <?= e($sel['name']) ?>?" style="margin-top:12px">
            <?= csrf_field() ?><input type="hidden" name="supplier" value="<?= (int) $sel['id'] ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Buat tagihan konsinyasi</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>

<section class="panel">
    <div class="panel-head"><h2>Umur barang titipan</h2><a class="btn btn-ghost btn-sm" href="/app/purchasing/returns/new">Retur ke penitip</a></div>
    <?php if (!$aging['rows']): ?><p class="muted">Tidak ada stok barang titipan.</p><?php else: ?>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Supplier</th><th class="num">0–30 hari</th><th class="num">31–60</th><th class="num">61–90</th><th class="num">&gt; 90 hari</th></tr></thead>
        <tbody><?php foreach ($aging['buckets'] as $sup => $b): ?><tr><td><b><?= e($sup) ?></b></td><?php foreach (['0-30', '31-60', '61-90', '>90'] as $k): ?><td class="num<?= $k === '>90' && isset($b[$k]) ? ' neg' : '' ?>"><?= isset($b[$k]) ? rp($b[$k]) : '—' ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="form-section">Paling lama</p>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Barang</th><th>Lokasi</th><th class="num">Sisa</th><th class="num">Nilai pokok</th><th class="num">Umur</th></tr></thead>
        <tbody><?php foreach (array_slice($aging['rows'], 0, 30) as $r): ?><tr><td class="small"><?= e($r['name']) ?> <?= e((string) $r['color_name']) ?><small class="block mono muted"><?= e($r['sku']) ?><?= $r['ref'] ? ' · ' . e($r['ref']) : '' ?> · <?= e($r['supplier']) ?></small></td>
            <td class="small"><?= e($r['branch']) ?></td><td class="num"><?= $r['uom'] === 'm' ? Num::length((string) $r['qty']) . ' m' : Num::format((string) $r['qty']) . ' pcs' ?></td><td class="num"><?= rp($r['value']) ?></td>
            <td class="num"><?= $r['days'] !== null ? (int) $r['days'] . ' hari' : '—' ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>

