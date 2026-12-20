<?php
$c = (array) config('contact', []);
[$eyebrow, $heading, $intro] = ['Kontak', 'Hubungi Tim Joinner POS', 'Ceritakan kebutuhan toko, gudang, dan cabang Anda.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap narrow">
        <div class="card contact-card">
            <?php if (!empty($c['company'])): ?><h2 class="h3"><?= e($c['company']) ?></h2><?php endif; ?>
            <?php if (!empty($c['address'])): ?><p><?= icon('pin') ?> <?= e($c['address']) ?></p><?php endif; ?>
            <?php if (!empty($c['phone'])): ?><p><?= icon('message') ?> <?= e($c['phone']) ?></p><?php endif; ?>
            <p>Cara tercepat menghubungi kami adalah lewat WhatsApp.</p>
            <div class="actions">
                <a class="btn btn-primary" href="<?= e(demo_url()) ?>" target="_blank" rel="noopener" data-track="cta_demo"><?= icon('message') ?> Minta Demo lewat WhatsApp</a>
                <?php if (!empty($c['email'])): ?><a class="btn btn-ghost" href="mailto:<?= e($c['email']) ?>" data-track="contact_email">Kirim Email</a><?php endif; ?>
            </div>
        </div>
    </div>
</section>
