<?php /** @var string $undeposited @var array $branch @var ?array $shift @var ?array $summary @var array $history @var array $errors @var array $user */ ?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('cash') ?></span>
    <div>
        <p class="eyebrow">Finance · <?= e($branch['name']) ?></p>
        <h1>Shift Kasir</h1>
        <p class="muted">Buka shift dengan saldo awal kas, lalu tutup dengan menghitung uang di laci. Selisih dicatat otomatis.</p>
    </div>
    <?php if ($shift): ?><div class="title-actions"><a class="btn btn-primary" href="/app/sales/pos"><?= icon('scan') ?> Ke POS</a></div><?php endif; ?>
</div>

<div class="split-layout">
    <section class="panel">
        <?php if ($shift): ?>
        <div class="panel-head"><h2>Shift berjalan</h2><span class="badge ok">Dibuka <?= e(format_datetime($shift['opened_at'])) ?></span></div>
        <dl class="kv">
            <div><dt>Saldo awal</dt><dd>Rp <?= Num::format($shift['opening_cash']) ?></dd></div>
            <div><dt>Transaksi</dt><dd><?= $summary['trx'] ?></dd></div>
            <div><dt>Total penjualan</dt><dd>Rp <?= Num::format($summary['sales']) ?></dd></div>
            <?php foreach (Pos::PAYMENT_METHODS as $m => $label): if (!isset($summary['by_method'][$m])) continue; ?>
            <div><dt><?= e($label) ?></dt><dd>Rp <?= Num::format($summary['by_method'][$m]) ?></dd></div>
            <?php endforeach; ?>
            <?php if ((float) $summary['dp_in']): ?><div><dt>Uang muka pesanan diterima</dt><dd>Rp <?= Num::format($summary['dp_in']) ?></dd></div><?php endif; ?>
            <?php if ((float) $summary['dp_out']): ?><div><dt>Uang muka dikembalikan</dt><dd>− Rp <?= Num::format($summary['dp_out']) ?></dd></div><?php endif; ?>
            <?php if ($summary['returns']): ?><div><dt>Refund retur (<?= $summary['returns'] ?>)</dt><dd>− Rp <?= Num::format($summary['refunds']) ?><?= (float) $summary['refunds_cash'] ? '<small>tunai Rp ' . Num::format($summary['refunds_cash']) . '</small>' : '' ?></dd></div><?php endif; ?>
            <?php if ((float) $summary['topups_cash']): ?><div><dt>Isi ulang saldo pelanggan (tunai)</dt><dd>Rp <?= Num::format($summary['topups_cash']) ?></dd></div><?php endif; ?>
            <?php if ((float) $summary['expenses']): ?><div><dt>Biaya dari laci</dt><dd>− Rp <?= Num::format($summary['expenses']) ?></dd></div><?php endif; ?>
            <?php if ($summary['voids']): ?><div><dt>Transaksi void</dt><dd><?= $summary['voids'] ?></dd></div><?php endif; ?>
            <div class="kv-strong"><dt>Kas seharusnya di laci</dt><dd>Rp <?= Num::format($summary['expected_cash']) ?></dd></div>
        </dl>
        <?php else: ?>
        <div class="panel-head"><h2>Belum ada shift berjalan</h2></div>
        <p class="muted">Buka shift untuk mulai bertransaksi di POS.</p>
        <?php endif; ?>
    </section>

    <section class="panel" id="shift-form">
        <p class="small muted">Kas cabang belum disetor ke bank: <b><?= rp($undeposited) ?></b><?php if (Auth::can('finance.deposits.view')): ?> · <a href="/app/finance/deposits">Setoran bank</a><?php endif; ?></p>
        <?php if (!Auth::can('finance.cash.manage')): ?>
        <div class="panel-head"><h2>Shift kasir</h2></div>
        <p class="muted">Anda hanya dapat melihat data kas. Buka dan tutup shift dilakukan kasir atau Admin Cabang.</p>
        <?php elseif ($shift): ?>
        <div class="panel-head"><h2>Tutup shift</h2></div>
        <form method="post" action="/app/finance/cash" novalidate data-validate data-confirm="Tutup shift sekarang? POS tidak dapat dipakai sampai shift baru dibuka.">
            <?= csrf_field() ?><input type="hidden" name="action" value="close">
            <details class="denoms" data-denoms<?= isset($_POST['denom']) ? ' open' : '' ?>>
                <summary>Hitung per pecahan</summary>
                <div class="denom-grid">
                <?php foreach (Deposits::DENOMS as $d): ?>
                    <label><span><?= Num::format((string) $d) ?></span><input name="denom[<?= $d ?>]" inputmode="numeric" maxlength="5" data-denom="<?= $d ?>" value="<?= e((string) ($_POST['denom'][$d] ?? '')) ?>" aria-label="Jumlah lembar/keping Rp <?= Num::format((string) $d) ?>"></label>
                <?php endforeach; ?>
                </div>
                <p class="small">Total pecahan: <b data-denom-total>Rp 0</b></p>
            </details>
            <?= form_field('closing_cash', 'Uang tunai yang dihitung (Rp)', 'text', '', $errors['closing_cash'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'placeholder' => (string) (int) $summary['expected_cash']], 'Hitung uang di laci, termasuk saldo awal.') ?>
            <?= form_field('note', 'Catatan (opsional)', 'text', '', null, ['maxlength' => 255]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Tutup Shift</button>
        </form>
        <?php else: ?>
        <div class="panel-head"><h2>Buka shift</h2></div>
        <form method="post" action="/app/finance/cash" novalidate data-validate>
            <?= csrf_field() ?><input type="hidden" name="action" value="open">
            <?= form_field('opening_cash', 'Saldo awal kas (Rp)', 'text', '', $errors['opening_cash'] ?? null, ['required' => true, 'inputmode' => 'numeric', 'placeholder' => '500000', 'autofocus' => true]) ?>
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Buka Shift</button>
        </form>
        <?php endif; ?>
    </section>
</div>

<section class="panel">
    <div class="panel-head"><h2>Riwayat shift</h2></div>
    <?php if (!$history): ?><p class="muted">Belum ada shift.</p><?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Kasir</th><th>Dibuka</th><th>Ditutup</th><th class="num">Saldo awal</th><th class="num">Seharusnya</th><th class="num">Dihitung</th><th class="num">Selisih</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): $d = $h['difference']; ?>
            <tr>
                <td><?= e($h['cashier_name']) ?></td>
                <td class="nowrap"><?= e(format_datetime($h['opened_at'])) ?></td>
                <td class="nowrap"><?= $h['closed_at'] ? e(format_datetime($h['closed_at'])) : '<span class="badge ok">Berjalan</span>' ?></td>
                <td class="num">Rp <?= Num::format($h['opening_cash']) ?></td>
                <td class="num"><?= $h['expected_cash'] !== null ? 'Rp ' . Num::format($h['expected_cash']) : '—' ?></td>
                <td class="num"><?= $h['closing_cash'] !== null ? 'Rp ' . Num::format($h['closing_cash']) : '—' ?></td>
                <td class="num <?= $d !== null && (float) $d !== 0.0 ? 'warn-text' : '' ?>"><?= $d !== null ? ((float) $d > 0 ? '+' : '') . 'Rp ' . Num::format($d) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
