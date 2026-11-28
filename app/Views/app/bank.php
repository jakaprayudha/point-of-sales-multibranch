<?php
/** @var array $user @var bool $canManage @var array $f @var string $status @var string $account @var array $lines @var array $summary @var array $candidates @var array $accounts @var float $mdr */
$by = $summary['by'];
$n = fn (string $s) => (int) ($by[$s]['n'] ?? 0);
$keep = array_filter(['range' => $f['range'], 'from' => $f['range'] ? null : $f['from'], 'to' => $f['range'] ? null : $f['to'], 'account' => $account ?: null]);
$money = fn ($v) => ((float) $v < 0 ? '− ' : '') . rp(abs((float) $v));
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('swap') ?></span>
    <div>
        <p class="eyebrow">Finance</p>
        <h1>Rekonsiliasi Bank</h1>
        <p class="muted">Impor mutasi rekening (CSV dari internet banking), lalu cocokkan dengan transfer di kasir, setoran kas, setelmen QRIS/kartu, penerimaan piutang, pembayaran supplier, dan biaya. Setoran kas yang cocok otomatis terverifikasi.</p>
    </div>
</div>

<section class="stats" aria-label="Ringkasan rekonsiliasi">
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Mutasi belum cocok</small><strong><?= $n('unmatched') ?></strong><em><?= rp($by['unmatched']['amt'] ?? 0) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('check') ?></span><div><small>Cocok</small><strong><?= $n('matched') ?></strong><em>MDR <?= rp($by['matched']['fee'] ?? 0) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('files') ?></span><div><small>Ditandai</small><strong><?= $n('ignored') ?></strong><em>biaya admin, bunga, lainnya</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('clock') ?></span><div><small>Di sistem, belum di bank</small><strong><?= count($summary['missing']) ?></strong><em><?= rp(array_sum(array_map(fn ($d) => abs($d['amount']), $summary['missing']))) ?></em></div></div>
</section>

<?php if ($canManage): ?>
<section class="panel">
    <div class="panel-head"><h2>Impor mutasi</h2></div>
    <form method="post" action="/app/finance/bank" enctype="multipart/form-data" class="filters">
        <?= csrf_field() ?><input type="hidden" name="action" value="import">
        <label><span>Rekening</span><input name="account" list="bank-accounts" maxlength="60" required placeholder="Contoh: BCA 1234567890" value="<?= e($account ?: ($accounts[0] ?? '')) ?>"></label>
        <datalist id="bank-accounts"><?php foreach ($accounts as $a): ?><option value="<?= e($a) ?>"><?php endforeach; ?></datalist>
        <label><span>File CSV</span><input type="file" name="file" accept=".csv,.txt,text/csv" required></label>
        <label><span>Tahun (bila tanggal tanpa tahun)</span><input name="year" inputmode="numeric" maxlength="4" value="<?= e(date('Y', clock())) ?>"></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('download') ?> Impor &amp; cocokkan</button>
    </form>
    <p class="muted small">Format: CSV BCA (Jumlah + CR/DB), Mandiri/BNI (Debit, Kredit), BRI (MUTASI_DEBET/MUTASI_KREDIT), atau CSV apa pun dengan kolom tanggal, keterangan, dan jumlah/debit/kredit. Baris yang sudah pernah diimpor dilewati.</p>
    <div class="row-between">
        <form method="post" action="/app/finance/bank?<?= e(http_build_query($keep + ['status' => $status])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="auto">
            <button class="btn btn-ghost btn-sm" type="submit"><?= icon('check') ?> Cocokkan otomatis</button></form>
        <form method="post" action="/app/finance/bank" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="mdr">
            <label class="small">Toleransi MDR setelmen <input name="bank_mdr_pct" class="input-sm" size="4" value="<?= e(rtrim(rtrim(number_format($mdr, 2, ',', ''), '0'), ',')) ?>">%</label>
            <button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form>
    </div>
</section>
<?php endif; ?>

<section class="panel">
    <form method="get" action="/app/finance/bank" class="filters">
        <label><span>Periode</span><select name="range" data-range-select><option value="">Pilih tanggal…</option>
            <?php foreach (Reports::RANGES as $k => $label): ?><option value="<?= $k ?>"<?= $f['range'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <label><span>Dari</span><input type="date" name="from" value="<?= e($f['from']) ?>" data-range-date></label>
        <label><span>Sampai</span><input type="date" name="to" value="<?= e($f['to']) ?>" data-range-date></label>
        <label><span>Status</span><select name="status"><option value="all"<?= $status === 'all' ? ' selected' : '' ?>>Semua</option>
            <?php foreach (BankRecon::STATUS as $k => $label): ?><option value="<?= $k ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <?php if (count($accounts) > 1): ?><label><span>Rekening</span><select name="account"><option value="">Semua</option><?php foreach ($accounts as $a): ?><option<?= $account === $a ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></label><?php endif; ?>
        <button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?> Terapkan</button>
        <span class="filters-count"><?= count($lines) ?> mutasi</span>
    </form>
    <?php if (!$lines): ?>
    <div class="empty compact"><span class="empty-ico"><?= icon('swap') ?></span><h3>Tidak ada mutasi</h3><p class="muted">Impor CSV mutasi rekening untuk mulai mencocokkan.</p></div>
    <?php else: ?>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="num">Jumlah</th><th>Status</th><th>Dokumen / tindakan</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
        <tr>
            <td class="nowrap"><?= e(format_date($l['txn_date'])) ?><small class="muted block" translate="no"><?= e($l['account']) ?></small></td>
            <td translate="no"><?= e($l['description']) ?></td>
            <td class="num <?= (float) $l['amount'] < 0 ? 'neg' : '' ?>"><?= $money($l['amount']) ?></td>
            <td><span class="badge <?= ['unmatched' => 'warn', 'matched' => 'ok', 'ignored' => 'muted'][$l['status']] ?>"><?= e(BankRecon::STATUS[$l['status']]) ?></span></td>
            <td>
                <?php if ($l['status'] === 'matched'): ?>
                <?= e(BankRecon::docLabel((int) $user['company_id'], $l['match_key'])) ?><?= (float) $l['fee'] > 0 ? ' · MDR ' . rp($l['fee']) : '' ?> <small class="muted">(<?= e((string) $l['match_note']) ?>)</small>
                <?php elseif ($l['status'] === 'ignored'): ?>
                <?= e(BankRecon::CATEGORIES[$l['category']] ?? '') ?><?= $l['match_note'] ? ' · ' . e($l['match_note']) : '' ?>
                <?php elseif ($canManage): ?>
                <?php if ($candidates[$l['id']] ?? []): ?>
                <form method="post" action="/app/finance/bank?<?= e(http_build_query($keep + ['status' => $status])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="match"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                    <select name="key" class="select-sm" aria-label="Dokumen yang cocok"><?php foreach ($candidates[$l['id']] as $c): ?><option value="<?= e($c['key']) ?>"><?= e($c['label'] . ' · ' . $c['ref'] . ' · ' . format_date($c['date']) . ' · ' . rp(abs($c['amount']))) ?></option><?php endforeach; ?></select>
                    <button class="btn btn-primary btn-sm" type="submit">Cocokkan</button></form>
                <?php else: ?><small class="muted">Tidak ada dokumen dengan jumlah ini ±7 hari.</small><?php endif; ?>
                <details class="inline-details"><summary class="link-btn">Tandai…</summary>
                    <form method="post" action="/app/finance/bank?<?= e(http_build_query($keep + ['status' => $status])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="ignore"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                        <select name="category" class="select-sm" aria-label="Jenis mutasi"><?php foreach (BankRecon::CATEGORIES as $k => $label): ?><option value="<?= $k ?>"<?= ($k === 'fee' && (float) $l['amount'] < 0) || ($k === 'interest' && (float) $l['amount'] > 0) ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
                        <input name="note" class="input-sm" maxlength="255" placeholder="Keterangan">
                        <button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form>
                </details>
                <?php endif; ?>
                <?php if ($canManage && $l['status'] !== 'unmatched'): ?>
                <form method="post" action="/app/finance/bank?<?= e(http_build_query($keep + ['status' => $status])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="unmatch"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                    <button class="link-btn" type="submit">Batalkan</button></form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php if ($summary['missing']): ?>
<section class="panel" id="belum-di-bank">
    <div class="panel-head"><h2>Di sistem, belum muncul di bank</h2><span class="pill-count"><?= count($summary['missing']) ?></span></div>
    <p class="muted small">Dokumen non-tunai <?= e(format_date($summary['first'])) ?> – <?= e(format_date($summary['last'])) ?> yang lebih dari 3 hari belum punya pasangan mutasi. Periksa apakah dana benar-benar masuk/keluar, atau rekening lain belum diimpor.</p>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Tanggal</th><th>Jenis</th><th>Dokumen</th><th>Keterangan</th><th class="num">Jumlah</th></tr></thead>
        <tbody><?php foreach (array_slice($summary['missing'], 0, 200) as $d): ?>
            <tr><td><?= e(format_date($d['date'])) ?></td><td><?= e(BankRecon::TYPES[$d['type']] ?? $d['type']) ?></td><td class="mono small" translate="no"><?= e($d['ref']) ?></td><td><?= e($d['label']) ?></td><td class="num <?= $d['amount'] < 0 ? 'neg' : '' ?>"><?= $money($d['amount']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
