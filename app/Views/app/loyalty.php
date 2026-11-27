<?php
/** @var array $user @var array $cfg @var array $errors @var array $members @var array $tiers @var array $stats @var array $birthdays @var string $q @var bool $canManage @var bool $isHo */
$edit = $canManage && $isHo;
$on = $cfg['loyalty_enabled'] === '1';
$val = fn (string $k) => (string) ($_POST[$k] ?? $cfg[$k]);
?>
<div class="page-title">
    <span class="ico-tile lg store"><?= icon('percent') ?></span>
    <div>
        <p class="eyebrow">Customers</p>
        <h1>Loyalty</h1>
        <p class="muted">Pelanggan terdaftar mendapat poin dari setiap belanja, naik tingkat berdasarkan belanja 12 bulan, dan menerima voucher saat berulang tahun. Poin ditukar sebagai metode bayar "Poin" di POS.</p>
    </div>
    <span class="badge <?= $on ? 'ok' : 'off' ?>"><?= $on ? 'Program aktif' : 'Program nonaktif' ?></span>
</div>

<section class="stats" aria-label="Ringkasan poin">
    <div class="stat"><span class="ico-tile store"><?= icon('users') ?></span><div><small>Pemegang poin</small><strong><?= Num::format((string) (int) $stats['holders']) ?></strong><em>pelanggan dengan saldo</em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('percent') ?></span><div><small>Poin beredar</small><strong><?= Num::format((string) (int) $stats['outstanding']) ?></strong><em>kewajiban <?= rp($stats['liability']) ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('chart') ?></span><div><small>Poin diberikan (30 hari)</small><strong><?= Num::format((string) (int) $stats['issued']) ?></strong><em>ditukar <?= Num::format((string) (int) $stats['redeemed']) ?> · kedaluwarsa <?= Num::format((string) (int) $stats['expired']) ?></em></div></div>
    <div class="stat"><span class="ico-tile store"><?= icon('clock') ?></span><div><small>Ulang tahun bulan ini</small><strong><?= count($birthdays) ?></strong><em>voucher <?= (int) $cfg['birthday_voucher_value'] ? rp($cfg['birthday_voucher_value']) : 'nonaktif' ?></em></div></div>
</section>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Anggota</h2>
            <form method="get" action="/app/customers/loyalty" class="title-actions"><label class="sr-only" for="lq">Cari</label><input id="lq" name="q" value="<?= e($q) ?>" placeholder="Nama, kode, telepon" class="input-sm"><button class="btn btn-ghost btn-sm" type="submit"><?= icon('search') ?></button></form></div>
        <?php if (!$members): ?><p class="muted">Belum ada pelanggan.</p><?php else: ?>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Pelanggan</th><th>Tingkat</th><th class="num">Belanja 12 bln</th><th class="num">Poin</th></tr></thead>
            <tbody><?php foreach ($members as $m): ?>
            <tr><td><a href="/app/customers/list/<?= (int) $m['id'] ?>#poin"><b><?= e($m['name']) ?></b></a><small class="block muted mono"><?= e($m['code']) ?><?= $m['birth_date'] ? ' · ' . e(format_date($m['birth_date'])) : '' ?></small></td>
                <td><span class="badge info"><?= e($m['tier']) ?></span></td><td class="num"><?= rp($m['spend']) ?></td><td class="num"><b><?= Num::format((string) $m['points_balance']) ?></b></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Aturan</h2></div>
        <?php if ($edit): ?>
        <form method="post" action="/app/customers/loyalty" class="stack-form" novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="settings">
            <label class="check"><input type="checkbox" name="loyalty_enabled" value="1"<?= $val('loyalty_enabled') === '1' ? ' checked' : '' ?>> <span>Aktifkan program poin dan voucher ulang tahun</span></label>
            <div class="field-row">
                <?= form_field('loyalty_earn_per', 'Belanja per 1 poin (Rp)', 'text', $val('loyalty_earn_per'), $errors['loyalty_earn_per'] ?? null, ['inputmode' => 'numeric']) ?>
                <?= form_field('loyalty_point_value', 'Nilai 1 poin (Rp)', 'text', $val('loyalty_point_value'), $errors['loyalty_point_value'] ?? null, ['inputmode' => 'numeric']) ?>
            </div>
            <div class="field-row">
                <?= form_field('loyalty_min_redeem', 'Minimal tukar (poin)', 'text', $val('loyalty_min_redeem'), $errors['loyalty_min_redeem'] ?? null, ['inputmode' => 'numeric']) ?>
                <?= form_field('loyalty_expiry_months', 'Berlaku (bulan, 0 = selamanya)', 'text', $val('loyalty_expiry_months'), $errors['loyalty_expiry_months'] ?? null, ['inputmode' => 'numeric']) ?>
            </div>
            <p class="form-section">Voucher ulang tahun</p>
            <div class="field-row">
                <?= form_field('birthday_voucher_value', 'Nilai (Rp, 0 = nonaktif)', 'text', $val('birthday_voucher_value'), $errors['birthday_voucher_value'] ?? null, ['inputmode' => 'numeric']) ?>
                <?= form_field('birthday_voucher_days', 'Berlaku (hari)', 'text', $val('birthday_voucher_days'), $errors['birthday_voucher_days'] ?? null, ['inputmode' => 'numeric']) ?>
            </div>
            <?= form_field('birthday_min_purchase', 'Minimal belanja (Rp)', 'text', $val('birthday_min_purchase'), $errors['birthday_min_purchase'] ?? null, ['inputmode' => 'numeric']) ?>
            <p class="hint">Contoh: belanja Rp <?= Num::format($cfg['loyalty_earn_per']) ?> = 1 poin; 1 poin = Rp <?= Num::format($cfg['loyalty_point_value']) ?> (<?= rtrim(rtrim(number_format(100 * (int) $cfg['loyalty_point_value'] / max(1, (int) $cfg['loyalty_earn_per']), 2, ',', '.'), '0'), ',') ?>% dari belanja kembali ke pelanggan). Voucher dibuat otomatis oleh cron harian dan dikirim ke email pelanggan bila ada.</p>
            <button class="btn btn-primary" type="submit"><?= icon('check') ?> Simpan aturan</button>
        </form>
        <?php else: ?>
        <dl class="kv">
            <div><dt>Belanja per 1 poin</dt><dd><?= rp($cfg['loyalty_earn_per']) ?></dd></div>
            <div><dt>Nilai 1 poin</dt><dd><?= rp($cfg['loyalty_point_value']) ?></dd></div>
            <div><dt>Minimal tukar</dt><dd><?= (int) $cfg['loyalty_min_redeem'] ?> poin</dd></div>
            <div><dt>Masa berlaku</dt><dd><?= (int) $cfg['loyalty_expiry_months'] ? (int) $cfg['loyalty_expiry_months'] . ' bulan' : 'selamanya' ?></dd></div>
            <div><dt>Voucher ulang tahun</dt><dd><?= (int) $cfg['birthday_voucher_value'] ? rp($cfg['birthday_voucher_value']) . ' · ' . (int) $cfg['birthday_voucher_days'] . ' hari' : 'nonaktif' ?></dd></div>
        </dl>
        <?php endif; ?>

        <p class="form-section" id="tingkatan">Tingkatan member</p>
        <?php if (!$tiers): ?><p class="small muted">Belum ada tingkatan: semua pelanggan "Member" dengan poin ×1.</p><?php else: ?>
        <ul class="doc-list"><?php foreach ($tiers as $t): ?>
            <li><span><b><?= e($t['name']) ?></b><small>belanja 12 bulan ≥ <?= rp($t['min_spend']) ?> · poin ×<?= e(rtrim(rtrim((string) $t['multiplier'], '0'), '.')) ?></small></span>
            <?php if ($edit): ?><form method="post" action="/app/customers/loyalty" data-confirm="Hapus tingkatan <?= e($t['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="tier_delete"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><button class="btn btn-ghost btn-sm danger" type="submit">Hapus</button></form><?php endif; ?></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($edit): ?>
        <form method="post" action="/app/customers/loyalty" class="field-row" style="margin-top:10px">
            <?= csrf_field() ?><input type="hidden" name="action" value="tier">
            <?= form_field('name', 'Nama', 'text', '', null, ['maxlength' => 40, 'required' => true, 'placeholder' => 'Gold']) ?>
            <?= form_field('min_spend', 'Belanja min. (Rp)', 'text', '', null, ['inputmode' => 'numeric', 'required' => true]) ?>
            <?= form_field('multiplier', 'Pengali poin', 'text', '1,5', null, ['inputmode' => 'decimal', 'required' => true]) ?>
            <button class="btn btn-ghost btn-sm" type="submit">Simpan tingkatan</button>
        </form>
        <?php endif; ?>

        <?php if ($birthdays): ?>
        <p class="form-section">Ulang tahun bulan ini</p>
        <ul class="chips"><?php foreach ($birthdays as $b): ?><li><a href="/app/customers/list/<?= (int) $b['id'] ?>"><?= e($b['name']) ?></a> · <?= e(date('j', strtotime($b['birth_date']))) ?></li><?php endforeach; ?></ul>
        <?php if ($edit && $on): ?><form method="post" action="/app/customers/loyalty" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="birthdays"><button class="btn btn-ghost btn-sm" type="submit">Buat voucher ulang tahun hari ini</button></form><?php endif; ?>
        <?php endif; ?>
    </section>
</div>
