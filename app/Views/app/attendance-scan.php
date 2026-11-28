<?php /** @var ?array $result @var ?string $error @var int $b @var string $c @var ?string $branchName */ ?>
<section class="panel attendance-scan">
    <h1>Absensi<?= $branchName ? ' · ' . e($branchName) : '' ?></h1>
    <?php if ($result): ?>
    <div class="notice success"><?= icon('check') ?><span><?= $result['action'] === 'in' ? 'Absen masuk' : 'Absen pulang' ?> tercatat pukul <?= e(date('H.i', strtotime($result['at']))) ?><?= $result['action'] === 'in' && $result['late'] ? ' (terlambat ' . (int) $result['late'] . ' menit)' : '' ?>.</span></div>
    <a class="btn btn-ghost" href="/app/attendance">Lihat absensi saya</a>
    <?php elseif ($error): ?>
    <div class="notice error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php else: ?>
    <p class="muted">Konfirmasi absen sebagai <b translate="no"><?= e($user['name']) ?></b>.</p>
    <form method="post" action="/app/attendance/scan?b=<?= (int) $b ?>&amp;c=<?= e($c) ?>"><?= csrf_field() ?><button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Absen sekarang</button></form>
    <?php endif; ?>
</section>
