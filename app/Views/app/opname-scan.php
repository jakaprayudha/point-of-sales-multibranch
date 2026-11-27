<?php
/** @var array $opname @var array $lines @var bool $editable @var array $user */
$o = $opname;
$back = '/app/inventory/opname/' . (int) $o['id'];
?>
<div class="count-app" id="count-app" data-url="<?= e($back) ?>/scan" data-csrf="<?= e(csrf_token()) ?>" data-blind="<?= $o['blind'] ? '1' : '0' ?>">
    <div class="count-head">
        <a class="icon-btn" href="<?= e($back) ?>" aria-label="Kembali ke opname"><?= icon('arrow') ?></a>
        <div><b class="mono"><?= e($o['opname_no']) ?></b><small><?= e($o['branch_name']) ?><?= $o['blind'] ? ' · blind count' : '' ?></small></div>
        <span class="count-progress" id="count-progress"><?= $o['counted'] ?>/<?= count($o['lines']) ?></span>
    </div>
    <div class="progress" role="progressbar" aria-label="Progres hitung" aria-valuemin="0" aria-valuemax="<?= count($o['lines']) ?>" aria-valuenow="<?= $o['counted'] ?>"><i id="count-bar" style="width:<?= count($o['lines']) ? round($o['counted'] / count($o['lines']) * 100) : 0 ?>%"></i></div>

    <?php if (!$editable): ?>
    <div class="notice info"><?= icon('alert') ?><span>Opname ini tidak sedang dalam penghitungan atau Anda hanya dapat melihat. <a href="<?= e($back) ?>">Kembali</a></span></div>
    <?php else: ?>
    <form class="scan-box" id="scan-form" autocomplete="off">
        <label for="scan-code" class="label">Scan label roll, barcode, atau SKU</label>
        <div class="scan-row">
            <input id="scan-code" class="upper mono" inputmode="text" placeholder="RL-… atau barcode" data-scan autofocus>
            <button class="btn btn-primary" type="submit">Cari</button>
        </div>
        <p class="hint">Pakai scanner Bluetooth/USB, ketik kode, atau tombol kamera.</p>
    </form>

    <section class="scan-card" id="scan-card" hidden aria-live="polite">
        <div class="scan-item"><span class="sw lg" id="sc-sw"></span><div><b id="sc-label"></b><small class="mono" id="sc-meta"></small></div></div>
        <dl class="scan-facts"><div id="sc-system-row"><dt>Sistem</dt><dd id="sc-system"></dd></div><div><dt>Sudah dihitung</dt><dd id="sc-counted"></dd></div></dl>
        <label class="label" for="sc-qty" id="sc-qty-label">Fisik</label>
        <div class="scan-row">
            <input id="sc-qty" inputmode="decimal" class="qty-big">
            <span class="unit" id="sc-unit"></span>
        </div>
        <div class="scan-actions">
            <button type="button" class="btn btn-ghost" id="sc-same" hidden>Sesuai sistem</button>
            <button type="button" class="btn btn-ghost" id="sc-add" hidden>+ Tambahkan</button>
            <button type="button" class="btn btn-primary" id="sc-save"><?= icon('check') ?> Simpan</button>
        </div>
        <input id="sc-reason" maxlength="200" placeholder="Alasan bila ada selisih" aria-label="Alasan selisih">
        <p class="scan-msg" id="sc-msg" role="status"></p>
    </section>
    <p class="scan-error" id="scan-error" role="alert" hidden></p>
    <?php endif; ?>

    <details class="count-list" open>
        <summary>Belum dihitung (<span id="left-count"><?= count(array_filter($lines, fn ($l) => $l['counted_raw'] === null)) ?></span>)</summary>
        <ul id="left-list">
            <?php foreach ($lines as $l): if ($l['counted_raw'] !== null) continue; ?>
            <li data-line="<?= $l['id'] ?>"><button type="button" data-pick="<?= $l['id'] ?>"><span class="sw" style="background:<?= e($l['color_hex'] ?: '#ccc') ?>"></span><span><b><?= e($l['roll'] ?: $l['sku']) ?></b><small><?= e($l['label']) ?></small></span></button></li>
            <?php endforeach; ?>
        </ul>
    </details>
</div>
<script type="application/json" id="count-lines"><?= json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('js/scan.js')) ?>" defer></script>
