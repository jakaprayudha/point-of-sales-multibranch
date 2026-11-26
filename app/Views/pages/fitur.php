<?php
$features = require __DIR__ . '/../../features.php';
[$eyebrow, $heading, $intro] = ['Fitur', 'Semua yang Dibutuhkan Bisnis Tekstil', 'Ringkasan modul yang direncanakan, dari kasir hingga laporan kantor pusat.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap grid cols-2">
        <?php foreach ($features as $slug => [$title, $short, $items, $ic]): ?>
        <article class="card feature-detail reveal" id="<?= e($slug) ?>">
            <span class="ico-tile"><?= icon($ic) ?></span>
            <div>
                <h2 class="h3"><?= e($title) ?></h2><p><?= e($short) ?></p>
                <ul class="check-list"><?php foreach ($items as $item): ?><li><?= icon('check') ?><?= e($item) ?></li><?php endforeach; ?></ul>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php require __DIR__ . '/../cta.php'; ?>
