<?php
$c = (array) config('contact', []);
$wa = preg_replace('/\D/', '', $c['whatsapp'] ?? '');
[$eyebrow, $heading, $intro] = ['Kontak', 'Hubungi Tim Joinner POS', 'Ceritakan kebutuhan toko, gudang, dan cabang Anda.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap narrow">
        <div class="card contact-card">
            <?php if (!empty($c['company'])): ?><h2 class="h3"><?= e($c['company']) ?></h2><?php endif; ?>
            <?php if (!empty($c['address'])): ?><p><?= icon('pin') ?> <?= e($c['address']) ?></p><?php endif; ?>
            <?php if (!empty($c['phone'])): ?><p><?= icon('message') ?> <?= e($c['phone']) ?></p><?php endif; ?>
            <?php if (empty($c['email']) && $wa === ''): ?><p>Cara tercepat menghubungi kami adalah melalui form permintaan demo. Tim kami akan menindaklanjuti permintaan Anda.</p><?php endif; ?>
            <div class="actions">
                <a class="btn btn-primary" href="/demo" data-track="cta_demo">Minta Demo <?= icon('arrow') ?></a>
                <?php if (!empty($c['email'])): ?><a class="btn btn-ghost" href="mailto:<?= e($c['email']) ?>" data-track="contact_email">Kirim Email</a><?php endif; ?>
                <?php if ($wa !== ''): ?><a class="btn btn-ghost" href="https://wa.me/<?= e($wa) ?>" rel="noopener" target="_blank" data-track="contact_whatsapp">WhatsApp</a><?php endif; ?>
            </div>
        </div>
    </div>
</section>
