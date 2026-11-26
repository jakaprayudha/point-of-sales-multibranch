<?php /** @var array $module */ ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon($module['icon']) ?></span>
    <div>
        <p class="eyebrow"><?= e($module['groupLabel']) ?></p>
        <h1><?= e($module['label']) ?></h1>
        <p class="muted"><?= e($module['description']) ?></p>
    </div>
</div>

<div class="dash-cols">
    <section class="panel empty">
        <span class="empty-ico"><?= icon($module['icon']) ?></span>
        <h2>Modul sedang dikembangkan</h2>
        <p class="muted">Menu ini sudah dapat diakses sesuai hak akses Anda. Fiturnya dibangun pada <b>Fase <?= $module['phase'] ?> — <?= e(Modules::PHASES[$module['phase']]) ?></b>.</p>
        <a class="btn btn-ghost" href="/app/dashboard"><?= icon('home') ?> Kembali ke Dashboard</a>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Rencana fitur</h2><span class="tag">Fase <?= $module['phase'] ?></span></div>
        <ul class="check-list">
            <?php foreach ($module['features'] as $f): ?><li><?= icon('check') ?><span><?= e($f) ?></span></li><?php endforeach; ?>
        </ul>
        <dl class="meta-list">
            <div><dt>Tersedia di</dt><dd><?= e($module['location'] ? Modules::LOCATION_LABELS[$module['location']] : 'Kantor pusat') ?></dd></div>
            <div><dt>Permission</dt><dd><code><?= e($module['permission']) ?></code></dd></div>
            <div><dt>Alamat</dt><dd><code><?= e(Modules::href($module['group'], $module['slug'])) ?></code></dd></div>
        </dl>
    </section>
</div>
