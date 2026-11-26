<?php
[$eyebrow, $heading, $intro] = ['Solusi', 'Solusi Sesuai Tipe Bisnis', 'Fokus penggunaan yang berbeda, dengan data produk dan stok yang sama.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap grid cols-3">
        <?php foreach ([
            ['retail', 'store', 'Retail Toko Kain', 'Transaksi kasir untuk kain per meter atau yard, pemilihan roll sumber, struk, dan shift kasir.', ['Penjualan per meter, yard, roll, dan pcs', 'Shift kasir dan rekonsiliasi kas', 'Retur sesuai kebijakan'], '/fitur#pos-tekstil', 'Lihat Textile POS'],
            ['distributor', 'warehouse', 'Distributor Tekstil', 'Penerimaan dengan panjang aktual, pelacakan roll dan batch, pembelian, serta harga grosir dan reseller.', ['Goods receiving per roll', 'Purchase request dan purchase order', 'Harga grosir dan reseller'], '/fitur#manajemen-gudang', 'Lihat fitur gudang'],
            ['jaringan', 'branches', 'Jaringan Cabang', 'Visibilitas stok lintas lokasi, transfer dengan status in-transit, dan laporan konsolidasi.', ['Akses dibatasi per lokasi', 'Transfer antar-gudang dan cabang', 'Dashboard kantor pusat'], '/fitur#multi-cabang', 'Lihat multi-cabang'],
        ] as [$id, $ic, $title, $text, $items, $href, $link]): ?>
        <article class="card solution reveal" id="<?= $id ?>">
            <span class="ico-tile"><?= icon($ic) ?></span>
            <h2 class="h3"><?= e($title) ?></h2><p><?= e($text) ?></p>
            <ul class="check-list"><?php foreach ($items as $item): ?><li><?= icon('check') ?><?= e($item) ?></li><?php endforeach; ?></ul>
            <a class="link-arrow" href="<?= $href ?>"><?= e($link) ?> <?= icon('arrow') ?></a>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php require __DIR__ . '/../cta.php'; ?>
