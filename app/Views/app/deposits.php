<?php
/** @var array $user @var array $f @var string $status @var array $rows @var array $balances @var bool $canManage */
$isHo = $user['scope'] === 'company';
$pending = array_filter($rows, fn ($r) => $r['status'] === 'pending');
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Setoran Bank</h1>
        <p class="muted">Kas hasil penjualan yang disetor cabang ke rekening perusahaan. Cabang mencatat setoran beserta nomor slip; kantor pusat memverifikasi dengan mutasi rekening.</p>
    </div>
    <?php if ($isHo && Auth::can('finance.bank.view')): ?><div class="title-actions"><a class="btn btn-ghost btn-sm" href="/app/finance/bank"><?= icon('swap') ?> Rekonsiliasi bank</a></div><?php endif; ?>
</div>

<section class="stats" aria-label="Kas belum disetor">
    <?php foreach (array_slice($balances, 0, 4) as $b): ?>
    <div class="stat"><span class="ico-tile store"><?= icon('cash') ?></span><div><small>Belum disetor · <?= e($b['code']) ?></small><strong class="<?= (float) $b['amount'] < 0 ? 'neg' : '' ?>"><?= rp($b['amount']) ?></strong><em><?= e($b['name']) ?></em></div></div>
    <?php endforeach; ?>
</section>

<div class="split-layout">
    <section class="panel">
        <form method="get" action="/app/finance/deposits" class="filters">
            <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
                <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label><span>Status</span><select name="status"><option value="">Semua</option><?php foreach (Deposits::STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
            <span class="filters-count"><?= count($pending) ?> menunggu verifikasi</span>
        </form>
        <?php if (!$rows): ?><div class="empty compact"><span class="empty-ico"><?= icon('swap') ?></span><h3>Belum ada setoran</h3></div><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Tanggal</th><th>No.</th><th>Rekening / slip</th><th class="num">Nominal</th><th>Status</th><th></th></tr></thead>
            <tbody><?php foreach ($rows as $d): ?>
            <tr class="<?= $d['status'] === 'void' ? 'muted' : '' ?>">
                <td class="small nowrap"><?= e(format_date($d['deposit_date'])) ?></td>
                <td class="mono small"><?= e($d['deposit_no']) ?><small class="block"><?= e($d['branch_code']) ?> · <?= e($d['user_name']) ?></small></td>
                <td class="small"><?= e($d['bank_account']) ?><?= $d['reference'] ? '<small class="block muted">slip ' . e($d['reference']) . '</small>' : '' ?><?= $d['note'] ? '<small class="block muted">' . e($d['note']) . '</small>' : '' ?></td>
                <td class="num"><?= $d['status'] === 'void' ? '<s>' . rp($d['amount']) . '</s>' : rp($d['amount']) ?></td>
                <td><span class="badge <?= ['pending' => 'warn', 'verified' => 'ok', 'void' => 'off'][$d['status']] ?>"><?= e(Deposits::STATUS[$d['status']]) ?></span>
                    <?php if ($d['verifier']): ?><small class="block muted"><?= e($d['verifier']) ?><?= $d['verify_note'] ? ' · ' . e($d['verify_note']) : '' ?></small><?php endif; ?></td>
                <td><?php if ($d['status'] === 'pending' && $canManage): ?>
                    <form method="post" action="/app/finance/deposits" class="inline-form">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <input name="verify_note" placeholder="<?= $isHo ? 'Ref. mutasi / alasan' : 'Alasan batal' ?>" aria-label="Catatan" maxlength="255" class="input-sm">
                        <?php if ($isHo): ?><button class="btn btn-ghost btn-sm" name="action" value="verify" type="submit">Verifikasi</button><?php endif; ?>
                        <button class="btn btn-ghost btn-sm danger" name="action" value="void" type="submit" data-confirm="Batalkan setoran <?= e($d['deposit_no']) ?>?">Batal</button>
                    </form>
                <?php endif; ?></td>
            </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php if ($canManage && $user['branch'] && Company::kind($user['branch']['type']) === 'store'): ?>
    <section class="panel">
        <div class="panel-head"><h2>Catat setoran</h2></div>
        <form method="post" action="/app/finance/deposits" class="stack-form" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <?= form_field('amount', 'Nominal (Rp)', 'text', '', null, ['required' => true, 'inputmode' => 'numeric', 'maxlength' => 13]) ?>
            <?= form_field('bank_account', 'Rekening tujuan', 'text', '', null, ['required' => true, 'maxlength' => 80, 'placeholder' => 'BCA 1234567890 a.n. PT ...']) ?>
            <?= form_field('reference', 'Nomor slip / referensi', 'text', '', null, ['maxlength' => 60]) ?>
            <?= form_field('deposit_date', 'Tanggal setor', 'date', today(), null, ['required' => true, 'max' => today()]) ?>
            <?= form_field('note', 'Catatan', 'text', '', null, ['maxlength' => 255]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Simpan setoran</button>
        </form>
    </section>
    <?php endif; ?>
</div>
