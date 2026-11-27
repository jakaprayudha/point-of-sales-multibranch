<?php
/** @var array $f @var array $logs @var int $total @var int $pageNo @var int $pages @var array $users */
$query = fn (array $over) => '/app/admin/audit?' . http_build_query(array_filter($over + $f, fn ($v) => $v !== '' && $v !== null && $v !== 0));
$tone = fn (string $a) => match (true) {
    str_contains($a, 'void') || str_contains($a, 'deactivated') || str_contains($a, 'write_off') || str_contains($a, 'cancel') || str_contains($a, 'reject') => 'off',
    str_starts_with($a, 'auth.') || str_starts_with($a, 'reports.') => 'info',
    str_contains($a, 'adjust') || str_contains($a, 'damaged') || str_contains($a, 'quarantine') || str_contains($a, 'price') || str_contains($a, 'approvals') => 'warn',
    default => 'ok',
};
$links = ['sale' => '/app/sales/history/', 'transfer' => '/app/transfers/requests/', 'purchase_order' => '/app/purchasing/orders/', 'purchase_request' => '/app/purchasing/requests/',
    'roll' => '/app/inventory/rolls/', 'product' => '/app/products/catalog/', 'customer' => '/app/customers/list/', 'supplier' => '/app/purchasing/suppliers/',
    'user' => '/app/admin/users/', 'opname' => '/app/inventory/opname/', 'grn' => '/app/warehouse/receiving/', 'return' => '/app/sales/returns/', 'branch' => '/app/admin/branches/'];
$metaText = function (?string $json): string {
    $m = $json ? json_decode($json, true) : null;
    if (!is_array($m)) {
        return '';
    }
    $parts = [];
    foreach ($m as $k => $v) {
        if ($v === null || $v === '' || $v === []) {
            continue;
        }
        $parts[] = str_replace('_', ' ', (string) $k) . ': ' . (is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? ($v ? 'ya' : 'tidak') : (string) $v));
    }
    return mb_strimwidth(implode(' · ', $parts), 0, 220, '…');
};
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Audit Trail</h1>
        <p class="muted">Jejak aktivitas semua pengguna perusahaan: login, transaksi sensitif (void, retur, koreksi stok), perubahan harga, persetujuan, dan ekspor laporan.</p>
    </div>
    <div class="title-actions"><a class="btn btn-ghost btn-sm" href="<?= e($query(['export' => 'csv', 'page' => null])) ?>"><?= icon('files') ?> CSV</a></div>
</div>

<section class="panel">
    <form method="get" action="/app/admin/audit" class="filters">
        <label class="grow"><span>Cari</span><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="No. dokumen, kode roll, atau isi detail"></label>
        <label><span>Kategori</span><select name="cat" data-autosubmit><option value="">Semua</option>
            <?php foreach (Audit::COMPANY_CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= $f['cat'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>Pengguna</span><select name="user" data-autosubmit><option value="">Semua</option>
            <?php foreach ($users as $id => $name): ?><option value="<?= (int) $id ?>"<?= $f['user'] === (int) $id ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>"></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count"><?= Num::format($total) ?> catatan</span>
    </form>

    <?php if (!$logs): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('files') ?></span><h3>Tidak ada catatan</h3><p class="muted">Tidak ada aktivitas yang sesuai filter.</p></div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Objek</th><th>Detail</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): $href = isset($links[$l['entity_type'] ?? '']) && ctype_digit((string) $l['entity_id']) ? $links[$l['entity_type']] . $l['entity_id'] : null; ?>
            <tr>
                <td class="nowrap small"><?= e(format_datetime($l['created_at'])) ?></td>
                <td><?php if ($l['user_name']): ?><b><?= e($l['user_name']) ?></b><small class="mono"><?= e((string) $l['username']) ?></small><?php else: ?><span class="muted">Sistem</span><?php endif; ?></td>
                <td><span class="badge <?= $tone($l['action']) ?>"><?= e(Audit::label($l['action'])) ?></span></td>
                <td class="small"><?php if ($l['entity_type']): ?><?= $href ? '<a href="' . e($href) . '">' : '' ?><?= e(str_replace('_', ' ', $l['entity_type'])) ?> <span class="mono"><?= e((string) $l['entity_id']) ?></span><?= $href ? '</a>' : '' ?><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                <td class="small muted audit-meta"><?= e($metaText($l['meta'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
    <nav class="pager" aria-label="Halaman audit trail">
        <?php if ($pageNo > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($query(['page' => $pageNo - 1])) ?>">← Sebelumnya</a><?php endif; ?>
        <span>Halaman <?= $pageNo ?> dari <?= $pages ?></span>
        <?php if ($pageNo < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($query(['page' => $pageNo + 1])) ?>">Berikutnya →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>
