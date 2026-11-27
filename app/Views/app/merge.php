<?php
/** @var array $user @var string $kind @var array $groups */
$isC = $kind === 'customer';
$url = $isC ? '/app/customers/merge' : '/app/products/merge';
?>
<div class="page-title">
    <span class="ico-tile lg"><?= icon($isC ? 'users' : 'layers') ?></span>
    <div>
        <p class="eyebrow"><a href="<?= $isC ? '/app/customers/list' : '/app/products/variants' ?>">← <?= $isC ? 'Customer List' : 'Variants' ?></a></p>
        <h1><?= $isC ? 'Gabung Pelanggan Ganda' : 'Gabung Varian Ganda' ?></h1>
        <p class="muted"><?= $isC
            ? 'Riwayat belanja, pesanan, piutang, pembayaran, poin, dan voucher pelanggan sumber dipindah ke pelanggan tujuan. Kolom kosong di tujuan diisi dari sumber. Pelanggan sumber dinonaktifkan, tidak dihapus.'
            : 'Stok, roll, ledger, transaksi, pembelian, transfer, opname, dan price list varian sumber dipindah ke varian tujuan. HPP dirata-rata sesuai stok. Varian sumber dinonaktifkan, tidak dihapus.' ?></p>
    </div>
</div>
<div class="notice info"><?= icon('alert') ?><span>Penggabungan tidak dapat dibatalkan otomatis. Periksa kembali sebelum menyimpan.</span></div>

<div class="split-layout">
    <section class="panel">
        <div class="panel-head"><h2>Dugaan data ganda</h2><span class="muted small"><?= count($groups) ?> kelompok</span></div>
        <?php if (!$groups): ?><p class="muted">Tidak ditemukan dugaan data ganda.</p><?php endif; ?>
        <?php foreach (array_slice($groups, 0, 50) as $i => $g): $rows = $isC ? $g['rows'] : $g; ?>
        <form method="post" action="<?= $url ?>" class="merge-group" data-confirm="Gabungkan data yang dipilih? Tindakan ini tidak dapat dibatalkan.">
            <?= csrf_field() ?>
            <p class="small muted"><?= $isC ? e($g['reason']) : 'Nama, warna, dan motif sama' ?></p>
            <div class="table-wrap"><table class="table compact">
                <thead><tr><th>Tujuan</th><th>Sumber</th><th><?= $isC ? 'Pelanggan' : 'Varian' ?></th><th class="num"><?= $isC ? 'Transaksi' : 'Stok' ?></th><th class="num"><?= $isC ? 'Piutang' : 'Harga' ?></th></tr></thead>
                <tbody><?php foreach ($rows as $k => $r): ?>
                <tr><td><input type="radio" name="target_id" value="<?= (int) $r['id'] ?>"<?= $k === 0 ? ' checked' : '' ?> aria-label="Jadikan tujuan"></td>
                    <td><input type="radio" name="source_id" value="<?= (int) $r['id'] ?>"<?= $k === 1 ? ' checked' : '' ?> aria-label="Jadikan sumber"></td>
                    <td><?php if ($isC): ?><a href="/app/customers/list/<?= (int) $r['id'] ?>"><b><?= e($r['name']) ?></b></a><small class="block mono muted"><?= e($r['code']) ?><?= $r['phone'] ? ' · ' . e($r['phone']) : '' ?><?= $r['points_balance'] ? ' · ' . (int) $r['points_balance'] . ' poin' : '' ?></small>
                        <?php else: ?><b><?= e($r['name']) ?> <?= e((string) $r['color_name']) ?></b><small class="block mono muted"><?= e($r['sku']) ?> · <?= e($r['code']) ?></small><?php endif; ?></td>
                    <td class="num"><?= $isC ? (int) $r['trx'] : Num::length((string) $r['stock']) ?></td>
                    <td class="num"><?= $isC ? rp($r['outstanding']) : rp($r['price']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <button class="btn btn-ghost btn-sm" type="submit" style="margin-top:8px">Gabungkan sumber ke tujuan</button>
        </form>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <div class="panel-head"><h2>Gabung manual</h2></div>
        <form method="post" action="<?= $url ?>" class="stack-form" data-confirm="Gabungkan? Tindakan ini tidak dapat dibatalkan.">
            <?= csrf_field() ?>
            <?= form_field('source', $isC ? 'Kode pelanggan sumber (dinonaktifkan)' : 'SKU sumber (dinonaktifkan)', 'text', '', null, ['required' => true, 'class' => 'upper mono', 'maxlength' => 50]) ?>
            <?= form_field('target', $isC ? 'Kode pelanggan tujuan' : 'SKU tujuan', 'text', '', null, ['required' => true, 'class' => 'upper mono', 'maxlength' => 50]) ?>
            <button class="btn btn-primary" type="submit">Gabungkan</button>
        </form>
    </section>
</div>
