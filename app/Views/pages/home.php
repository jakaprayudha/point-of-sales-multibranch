<?php
$features = require __DIR__ . '/../../features.php';
$window = fn (string $title) => '<div class="win-bar"><span class="dots" aria-hidden="true"><i></i><i></i><i></i></span><span class="win-title">' . e($title) . '</span><span class="demo-tag">Demo Data</span></div>';
?>

<!-- Hero -->
<section class="hero">
    <div class="wrap hero-grid">
        <div class="hero-copy">
            <p class="pill"><?= icon('roll') ?> Retail &amp; Inventory Management for Textile Business</p>
            <h1>Kelola Setiap Meter Kain. <span class="hl">Kendalikan Semua Cabang.</span></h1>
            <p class="hero-lead">Joinner POS membantu bisnis tekstil mengelola penjualan kain, stok per roll, gudang, pembelian, dan puluhan cabang dalam satu sistem terintegrasi. Dari transaksi kasir hingga laporan kantor pusat, seluruh operasional lebih terukur dan mudah dipantau.</p>
            <div class="actions">
                <a class="btn btn-coral btn-lg" href="<?= e(demo_url()) ?>" target="_blank" rel="noopener" data-track="cta_demo">Minta Demo <?= icon('arrow') ?></a>
                <a class="btn btn-outline-light btn-lg" href="#fitur" data-track="cta_features">Jelajahi Fitur</a>
            </div>
            <ul class="hero-points">
                <li><?= icon('check') ?> Meter, yard, roll &amp; pcs</li>
                <li><?= icon('check') ?> Sisa panjang per roll</li>
                <li><?= icon('check') ?> Gudang pusat &amp; cabang</li>
            </ul>
        </div>

        <div class="hero-visual">
            <figure class="win hero-win" aria-label="Contoh tampilan dashboard kantor pusat dengan data demo">
                <?= $window('Dashboard Kantor Pusat') ?>
                <div class="app">
                    <nav class="app-side" aria-hidden="true">
                        <span class="on"><?= icon('chart') ?></span><span><?= icon('scan') ?></span><span><?= icon('roll') ?></span><span><?= icon('warehouse') ?></span><span><?= icon('truck') ?></span><span><?= icon('clipboard') ?></span>
                    </nav>
                    <div class="app-main">
                        <div class="app-head"><b>Ringkasan hari ini</b><span class="chip">Semua cabang</span></div>
                        <div class="tiles">
                            <div><small>Penjualan</small><strong>Rp 41,4 jt</strong><em class="up">312 transaksi</em></div>
                            <div><small>Total stok</small><strong>16.925 m</strong><em>1.284 roll</em></div>
                            <div><small>Transfer</small><strong>4</strong><em>2 in-transit</em></div>
                        </div>
                        <div class="panel">
                            <p class="panel-title">Penjualan per cabang</p>
                            <ul class="hbars">
                                <li><span>Cabang 01</span><i style="--w:100%"></i><b>18,4 jt</b></li>
                                <li><span>Cabang 02</span><i style="--w:74%"></i><b>13,6 jt</b></li>
                                <li><span>Cabang 03</span><i style="--w:51%"></i><b>9,4 jt</b></li>
                            </ul>
                        </div>
                        <div class="panel">
                            <p class="panel-title">Stok kain per roll</p>
                            <div class="mini-rolls">
                                <div><i class="sw" style="--c:#24365F"></i><span>KT-001-NVY<small>RL-0001</small></span><span class="meter"><i style="--w:60%"></i></span><b>29,75 m</b></div>
                                <div><i class="sw" style="--c:#1D1D1F"></i><span>KT-001-BLK<small>RL-0002</small></span><span class="meter"><i style="--w:100%"></i></span><b>48,00 m</b></div>
                                <div><i class="sw" style="--c:#F2F0EA"></i><span>KT-001-WHT<small>RL-0003</small></span><span class="meter low"><i style="--w:13%"></i></span><b>6,25 m</b></div>
                            </div>
                        </div>
                    </div>
                </div>
            </figure>
            <div class="float float-a" aria-hidden="true">
                <span class="float-ico coral"><?= icon('ruler') ?></span>
                <span><small>Terjual · RL-0001</small><b>2,75 m Katun Navy</b></span>
            </div>
            <div class="float float-b" aria-hidden="true">
                <span class="float-ico"><?= icon('truck') ?></span>
                <span><small>TRF-0012 → Cabang 02</small><b>In Transit</b></span>
            </div>
        </div>
    </div>
</section>

<!-- Trust / konteks bisnis -->
<div class="wrap">
    <ul class="context">
        <li><span><?= icon('ruler') ?></span><div><b>Satuan kain</b>Meter, yard, roll, dan pcs</div></li>
        <li><span><?= icon('tag') ?></span><div><b>Varian lengkap</b>Warna, motif, lebar, dan batch</div></li>
        <li><span><?= icon('warehouse') ?></span><div><b>Multi-lokasi</b>Gudang pusat dan cabang</div></li>
        <li><span><?= icon('shield') ?></span><div><b>Akses terkendali</b>Sesuai peran dan lokasi</div></li>
    </ul>
</div>

<!-- Problem -->
<section class="section">
    <div class="wrap">
        <div class="section-head reveal">
            <p class="eyebrow">Tantangan</p>
            <h2>Operasional Toko Kain Punya Tantangan yang Berbeda.</h2>
            <p class="lead">Tidak semua bisnis menghadapi hal yang sama, tetapi beberapa tantangan ini sering muncul dalam pengelolaan kain.</p>
        </div>
        <div class="grid cols-3">
            <?php foreach ([
                ['roll', 'Stok kain dihitung per meter, tetapi barang datang dalam roll.'],
                ['ruler', 'Panjang setiap roll bisa berbeda.'],
                ['swap', 'Warna dan motif yang mirip dapat tertukar.'],
                ['pin', 'Stok gudang pusat dan cabang sulit dipantau bersamaan.'],
                ['truck', 'Transfer barang antar-cabang sulit ditelusuri.'],
                ['files', 'Laporan penjualan dan persediaan tersebar di banyak file atau aplikasi.'],
            ] as $i => [$ic, $text]): ?>
            <div class="problem reveal" style="--d:<?= $i ?>">
                <span class="ico-tile warm"><?= icon($ic) ?></span>
                <p><?= e($text) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Value proposition -->
<section class="section tint">
    <div class="wrap">
        <div class="section-head center reveal">
            <p class="eyebrow">Satu platform</p>
            <h2>Satu Sistem untuk Toko, Gudang, dan Kantor Pusat.</h2>
        </div>
        <div class="grid cols-3">
            <article class="value reveal">
                <span class="ico-tile"><?= icon('scan') ?></span>
                <p class="value-tag">Toko</p>
                <h3>Penjualan Lebih Terkontrol</h3>
                <p>Kasir dapat mencari produk, memilih roll, memasukkan panjang kain, menghitung harga, dan menyelesaikan pembayaran dalam satu alur.</p>
            </article>
            <article class="value reveal" style="--d:1">
                <span class="ico-tile"><?= icon('layers') ?></span>
                <p class="value-tag">Gudang</p>
                <h3>Stok Lebih Terukur</h3>
                <p>Pantau stok berdasarkan SKU, varian, warna, motif, batch, roll, dan lokasi penyimpanan.</p>
            </article>
            <article class="value reveal" style="--d:2">
                <span class="ico-tile"><?= icon('branches') ?></span>
                <p class="value-tag">Kantor Pusat</p>
                <h3>Seluruh Cabang Terhubung</h3>
                <p>Kantor pusat dapat melihat performa penjualan, stok, transfer, dan aktivitas cabang melalui dashboard terpusat.</p>
            </article>
        </div>
    </div>
</section>

<!-- Features -->
<section class="section" id="fitur">
    <div class="wrap">
        <div class="section-head split-head reveal">
            <div>
                <p class="eyebrow">Fitur</p>
                <h2>Modul untuk operasional sehari-hari</h2>
            </div>
            <a class="link-arrow" href="/fitur">Lihat semua fitur <?= icon('arrow') ?></a>
        </div>
        <div class="grid cols-5">
            <?php foreach ($features as $slug => [$title, $short, , $ic]): ?>
            <a class="feature reveal" href="/fitur#<?= e($slug) ?>" data-track="feature_click" data-label="<?= e($slug) ?>">
                <span class="ico-tile"><?= icon($ic) ?></span>
                <h3><?= e($title) ?></h3>
                <p><?= e($short) ?></p>
                <span class="feature-more">Selengkapnya <?= icon('arrow') ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Textile POS preview -->
<section class="section sand">
    <div class="wrap showcase">
        <div class="showcase-copy reveal">
            <p class="eyebrow">Textile POS</p>
            <h2>Transaksi Kain Dirancang Sesuai Cara Bisnis Anda Bekerja.</h2>
            <ol class="num-steps">
                <li><b>Cari atau scan</b> SKU kain dan roll.</li>
                <li><b>Pilih varian</b> dan roll sumber.</li>
                <li><b>Masukkan panjang</b>, misalnya 2,75 m.</li>
                <li><b>Sistem memeriksa</b> sisa roll dan menghitung harga.</li>
                <li><b>Selesaikan pembayaran</b> dan terbitkan struk.</li>
            </ol>
            <a class="btn btn-primary" href="<?= e(demo_url()) ?>" target="_blank" rel="noopener" data-track="cta_demo">Lihat Demo POS <?= icon('arrow') ?></a>
        </div>

        <figure class="win reveal" aria-label="Contoh layar kasir dengan data demo">
            <?= $window('POS · Cabang 01 · Kasir 1') ?>
            <div class="pos">
                <div class="pos-left">
                    <div class="search"><?= icon('search') ?><span>Katun Premium</span><kbd>F2</kbd></div>
                    <div class="pos-product">
                        <div class="pos-product-head">
                            <span class="fabric" aria-hidden="true"></span>
                            <div><b>Katun Premium</b><small>Lebar 150 cm · 100% katun</small></div>
                            <span class="price">Rp 40.000<small>/m</small></span>
                        </div>
                        <p class="pos-label">Warna</p>
                        <div class="swatches">
                            <span><i class="sw" style="--c:#F2F0EA"></i>Putih</span>
                            <span><i class="sw" style="--c:#1D1D1F"></i>Hitam</span>
                            <span class="on"><i class="sw" style="--c:#24365F"></i>Navy</span>
                            <span><i class="sw floral"></i>Floral</span>
                        </div>
                        <p class="pos-label">Roll sumber</p>
                        <div class="rolls">
                            <span class="on"><b>RL-0001</b><small>32,50 m tersedia</small></span>
                            <span><b>RL-0007</b><small>18,00 m tersedia</small></span>
                        </div>
                        <p class="pos-label">Panjang</p>
                        <div class="qty">
                            <span class="qty-btn"><?= icon('minus') ?></span>
                            <span class="qty-val">2,75 <small>m</small></span>
                            <span class="qty-btn"><?= icon('plus') ?></span>
                            <span class="qty-ok"><?= icon('check') ?> Sisa roll cukup</span>
                        </div>
                    </div>
                </div>
                <div class="pos-right">
                    <p class="pos-label">Keranjang</p>
                    <ul class="cart">
                        <li><span><b>Katun Premium Navy</b><small>RL-0001 · 2,75 m × 40.000</small></span><b>110.000</b></li>
                        <li><span><b>Kancing Batok 18 mm</b><small>12 pcs × 1.500</small></span><b>18.000</b></li>
                    </ul>
                    <div class="sum">
                        <div><span>Subtotal</span><span>128.000</span></div>
                        <div><span>Diskon</span><span>0</span></div>
                        <div class="sum-total"><span>Total</span><b>Rp 128.000</b></div>
                    </div>
                    <div class="pay">
                        <span class="on"><?= icon('cash') ?>Tunai</span><span><?= icon('qr') ?>QRIS</span><span><?= icon('card') ?>Kartu</span>
                    </div>
                    <span class="pay-btn">Bayar Rp 128.000</span>
                </div>
            </div>
        </figure>
    </div>
</section>

<!-- Roll inventory -->
<section class="section">
    <div class="wrap">
        <div class="section-head reveal">
            <p class="eyebrow">Roll-level inventory</p>
            <h2>Ketahui Sisa Kain pada Setiap Roll.</h2>
        </div>
        <ul class="ticks reveal">
            <li><?= icon('check') ?> Panjang aktual dicatat saat penerimaan</li>
            <li><?= icon('check') ?> Penjualan mengurangi roll yang dipilih</li>
            <li><?= icon('check') ?> Roll dapat dipindahkan antar-lokasi</li>
            <li><?= icon('check') ?> Histori roll dapat ditelusuri</li>
            <li><?= icon('check') ?> Stok tersedia dan reserved dibedakan</li>
        </ul>
        <figure class="win reveal" aria-label="Contoh tabel roll dengan data demo">
            <?= $window('Roll Management') ?>
            <div class="scroll" tabindex="0" role="region" aria-label="Tabel roll, dapat digeser">
                <table class="table">
                    <thead><tr><th>Roll ID</th><th>SKU</th><th>Warna</th><th>Batch</th><th class="num">Panjang Awal</th><th>Sisa</th><th>Lokasi</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ([
                            ['RL-0001', 'KT-001-NVY', '#24365F', 'Navy', 'B-2411', '50,00', '29,75', 59.5, 'Cabang 01', 'warn', 'Partially Sold'],
                            ['RL-0002', 'KT-001-BLK', '#1D1D1F', 'Hitam', 'B-2411', '48,00', '48,00', 100, 'Gudang Pusat', 'ok', 'Available'],
                            ['RL-0003', 'KT-001-WHT', '#F2F0EA', 'Putih', 'B-2410', '50,00', '6,25', 12.5, 'Cabang 01', 'warn', 'Partially Sold'],
                            ['RL-0004', 'KT-001-WHT', '#F2F0EA', 'Putih', 'B-2410', '52,40', '52,40', 100, 'Transit', 'info', 'In Transfer'],
                            ['RL-0005', 'RY-204-MRN', '#7A1F2B', 'Maroon', 'B-2409', '45,00', '45,00', 100, 'Cabang 02', 'muted', 'Reserved'],
                        ] as [$id, $sku, $c, $color, $batch, $start, $left, $pct, $loc, $st, $status]): ?>
                        <tr>
                            <td class="mono"><?= $id ?></td><td class="mono"><?= $sku ?></td>
                            <td><span class="color"><i class="sw" style="--c:<?= $c ?>"></i><?= $color ?></span></td>
                            <td><?= $batch ?></td><td class="num"><?= $start ?> m</td>
                            <td><span class="left"><span class="meter<?= $pct < 20 ? ' low' : '' ?>"><i style="--w:<?= $pct ?>%"></i></span><?= $left ?> m</span></td>
                            <td><?= $loc ?></td><td><span class="badge <?= $st ?>"><?= $status ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </figure>
    </div>
</section>

<!-- Multi-branch & warehouse -->
<section class="section dark">
    <div class="wrap showcase reverse">
        <div class="showcase-copy reveal">
            <p class="eyebrow light">Multi-branch &amp; warehouse</p>
            <h2>Pantau Gudang Pusat dan Seluruh Cabang dari Satu Dashboard.</h2>
            <ul class="icon-list">
                <li><?= icon('layers') ?><span><b>Ringkasan stok per lokasi</b> untuk gudang dan setiap cabang.</span></li>
                <li><?= icon('truck') ?><span><b>Transfer pending dan in-transit</b> terlihat sampai barang diterima.</span></li>
                <li><?= icon('trend') ?><span><b>Perbandingan penjualan</b> antar-cabang dalam satu tampilan.</span></li>
            </ul>
        </div>
        <figure class="win reveal" aria-label="Contoh ringkasan lokasi dengan data demo">
            <?= $window('Ringkasan Lokasi') ?>
            <div class="locations">
                <div class="loc hub">
                    <div class="loc-head"><span class="ico-tile sm"><?= icon('warehouse') ?></span><b>Gudang Pusat</b><span class="badge info">3 transfer keluar</span></div>
                    <div class="loc-stats"><span><small>Stok</small>12.480 m</span><span><small>Roll</small>942</span><span><small>In-transit</small>2</span></div>
                </div>
                <?php foreach ([
                    ['Cabang 01', '1.925 m', 'Rp 18,4 jt', '1 diterima hari ini', 'ok'],
                    ['Cabang 02', '1.340 m', 'Rp 13,6 jt', '1 dalam perjalanan', 'info'],
                    ['Cabang 03', '1.180 m', 'Rp 9,4 jt', '8 SKU stok menipis', 'warn'],
                ] as [$name, $stock, $sales, $note, $st]): ?>
                <div class="loc">
                    <div class="loc-head"><span class="ico-tile sm"><?= icon('store') ?></span><b><?= $name ?></b></div>
                    <div class="loc-stats"><span><small>Stok</small><?= $stock ?></span><span><small>Penjualan hari ini</small><?= $sales ?></span></div>
                    <span class="badge <?= $st ?>"><?= $note ?></span>
                </div>
                <?php endforeach; ?>
                <div class="transfer-line">
                    <?= icon('truck') ?><span><b>TRF-0012</b> Gudang Pusat → Cabang 02 · 6 roll · 284,60 m</span><span class="badge info">In Transit</span>
                </div>
            </div>
        </figure>
    </div>
</section>

<!-- Purchasing & transfer flow -->
<section class="section">
    <div class="wrap">
        <div class="section-head center reveal">
            <p class="eyebrow">Alur barang</p>
            <h2>Dari Pembelian sampai Penjualan di Cabang</h2>
            <p class="lead">Status transfer dan penerimaan dapat ditelusuri dari lokasi asal hingga lokasi tujuan. Stok tujuan baru bertambah setelah barang diterima.</p>
        </div>
        <ol class="flow reveal">
            <?php foreach ([['clipboard', 'Purchase Request'], ['receipt', 'Purchase Order'], ['package', 'Goods Receiving'], ['warehouse', 'Central Warehouse'], ['truck', 'Stock Transfer'], ['check', 'Branch Receiving'], ['scan', 'POS Sales']] as $i => [$ic, $label]): ?>
            <li><span class="flow-ico"><?= icon($ic) ?></span><small><?= str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) ?></small><b><?= $label ?></b></li>
            <?php endforeach; ?>
        </ol>
    </div>
</section>

<!-- Dashboard & analytics -->
<section class="section tint">
    <div class="wrap">
        <div class="section-head split-head reveal">
            <div>
                <p class="eyebrow">Dashboard &amp; analytics</p>
                <h2>Laporan untuk Keputusan Operasional</h2>
            </div>
            <p class="lead">Filter berdasarkan periode, wilayah, cabang, gudang, kategori, dan SKU.</p>
        </div>
        <figure class="win reveal" aria-label="Contoh dashboard laporan dengan data demo">
            <?= $window('Dashboard · November 2026') ?>
            <div class="dash">
                <dl class="kpis">
                    <div><dt>Sales Today</dt><dd>Rp 41,4 jt</dd></div>
                    <div><dt>Sales MTD</dt><dd>Rp 812 jt</dd></div>
                    <div><dt>Gross Margin Est.</dt><dd>27,5%</dd></div>
                    <div><dt>Stock Value</dt><dd>Rp 1,26 M</dd></div>
                    <div><dt>Total Stock Length</dt><dd>16.925 m</dd></div>
                    <div><dt>Low Stock</dt><dd class="warn-text">8 SKU</dd></div>
                    <div><dt>Pending Transfers</dt><dd>4</dd></div>
                    <div><dt>Transaksi Hari Ini</dt><dd>312</dd></div>
                </dl>
                <div class="dash-grid">
                    <div class="panel">
                        <p class="panel-title">Penjualan 7 hari terakhir (juta Rp)</p>
                        <div class="columns" role="img" aria-label="Grafik batang penjualan tujuh hari, data demo">
                            <?php foreach ([['Kam', 31.2], ['Jum', 36.8], ['Sab', 48.5], ['Min', 44.1], ['Sen', 29.7], ['Sel', 33.0], ['Rab', 41.4]] as $k => [$day, $v]): ?>
                            <span style="--h:<?= round($v / 48.5 * 100) ?>%"<?= $k === 6 ? ' class="on"' : '' ?>><b><?= number_format($v, 1, ',', '.') ?></b><i></i><small><?= $day ?></small></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="panel">
                        <p class="panel-title">Produk terlaris (bulan ini)</p>
                        <ol class="rank">
                            <li><i class="sw" style="--c:#24365F"></i><span>Katun Premium</span><b>412 m</b></li>
                            <li><i class="sw" style="--c:#7A1F2B"></i><span>Rayon Twill</span><b>288 m</b></li>
                            <li><i class="sw" style="--c:#6B7444"></i><span>Linen Blend</span><b>196 m</b></li>
                        </ol>
                        <p class="panel-title mt">Stok menipis</p>
                        <ol class="rank">
                            <li><i class="sw" style="--c:#F2F0EA"></i><span>KT-001-WHT</span><b class="warn-text">6,25 m</b></li>
                            <li><i class="sw" style="--c:#7A1F2B"></i><span>RY-204-MRN</span><b class="warn-text">9,50 m</b></li>
                        </ol>
                    </div>
                </div>
            </div>
        </figure>
    </div>
</section>

<!-- Roles -->
<section class="section">
    <div class="wrap roles">
        <div class="section-head reveal">
            <p class="eyebrow">Kontrol operasional</p>
            <h2>Setiap Peran Melihat yang Perlu Dilihat.</h2>
            <p class="lead">Hak akses diatur per modul, aksi, dan lokasi. Aksi sensitif seperti diskon di atas limit, void, dan penyesuaian stok dapat memerlukan persetujuan serta tercatat di audit trail.</p>
        </div>
        <div class="grid cols-2 role-grid">
            <?php foreach ([
                ['trend', 'Owner / Direktur', 'Pantau performa bisnis dan seluruh cabang.'],
                ['store', 'Retail Manager', 'Kendalikan penjualan, harga, dan operasional cabang.'],
                ['warehouse', 'Warehouse Manager', 'Jaga akurasi stok roll, penerimaan, dan distribusi.'],
                ['layers', 'Inventory Controller', 'Lacak pergerakan dan selisih persediaan.'],
                ['clipboard', 'Purchasing Manager', 'Kendalikan pembelian dan replenishment.'],
                ['shield', 'IT Manager', 'Satu platform terpusat dengan akses berbasis peran.'],
            ] as $i => [$ic, $role, $text]): ?>
            <div class="role reveal" style="--d:<?= $i % 2 ?>"><span class="ico-tile"><?= icon($ic) ?></span><div><h3><?= $role ?></h3><p><?= $text ?></p></div></div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Implementation -->
<section class="section sand" id="cara-kerja">
    <div class="wrap">
        <div class="section-head center reveal">
            <p class="eyebrow">Cara kerja</p>
            <h2>Mulai dari Data Produk hingga Cabang Siap Beroperasi.</h2>
        </div>
        <ol class="timeline reveal">
            <li><b>Discovery</b>Proses bisnis dan struktur cabang</li>
            <li><b>Master data</b>Produk, varian, UOM, dan barcode</li>
            <li><b>Setup</b>Gudang, cabang, role, dan permission</li>
            <li><b>Saldo awal</b>Migrasi dan validasi stok</li>
            <li><b>Pelatihan</b>Kasir, gudang, dan administrator</li>
            <li><b>Pilot</b>Pada lokasi terpilih</li>
            <li><b>Rollout</b>Bertahap ke seluruh cabang</li>
            <li><b>Evaluasi</b>Monitoring pasca go-live</li>
        </ol>
        <p class="note center"><?= icon('clock') ?> Durasi implementasi ditentukan setelah discovery, sesuai jumlah cabang, volume SKU, kualitas data, integrasi, dan kesiapan tim.</p>
    </div>
</section>

<!-- FAQ -->
<section class="section" id="faq">
    <div class="wrap faq">
        <div class="faq-side reveal">
            <p class="eyebrow">FAQ</p>
            <h2>Pertanyaan yang Sering Diajukan</h2>
            <p class="lead">Belum menemukan jawaban yang Anda cari?</p>
            <a class="btn btn-ghost" href="/kontak" data-track="cta_contact"><?= icon('message') ?> Hubungi Tim Kami</a>
        </div>
        <div class="faq-list">
            <?php foreach ([
                'Apakah Joinner POS bisa menjual kain per meter?' => 'Ya. POS dirancang untuk transaksi dengan satuan panjang seperti meter dan yard, serta dapat mendukung roll dan pcs sesuai konfigurasi produk.',
                'Apakah setiap roll bisa memiliki panjang berbeda?' => 'Ya. Panjang aktual dapat dicatat untuk setiap roll sehingga sisa panjang tiap roll dapat dipantau.',
                'Apakah sistem mendukung banyak cabang?' => 'Ya. Data penjualan dan persediaan dapat dikelola berdasarkan cabang dan gudang dengan pembatasan akses pengguna.',
                'Apakah stok gudang pusat bisa ditransfer ke cabang?' => 'Ya. Sistem menyediakan workflow permintaan, approval, dispatch, in-transit, dan penerimaan.',
                'Apakah kantor pusat dapat melihat laporan semua cabang?' => 'Ya, sesuai hak akses dan konfigurasi organisasi.',
                'Apakah Joinner POS dapat digunakan ketika internet terputus?' => 'Mode offline merupakan opsi pengembangan lanjutan dan bukan bagian dari MVP standar, kecuali disepakati sebagai kebutuhan khusus.',
                'Apakah dapat menggunakan barcode scanner dan printer kasir?' => 'Aplikasi dirancang untuk mendukung perangkat POS umum melalui browser dan konfigurasi perangkat yang kompatibel. Perangkat spesifik perlu diuji sebelum implementasi.',
            ] as $q => $a): ?>
            <details><summary><?= e($q) ?><span class="faq-ico" aria-hidden="true"></span></summary><p><?= e($a) ?></p></details>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../cta.php'; ?>
