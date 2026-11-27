<?php /** @var array $user @var array $d @var array $cfg @var bool $edit @var string $text */
$t = $d['total'];
$g = fn (?float $x) => $x === null ? '—' : '<span class="' . ($x < 0 ? 'neg' : 'pos') . '">' . ($x >= 0 ? '+' : '') . e(str_replace('.', ',', (string) $x)) . '%</span>'; ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('chart') ?></span>
    <div>
        <p class="eyebrow"><a href="/app/reports/branches">← Branch Performance</a></p>
        <h1>Ringkasan Harian</h1>
        <p class="muted">Ringkasan yang dikirim setiap pagi ke pemilik lewat email/WhatsApp: penjualan, laba, biaya, kas, dan cabang yang belum tutup.</p>
    </div>
    <form method="get" action="/app/reports/digest" class="title-actions"><label class="sr-only" for="dg-date">Tanggal</label><input id="dg-date" type="date" name="date" value="<?= e($d['date']) ?>" max="<?= e(today()) ?>" data-autosubmit class="input-sm"></form>
</div>
<section class="stats" aria-label="Ringkasan">
    <div class="stat"><span class="ico-tile"><?= icon('chart') ?></span><div><small>Penjualan bersih</small><strong><?= rp($t['net']) ?></strong><em><?= (int) $t['trx'] ?> trx · <?= $g($d['growth']) ?> vs minggu lalu</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('percent') ?></span><div><small>Laba kotor</small><strong><?= rp($t['gross']) ?></strong><em>setelah retur & HPP</em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('cash') ?></span><div><small>Laba operasional</small><strong class="<?= (float) $t['profit'] < 0 ? 'neg' : '' ?>"><?= rp($t['profit']) ?></strong><em>biaya <?= rp($t['expenses']) ?></em></div></div>
    <div class="stat"><span class="ico-tile"><?= icon('alert') ?></span><div><small>Perlu perhatian</small><strong><?= count($d['not_closed']) ?> belum tutup</strong><em>piutang lewat <?= rp($d['overdue']) ?> · stok menipis <?= $d['low'] ?> · persetujuan <?= $d['approvals'] ?></em></div></div>
</section>
<div class="split-layout">
    <section class="panel">
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Cabang</th><th class="num">Trx</th><th class="num">Penjualan</th><th class="num">vs minggu lalu</th><th class="num">Laba kotor</th><th class="num">Biaya</th><th class="num">Selisih kas</th><th>Tutup</th></tr></thead>
            <tbody><?php foreach ($d['rows'] as $r): ?><tr><td><b><?= e($r['name']) ?></b><small class="block mono muted"><?= e($r['code']) ?></small></td><td class="num"><?= (int) $r['trx'] ?></td>
                <td class="num"><?= rp($r['net']) ?></td><td class="num"><?= $g($r['growth']) ?></td><td class="num"><?= rp($r['gross']) ?></td><td class="num"><?= rp($r['expenses']) ?></td>
                <td class="num <?= (float) $r['cash_diff'] < 0 ? 'neg' : '' ?>"><?= rp($r['cash_diff']) ?></td>
                <td><?= (int) $r['closed'] ? '<span class="badge ok">Terkirim</span>' : ((int) $r['trx'] ? '<span class="badge warn">Belum</span>' : '<span class="muted small">—</span>') ?></td></tr><?php endforeach; ?></tbody>
        </table></div>
        <p class="form-section">Pratinjau pesan</p>
        <pre class="code-block" tabindex="0"><code><?= e($text) ?></code></pre>
    </section>
    <?php if ($edit): ?>
    <section class="panel">
        <div class="panel-head"><h2>Kirim setiap pagi</h2></div>
        <form method="post" action="/app/reports/digest" class="stack-form">
            <?= csrf_field() ?>
            <label class="check"><input type="checkbox" name="digest_enabled" value="1"<?= $cfg['digest_enabled'] === '1' ? ' checked' : '' ?>> <span>Aktifkan ringkasan harian (dikirim cron pagi untuk hari sebelumnya)</span></label>
            <?= form_field('digest_emails', 'Email penerima (pisahkan koma)', 'text', $cfg['digest_emails'], null, ['maxlength' => 500, 'placeholder' => 'pemilik@contoh.com']) ?>
            <?= form_field('digest_whatsapp', 'WhatsApp penerima (pisahkan koma)', 'text', $cfg['digest_whatsapp'], null, ['maxlength' => 200, 'placeholder' => '0812…'], Messaging::enabled() ? '' : 'Gateway WhatsApp belum diatur; hanya email yang dikirim.') ?>
            <label class="check"><input type="checkbox" name="send_now" value="1"> <span>Kirim ringkasan kemarin sekarang</span></label>
            <button class="btn btn-primary" type="submit">Simpan</button>
        </form>
    </section>
    <?php endif; ?>
</div>
