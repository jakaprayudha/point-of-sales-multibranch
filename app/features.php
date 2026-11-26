<?php
// slug => [judul, deskripsi singkat, rincian, ikon]
return [
    'pos-tekstil' => ['Textile POS', 'Penjualan kain per meter, yard, roll, dan pcs.', ['Cari atau scan barcode produk dan roll', 'Input panjang dengan desimal', 'Satu keranjang untuk berbagai satuan', 'Pembayaran, termasuk split payment, dan struk'], 'scan'],
    'roll-tracking' => ['Roll Tracking', 'Catat panjang aktual dan sisa setiap roll.', ['Roll ID dengan barcode atau QR', 'Panjang awal, tersedia, dan terjual', 'Batch atau lot dari penerimaan', 'Status dan lokasi roll'], 'roll'],
    'varian-produk' => ['Product Variants', 'Kelola warna, motif, lebar, bahan, dan grade.', ['SKU unik untuk varian yang stoknya dibedakan', 'Atribut khas kain, termasuk lebar dan GSM', 'Satuan dasar dan satuan transaksi'], 'tag'],
    'multi-cabang' => ['Multi-Branch', 'Pantau banyak cabang dari kantor pusat.', ['Struktur perusahaan, wilayah, cabang, dan gudang', 'Akses pengguna dibatasi per lokasi', 'Laporan konsolidasi'], 'branches'],
    'manajemen-gudang' => ['Warehouse', 'Kelola receiving, putaway, picking, dan dispatch.', ['Penerimaan dengan panjang aktual per roll', 'Penempatan dan perpindahan lokasi simpan', 'Picking list dan packing list', 'Verifikasi sebelum barang keluar'], 'warehouse'],
    'stock-transfer' => ['Stock Transfer', 'Distribusi barang antar-gudang dan cabang.', ['Permintaan dan persetujuan transfer', 'Status in-transit', 'Penerimaan parsial dan pencatatan selisih'], 'truck'],
    'purchasing' => ['Purchasing', 'Kelola PR, PO, supplier, dan penerimaan.', ['Purchase request dan purchase order', 'Persetujuan berdasarkan limit', 'Pencocokan penerimaan dengan PO', 'Retur pembelian'], 'clipboard'],
    'harga-promosi' => ['Pricing & Promotion', 'Harga retail, grosir, reseller, dan diskon.', ['Harga per cabang, pelanggan, atau periode', 'Batas diskon per peran', 'Harga transaksi disimpan sebagai riwayat'], 'percent'],
    'pelanggan' => ['Customer Management', 'Histori pembelian dan kelompok pelanggan.', ['Kelompok retail, grosir, dan reseller', 'Pelanggan walk-in tanpa profil lengkap', 'Riwayat pembelian'], 'users'],
    'laporan' => ['Reports & Analytics', 'Analisis penjualan, margin, dan persediaan.', ['Dashboard kantor pusat dan cabang', 'Kartu stok dan stok per roll', 'Estimasi margin dan valuasi persediaan', 'Ekspor laporan'], 'chart'],
];
