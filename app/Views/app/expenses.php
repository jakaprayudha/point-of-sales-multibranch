<?php
/** @var array $user @var array $f @var array $list @var array $categories @var bool $canManage @var ?array $shift */
$canAdd = $canManage && $user['branch'];
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('cash') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Expenses<?= $user['branch'] ? ' · ' . e($user['branch']['name']) : '' ?></h1>
        <p class="muted">Biaya operasional per lokasi: listrik, sewa, gaji harian, ongkir, perlengkapan. Biaya dari laci kasir otomatis mengurangi kas seharusnya saat shift ditutup.</p>
    </div>
</div>

<div class="split-layout">
    <section class="panel">
        <form method="get" action="/app/finance/expenses" class="filters">
            <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
                <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
            <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
            <span class="filters-count">Total <?= rp($list['total']) ?></span>
        </form>
        <?php if ($list['by_category']): ?>
        <?= chart_bars(array_map(fn ($k, $v) => ['label' => $k, 'value' => $v], array_keys($list['by_category']), $list['by_category']), 'label', 'value') ?>
        <?php endif; ?>
        <?php if (!$list['rows']): ?>
        <div class="empty compact"><span class="empty-ico"><?= icon('cash') ?></span><h3>Belum ada biaya</h3><p class="muted">Tidak ada biaya pada periode ini.</p></div>
        <?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>No.</th><th>Kategori</th><th>Keterangan</th><th>Dibayar</th><th class="num">Nilai</th><th></th></tr></thead>
            <tbody><?php foreach ($list['rows'] as $e): $void = $e['voided_at'] !== null; ?>
            <tr class="<?= $void ? 'muted' : '' ?>">
                <td class="small nowrap"><?= e(format_date($e['expense_date'])) ?></td>
                <td class="mono small"><?= e($e['expense_no']) ?><small class="block"><?= e($e['branch_code']) ?></small></td>
                <td class="small"><?= e($e['category']) ?></td>
                <td class="small"><?= e($e['description']) ?><small class="block muted"><?= e($e['user_name']) ?><?= $void ? ' · dibatalkan: ' . e($e['void_reason']) : '' ?></small></td>
                <td class="small"><?= e(Expenses::METHODS[$e['method']] ?? $e['method']) ?></td>
                <td class="num"><?= $void ? '<s>' . rp($e['amount']) . '</s>' : rp($e['amount']) ?></td>
                <td><?php if (!$void && $canManage && isset($user['branches'][(int) $e['branch_id']])): ?>
                    <form method="post" action="/app/finance/expenses" class="inline-form" data-confirm="Batalkan biaya <?= e($e['expense_no']) ?>?">
                        <?= csrf_field() ?><input type="hidden" name="action" value="void"><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                        <input name="reason" placeholder="Alasan" aria-label="Alasan batal" required minlength="5"><button class="btn btn-ghost btn-sm danger" type="submit">Batal</button></form>
                <?php endif; ?></td>
            </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($canAdd || ($canManage && $user['scope'] === 'company')): ?>
    <section class="panel">
        <?php if ($canAdd): ?>
        <div class="panel-head"><h2>Catat biaya</h2></div>
        <form method="post" action="/app/finance/expenses" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <?= form_select('category_id', 'Kategori', array_column($categories, 'name', 'id'), '') ?>
            <?= form_field('amount', 'Nominal (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 13, 'data-money' => true]) ?>
            <?= form_field('description', 'Keterangan', 'text', '', null, ['required' => true, 'minlength' => 3, 'maxlength' => 255, 'placeholder' => 'Contoh: token listrik Juni']) ?>
            <?= form_select('method', 'Dibayar dari', Expenses::METHODS, $shift ? 'drawer' : 'cash') ?>
            <?php if (!$shift): ?><p class="hint">Kas laci kasir hanya bisa dipakai saat shift Anda berjalan.</p><?php endif; ?>
            <?= form_field('expense_date', 'Tanggal', 'date', today(), null, ['required' => true, 'max' => today()]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Simpan biaya</button>
        </form>
        <?php else: ?><p class="muted">Pilih lokasi di topbar untuk mencatat biaya.</p><?php endif; ?>
        <?php if ($canManage && $user['scope'] === 'company'): ?>
        <p class="form-section">Kategori & kode akun</p>
        <ul class="chips"><?php foreach ($categories as $c): ?><li><?= e($c['name']) ?><?= $c['account_code'] ? ' · ' . e($c['account_code']) : '' ?></li><?php endforeach; ?></ul>
        <form method="post" action="/app/finance/expenses" class="field-row" style="margin-top:12px">
            <?= csrf_field() ?><input type="hidden" name="action" value="category">
            <?= form_field('name', 'Nama kategori', 'text', '', null, ['maxlength' => 80, 'required' => true]) ?>
            <?= form_field('account_code', 'Kode akun', 'text', '', null, ['maxlength' => 20, 'class' => 'mono']) ?>
            <button class="btn btn-ghost btn-sm" type="submit">Simpan kategori</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>
