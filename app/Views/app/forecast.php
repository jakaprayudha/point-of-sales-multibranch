<?php
/** @var array $user @var array $branch @var array $fc @var int $horizon @var bool $isStore @var array $warehouses @var bool $canAct */
$rows = $fc['rows'];
$statusMap = ['order' => ['Perlu isi ulang', 'warn'], 'ok' => ['Aman', 'ok'], 'excess' => ['Berlebih', 'info'], 'idle' => ['Tidak bergerak', 'off']];
$need = array_filter($rows, fn ($r) => $r['status'] === 'order');
$fmt = fn (float $v, string $mode) => $mode === 'length' ? Num::format(round($v, 1), 1) . ' m' : Num::format(round($v)) . ' pcs';
$points = $fc['daily'] + $fc['projection'];
$firstFc = array_key_first($fc['projection']);
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('trend') ?></span>
    <div>
        <p class="eyebrow">Inventory</p>
        <h1>Demand Forecast · <?= e($branch['name']) ?></h1>
        <p class="muted">Proyeksi kebutuhan <?= $horizon ?> hari dari <?= $isStore ? 'penjualan' : 'pengiriman ke cabang' ?> 12 minggu terakhir: rata-rata tertimbang, tren, dan pola harian. Saran isi ulang memperhitungkan safety stock, lead time, dan barang yang sedang datang.</p>
    </div>
    <form method="get" action="/app/inventory/forecast" class="title-actions">
        <label class="sr-only" for="fc-h">Horizon</label>
        <select id="fc-h" name="horizon" class="select-sm" data-autosubmit><?php foreach ([7, 14, 30] as $h): ?><option value="<?= $h ?>"<?= $h === $horizon ? ' selected' : '' ?>><?= $h ?> hari ke depan</option><?php endforeach; ?></select>
    </form>
</div>

<section class="stats" aria-label="Ringkasan forecast">
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Perlu isi ulang</small><strong><?= count($need) ?> SKU</strong><em>stok + yang datang di bawah titik pesan ulang</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('truck') ?></span><div><small>Lead time</small><strong><?= $fc['lead'] ?> hari</strong><em><?= $isStore ? 'rata-rata transfer dari gudang' : 'rata-rata PO sampai GRN' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>Proyeksi <?= $horizon ?> hari</small><strong><?= rp_short(array_sum($fc['projection'])) ?></strong><em>nilai harga jual</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('layers') ?></span><div><small>Berlebih (&gt; 90 hari)</small><strong><?= count(array_filter($rows, fn ($r) => $r['status'] === 'excess')) ?> SKU</strong><em><?= count(array_filter($rows, fn ($r) => $r['status'] === 'idle')) ?> tidak bergerak</em></div></div>
</section>

<section class="panel">
    <div class="panel-head"><h2>Permintaan harian dan proyeksi</h2><span class="muted small">Nilai dalam harga jual</span></div>
    <?= chart_columns($points, ['title' => 'Permintaan 6 minggu terakhir dan proyeksi ' . $horizon . ' hari', 'forecastFrom' => $firstFc]) ?>
</section>

<form method="post" action="/app/inventory/forecast?horizon=<?= $horizon ?>" class="panel">
    <?= csrf_field() ?>
    <div class="panel-head"><h2>Saran isi ulang</h2>
        <?php if ($canAct && $need): ?>
        <div class="btn-row">
            <?php if ($isStore): ?>
            <label class="sr-only" for="fc-from">Gudang asal</label>
            <select id="fc-from" name="from_branch" class="select-sm"><?php foreach ($warehouses as $w): ?><option value="<?= (int) $w['id'] ?>"><?= e($w['name']) ?></option><?php endforeach; ?></select>
            <button class="btn btn-primary btn-sm" type="submit"><?= icon('swap') ?> Buat permintaan transfer</button>
            <?php else: ?>
            <button class="btn btn-primary btn-sm" type="submit"><?= icon('clipboard') ?> Buat Purchase Request</button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php if (!$rows): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('trend') ?></span><h3>Belum ada riwayat</h3><p class="muted">Forecast membutuhkan riwayat <?= $isStore ? 'penjualan' : 'pengiriman' ?> di lokasi ini.</p></div>
    <?php else: ?>
    <div class="table-wrap report-wrap"><table class="table report-table">
        <thead><tr><th>Barang</th><th>Tren 28 hari</th><th class="num">Rata-rata/hari</th><th class="num">Proyeksi <?= $horizon ?> hr</th><th class="num">Safety stock</th>
            <th class="num">Titik pesan</th><th class="num">Tersedia</th><th class="num">Sedang datang</th><th class="num">Cukup (hari)</th><th>Status</th><th class="num">Jumlah isi ulang</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): $m = $r['sell_mode']; ?>
        <tr>
            <td><div class="person"><span class="sw" style="background:<?= e($r['color_hex'] ?: '#ccc') ?>"></span><div><?= stock_card_link((int) $r['id'], $r['label']) ?><small class="mono"><?= e($r['sku']) ?></small></div></div></td>
            <td><?= sparkline($r['spark']) ?><?php if (abs($r['trend'] - 1) >= 0.05): ?><small class="block <?= $r['trend'] > 1 ? 'pos' : 'neg' ?>"><?= $r['trend'] > 1 ? '▲' : '▼' ?> <?= number_format(abs($r['trend'] - 1) * 100, 0) ?>%</small><?php endif; ?></td>
            <td class="num"><?= $fmt($r['daily'], $m) ?></td>
            <td class="num"><?= $fmt($r['forecast'], $m) ?></td>
            <td class="num muted"><?= $fmt($r['safety'], $m) ?></td>
            <td class="num"><?= $fmt($r['rop'], $m) ?></td>
            <td class="num"><b><?= $fmt($r['available'], $m) ?></b></td>
            <td class="num muted"><?= $r['incoming'] > 0 ? $fmt($r['incoming'], $m) : '—' ?></td>
            <td class="num"><?= $r['cover'] === null ? '—' : Num::format($r['cover']) ?></td>
            <td><?= status_badge($statusMap, $r['status']) ?></td>
            <td class="num"><?php if ($canAct && $r['status'] === 'order'): ?><input class="qty-in" name="qty[<?= (int) $r['id'] ?>]" value="<?= $r['suggest'] ?>" inputmode="decimal" aria-label="Jumlah isi ulang <?= e($r['sku']) ?>"> <small class="muted"><?= $m === 'length' ? 'm' : 'pcs' ?></small>
                <?php elseif ($r['suggest']): ?><?= $fmt((float) $r['suggest'], $m) ?><?php else: ?>—<?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="report-note"><?= icon('alert') ?><span>Safety stock = 1,65 × simpangan baku harian × √lead time (layanan ±95%). Saran = kebutuhan (lead time + 7 hari tinjau) + safety stock − (tersedia + sedang datang), dibulatkan ke 50 m untuk kain dan 10 pcs untuk aksesori. Kosongkan jumlah untuk melewati barang.</span></p>
    <?php endif; ?>
</form>

<?php if ($user['scope'] === 'company' && Auth::can('purchasing.requests.manage')): $ac = Settings::all((int) $user['company_id']); ?>
<section class="panel">
    <div class="panel-head"><h2>Saran pembelian otomatis</h2></div>
    <form method="post" action="/app/inventory/forecast?horizon=<?= $horizon ?>" class="field-row">
        <?= csrf_field() ?><input type="hidden" name="action" value="auto_pr">
        <label class="check"><input type="checkbox" name="auto_pr_enabled" value="1"<?= $ac['auto_pr_enabled'] === '1' ? ' checked' : '' ?>> <span>Buat Purchase Request otomatis per gudang setiap minggu</span></label>
        <?= form_select('auto_pr_weekday', 'Hari', array_combine(range(1, 7), ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']), $ac['auto_pr_weekday']) ?>
        <button class="btn btn-ghost" type="submit">Simpan</button>
    </form>
    <p class="small muted">Cron harian membuat PR pada hari terpilih berisi barang berstatus "perlu pesan" dengan jumlah saran, lalu memberi tahu kantor pusat untuk persetujuan. Tidak dibuat lagi selama PR otomatis sebelumnya belum diproses.</p>
</section>
<?php endif; ?>

