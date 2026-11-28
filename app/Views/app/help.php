<?php /** @var array $user @var array $topics @var string $q */
$byGroup = [];
foreach ($topics as $t) { $byGroup[$t['group']][] = $t; } ?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon('files') ?></span>
    <div>
        <p class="eyebrow">Bantuan</p>
        <h1>Pusat Bantuan</h1>
        <p class="muted">Panduan singkat untuk menu yang dapat Anda akses. Tombol <b>?</b> di topbar membuka panduan halaman yang sedang dibuka.</p>
    </div>
</div>
<form method="get" action="/app/help" class="filters panel">
    <label class="grow"><span>Cari panduan</span><input type="search" name="q" value="<?= e($q) ?>" placeholder="Contoh: retur, opname, saldo, QRIS"></label>
    <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Cari</button>
    <span class="filters-count"><?= count($topics) ?> panduan</span>
</form>
<?php if (!$topics): ?><section class="panel empty"><p class="muted">Tidak ada panduan yang cocok<?= $q !== '' ? ' dengan "' . e($q) . '"' : '' ?>.</p></section><?php endif; ?>
<?php foreach ($byGroup as $g => $list): ?>
<section class="panel">
    <div class="panel-head"><h2><?= e($g) ?></h2></div>
    <div class="help-grid">
        <?php foreach ($list as $t): ?>
        <article class="help-card" id="<?= e(str_replace('.', '-', $t['key'])) ?>">
            <h3><?= e($t['title']) ?></h3>
            <p class="muted small"><?= e($t['summary']) ?></p>
            <ol class="help-steps"><?php foreach ($t['steps'] as $st): ?><li><?= e($st) ?></li><?php endforeach; ?></ol>
            <?php foreach ($t['faq'] as [$fq, $fa]): ?><details class="help-faq"><summary><?= e($fq) ?></summary><p><?= e($fa) ?></p></details><?php endforeach; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(Help::href($t['key'])) ?><?= $t['tour'] ? '?tour=1' : '' ?>"><?= $t['tour'] ? 'Buka &amp; mulai tur' : 'Buka menu' ?></a>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>
