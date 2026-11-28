<?php
declare(strict_types=1);

/**
 * Bantuan di aplikasi: ringkasan, langkah kerja, dan tanya-jawab per modul, plus tur terpandu
 * untuk layar yang paling sering dipakai. Modul tanpa topik khusus memakai deskripsi dan fitur
 * dari Modules::all().
 */
final class Help
{
    /** @var array<string, array{summary:string, steps:list<string>, faq?:list<array{0:string,1:string}>}> */
    public const TOPICS = [
        'overview.dashboard' => [
            'summary' => 'Ringkasan penjualan, stok, kas, dan dokumen yang menunggu, untuk lokasi atau wilayah yang sedang dipilih.',
            'steps' => ['Pilih lokasi di topbar untuk melihat satu cabang, atau "Semua lokasi" untuk kantor pusat.', 'Klik angka atau kartu untuk membuka laporan rinciannya.', 'Tekan "Diperbarui ↻" untuk menghitung ulang angka sekarang.'],
            'faq' => [['Kenapa angka hari ini belum berubah?', 'Dashboard disimpan sementara beberapa menit agar cepat. Tekan "Diperbarui ↻" untuk menghitung ulang.']],
        ],
        'sales.pos' => [
            'summary' => 'Layar kasir: scan atau cari barang, isi panjang kain, pilih pelanggan, lalu bayar.',
            'steps' => ['Buka shift dengan modal laci bila belum ada shift berjalan.', 'Scan barcode/kode roll, atau ketik nama, SKU, atau warna lalu pilih varian.', 'Isi panjang (bisa desimal) atau jumlah, pilih roll sumber bila perlu, lalu "Tambah ke keranjang".', 'Pilih pelanggan agar harga khusus, poin, dan saldo berlaku.', 'Pilih metode bayar (bisa lebih dari satu), lalu tekan Bayar atau F9.'],
            'faq' => [
                ['Koneksi putus saat transaksi?', 'POS tetap bisa menjual tunai. Transaksi disimpan di perangkat dan dikirim otomatis saat online.'],
                ['Pelanggan tukar barang?', 'Buat retur dengan pilihan "Tukar barang"; kreditnya otomatis masuk ke transaksi pengganti di POS.'],
                ['Kapan harga roll utuh dipakai?', 'Bila seluruh roll yang belum pernah dipotong dibeli sekaligus dan varian punya harga roll.'],
            ],
        ],
        'sales.returns' => [
            'summary' => 'Retur barang dari pelanggan dengan pengembalian tunai, ke saldo pelanggan, atau tukar barang.',
            'steps' => ['Cari struk asal, pilih barang dan jumlah yang dikembalikan.', 'Tentukan kondisi barang: kembali ke stok atau rusak.', 'Pilih cara pengembalian: tunai, saldo pelanggan, atau tukar barang.'],
        ],
        'sales.orders' => [
            'summary' => 'Pesanan pelanggan dengan DP: stok dicadangkan sampai barang diambil.',
            'steps' => ['Buat pesanan, isi barang dan tanggal ambil.', 'Terima DP bila ada.', 'Tandai siap diambil, lalu selesaikan di POS saat pelanggan datang.'],
        ],
        'products.catalog' => [
            'summary' => 'Master produk: kain dijual per panjang (roll), barang lain per pcs, jasa tanpa stok.',
            'steps' => ['Tambah produk, pilih kategori dan mode jual.', 'Isi varian (warna/motif) dengan SKU, harga, dan bila perlu harga roll utuh.', 'Cetak label barcode atau QR dari menu Barcode.'],
            'faq' => [['Banyak produk sekaligus?', 'Gunakan Administration → Data Import dengan template Excel.']],
        ],
        'inventory.opname' => [
            'summary' => 'Stok opname: hitung fisik per lokasi dan cocokkan dengan sistem.',
            'steps' => ['Buat sesi opname untuk lokasi dan kategori.', 'Hitung dengan HP (scan kode roll) atau isi lembar hitung.', 'Tinjau selisih, lalu posting; penyesuaian di atas batas butuh persetujuan.'],
        ],
        'warehouse.receiving' => [
            'summary' => 'Penerimaan barang dari PO: setiap roll dicatat panjang dan batch-nya.',
            'steps' => ['Pilih PO yang disetujui.', 'Isi panjang tiap roll atau jumlah pcs yang diterima.', 'Simpan, lalu cetak label roll dan taruh di rak (putaway).'],
        ],
        'transfers.requests' => [
            'summary' => 'Perpindahan stok antar-lokasi: diminta, disetujui, dipicking, dikirim, lalu diterima.',
            'steps' => ['Lokasi tujuan membuat permintaan.', 'Lokasi asal menyetujui dan melakukan picking roll.', 'Kirim, lalu lokasi tujuan menerima dan mencatat selisih bila ada.'],
            'faq' => [['Layar besar untuk gudang?', 'Buka "Layar antrean (TV)" dari halaman ini; tampilan diperbarui tiap 30 detik.']],
        ],
        'purchasing.orders' => [
            'summary' => 'Purchase order ke supplier, dengan persetujuan sesuai batas nilai.',
            'steps' => ['Buat PO dari permintaan pembelian atau langsung.', 'PO di atas batas menunggu persetujuan (bisa lewat tautan WhatsApp).', 'Barang diterima di Warehouse → Receiving.'],
        ],
        'finance.cash' => [
            'summary' => 'Shift kasir dan kas laci: buka dengan modal, tutup dengan hitung uang fisik.',
            'steps' => ['Buka shift dan isi modal awal.', 'Catat kas masuk/keluar di luar penjualan.', 'Tutup shift: hitung uang per pecahan; selisih tercatat otomatis.'],
        ],
        'finance.pph' => [
            'summary' => 'PPh Final UMKM 0,5% dari omzet bruto bulanan, dengan pengingat setor.',
            'steps' => ['Atur jenis wajib pajak (badan atau orang pribadi).', 'Setor paling lambat tanggal 15 bulan berikutnya.', 'Catat NTPN di sini agar jurnal dan status lengkap.'],
        ],
        'customers.list' => [
            'summary' => 'Data pelanggan: riwayat belanja, piutang, poin, saldo, dan harga khusus.',
            'steps' => ['Cari pelanggan dari nama atau nomor HP.', 'Buka detail untuk isi ulang saldo atau mengatur harga khusus.'],
        ],
        'reports.risk' => [
            'summary' => 'Penanda kasir yang void, diskon, atau selisih kasnya jauh di atas rekan di cabang yang sama.',
            'steps' => ['Pilih periode.', 'Buka kasir bertanda "periksa" untuk melihat transaksinya.', 'Tanda bukan bukti kecurangan; gunakan sebagai bahan pengecekan.'],
        ],
        'admin.import' => [
            'summary' => 'Impor data awal dari Excel atau CSV dengan pratinjau kesalahan per baris.',
            'steps' => ['Pilih jenis data dan unduh templatenya.', 'Isi di Excel, lalu unggah.', 'Periksa pratinjau; data disimpan hanya bila semua baris valid.'],
        ],
    ];

    /** Tur terpandu: selektor elemen di halaman + judul + penjelasan. Elemen yang tidak ada dilewati. */
    public const TOURS = [
        'sales.pos' => [
            ['#pos-q', 'Cari atau scan', 'Scan barcode atau kode roll di sini. Bisa juga ketik nama, SKU, atau warna.'],
            ['#cart', 'Keranjang', 'Barang yang ditambahkan muncul di sini. Ketuk baris untuk mengubah atau menghapus.'],
            ['#customer', 'Pelanggan', 'Pilih pelanggan agar harga khusus, poin, dan saldonya berlaku. Kosongkan untuk walk-in.'],
            ['#pay-methods', 'Metode bayar', 'Pilih tunai, transfer, QRIS, atau lainnya. Bisa digabung (split payment).'],
            ['#pay-btn', 'Bayar', 'Tekan Bayar atau F9. Struk bisa dicetak setelah transaksi berhasil.'],
        ],
        'overview.dashboard' => [
            ['.topbar .branch-switch', 'Pilih lokasi', 'Lihat data satu cabang/gudang atau semua lokasi sekaligus.'],
            ['.stats', 'Angka utama', 'Penjualan, laba kotor, dan stok untuk lokasi yang dipilih.'],
            ['.bell', 'Notifikasi', 'Dokumen yang menunggu persetujuan, stok menipis, dan peringatan lainnya.'],
            ['[data-help-open]', 'Bantuan', 'Buka panduan untuk halaman yang sedang Anda lihat kapan saja.'],
        ],
        'products.catalog' => [
            ['.page-title .title-actions', 'Tambah produk', 'Buat produk baru atau impor banyak produk sekaligus.'],
            ['.filters', 'Cari & saring', 'Cari berdasarkan nama/SKU dan saring per kategori.'],
        ],
    ];

    public static function key(?array $module): ?string
    {
        if (!$module || empty($module['group']) || empty($module['slug'])) {
            return null;
        }
        return $module['group'] . '.' . $module['slug'];
    }

    /** Topik untuk satu modul; tanpa topik khusus memakai deskripsi + fitur modul. */
    public static function topic(string $key): ?array
    {
        [$g, $i] = array_pad(explode('.', $key, 2), 2, '');
        $all = Modules::all();
        $m = $all[$g][1][$i] ?? null;
        if ($m === null) {
            return null;
        }
        $t = self::TOPICS[$key] ?? ['summary' => $m[3], 'steps' => $m[4]];
        return $t + ['title' => $m[0], 'group' => $all[$g][0], 'key' => $key, 'faq' => [], 'tour' => isset(self::TOURS[$key])];
    }

    /** Daftar topik yang boleh dilihat pengguna, opsional dicari. */
    public static function search(string $q): array
    {
        $q = mb_strtolower(trim($q));
        $out = [];
        foreach (Modules::all() as $g => [, $items]) {
            if ($g === 'platform') {
                continue;
            }
            foreach ($items as $i => $_) {
                if (!Auth::can("$g.$i.view")) {
                    continue;
                }
                $t = self::topic("$g.$i");
                if ($t === null) {
                    continue;
                }
                $hay = mb_strtolower($t['title'] . ' ' . $t['summary'] . ' ' . implode(' ', $t['steps']) . ' ' . implode(' ', array_merge([], ...$t['faq'])));
                if ($q === '' || str_contains($hay, $q)) {
                    $out[] = $t;
                }
            }
        }
        return $out;
    }

    /** URL halaman modul untuk tautan "buka" dari pusat bantuan. */
    public static function href(string $key): string
    {
        [$g, $i] = explode('.', $key, 2);
        return Modules::href($g, $i);
    }
}
