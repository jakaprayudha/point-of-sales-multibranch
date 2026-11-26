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
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM branches WHERE company_id = ?');
    $stmt->execute([$user['company_id']]);
    $branchCount = (int) $stmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT COUNT(DISTINCT ub.user_id) FROM user_branches ub JOIN branches b ON b.id = ub.branch_id WHERE b.company_id = ?');
    $stmt->execute([$user['company_id']]);
    $branchAdmins = (int) $stmt->fetchColumn();

    $storeCount = count(array_filter($user['branches'], fn ($b) => Company::kind($b['type']) === 'store'));
    $warehouseCount = count($user['branches']) - $storeCount;
    $stats = [
        ['Cabang aktif', 'store', (string) $storeCount, 'Lokasi penjualan'],
        ['Gudang aktif', 'warehouse', (string) $warehouseCount, 'Lokasi pembelian & stok'],
    ];
    foreach ([['Penjualan hari ini', 'chart'], ['Total stok', 'roll']] as [$label, $ic]) {
        $stats[] = [$label, $ic, '—', 'Belum ada data'];
    }
    $steps = [
        [true, 'Akun Admin HO aktif', 'Anda memiliki akses ke modul operasional perusahaan.', null],
        [$branchCount > 0, 'Buka cabang dan gudang', 'Cabang untuk penjualan, gudang untuk pembelian dan stok.', '/app/admin/branches#tambah'],
        [$branchAdmins > 0, 'Buat admin cabang dan gudang', 'Admin Cabang untuk penjualan, Admin Gudang untuk pembelian dan stok.', '/app/admin/branches'],
        [false, 'Lengkapi profil perusahaan', 'Nama, alamat, dan format nomor dokumen.', '/app/admin/settings'],
        [false, 'Siapkan produk dan varian', 'Master kain, warna, motif, UOM, dan barcode.', '/app/products/catalog'],
    ];
}
$done = count(array_filter($steps, fn ($s) => $s[0]));

$all = Modules::all();
$byPhase = [];
foreach ($all as $g => [, $items]) {
    if ($g === 'platform') continue;
    foreach ($items as $slug => $it) {
        $byPhase[$it[2]][] = $it[0];
    }
}
?>
<div class="page-title">
    <div>
        <p class="eyebrow"><?= e($today) ?></p>
        <h1><?= e($greeting) ?>, <?= e($first) ?></h1>
        <p class="muted"><?= $isVendor
            ? 'Konsol vendor Joinner POS: perusahaan klien, cabang, pengguna, dan audit log. Aktivitas bisnis klien tidak ditampilkan di sini.'
            : 'Ringkasan ' . e((string) $user['company_name']) . '. Data penjualan dan stok akan tampil setelah modul transaksi aktif.' ?></p>
    </div>
    <?php if ($isVendor): ?>
    <div class="title-actions">
        <a class="btn btn-ghost" href="/app/platform/companies#tambah"><?= icon('store') ?> Tambah Perusahaan</a>
        <a class="btn btn-primary" href="/app/platform/admins#tambah"><?= icon('plus') ?> Buat Admin HO</a>
    </div>
    <?php endif; ?>
</div>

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

    <?php if ($isVendor): ?>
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
    <?php else: ?>
    <section class="panel">
        <div class="panel-head"><h2>Tahap pengembangan</h2></div>
        <ol class="phases">
            <?php foreach (Modules::PHASES as $n => $name): ?>
            <li class="<?= $n === 1 ? 'current' : '' ?>">
                <span class="phase-no"><?= $n ?></span>
                <div><b><?= e($name) ?></b><small><?= count($byPhase[$n] ?? []) ?> menu · <?= e(implode(', ', array_slice($byPhase[$n] ?? [], 0, 3))) ?><?= count($byPhase[$n] ?? []) > 3 ? ', …' : '' ?></small></div>
                <?php if ($n === 1): ?><span class="tag teal">Berjalan</span><?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>
</div>

<?php if ($isVendor): ?>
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
<?php else: ?>
<section class="panel">
    <div class="panel-head">
        <h2>Semua modul</h2>
        <p class="muted small"><?= $isVendor ? 'Sebagai Super Admin, Anda dapat membuka seluruh modul.' : 'Modul sesuai hak akses Anda.' ?></p>
    </div>
    <div class="module-grid">
        <?php foreach ($all as $g => [$groupLabel, $items]):
            $visible = array_filter($items, fn ($_, $slug) => Auth::can("$g.$slug.view"), ARRAY_FILTER_USE_BOTH);
            if (!$visible) continue;
            $first = reset($visible);
        ?>
        <div class="module-card">
            <div class="module-card-head"><span class="ico-tile sm"><?= icon($first[1]) ?></span><h3><?= e($groupLabel) ?></h3></div>
            <ul>
                <?php foreach ($visible as $slug => [$label, , $phase]): ?>
                <li><a href="<?= e(Modules::href($g, $slug)) ?>"><span><?= e($label) ?></span><span class="tag">F<?= $phase ?></span></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
