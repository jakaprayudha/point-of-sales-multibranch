<?php /** @var array $user @var bool $canManage @var string $tab @var string $monday @var string $period @var ?array $me @var array $board @var array $staff @var array $week @var array $recap */
$isHo = $user['scope'] === 'company'; $days = array_map(fn ($i) => date('Y-m-d', strtotime("$monday +$i days")), range(0, 6));
$hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']; ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('clock') ?></span>
    <div><p class="eyebrow">Overview</p><h1>Absensi &amp; Jadwal</h1>
        <p class="muted">Absen dengan memindai QR di layar kios lokasi memakai HP yang sudah login. Pindaian pertama = masuk, berikutnya = pulang.</p></div>
    <?php if ($canManage && $user['branch']): ?><div class="title-actions"><a class="btn btn-primary" href="/app/attendance/kiosk" target="_blank" rel="noopener"><?= icon('scan') ?> Buka kios QR</a></div><?php endif; ?>
</div>
<section class="panel">
    <div class="panel-head"><h2>Absensi saya hari ini</h2></div>
    <?php if (!$me): ?><p class="muted">Belum absen. Pindai QR di kios lokasi Anda.</p>
    <?php else: ?><p>Masuk <b><?= e(date('H.i', strtotime($me['clock_in']))) ?></b> di <?= e($me['branch_name']) ?><?= (int) $me['late_minutes'] ? ' · <span class="warn-text">terlambat ' . (int) $me['late_minutes'] . ' menit</span>' : '' ?>
        <?= $me['clock_out'] ? ' · pulang <b>' . e(date('H.i', strtotime($me['clock_out']))) . '</b>' : ' · belum absen pulang' ?></p><?php endif; ?>
</section>
<?php if ($canManage && $user['branch']): ?>
<nav class="tabs" aria-label="Absensi">
    <?php foreach (['today' => 'Hari ini', 'schedule' => 'Jadwal', 'recap' => 'Rekap & upah'] as $k => $l): ?><a href="/app/attendance?tab=<?= $k ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a><?php endforeach; ?>
</nav>
<?php if ($tab === 'today'): ?>
<section class="panel">
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Karyawan</th><th>Jadwal</th><th>Masuk</th><th>Pulang</th><th>Keterangan</th></tr></thead>
        <tbody><?php foreach ($board as $r): $a = $r['att']; ?>
        <tr><td translate="no"><?= e($r['name']) ?><small class="block muted"><?= e((string) $r['roles']) ?></small></td>
            <td><?= $r['schedule'] ? e(substr($r['schedule']['start_time'], 0, 5) . '–' . substr($r['schedule']['end_time'], 0, 5)) : '<span class="muted">libur</span>' ?></td>
            <td><?= $a ? e(date('H.i', strtotime($a['clock_in']))) . ((int) $a['late_minutes'] ? ' <span class="badge warn">+' . (int) $a['late_minutes'] . ' mnt</span>' : '') : ($r['schedule'] ? '<span class="badge off">Belum</span>' : '—') ?></td>
            <td><?= $a && $a['clock_out'] ? e(date('H.i', strtotime($a['clock_out']))) : '—' ?></td>
            <td class="small muted"><?= $a && $a['in_method'] === 'manual' ? 'Koreksi: ' . e((string) $a['note']) : '' ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <details><summary class="link-btn">Koreksi absensi (lupa absen)</summary>
    <form method="post" action="/app/attendance" class="filters"><?= csrf_field() ?><input type="hidden" name="action" value="manual">
        <label><span>Karyawan</span><select name="user_id"><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></label>
        <label><span>Tanggal</span><input type="date" name="date" value="<?= e(today()) ?>" max="<?= e(today()) ?>"></label>
        <label><span>Masuk</span><input type="time" name="in" required></label>
        <label><span>Pulang</span><input type="time" name="out"></label>
        <label class="grow"><span>Alasan</span><input name="note" maxlength="255" required></label>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form>
    </details>
</section>
<?php elseif ($tab === 'schedule'): ?>
<section class="panel">
    <div class="panel-head"><h2>Jadwal minggu <?= e(format_date($monday)) ?></h2>
        <div class="btn-row"><a class="btn btn-ghost btn-sm" href="/app/attendance?tab=schedule&amp;week=<?= e(date('Y-m-d', strtotime("$monday -7 days"))) ?>">← Minggu lalu</a><a class="btn btn-ghost btn-sm" href="/app/attendance?tab=schedule&amp;week=<?= e(date('Y-m-d', strtotime("$monday +7 days"))) ?>">Minggu depan →</a></div></div>
    <form method="post" action="/app/attendance?tab=schedule&amp;week=<?= e($monday) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="schedule">
        <div class="table-wrap"><table class="table compact schedule-grid">
            <thead><tr><th>Karyawan</th><?php foreach ($days as $d): ?><th><?= e($hari[(int) date('w', strtotime($d))] . ' ' . date('j/n', strtotime($d))) ?></th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($staff as $s): ?><tr><td translate="no"><?= e($s['name']) ?></td>
                <?php foreach ($days as $d): ?><td><input name="sch[<?= (int) $s['id'] ?>][<?= e($d) ?>]" class="input-sm" size="11" maxlength="11" placeholder="libur" value="<?= e($week[(int) $s['id']][$d] ?? '') ?>" aria-label="<?= e($s['name'] . ' ' . $d) ?>"></td><?php endforeach; ?></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <p class="muted small">Tulis jam kerja seperti <span class="mono">08:00-16:00</span>; kosongkan untuk libur.</p>
        <button class="btn btn-primary btn-sm" type="submit">Simpan jadwal</button>
    </form>
</section>
<?php else: ?>
<section class="panel">
    <form method="get" action="/app/attendance" class="filters"><input type="hidden" name="tab" value="recap">
        <label><span>Bulan</span><input type="month" name="period" value="<?= e($period) ?>" data-autosubmit></label>
        <a class="btn btn-ghost btn-sm" href="/app/attendance?tab=recap&amp;period=<?= e($period) ?>&amp;export=csv"><?= icon('files') ?> CSV</a>
    </form>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Karyawan</th><th class="num">Hadir</th><th class="num">Jam</th><th class="num">Terlambat</th><th class="num">Tidak hadir</th><th class="num">Upah</th><th class="num">Potongan</th><th class="num">Komisi</th><th class="num">Total</th></tr></thead>
        <tbody><?php foreach ($recap as $r): ?>
        <tr><td translate="no"><?= e($r['name']) ?><?php if ($isHo): ?><details class="inline-details"><summary class="link-btn">upah</summary>
                <form method="post" action="/app/attendance?tab=recap&amp;period=<?= e($period) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="wage"><input type="hidden" name="user_id" value="<?= (int) $r['user_id'] ?>">
                    <input name="daily_rate" class="input-sm" size="9" value="<?= (int) $r['daily_rate'] ?>" aria-label="Upah harian"> /hari · <input name="penalty" class="input-sm" size="5" value="<?= e((string) $r['penalty_rate']) ?>" aria-label="Potongan per menit"> /menit telat
                    <button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form></details><?php endif; ?></td>
            <td class="num"><?= (int) $r['days'] ?></td><td class="num"><?= e(str_replace('.', ',', (string) $r['hours'])) ?></td>
            <td class="num"><?= (int) $r['late'] ?> mnt<small class="block muted"><?= (int) $r['late_days'] ?> hari</small></td><td class="num <?= $r['absent'] ? 'warn-text' : '' ?>"><?= (int) $r['absent'] ?></td>
            <td class="num"><?= rp($r['wage']) ?></td><td class="num"><?= $r['penalty'] ? '− ' . rp($r['penalty']) : '—' ?></td><td class="num"><?= rp($r['commission']) ?></td><td class="num"><b><?= rp($r['total']) ?></b></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <p class="muted small">Upah = hari hadir × upah harian; potongan = menit terlambat × tarif; komisi dari Staff Performance. Rekap ini bahan penggajian, bukan slip gaji resmi.</p>
</section>
<?php if ($isHo): ?>
<section class="panel"><div class="panel-head"><h2>Aturan absensi</h2></div>
    <form method="post" action="/app/attendance?tab=recap" class="filters"><?= csrf_field() ?><input type="hidden" name="action" value="rules">
        <label class="check"><input type="checkbox" name="attendance_require_shift" value="1"<?= Settings::get((int) $user['company_id'], 'attendance_require_shift') === '1' ? ' checked' : '' ?>> <span>Kasir wajib absen masuk sebelum membuka shift</span></label>
        <label><span>Toleransi terlambat (menit)</span><input name="attendance_grace_min" size="4" inputmode="numeric" value="<?= e(Settings::get((int) $user['company_id'], 'attendance_grace_min')) ?>"></label>
        <button class="btn btn-ghost btn-sm" type="submit">Simpan</button></form>
</section>
<?php endif; ?>
<?php endif; ?>
<?php endif; ?>
