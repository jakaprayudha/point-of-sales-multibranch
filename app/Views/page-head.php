<?php /** @var string $eyebrow @var string $heading @var string $intro */ ?>
<section class="page-head">
    <div class="wrap">
        <?php if (!empty($eyebrow)): ?><p class="eyebrow light"><?= e($eyebrow) ?></p><?php endif; ?>
        <h1><?= e($heading) ?></h1>
        <?php if (!empty($intro)): ?><p class="hero-lead"><?= e($intro) ?></p><?php endif; ?>
    </div>
</section>
