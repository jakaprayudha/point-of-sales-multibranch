<?php
/** @var array $user */
$first = explode(' ', trim($user['name']))[0];
$hour = (int) date('G');
$greeting = $hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 19 ? 'Selamat sore' : 'Selamat malam'));
$bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = $hari[(int) date('w')] . ', ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y');

$isVendor = Auth::isSuperAdmin() && $user['company_id'] === null;
if ($isVendor) {
    $pdo = db();
    $n = fn (string $sql) => (int) $pdo->query($sql)->fetchColumn();
    $companyCount = $n('SELECT COUNT(*) FROM companies');
    $activeCompanies = $n('SELECT COUNT(*) FROM companies WHERE is_active = 1');
    $hoAdmins = $n("SELECT COUNT(*) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.code = 'ho_admin'");
    $pendingPw = $n("SELECT COUNT(*) FROM users WHERE must_change_password = 1 AND is_active = 1");
    $logins24 = $n("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login' AND created_at >= '" . date('Y-m-d H:i:s', time() - 86400) . "'");
    $branchTotal = $n('SELECT COUNT(*) FROM branches');
    $branchActive = $n('SELECT COUNT(*) FROM branches WHERE is_active = 1');
    $userTotal = $n('SELECT COUNT(*) FROM users WHERE company_id IS NOT NULL');
    $stats = [
        ['Perusahaan klien', 'store', (string) $companyCount, $activeCompanies . ' aktif'],
        ['Cabang', 'pin', (string) $branchTotal, $branchActive . ' aktif'],
        ['Pengguna klien', 'users', (string) $userTotal, $pendingPw . ' belum ganti password'],
        ['Login 24 jam', 'clock', (string) $logins24, 'Semua pengguna'],
    ];
    $recent = $pdo->query("SELECT a.action, a.created_at, actor.name AS actor_name, c.name AS company_name
        FROM audit_logs a LEFT JOIN users actor ON actor.id = a.user_id LEFT JOIN companies c ON c.id = a.company_id
        WHERE a.action LIKE 'auth.%' OR a.action LIKE 'platform.%' OR a.action LIKE 'company.%'
        ORDER BY a.id DESC LIMIT 8")->fetchAll();
    $companySummary = $pdo->query('SELECT c.id, c.name, c.code, c.is_active,
            (SELECT COUNT(*) FROM branches b WHERE b.company_id = c.id) AS branches,
            (SELECT COUNT(*) FROM users u WHERE u.company_id = c.id) AS users,
            (SELECT MAX(u.last_login_at) FROM users u WHERE u.company_id = c.id) AS last_login
        FROM companies c ORDER BY c.name LIMIT 20')->fetchAll();
    $steps = [
        [true, 'Akun Super Admin dibuat', 'Akun vendor untuk mengelola perusahaan, cabang, dan pengguna.', null],
        [$companyCount > 0, 'Tambah perusahaan klien', 'Perusahaan yang akan memakai Joinner POS.', '/app/platform/companies'],
        [$hoAdmins > 0, 'Buat Admin Head Office', 'Pengelola kantor pusat untuk setiap perusahaan.', '/app/platform/admins'],
        [config('mail.driver') !== 'log', 'Atur pengiriman email', 'Isi pengaturan SMTP di config.php agar link reset password terkirim.', null],
    ];
} else {
    $pdo = db();
    $companyId = (int) $user['company_id'];
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM branches WHERE company_id = ?');
    $stmt->execute([$companyId]);
    $branchCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(DISTINCT ub.user_id) FROM user_branches ub JOIN branches b ON b.id = ub.branch_id WHERE b.company_id = ?');
    $stmt->execute([$companyId]);
    $branchAdmins = (int) $stmt->fetchColumn();
    $productCount = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE company_id = ' . $companyId)->fetchColumn();
    $profileSet = Settings::get($companyId, 'address') !== '';

    // Filter wilayah untuk angka penjualan.
    $allIds = array_map('intval', array_keys($user['branches']));
    $regions = Reports::regions($companyId, $allIds);
    $region = isset($regions[(string) ($_GET['region'] ?? '')]) ? (string) $_GET['region'] : '';
    $ids = $region !== '' ? $regions[$region] : $allIds;
    $storeIds = array_values(array_filter($ids, fn ($id) => Company::kind($user['branches'][$id]['type']) === 'store'));

    $t = clock();
    $todayD = date('Y-m-d', $t);
    $yest = date('Y-m-d', $t - 86400);
    $monthStart = date('Y-m-01', $t);
    // Pembanding bulan ini: hari yang sama di bulan lalu.
    $lmStart = date('Y-m-01', strtotime('first day of last month', $t));
    $lmEnd = min(date('Y-m-t', strtotime($lmStart)), date('Y-m-', strtotime($lmStart)) . date('d', $t));
    // Angka berat di-cache 2 menit per perusahaan & wilayah; ?fresh=1 menghitung ulang.
    [$kpis, $cachedAt] = Cache::remember("dash:$companyId:$region:" . date('YmdH', $t), 120, function () use ($companyId, $storeIds, $ids, $todayD, $yest, $t, $monthStart, $lmStart, $lmEnd) {
        return [
            'kToday' => Reports::salesTotals($companyId, $storeIds, $todayD, $todayD),
            // Pembanding adil: kemarin sampai jam yang sama dengan sekarang.
            'kYest' => Reports::salesTotals($companyId, $storeIds, $yest, $yest, date('Y-m-d H:i:s', $t - 86400)),
            'kMtd' => Reports::salesTotals($companyId, $storeIds, $monthStart, $todayD),
            'kLm' => Reports::salesTotals($companyId, $storeIds, $lmStart, $lmEnd),
            'kYtd' => Reports::salesTotals($companyId, $storeIds, date('Y-01-01', $t), $todayD),
            'gp' => Reports::grossProfit($companyId, $storeIds, $monthStart, $todayD),
            'stock' => Stock::overview($companyId, $ids, [])['kpi'],
            'trend' => Reports::dailyNet($companyId, $storeIds, date('Y-m-d', $t - 29 * 86400), $todayD),
            'byCat' => Reports::topBreakdown($companyId, $storeIds, $monthStart, $todayD, 'category', 6),
            'byBranch' => Reports::topBreakdown($companyId, $storeIds, $monthStart, $todayD, 'branch', 8),
        ];
    }, isset($_GET['fresh']));
    ['kToday' => $kToday, 'kYest' => $kYest, 'kMtd' => $kMtd, 'kLm' => $kLm, 'kYtd' => $kYtd, 'gp' => $gp, 'stock' => $stock, 'trend' => $trend, 'byCat' => $byCat, 'byBranch' => $byBranch] = $kpis;
    $targetsMtd = Reports::targetsFor($companyId, $monthStart, $todayD);
    $codeToId = [];
    foreach ($user['branches'] as $bid => $b) {
        $codeToId[$b['name']] = $bid;
    }
    foreach ($byBranch as &$bb) {
        $bb['target'] = $targetsMtd[$codeToId[$bb['label']] ?? 0] ?? null;
    }
    unset($bb);

    [$in, $inIds] = Reports::in($ids);
    $one = function (string $sql, array $p = []) use ($pdo) {
        $s = $pdo->prepare($sql);
        $s->execute($p);
        return $s->fetch();
    };
    $po = $one("SELECT SUM(status = 'pending_approval') AS pending, SUM(status IN ('approved', 'partial')) AS open, COALESCE(SUM(CASE WHEN status IN ('approved', 'partial') THEN total END), 0) AS open_value
        FROM purchase_orders WHERE company_id = ? AND branch_id IN ($in)", array_merge([$companyId], $inIds));
    $trf = $one("SELECT SUM(status IN ('submitted', 'approved', 'picked')) AS waiting, SUM(status = 'dispatched') AS transit, SUM(status = 'discrepancy') AS diff
        FROM transfers WHERE company_id = ? AND (from_branch_id IN ($in) OR to_branch_id IN ($in))", array_merge([$companyId], $inIds, $inIds));
    $ar = $one("SELECT COALESCE(SUM(amount - paid_amount), 0) AS open, COALESCE(SUM(CASE WHEN due_date < ? THEN amount - paid_amount END), 0) AS overdue
        FROM receivables WHERE company_id = ? AND status = 'open' AND branch_id IN ($in)", array_merge([$todayD, $companyId], $inIds));
    $ap = $one("SELECT COALESCE(SUM(amount - paid_amount), 0) AS open, COALESCE(SUM(CASE WHEN due_date <= ? THEN amount - paid_amount END), 0) AS due7
        FROM payables WHERE company_id = ? AND status = 'open'", [date('Y-m-d', $t + 7 * 86400), $companyId]);
    // Posisi kas: kas seharusnya di laci untuk semua shift yang sedang berjalan.
    $stmt = $pdo->prepare("SELECT * FROM cashier_shifts WHERE company_id = ? AND status = 'open' AND branch_id IN ($in)");
    $stmt->execute(array_merge([$companyId], $inIds));
    $openShifts = $stmt->fetchAll();
    $cashDrawer = array_reduce($openShifts, fn ($c, $sh) => bcadd($c, Pos::shiftSummary($sh)['expected_cash'], 2), '0');
    $approvalCount = $user['scope'] === 'company' ? Approvals::count($companyId) : 0;

    $delta = function (string $now, string $before): ?array {
        if (bccomp($before, '0', 2) <= 0) {
            return null;
        }
        $p = ((float) $now - (float) $before) / (float) $before * 100;
        return [($p >= 0 ? '+' : '−') . number_format(abs($p), 1, ',', '.') . '%', $p >= 0 ? 'up' : 'down'];
    };
    $steps = [
        [true, 'Akun Admin HO aktif', 'Anda memiliki akses ke modul operasional perusahaan.', null],
        [$branchCount > 0, 'Buka cabang dan gudang', 'Cabang untuk penjualan, gudang untuk pembelian dan stok.', '/app/admin/branches#tambah'],
        [$branchAdmins > 0, 'Buat admin cabang dan gudang', 'Admin Cabang untuk penjualan, Admin Gudang untuk pembelian dan stok.', '/app/admin/branches'],
        [$profileSet, 'Lengkapi profil perusahaan', 'Nama, alamat, dan format nomor dokumen.', '/app/admin/settings'],
        [$productCount > 0, 'Siapkan produk dan varian', 'Master kain, warna, motif, UOM, dan barcode.', '/app/products/catalog'],
    ];
    $stats = [];
}
$done = count(array_filter($steps, fn ($s) => $s[0]));
$all = Modules::all();
?>
<div class="page-title">
    <div>
        <p class="eyebrow"><?= e($today) ?></p>
        <h1><?= e($greeting) ?>, <?= e($first) ?></h1>
        <p class="muted"><?= $isVendor
            ? 'Konsol vendor Joinner POS: perusahaan klien, cabang, pengguna, dan audit log. Aktivitas bisnis klien tidak ditampilkan di sini.'
            : 'Kondisi ' . e((string) $user['company_name']) . ' di ' . ($region !== '' ? 'wilayah ' . e($region) : 'semua lokasi') . '. Penjualan bersih setelah diskon, dari transaksi selesai.' ?></p>
    </div>
    <?php if ($isVendor): ?>
    <div class="title-actions">
        <a class="btn btn-ghost" href="/app/platform/companies#tambah"><?= icon('store') ?> Tambah Perusahaan</a>
        <a class="btn btn-primary" href="/app/platform/admins#tambah"><?= icon('plus') ?> Buat Admin HO</a>
    </div>
    <?php else: ?>
    <div class="title-actions">
        <?php if (count($regions) > 1): ?>
        <form method="get" action="/app/dashboard" class="inline-form">
            <label class="sr-only" for="dash-region">Wilayah</label>
            <select id="dash-region" name="region" data-autosubmit class="select-sm"><option value="">Semua wilayah</option>
                <?php foreach (array_keys($regions) as $r): ?><option value="<?= e($r) ?>"<?= $region === $r ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select>
        </form>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="/app/dashboard?<?= e(http_build_query(array_filter(['region' => $region, 'fresh' => 1]))) ?>" title="Hitung ulang sekarang">Diperbarui <?= e(date('H.i', $cachedAt)) ?> ↻</a>
        <?php if (Auth::can('reports.sales.view')): ?><a class="btn btn-ghost" href="/app/reports/sales"><?= icon('chart') ?> Laporan</a><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($isVendor): ?>
<section class="stats" aria-label="Ringkasan">
    <?php foreach ($stats as [$label, $ic, $value, $note]): ?>
    <div class="stat">
        <span class="ico-tile"><?= icon($ic) ?></span>
        <div><small><?= e($label) ?></small><strong><?= e($value) ?></strong><em><?= e($note) ?></em></div>
    </div>
    <?php endforeach; ?>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head">
            <h2>Langkah awal</h2>
            <span class="pill-count"><?= $done ?>/<?= count($steps) ?> selesai</span>
        </div>
        <div class="progress" role="progressbar" aria-valuenow="<?= $done ?>" aria-valuemin="0" aria-valuemax="<?= count($steps) ?>" aria-label="Progres setup"><i style="width:<?= round($done / count($steps) * 100) ?>%"></i></div>
        <ol class="steps">
            <?php foreach ($steps as [$ok, $title, $desc, $href]): ?>
            <li class="<?= $ok ? 'done' : '' ?>">
                <span class="step-dot"><?= $ok ? icon('check') : '' ?></span>
                <div><b><?= e($title) ?></b><small><?= e($desc) ?></small></div>
                <?php if ($href): ?><a class="btn btn-ghost btn-sm" href="<?= e($href) ?>">Buka</a><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Aktivitas terbaru</h2><a class="btn btn-ghost btn-sm" href="/app/platform/audit">Audit log</a></div>
        <?php if (!$recent): ?><p class="muted">Belum ada aktivitas.</p><?php else: ?>
        <ol class="activity">
            <?php foreach ($recent as $r): ?>
            <li><span class="dot"></span><div><b><?= e(Audit::label($r['action'])) ?></b><small><?= e($r['actor_name'] ?? 'Sistem') ?><?= $r['company_name'] ? ' · ' . e($r['company_name']) : '' ?> · <?= e(format_datetime($r['created_at'])) ?></small></div></li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <div class="panel-head"><h2>Perusahaan klien</h2><a class="btn btn-ghost btn-sm" href="/app/platform/companies">Kelola</a></div>
    <?php if (!$companySummary): ?>
    <p class="muted">Belum ada perusahaan klien.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Perusahaan</th><th>Cabang</th><th>Pengguna</th><th>Login terakhir</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($companySummary as $c): ?>
            <tr>
                <td><b><?= e($c['name']) ?></b><small class="mono"><?= e($c['code']) ?></small></td>
                <td><a href="/app/platform/branches?company=<?= (int) $c['id'] ?>"><?= (int) $c['branches'] ?> lokasi</a></td>
                <td><a href="/app/platform/users?company=<?= (int) $c['id'] ?>"><?= (int) $c['users'] ?> akun</a></td>
                <td class="nowrap"><?= e(format_datetime($c['last_login'])) ?></td>
                <td><span class="badge <?= $c['is_active'] ? 'ok' : 'off' ?>"><?= $c['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php else:
    $dToday = $delta($kToday['net_after'], $kYest['net_after']);
    $dMtd = $delta($kMtd['net_after'], $kLm['net_after']);
?>
<section class="stats" aria-label="Penjualan">
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>Penjualan hari ini</small><strong><?= rp($kToday['net_after']) ?></strong>
        <em><?= $dToday ? '<span class="delta ' . $dToday[1] . '">' . $dToday[0] . '</span> vs kemarin s.d. ' . date('H.i', $t) : 'Kemarin s.d. ' . date('H.i', $t) . ': ' . rp_short($kYest['net_after']) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('trend') ?></span><div><small>Bulan ini (MTD)</small><strong><?= rp_short($kMtd['net_after']) ?></strong>
        <em><?= $dMtd ? '<span class="delta ' . $dMtd[1] . '">' . $dMtd[0] . '</span> vs periode sama bulan lalu' : Num::format($kMtd['trx']) . ' transaksi' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('percent') ?></span><div><small>Gross profit MTD</small><strong><?= rp_short($gp['gp']) ?></strong>
        <em><?= $gp['margin'] !== null ? 'Margin ' . number_format((float) $gp['margin'], 1, ',', '.') . '%' . ((float) $gp['coverage'] < 99.5 ? ' · cakupan HPP ' . number_format((float) $gp['coverage'], 0) . '%' : '') : 'HPP belum tersedia' ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('layers') ?></span><div><small>Tahun ini (YTD)</small><strong><?= rp_short($kYtd['net_after']) ?></strong>
        <em><?= Num::format($kYtd['trx']) ?> transaksi</em></div></div>
</section>
<section class="stats" aria-label="Operasional">
    <div class="stat"><span class="ico-tile"><?= icon('receipt') ?></span><div><small>Transaksi hari ini</small><strong><?= Num::format($kToday['trx']) ?></strong>
        <em>Rata-rata struk <?= rp($kToday['avg']) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('roll') ?></span><div><small>Nilai stok (HPP)</small><strong><?= rp_short($stock['value']) ?></strong>
        <em><?= Num::length($stock['length']) ?> m kain · <?= Num::format($stock['pcs']) ?> pcs</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Perlu perhatian stok</small><strong><?= $stock['low'] + $stock['out'] ?> SKU</strong>
        <em><a href="/app/inventory/overview?filter=low"><?= $stock['low'] ?> di bawah minimum</a> · <a href="/app/reports/inventory?tab=slow"><?= $stock['dead'] ?> dead stock</a></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('cash') ?></span><div><small>Kas di laci kasir</small><strong><?= rp_short($cashDrawer) ?></strong>
        <em><?= count($openShifts) ?> shift berjalan</em></div></div>
</section>

<div class="dash-cols">
    <section class="panel">
        <div class="panel-head"><h2>Penjualan 30 hari terakhir</h2><a class="btn btn-ghost btn-sm" href="/app/reports/sales?range=30d">Detail</a></div>
        <?= chart_columns($trend, ['title' => 'Penjualan bersih per hari, 30 hari terakhir']) ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Perlu tindakan</h2><?php if ($approvalCount): ?><a class="btn btn-ghost btn-sm" href="/app/admin/approvals">Kotak persetujuan</a><?php endif; ?></div>
        <ul class="todo-list">
            <li><a href="/app/admin/approvals"><span class="ico-tile sm"><?= icon('shield') ?></span><span><b><?= $approvalCount ?> menunggu persetujuan</b><small>Void, PO, PR, opname, dan selisih transfer</small></span></a></li>
            <li><a href="/app/purchasing/orders"><span class="ico-tile sm"><?= icon('clipboard') ?></span><span><b><?= (int) $po['open'] ?> PO menunggu barang</b><small><?= rp_short($po['open_value']) ?><?= (int) $po['pending'] ? ' · ' . (int) $po['pending'] . ' menunggu persetujuan' : '' ?></small></span></a></li>
            <li><a href="/app/transfers/requests"><span class="ico-tile sm"><?= icon('truck') ?></span><span><b><?= (int) $trf['waiting'] + (int) $trf['transit'] ?> transfer berjalan</b><small><?= (int) $trf['waiting'] ?> diproses · <?= (int) $trf['transit'] ?> dalam perjalanan<?= (int) $trf['diff'] ? ' · ' . (int) $trf['diff'] . ' selisih' : '' ?></small></span></a></li>
            <li><a href="/app/finance/receivables"><span class="ico-tile sm"><?= icon('trend') ?></span><span><b>Piutang <?= rp_short($ar['open']) ?></b><small><?= bccomp((string) $ar['overdue'], '0', 2) > 0 ? '<span class="warn-text">' . rp_short($ar['overdue']) . ' lewat jatuh tempo</span>' : 'Tidak ada yang lewat jatuh tempo' ?></small></span></a></li>
            <li><a href="/app/finance/payables"><span class="ico-tile sm"><?= icon('receipt') ?></span><span><b>Hutang supplier <?= rp_short($ap['open']) ?></b><small><?= rp_short($ap['due7']) ?> jatuh tempo ≤ 7 hari</small></span></a></li>
        </ul>
    </section>
</div>

<div class="dash-cols even">
    <section class="panel">
        <div class="panel-head"><h2>Cabang bulan ini</h2><a class="btn btn-ghost btn-sm" href="/app/reports/branches">Branch Performance</a></div>
        <?= chart_bars($byBranch, 'label', 'value', ['target' => 'target']) ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Kategori bulan ini</h2><a class="btn btn-ghost btn-sm" href="/app/reports/sales?tab=category">Detail</a></div>
        <?= chart_bars($byCat, 'label', 'value') ?>
    </section>
</div>

<?php if ($done < count($steps)): ?>
<section class="panel">
    <div class="panel-head"><h2>Langkah awal</h2><span class="pill-count"><?= $done ?>/<?= count($steps) ?> selesai</span></div>
    <ol class="steps">
        <?php foreach ($steps as [$ok, $title, $desc, $href]): ?>
        <li class="<?= $ok ? 'done' : '' ?>"><span class="step-dot"><?= $ok ? icon('check') : '' ?></span><div><b><?= e($title) ?></b><small><?= e($desc) ?></small></div>
            <?php if ($href && !$ok): ?><a class="btn btn-ghost btn-sm" href="<?= e($href) ?>">Buka</a><?php endif; ?></li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>

<section class="panel">
    <div class="panel-head"><h2>Semua modul</h2><p class="muted small">Modul sesuai hak akses Anda.</p></div>
    <div class="module-grid">
        <?php foreach ($all as $g => [$groupLabel, $items]):
            $visible = array_filter($items, fn ($_, $slug) => Auth::can("$g.$slug.view"), ARRAY_FILTER_USE_BOTH);
            if (!$visible || $g === 'platform') continue;
            $firstItem = reset($visible);
        ?>
        <div class="module-card">
            <div class="module-card-head"><span class="ico-tile sm"><?= icon($firstItem[1]) ?></span><h3><?= e($groupLabel) ?></h3></div>
            <ul>
                <?php foreach ($visible as $slug => [$label]): ?>
                <li><a href="<?= e(Modules::href($g, $slug)) ?>"><span><?= e($label) ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
