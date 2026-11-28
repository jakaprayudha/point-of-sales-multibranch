<?php /** @var array $branch @var string $url */ ?>
<div class="display attendance-kiosk" id="kiosk" data-src="/app/attendance/kiosk/code">
    <header class="display-head"><b><?= e($branch['name']) ?></b><span>Absensi karyawan</span></header>
    <section class="kiosk-body">
        <div class="kiosk-qr"><div id="kiosk-qr" data-url="<?= e($url) ?>"></div><p>Pindai dengan HP (sudah login) untuk absen masuk / pulang</p><small id="kiosk-ttl"></small></div>
        <ul class="kiosk-list" id="kiosk-list"></ul>
    </section>
</div>
<script src="<?= e(asset('js/kiosk.js')) ?>" defer></script>
