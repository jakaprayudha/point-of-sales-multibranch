<?php /** @var array $module */ ?>
<section class="panel empty">
    <span class="empty-ico"><?= icon($module['icon']) ?></span>
    <h1 class="h2"><?= e($module['label']) ?></h1>
    <p class="muted">Halaman ini dikelola oleh Admin HO di dalam perusahaan klien. Sebagai vendor, kelola perusahaan dan Admin HO dari menu Platform.</p>
    <a class="btn btn-ghost" href="/app/platform/admins"><?= icon('users') ?> Ke Admin Head Office</a>
</section>
