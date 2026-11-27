<?php /** @var array $user @var string $code @var ?array $bin @var array $rolls */ ?>
<div class="page-title">
    <span class="ico-tile lg warehouse"><?= icon('scan') ?></span>
    <div>
        <p class="eyebrow">Pindai</p>
        <h1><?= $bin ? 'Rak ' . e($bin['code']) : 'Pindai kode' ?></h1>
        <p class="muted"><?= $bin ? e($bin['branch_name']) . ($bin['zone'] ? ' · zona ' . e($bin['zone']) : '') . ' · ' . count($rolls) . ' roll' : 'Pindai QR label roll atau rak dengan kamera HP, atau ketik kodenya.' ?></p>
    </div>
</div>
<?php if ($code !== '' && !$bin): ?><div class="notice error" role="alert"><?= icon('alert') ?><span>Kode <b><?= e($code) ?></b> tidak ditemukan di lokasi Anda.</span></div><?php endif; ?>
<section class="panel">
    <form method="get" action="/app/scan" class="filters">
        <label class="grow"><span>Kode roll, rak, SKU, atau barcode</span><input name="c" value="<?= e($code) ?>" autofocus autocomplete="off" class="mono"></label>
        <button class="btn btn-primary btn-sm" type="submit"><?= icon('search') ?> Cari</button>
    </form>
    <?php if ($bin): ?>
    <?php if (!$rolls): ?><p class="muted">Rak ini kosong.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Roll</th><th>Barang</th><th class="num">Sisa</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($rolls as $r): ?><tr><td><a class="mono" href="/app/inventory/rolls/<?= (int) $r['id'] ?>"><?= e($r['roll_code']) ?></a></td>
            <td class="small"><?= e($r['name']) ?> <?= e((string) $r['color_name']) ?><small class="block mono muted"><?= e($r['sku']) ?></small></td>
            <td class="num"><?= Num::length($r['remaining_length']) ?> m</td><td><?= e(Stock::ROLL_STATUS[$r['status']][0] ?? $r['status']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
    <?php if (Auth::can('warehouse.putaway.view')): ?><p style="margin-top:16px"><a class="btn btn-ghost btn-sm" href="/app/warehouse/putaway"><?= icon('warehouse') ?> Putaway ke rak ini</a></p><?php endif; ?>
    <?php endif; ?>
</section>
