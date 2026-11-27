<?php
/** @var array $user @var ?array $branch @var array $admins */
$groupsByKind = ['store' => [], 'warehouse' => []];
foreach ($user['branches'] as $b) {
    $groupsByKind[Company::kind($b['type'])][] = $b;
}
?>
<?php if (!$branch): ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('pin') ?></span>
    <div>
        <p class="eyebrow">Overview</p>
        <h1>Dashboard Lokasi</h1>
        <p class="muted">Pilih cabang untuk melihat penjualan, atau gudang untuk melihat pembelian dan stok.</p>
    </div>
</div>
<?php if (!$user['branches']): ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon('store') ?></span>
    <h2>Belum ada cabang atau gudang aktif</h2>
    <p class="muted"><?= $user['company_id'] === null ? 'Lokasi dikelola oleh Admin HO di setiap perusahaan klien.' : 'Buka cabang atau gudang pertama untuk mulai mengelola data per lokasi.' ?></p>
    <?php if (Auth::can('admin.branches.manage') && $user['company_id'] !== null): ?><a class="btn btn-primary" href="/app/admin/branches#tambah"><?= icon('plus') ?> Buka Lokasi</a><?php endif; ?>
</section>
<?php else: ?>
<?php foreach ($groupsByKind as $kind => $list): if (!$list) continue; ?>
<section class="location-group">
    <h2 class="group-title"><span class="ico-tile sm <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span><?= $kind === 'store' ? 'Cabang · penjualan' : 'Gudang · pembelian &amp; stok' ?></h2>
    <div class="branch-cards">
        <?php foreach ($list as $b): ?>
        <form method="post" action="/app/branch/switch" class="branch-card">
            <?= csrf_field() ?><input type="hidden" name="branch_id" value="<?= (int) $b['id'] ?>"><input type="hidden" name="back" value="/app/overview/cabang">
            <button type="submit">
                <span class="ico-tile <?= $kind ?>"><?= icon($kind === 'store' ? 'store' : 'warehouse') ?></span>
                <span><b><?= e($b['name']) ?></b><small><span class="mono"><?= e($b['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$b['type']] ?? '') ?></small></span>
                <?= icon('arrow') ?>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
<?php endif; ?>

<?php else:
    $kind = Company::kind($branch['type']);
    $isStore = $kind === 'store';
    $companyId = (int) $user['company_id'];
    $bid = (int) $branch['id'];
    $pdo = db();
    $one = function (string $sql, array $p) use ($pdo) {
        $s = $pdo->prepare($sql);
        $s->execute($p);
        return $s->fetch();
    };
    $t = clock();
    $todayD = date('Y-m-d', $t);
    $monthStart = date('Y-m-01', $t);
    $stock = Stock::overview($companyId, [$bid], [])['kpi'];
    $trfIn = $one("SELECT SUM(status = 'dispatched') AS transit, SUM(status IN ('submitted', 'approved', 'picked')) AS waiting FROM transfers WHERE company_id = ? AND to_branch_id = ?", [$companyId, $bid]);
    $trfOut = $one("SELECT SUM(status = 'submitted') AS approve, SUM(status IN ('approved', 'picked')) AS pick, SUM(status = 'dispatched') AS transit FROM transfers WHERE company_id = ? AND from_branch_id = ?", [$companyId, $bid]);
    if ($isStore) {
        $kToday = Reports::salesTotals($companyId, [$bid], $todayD, $todayD);
        $kMtd = Reports::salesTotals($companyId, [$bid], $monthStart, $todayD);
        $target = Reports::monthTargets($companyId, date('Y-m', $t))[$bid] ?? null;
        $dayOfMonth = (int) date('j', $t);
        $daysInMonth = (int) date('t', $t);
        $expectedByNow = $target ? (float) $target * $dayOfMonth / $daysInMonth : null;
        $trend = Reports::dailyNet($companyId, [$bid], date('Y-m-d', $t - 13 * 86400), $todayD);
        $stmt = $pdo->prepare("SELECT sh.*, u.name AS cashier FROM cashier_shifts sh JOIN users u ON u.id = sh.user_id
            WHERE sh.company_id = ? AND sh.branch_id = ? AND (sh.status = 'open' OR sh.closed_at >= ?) ORDER BY sh.status DESC, sh.opened_at DESC");
        $stmt->execute([$companyId, $bid, $todayD . ' 00:00:00']);
        $shifts = $stmt->fetchAll();
        $cash = '0';
        foreach ($shifts as &$sh) {
            $sh['summary'] = Pos::shiftSummary($sh);
            if ($sh['status'] === 'open') {
                $cash = bcadd($cash, $sh['summary']['expected_cash'], 2);
            }
        }
        unset($sh);
        $openCount = count(array_filter($shifts, fn ($s) => $s['status'] === 'open'));
        $topProducts = array_slice(Reports::sales('product', Reports::filter(['from' => $monthStart, 'to' => $todayD, 'branch' => $bid], $user, [$bid], 'store'), 5)['rows'], 0, 5);
        $voidReq = (int) $one("SELECT COUNT(*) AS n FROM sales WHERE company_id = ? AND branch_id = ? AND status = 'completed' AND void_requested_at IS NOT NULL", [$companyId, $bid])['n'];
    } else {
        $grnToday = $one('SELECT COUNT(*) AS n, COALESCE(SUM(total_cost), 0) AS value FROM goods_receipts WHERE company_id = ? AND branch_id = ? AND created_at >= ?', [$companyId, $bid, $todayD . ' 00:00:00']);
        $grnMonth = $one('SELECT COUNT(*) AS n, COALESCE(SUM(total_cost), 0) AS value FROM goods_receipts WHERE company_id = ? AND branch_id = ? AND created_at >= ?', [$companyId, $bid, $monthStart . ' 00:00:00']);
        $po = $one("SELECT SUM(status IN ('approved', 'partial')) AS open, SUM(status = 'pending_approval') AS pending, SUM(status IN ('approved', 'partial') AND expected_date < ?) AS late
            FROM purchase_orders WHERE company_id = ? AND branch_id = ?", [$todayD, $companyId, $bid]);
        $stmt = $pdo->prepare('SELECT g.id, g.grn_no, g.created_at, g.total_cost, s.name AS supplier, (SELECT SUM(roll_count) FROM goods_receipt_lines l WHERE l.grn_id = g.id) AS rolls
            FROM goods_receipts g LEFT JOIN suppliers s ON s.id = g.supplier_id WHERE g.company_id = ? AND g.branch_id = ? ORDER BY g.id DESC LIMIT 5');
        $stmt->execute([$companyId, $bid]);
        $recentGrn = $stmt->fetchAll();
    }
    $quick = $isStore
        ? [['sales', 'pos'], ['sales', 'history'], ['sales', 'returns'], ['customers', 'list'], ['finance', 'cash'], ['transfers', 'receiving']]
        : [['purchasing', 'orders'], ['warehouse', 'receiving'], ['inventory', 'rolls'], ['inventory', 'opname'], ['warehouse', 'dispatch'], ['transfers', 'requests']];
?>
<div class="page-title">
    <span class="ico-tile lg <?= $kind ?>"><?= icon($isStore ? 'store' : 'warehouse') ?></span>
    <div>
        <p class="eyebrow"><?= $isStore ? 'Dashboard Cabang · Penjualan' : 'Dashboard Gudang · Pembelian & stok' ?></p>
        <h1><?= e($branch['name']) ?></h1>
        <p class="muted"><span class="mono"><?= e($branch['code']) ?></span> · <?= e(Company::BRANCH_TYPES[$branch['type']] ?? '') ?><?= $branch['region'] ? ' · ' . e($branch['region']) : '' ?><?= $branch['address'] ? ' · ' . e($branch['address']) : '' ?></p>
    </div>
    <?php if ($user['scope'] !== 'branch'): ?>
    <form method="post" action="/app/branch/switch" class="title-actions">
        <?= csrf_field() ?><input type="hidden" name="branch_id" value="0"><input type="hidden" name="back" value="/app/dashboard">
        <button class="btn btn-ghost" type="submit"><?= icon('branches') ?> Kembali ke semua lokasi</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($isStore): ?>
<section class="stats" aria-label="Ringkasan cabang">
    <div class="stat"><span class="ico-tile store"><?= icon('chart') ?></span><div><small>Penjualan hari ini</small><strong><?= rp($kToday['net_after']) ?></strong><em><?= bccomp($kToday['returns'], '0', 2) > 0 ? 'setelah retur ' . rp_short($kToday['returns']) : 'bersih setelah diskon' ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('receipt') ?></span><div><small>Transaksi hari ini</small><strong><?= Num::format($kToday['trx']) ?></strong><em>Rata-rata struk <?= rp($kToday['avg']) ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('cash') ?></span><div><small>Kas di laci</small><strong><?= rp($cash) ?></strong><em><?= $openCount ?> kasir aktif</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('truck') ?></span><div><small>Transfer masuk di jalan</small><strong><?= (int) $trfIn['transit'] ?></strong><em><?= (int) $trfIn['waiting'] ?> permintaan diproses · <?= (int) $trfOut['approve'] + (int) $trfOut['pick'] ?> keluar</em></div></div>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2>Target bulan ini</h2><?php if (Auth::can('reports.branches.manage')): ?><a class="btn btn-ghost btn-sm" href="/app/reports/branches#target">Atur target</a><?php endif; ?></div>
        <?php if ($target): $pct = (float) $kMtd['net'] / (float) $target * 100; $pace = $expectedByNow ? (float) $kMtd['net'] / $expectedByNow * 100 : 0; ?>
        <div class="target-meter">
            <div class="tm-head"><strong><?= rp($kMtd['net']) ?></strong><span>dari <?= rp($target) ?></span><b><?= number_format($pct, 1, ',', '.') ?>%</b></div>
            <div class="tm-track" role="progressbar" aria-valuenow="<?= (int) round($pct) ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Capaian target bulan ini">
                <i style="width:<?= number_format(min(100, $pct), 2, '.', '') ?>%"></i>
                <b class="tm-pace" style="left:<?= number_format($dayOfMonth / $daysInMonth * 100, 2, '.', '') ?>%" title="Seharusnya hari ini: <?= e(rp($expectedByNow)) ?>"></b>
            </div>
            <p class="muted small"><?= $pace >= 100 ? 'Di atas laju target' : 'Di bawah laju target' ?> (<?= number_format($pace, 0, ',', '.') ?>% dari seharusnya per hari ke-<?= $dayOfMonth ?>). Sisa <?= rp(max(0, (float) $target - (float) $kMtd['net'])) ?> dalam <?= $daysInMonth - $dayOfMonth ?> hari.</p>
        </div>
        <?php else: ?>
        <p class="muted">Penjualan bulan ini <b><?= rp($kMtd['net']) ?></b> dari <?= Num::format($kMtd['trx']) ?> transaksi. Target belum diatur kantor pusat.</p>
        <?php endif; ?>
        <p class="form-section">14 hari terakhir</p>
        <?= chart_columns($trend, ['title' => 'Penjualan bersih 14 hari terakhir']) ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Kasir &amp; closing hari ini</h2><a class="btn btn-ghost btn-sm" href="/app/finance/cash">Cash Management</a></div>
        <?php if ($voidReq): ?><div class="notice info"><?= icon('clock') ?><span><?= $voidReq ?> permintaan void menunggu persetujuan kantor pusat.</span></div><?php endif; ?>
        <?php if (!$shifts): ?><p class="muted">Belum ada shift kasir hari ini.</p><?php else: ?>
        <ul class="people">
            <?php foreach ($shifts as $sh): $open = $sh['status'] === 'open'; $diff = $sh['difference']; ?>
            <li><span class="avatar sm" aria-hidden="true"><?= e(initials($sh['cashier'])) ?></span>
                <span><b><?= e($sh['cashier']) ?></b><small><?= $open ? 'Buka ' . e(date('H:i', strtotime($sh['opened_at']))) : 'Tutup ' . e(date('H:i', strtotime((string) $sh['closed_at']))) ?> · <?= $sh['summary']['trx'] ?> transaksi · <?= rp_short($sh['summary']['sales']) ?></small></span>
                <?php if ($open): ?><span class="badge info">Berjalan</span>
                <?php elseif (bccomp((string) $diff, '0', 2) === 0): ?><span class="badge ok">Closing sesuai</span>
                <?php else: ?><span class="badge warn">Selisih <?= rp($diff) ?></span><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p class="form-section">Stok cabang</p>
        <p class="small"><b><?= Num::length($stock['length']) ?> m</b> kain · <b><?= Num::format($stock['pcs']) ?></b> pcs · <a href="/app/inventory/overview?filter=low"><?= $stock['low'] ?> di bawah minimum</a> · <?= $stock['out'] ?> habis</p>
    </section>
</div>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2>Produk terlaris bulan ini</h2><?php if (Auth::can('reports.sales.view')): ?><a class="btn btn-ghost btn-sm" href="/app/reports/sales?tab=product&amp;branch=<?= $bid ?>">Laporan</a><?php endif; ?></div>
        <?= chart_bars($topProducts, 'item', 'net') ?>
    </section>
<?php else: ?>
<section class="stats" aria-label="Ringkasan gudang">
    <div class="stat"><span class="ico-tile warehouse"><?= icon('roll') ?></span><div><small>Total stok</small><strong><?= Num::length($stock['length']) ?> m</strong><em><?= Num::format($stock['rolls']) ?> roll · <?= rp_short($stock['value']) ?></em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('package') ?></span><div><small>Penerimaan hari ini</small><strong><?= (int) $grnToday['n'] ?> GRN</strong><em><?= rp_short($grnToday['value']) ?> · bulan ini <?= (int) $grnMonth['n'] ?> GRN</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('clipboard') ?></span><div><small>PO menunggu barang</small><strong><?= (int) $po['open'] ?></strong><em><?= (int) $po['late'] ? '<span class="warn-text">' . (int) $po['late'] . ' terlambat</span> · ' : '' ?><?= (int) $po['pending'] ?> menunggu persetujuan</em></div></div>
    <div class="stat"><span class="ico-tile warehouse"><?= icon('truck') ?></span><div><small>Transfer siap diproses</small><strong><?= (int) $trfOut['pick'] ?></strong><em><?= (int) $trfOut['approve'] ?> perlu disetujui · <?= (int) $trfOut['transit'] ?> dalam perjalanan</em></div></div>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2>Penerimaan terakhir</h2><a class="btn btn-ghost btn-sm" href="/app/warehouse/receiving">Receiving</a></div>
        <?php if (!$recentGrn): ?><p class="muted">Belum ada penerimaan barang.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>GRN</th><th>Supplier</th><th class="num">Roll</th><th class="num">Nilai</th></tr></thead>
            <tbody><?php foreach ($recentGrn as $g): ?>
            <tr><td class="mono small"><a href="/app/warehouse/receiving/<?= (int) $g['id'] ?>"><?= e($g['grn_no']) ?></a><small class="block muted"><?= e(format_datetime($g['created_at'])) ?></small></td>
                <td><?= e($g['supplier'] ?? '—') ?></td><td class="num"><?= (int) $g['rolls'] ?></td><td class="num"><?= rp($g['total_cost']) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <p class="form-section">Stok gudang</p>
        <p class="small"><?= Num::format($stock['pcs']) ?> pcs aksesori · <a href="/app/inventory/overview?filter=low"><?= $stock['low'] ?> di bawah minimum</a> · <?= $stock['dead'] ?> dead stock · <?= Num::length($stock['damaged_len']) ?> m rusak/karantina</p>
    </section>
<?php endif; ?>
    <section class="panel">
        <div class="panel-head"><h2><?= $isStore ? 'Menu penjualan' : 'Menu pembelian & stok' ?></h2></div>
        <div class="quick-grid">
            <?php foreach ($quick as [$g, $i]):
                if (!Auth::can("$g.$i.view")) continue; $m = Modules::find($g, $i); ?>
            <a class="quick" href="<?= e(Modules::href($g, $i)) ?>"><span class="ico-tile sm <?= $kind ?>"><?= icon($m['icon']) ?></span><span><b><?= e($m['label']) ?></b><small><?= e($m['description']) ?></small></span></a>
            <?php endforeach; ?>
        </div>
        <p class="form-section"><?= $isStore ? 'Admin Cabang' : 'Admin Gudang' ?><?php if (Auth::can('admin.branches.manage')): ?> · <a href="/app/admin/branches/<?= (int) $branch['id'] ?>">Kelola</a><?php endif; ?></p>
        <?php if (!$admins): ?>
        <p class="muted">Belum ada admin di lokasi ini.</p>
        <?php else: ?>
        <ul class="people">
            <?php foreach ($admins as $a): ?>
            <li><span class="avatar sm" aria-hidden="true"><?= e(initials($a['name'])) ?></span><span><b><?= e($a['name']) ?></b><small><?= e((string) $a['role_names']) ?> · Login terakhir: <?= e(format_datetime($a['last_login_at'])) ?></small></span>
                <span class="badge <?= $a['is_active'] ? 'ok' : 'off' ?>"><?= $a['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </section>
</div>
<?php endif; ?>
