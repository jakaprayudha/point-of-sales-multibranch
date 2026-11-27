<?php
/** @var array $companies @var array $logs @var array $filter @var int $pageNo @var int $pages @var int $total */
$query = fn (array $over) => '/app/platform/audit?' . http_build_query(array_filter($over + $filter, fn ($v) => $v !== '' && $v !== null));
$tone = fn (string $a) => str_contains($a, 'deactivated') ? 'off' : (str_starts_with($a, 'auth.') ? 'info' : 'ok');
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Platform Vendor</p>
        <h1>Audit Log</h1>
        <p class="muted">Riwayat aktivitas akun dan administrasi: login, perubahan password, serta perubahan perusahaan, cabang, dan pengguna. Transaksi bisnis tidak ditampilkan.</p>
    </div>
</div>

<section class="panel">
    <form method="get" action="/app/platform/audit" class="filters">
        <label class="grow"><span>Pelaku</span><input type="search" name="q" value="<?= e($filter['q']) ?>" placeholder="Nama atau username"></label>
        <label><span>Perusahaan</span>
            <select name="company" data-autosubmit>
                <option value="">Semua</option>
                <option value="vendor"<?= $filter['company'] === 'vendor' ? ' selected' : '' ?>>Platform (vendor)</option>
                <?php foreach ($companies as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (string) $c['id'] === $filter['company'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label><span>Kategori</span>
            <select name="category" data-autosubmit>
                <option value="">Semua</option>
                <?php foreach (Audit::CATEGORIES as $k => $v): ?><option value="<?= $k ?>"<?= $filter['category'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($filter['from']) ?>"></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($filter['to']) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count"><?= number_format($total, 0, ',', '.') ?> catatan</span>
    </form>

    <?php if (!$logs): ?>
    <div class="empty compact">
        <span class="empty-ico"><?= icon('files') ?></span>
        <h3>Tidak ada catatan</h3>
        <p class="muted">Tidak ada aktivitas yang sesuai filter.</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pelaku</th><th>Aktivitas</th><th>Target</th><th>Perusahaan</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
            <tr>
                <td class="nowrap"><?= e(format_datetime($l['created_at'])) ?></td>
                <td><?php if ($l['actor_name']): ?><b><?= e($l['actor_name']) ?></b><small class="mono"><?= e((string) $l['actor_username']) ?></small><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                <td><span class="badge <?= $tone($l['action']) ?>"><?= e(Audit::label($l['action'])) ?></span>
                    <?php $logMeta = $l["meta"] ? json_decode($l["meta"], true) : []; if (isset($logMeta["email_sent"]) && !$logMeta["email_sent"]): ?><small class="warn-text">Email gagal terkirim</small><?php endif; ?></td>
                <td><?= $l['target_name'] ? e($l['target_name']) . '<small>' . e(['user' => 'Akun', 'company' => 'Perusahaan', 'branch' => 'Cabang'][$l['entity_type']] ?? '') . '</small>' : '<span class="muted">—</span>' ?></td>
                <td><?= $l['company_name'] ? e($l['company_name']) : '<span class="muted">Platform</span>' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Halaman audit log">
        <?php if ($pageNo > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($query(['page' => $pageNo - 1])) ?>">← Sebelumnya</a><?php endif; ?>
        <span>Halaman <?= $pageNo ?> dari <?= $pages ?></span>
        <?php if ($pageNo < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($query(['page' => $pageNo + 1])) ?>">Berikutnya →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
