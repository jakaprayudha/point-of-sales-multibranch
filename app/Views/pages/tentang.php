<?php
[$eyebrow, $heading, $intro] = ['Tentang', 'Tentang Joinner POS', 'Platform operasional retail tekstil multi-cabang, dengan fokus pada akurasi stok kain, kecepatan transaksi, dan visibilitas lintas lokasi.'];
require __DIR__ . '/../page-head.php';
?>
<section class="section">
    <div class="wrap">
        <div class="section-head reveal"><p class="eyebrow">Prinsip produk</p><h2>Cara Kami Merancang Joinner POS</h2></div>
        <div class="grid cols-3">
            <?php foreach ([
                ['shield', 'Kontrol terpusat', 'Kebijakan dan data induk dikelola kantor pusat.'],
                ['store', 'Otonomi cabang', 'Cabang menjalankan transaksi sesuai hak akses.'],
                ['roll', 'Memahami tekstil', 'Stok dapat dicatat per roll dan satuan panjang.'],
                ['layers', 'Dapat ditelusuri', 'Setiap perubahan stok memiliki referensi transaksi.'],
                ['pin', 'Visibilitas lintas lokasi', 'Stok dan penjualan dapat dipantau di semua lokasi.'],
                ['grid', 'Dapat dikonfigurasi', 'Harga, satuan, persetujuan, dan alur kerja menyesuaikan kebijakan.'],
            ] as $i => [$ic, $title, $text]): ?>
            <article class="card reveal" style="--d:<?= $i % 3 ?>"><span class="ico-tile"><?= icon($ic) ?></span><h3><?= $title ?></h3><p><?= $text ?></p></article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../cta.php'; ?>
