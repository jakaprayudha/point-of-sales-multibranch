<?php /** @var array $user @var array $sessions @var bool $canIp @var string $allow @var string $myIp @var string $waPhone */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('shield') ?></span>
    <div>
        <p class="eyebrow">Akun</p>
        <h1>Perangkat &amp; Sesi</h1>
        <p class="muted">Perangkat yang sedang login dengan akun Anda. Akhiri sesi yang tidak Anda kenali, lalu ganti password.</p>
    </div>
</div>
<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Sesi aktif</h2>
            <?php if (count($sessions) > 1): ?><form method="post" action="/app/account/sessions" data-confirm="Keluarkan semua perangkat lain?"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_all"><button class="btn btn-ghost btn-sm danger" type="submit">Keluarkan semua perangkat lain</button></form><?php endif; ?></div>
        <ul class="doc-list">
            <?php foreach ($sessions as $s): ?>
            <li><span><b><?= e($s['device']) ?></b><?= $s['current'] ? ' <span class="badge ok">Perangkat ini</span>' : '' ?><small>IP <?= e($s['ip_masked']) ?> · login <?= e(format_datetime($s['created_at'])) ?> · aktif <?= e(format_datetime($s['last_seen_at'])) ?></small></span>
                <?php if (!$s['current']): ?><form method="post" action="/app/account/sessions"><?= csrf_field() ?><input type="hidden" name="action" value="revoke"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><button class="btn btn-ghost btn-sm" type="submit">Keluarkan</button></form><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>WhatsApp saya</h2></div>
        <form method="post" action="/app/account/sessions" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="wa_phone">
            <?= form_field('wa_phone', 'Nomor WhatsApp (untuk tautan persetujuan)', 'tel', $waPhone, null, ['maxlength' => 20, 'placeholder' => '0812…']) ?>
            <button class="btn btn-ghost btn-sm" type="submit">Simpan</button>
        </form>
    </section>
    <?php if ($canIp): ?>
    <section class="panel">
        <div class="panel-head"><h2>Batasi IP kantor pusat</h2></div>
        <form method="post" action="/app/account/sessions" class="stack-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="ip">
            <div class="field"><label for="f_ipl">IP atau rentang (CIDR) yang diizinkan</label>
                <textarea id="f_ipl" name="security_ip_allowlist" rows="4" class="mono" placeholder="203.0.113.10&#10;198.51.100.0/24"><?= e($allow) ?></textarea></div>
            <p class="hint">Berlaku untuk pengguna kantor pusat (HO Admin, Auditor, dan peran cakupan perusahaan). Pengguna cabang tidak dibatasi. Kosongkan untuk mematikan. IP Anda sekarang: <b class="mono"><?= e($myIp) ?></b>.</p>
            <button class="btn btn-primary" type="submit">Simpan</button>
        </form>
    </section>
    <?php endif; ?>
</div>
