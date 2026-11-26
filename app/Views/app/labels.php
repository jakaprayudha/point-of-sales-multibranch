<?php /** @var array $labels @var string $size @var bool $showPrice */ ?>
<div class="bar"><span><?= count($labels) ?> label · <?= e($size === 'a4' ? 'A4' : str_replace('x', ' × ', $size) . ' mm') ?></span><button type="button" onclick="window.print()">Cetak</button></div>
<div class="sheet size-<?= e($size) ?>">
    <?php foreach ($labels as $l): ?>
    <div class="label">
        <div class="t"><?= e($l['title']) ?></div>
        <div class="s"><?= e($l['sub']) ?></div>
        <?= Barcode::svg($l['code'], 40) ?>
        <div class="code"><?= e($l['code']) ?></div>
        <?php if ($showPrice && $l['price']): ?><div class="p"><?= e($l['price']) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
