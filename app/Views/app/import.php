<?php
/** @var array $user @var string $type @var ?array $result @var string $token @var string $filename @var array $history @var bool $canManage */
[$label, $req, $opt, $help] = Import::TYPES[$type];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Administration</p>
        <h1>Data Import</h1>
        <p class="muted">Pindahkan data dari Excel atau sistem lama. File diperiksa dulu (pratinjau); data baru disimpan setelah Anda menekan Impor, dan hanya bila semua baris benar.</p>
    </div>
</div>

<nav class="tabs" aria-label="Jenis data">
    <?php foreach (Import::TYPES as $k => $t): ?><a href="/app/admin/import?type=<?= $k ?>" class="<?= $k === $type ? 'active' : '' ?>"<?= $k === $type ? ' aria-current="page"' : '' ?>><?= e($t[0]) ?></a><?php endforeach; ?>
</nav>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2><?= e($label) ?></h2>
            <div class="title-actions"><a class="btn btn-ghost btn-sm" href="/app/admin/import?type=<?= $type ?>&amp;template=xlsx"><?= icon('files') ?> Template Excel</a>
            <a class="btn btn-ghost btn-sm" href="/app/admin/import?type=<?= $type ?>&amp;template=csv">CSV</a></div></div>
        <p class="small"><?= e($help) ?></p>
        <p class="form-section">Kolom</p>
        <ul class="chips"><?php foreach ($req as $c): ?><li><b class="mono"><?= e($c) ?></b> wajib</li><?php endforeach; ?><?php foreach ($opt as $c): ?><li class="mono"><?= e($c) ?></li><?php endforeach; ?></ul>
        <?php if ($type === 'stock'): ?><p class="hint" style="margin-top:10px">Kode lokasi: <?= e(implode(', ', array_map(fn ($b) => $b['code'], $user['branches']))) ?>. Impor produk terlebih dahulu.</p><?php endif; ?>
        <?php if ($canManage): ?>
        <form method="post" action="/app/admin/import" enctype="multipart/form-data" class="stack-form" style="margin-top:16px">
            <?= csrf_field() ?><input type="hidden" name="type" value="<?= $type ?>"><input type="hidden" name="action" value="preview">
            <label class="field"><span>File Excel (.xlsx) atau CSV, maks. 5 MB / <?= Num::format(Import::MAX_ROWS) ?> baris</span>
                <input type="file" name="file" accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required></label>
            <button class="btn btn-primary" type="submit"><?= icon('search') ?> Periksa file</button>
        </form>
        <?php endif; ?>
    </section>

    <section class="panel">
        <?php if ($result): ?>
        <div class="panel-head"><h2>Pratinjau · <?= e($filename) ?></h2></div>
        <div class="info-grid">
            <div><small>Baris data</small><b><?= Num::format($result['rows']) ?></b></div>
            <div><small><?= $type === 'stock' ? 'Roll/stok masuk' : 'Akan dibuat' ?></small><b><?= Num::format($result['created']) ?></b></div>
            <div><small>Akan diperbarui</small><b><?= Num::format($result['updated']) ?></b></div>
            <div><small>Kesalahan</small><b class="<?= $result['errors'] ? 'neg' : 'pos' ?>"><?= count($result['errors']) ?></b></div>
        </div>
        <?php if ($result['notes']): ?><ul class="small"><?php foreach (array_slice($result['notes'], 0, 12) as $n): ?><li><?= e($n) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($result['errors']): ?>
        <div class="notice error"><?= icon('alert') ?><span>Perbaiki baris berikut di file lalu periksa ulang. Belum ada data yang disimpan.</span></div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Baris</th><th>Masalah</th></tr></thead>
            <tbody><?php foreach ($result['errors'] as $er): ?><tr><td class="mono small nowrap"><?= e($er['row']) ?></td><td class="small"><?= e($er['message']) ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <?php elseif ($canManage): ?>
        <div class="notice success"><?= icon('check') ?><span>Semua baris valid. Tekan Impor untuk menyimpan.</span></div>
        <form method="post" action="/app/admin/import" data-confirm="Impor <?= Num::format($result['rows']) ?> baris <?= e(mb_strtolower($label)) ?>?">
            <?= csrf_field() ?><input type="hidden" name="type" value="<?= $type ?>"><input type="hidden" name="action" value="import"><input type="hidden" name="token" value="<?= e($token) ?>">
            <button class="btn btn-primary" type="submit"><?= icon('check') ?> Impor sekarang</button>
        </form>
        <?php endif; ?>
        <?php else: ?>
        <div class="panel-head"><h2>Riwayat impor</h2></div>
        <?php if (!$history): ?><p class="muted">Belum ada impor. Urutan yang disarankan: supplier → produk & varian → stok awal → pelanggan.</p><?php else: ?>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Waktu</th><th>Jenis</th><th>File</th><th class="num">Baris</th><th class="num">Baru / diperbarui</th></tr></thead>
            <tbody><?php foreach ($history as $h): $s = json_decode((string) $h['summary'], true) ?: []; ?>
            <tr><td class="small nowrap"><?= e(format_datetime($h['created_at'])) ?><small class="block muted"><?= e($h['user_name']) ?></small></td>
                <td class="small"><?= e(Import::TYPES[$h['type']][0] ?? $h['type']) ?></td><td class="small"><?= e($h['filename']) ?></td>
                <td class="num"><?= Num::format($h['row_count']) ?></td><td class="num"><?= (int) ($s['created'] ?? 0) ?> / <?= (int) ($s['updated'] ?? 0) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
