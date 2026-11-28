<?php
declare(strict_types=1);

/**
 * Struktur menu aplikasi sesuai PRD 16.2.
 * Setiap item punya permission "{grup}.{item}.view". Super Admin memiliki "*".
 * 'ready' => true menandai halaman yang sudah berfungsi; sisanya menampilkan rencana modul.
 */
final class Modules
{
    public const PHASES = [
        1 => 'Foundation',
        2 => 'POS & Sales',
        3 => 'Inventory & Warehouse',
        4 => 'Purchasing & Pricing',
        5 => 'HO Analytics & Controls',
        6 => 'Enterprise Expansion',
        7 => 'Store Operations & Growth',
        8 => 'Finance & Customer Care',
        9 => 'Controls & Growth II',
        10 => 'Finance & Channels III',
    ];

    /**
     * Jenis lokasi tempat menu tersedia: 'store' (cabang, penjualan), 'warehouse' (gudang, pembelian & stok),
     * atau 'both'. Menu tanpa entri adalah menu kantor pusat (master data, administrasi, laporan gabungan).
     * Kunci "grup.item" lebih spesifik daripada kunci "grup".
     */
    public const LOCATION = [
        'sales' => 'store',
        'customers' => 'store',
        'finance.cash' => 'store',
        'finance.expenses' => 'both',
        'finance.closing' => 'store',
        'finance.deposits' => 'store',
        'reports.sales' => 'store',
        'reports.staff' => 'store',
        'purchasing' => 'warehouse',
        'purchasing.requests' => 'both',
        'purchasing.consignment' => 'both',
        'inventory' => 'both',
        'warehouse' => 'warehouse',
        'reports.inventory' => 'both',
        'transfers' => 'both',
        'overview.cabang' => 'both',
        'overview.attendance' => 'both',
    ];

    public const LOCATION_LABELS = ['store' => 'Cabang', 'warehouse' => 'Gudang', 'both' => 'Cabang & gudang'];

    public static function location(string $group, string $item): ?string
    {
        return self::LOCATION["$group.$item"] ?? self::LOCATION[$group] ?? null;
    }

    public static function all(): array
    {
        return [
            // Khusus Super Admin (vendor). Admin HO tidak diberi permission platform.*.
            'platform' => ['Platform Vendor', [
                'dashboard' => ['Dashboard Vendor', 'chart', 1, 'Ringkasan platform: perusahaan, pengguna, dan aktivitas akun.', [], true],
                'companies' => ['Perusahaan Klien', 'store', 1, 'Daftar perusahaan pengguna Joinner POS.', ['Tambah perusahaan klien', 'Aktifkan atau nonaktifkan perusahaan', 'Jumlah cabang dan pengguna'], true],
                'branches' => ['Cabang', 'pin', 1, 'Cabang dan gudang seluruh perusahaan klien (hanya lihat).', ['Filter per perusahaan', 'Status dan jumlah admin cabang'], true],
                'admins' => ['Admin Head Office', 'shield', 1, 'Akun Admin Head Office untuk setiap perusahaan klien.', ['Buat Admin HO dengan password awal', 'Kirim link reset password', 'Aktifkan atau nonaktifkan akun'], true],
                'users' => ['Semua Pengguna', 'users', 1, 'Seluruh akun pengguna di semua perusahaan.', ['Filter perusahaan, peran, dan status', 'Kirim link reset password', 'Aktifkan atau nonaktifkan akun'], true],
                'audit' => ['Audit Log', 'files', 1, 'Riwayat aktivitas akun dan administrasi (tanpa transaksi bisnis).', ['Login, logout, dan perubahan password', 'Perubahan perusahaan, cabang, dan pengguna'], true],
                'health' => ['System Health', 'shield', 6, 'Kesiapan server, backup database, dan tugas terjadwal.', ['Cek PHP, ekstensi, HTTPS, folder, dan migrasi', 'Backup database terkompresi', 'Status cron harian'], true],
            ]],
            'overview' => ['Overview', [
                'dashboard' => ['Dashboard HO', 'chart', 1, 'Ringkasan kondisi seluruh perusahaan.', ['Penjualan hari ini, MTD, dan YTD', 'Estimasi gross profit', 'Nilai dan total panjang stok', 'Transfer dan PO yang tertunda'], true],
                'attendance' => ['Attendance & Schedule', 'clock', 10, 'Absensi QR di lokasi, jadwal shift, dan rekap penggajian.', ['Absen masuk/pulang dengan memindai QR di lokasi', 'Jadwal mingguan dan keterlambatan', 'Wajib absen sebelum buka shift kasir (opsional)', 'Rekap hari, jam, terlambat, upah harian, dan komisi'], true],
                'cabang' => ['Dashboard Lokasi', 'store', 1, 'Ringkasan operasional untuk satu cabang atau gudang.', ['Cabang: penjualan, transaksi, dan kas', 'Gudang: stok, penerimaan, dan pengiriman', 'Transfer masuk dan keluar'], true],
            ]],
            'sales' => ['Sales', [
                'pos' => ['POS', 'scan', 2, 'Layar kasir untuk penjualan kain dan produk lain.', ['Scan barcode produk atau roll', 'Input panjang kain dengan desimal', 'Pilih roll sumber, termasuk dari beberapa roll', 'Diskon sesuai hak akses', 'Pembayaran, split payment, dan struk'], true],
                'tailoring' => ['Tailoring Orders', 'clipboard', 10, 'Order jahit dan konveksi ringan.', ['Ukuran, asal kain, penjahit, dan tanggal jadi', 'Alur: potong → jahit → finishing → siap diambil', 'Kabari pelanggan lewat WhatsApp', 'Tagihan kain & ongkos lewat POS (struk terkait)'], true],
                'orders' => ['Sales Orders', 'clipboard', 2, 'Pesanan pelanggan sebelum barang diserahkan.', ['Reservasi stok per roll', 'Uang muka', 'Selesaikan di POS'], true],
                'history' => ['Sales History', 'receipt', 2, 'Riwayat transaksi penjualan.', ['Pencarian transaksi', 'Cetak ulang struk dengan audit log', 'Void dengan alasan dan persetujuan'], true],
                'sync' => ['Offline Sync', 'clock', 6, 'Sinkronisasi transaksi POS offline dan antrean rekonsiliasi.', ['POS tetap berjalan saat internet putus', 'Transaksi tersimpan terenkripsi di perangkat', 'Konflik stok masuk antrean rekonsiliasi'], true],
                'returns' => ['Returns', 'swap', 2, 'Retur penjualan penuh atau sebagian.', ['Merujuk transaksi asal', 'Kondisi baik kembali ke roll asal', 'Barang rusak tidak masuk stok', 'Refund proporsional termasuk diskon'], true],
            ]],
            'products' => ['Products', [
                'catalog' => ['Product Catalog', 'package', 1, 'Master data kain dan produk.', ['Tambah dan ubah produk beserta varian', 'Bahan, lebar, GSM, brand, dan supplier utama', 'Foto produk', 'Mode jual per meter atau per pcs'], true],
                'categories' => ['Categories', 'layers', 1, 'Kategori dan subkategori produk.', ['Kategori dua tingkat', 'Aktif / nonaktif', 'Jumlah produk per kategori'], true],
                'variants' => ['Variants', 'tag', 1, 'Varian warna, motif, lebar, dan grade.', ['SKU unik per varian', 'Barcode otomatis (EAN-13 internal)', 'Harga dan stok per varian'], true],
                'barcode' => ['Barcode', 'qr', 1, 'Barcode untuk produk dan roll.', ['Label varian dengan harga', 'Label per roll', 'Ukuran thermal dan A4'], true],
            ]],
            'inventory' => ['Inventory', [
                'overview' => ['Stock Overview', 'grid', 3, 'Posisi stok di semua lokasi.', ['Stok tersedia, reserved, dan in-transit', 'Stok rusak dan karantina', 'Stok menipis dan dead stock'], true],
                'ledger' => ['Stock Ledger', 'files', 3, 'Catatan setiap pergerakan stok.', ['Setiap perubahan stok memiliki referensi transaksi', 'Koreksi melalui reversal, bukan penghapusan', 'Kartu stok per SKU dan roll'], true],
                'remnants' => ['Remnants', 'roll', 8, 'Kain sisa dan susut potong.', ['Roll pendek ditandai kain sisa', 'Harga kain sisa otomatis di POS', 'Susut potong per produk'], true],
                'rolls' => ['Roll Management', 'roll', 3, 'Pelacakan stok per roll.', ['Panjang awal, tersedia, dan terjual', 'Batch atau lot', 'Status dan lokasi roll'], true],
                'opname' => ['Stock Opname', 'check', 3, 'Penghitungan stok fisik.', ['Full, cycle, atau partial count', 'Scan barcode SKU dan roll', 'Alasan selisih dan persetujuan', 'Posting penyesuaian'], true],
                'rebalance' => ['Stock Rebalancing', 'swap', 10, 'Pindahkan stok dari cabang yang kelebihan ke cabang yang hampir habis.', ['Laju jual 30 hari per warna/motif', 'Cakupan hari stok per cabang', 'Buat permintaan transfer dari saran', 'Ringkasan mingguan ke kantor pusat'], true],
                'forecast' => ['Demand Forecast', 'trend', 6, 'Proyeksi kebutuhan stok per cabang dan saran isi ulang.', ['Rata-rata tertimbang, tren, dan pola harian', 'Safety stock dan titik pesan ulang', 'Buat transfer atau PO dari saran'], true],
                'reservations' => ['Stock Reservation', 'clock', 3, 'Reservasi stok untuk pesanan dan transfer.', ['Masa berlaku reservasi', 'Pelepasan otomatis atau manual'], true],
            ]],
            'warehouse' => ['Warehouse', [
                'receiving' => ['Receiving', 'package', 3, 'Penerimaan barang masuk gudang.', ['Penerimaan dari PO atau tanpa PO sesuai izin', 'Jumlah roll dan panjang aktual', 'Goods Receipt Note (GRN)'], true],
                'putaway' => ['Putaway', 'warehouse', 3, 'Penempatan barang ke lokasi simpan.', ['Scan lokasi dan roll', 'Histori perpindahan lokasi'], true],
                'picking' => ['Picking & Packing', 'clipboard', 3, 'Pengambilan barang untuk pesanan dan transfer.', ['Picking list', 'Pemilihan roll FIFO atau aturan perusahaan', 'Packing list'], true],
                'bins' => ['Bin Locations', 'grid', 6, 'Master lokasi rak per gudang.', ['Zona dan kapasitas roll', 'Okupansi per rak', 'Putaway hanya ke rak terdaftar'], true],
                'cycle' => ['Cycle Count', 'check', 6, 'Jadwal hitung siklus berdasarkan kelas ABC.', ['Kelas A/B/C dari nilai penjualan', 'Jatuh tempo hitung per barang', 'Buat opname siklus sekali klik'], true],
                'dispatch' => ['Dispatch', 'truck', 3, 'Pengeluaran barang dari gudang.', ['Scan sebelum barang keluar', 'Dokumen pengiriman', 'Petugas dan waktu dispatch'], true],
            ]],
            'purchasing' => ['Purchasing', [
                'requests' => ['Purchase Request', 'clipboard', 4, 'Permintaan pembelian dari cabang atau gudang.', ['Pilih SKU, kuantitas, dan lokasi tujuan', 'Pengajuan persetujuan'], true],
                'orders' => ['Purchase Orders', 'receipt', 4, 'Pesanan pembelian ke supplier.', ['Dibuat dari PR atau langsung', 'Harga, diskon, pajak, dan termin', 'Persetujuan berdasarkan limit'], true],
                'consignment' => ['Consignment', 'layers', 8, 'Barang titipan supplier.', ['Produk titipan tidak menjadi hutang saat diterima', 'Tagihan konsinyasi dari barang yang laku', 'Dibayar lewat Payables'], true],
                'returns' => ['Purchase Returns', 'swap', 6, 'Retur barang ke supplier.', ['Roll rusak atau salah kirim keluar dari gudang', 'Potong hutang atau uang kembali', 'Nota retur untuk supplier'], true],
                'suppliers' => ['Suppliers', 'users', 4, 'Data pemasok.', ['Kontak, termin, dan rekening', 'Daftar produk yang disuplai'], true],
            ]],
            'transfers' => ['Transfers', [
                'requests' => ['Transfer Requests', 'swap', 3, 'Permintaan transfer antar-lokasi.', ['Lokasi asal dan tujuan', 'Persetujuan transfer', 'Status dari draft hingga diterima'], true],
                'in-transit' => ['In Transit', 'truck', 3, 'Barang yang sedang dalam perjalanan.', ['Stok tercatat sebagai in-transit', 'Roll tetap terlacak'], true],
                'receiving' => ['Transfer Receiving', 'check', 3, 'Penerimaan transfer di lokasi tujuan.', ['Penerimaan parsial', 'Selisih memerlukan alasan dan persetujuan'], true],
            ]],
            'customers' => ['Customers', [
                'list' => ['Customer List', 'users', 4, 'Data pelanggan.', ['Retail, grosir, dan reseller', 'Credit limit dan termin', 'Riwayat pembelian'], true],
                'groups' => ['Customer Groups', 'layers', 4, 'Kelompok pelanggan dan price group.', ['Harga khusus per kelompok'], true],
                'loyalty' => ['Loyalty', 'percent', 7, 'Poin, tingkatan member, dan voucher ulang tahun.', ['Poin dari belanja, ditukar sebagai pembayaran di POS', 'Tingkatan member berdasarkan belanja 12 bulan', 'Voucher ulang tahun otomatis', 'Poin kedaluwarsa'], true],
            ]],
            'finance' => ['Finance', [
                'cash' => ['Cash Management', 'cash', 2, 'Shift kasir dan kas.', ['Buka dan tutup shift', 'Kas masuk dan keluar', 'Rekonsiliasi dan selisih kas'], true],
                'expenses' => ['Expenses', 'cash', 7, 'Biaya operasional per lokasi.', ['Listrik, sewa, gaji harian, ongkir, perlengkapan', 'Kas keluar dari laci kasir mengurangi kas shift', 'Total per kategori dan masuk jurnal'], true],
                'pph' => ['PPh Final UMKM', 'files', 9, 'PPh Final 0,5% untuk pengusaha non-PKP.', ['Omzet bruto bulanan dan kumulatif', 'Bebas Rp 500 juta untuk orang pribadi', 'Pengingat setor tanggal 15', 'Catat NTPN'], true],
                'tax' => ['Tax Invoices', 'files', 8, 'PPN dan faktur pajak keluaran.', ['Ringkasan PPN per periode', 'Faktur untuk pembeli ber-NPWP', 'Ekspor XML impor Coretax', 'PPN keluaran terpisah di jurnal'], true],
                'bank' => ['Bank Reconciliation', 'swap', 10, 'Cocokkan mutasi rekening dengan transaksi.', ['Impor CSV mutasi BCA, Mandiri, BRI, BNI', 'Cocok otomatis: transfer, setoran, setelmen QRIS/kartu, bayar supplier, biaya', 'Dokumen sistem yang belum masuk bank', 'Biaya admin, MDR, dan bunga ke jurnal'], true],
                'deposits' => ['Bank Deposits', 'swap', 8, 'Setoran kas cabang ke bank.', ['Kas belum disetor per cabang', 'Setoran dicatat cabang, diverifikasi kantor pusat', 'Masuk jurnal kas → bank'], true],
                'closing' => ['Daily Closing', 'check', 7, 'Laporan tutup harian per cabang.', ['Penjualan, metode bayar, retur, void, biaya', 'Kas laci semua shift: seharusnya vs dihitung', 'Kirim ke kantor pusat; HO melihat cabang yang belum tutup'], true],
                'receivables' => ['Receivables', 'trend', 4, 'Ringkasan piutang pelanggan.', ['Piutang per pelanggan', 'Penerimaan pembayaran'], true],
                'payables' => ['Payables', 'receipt', 4, 'Ringkasan hutang supplier.', ['Hutang per supplier', 'Jatuh tempo'], true],
                'journal' => ['Accounting Export', 'files', 6, 'Jurnal otomatis untuk software akuntansi.', ['Penjualan, HPP, pembelian, kas, piutang, hutang, persediaan', 'Pemetaan kode akun', 'Ekspor XLSX/CSV untuk Accurate, Jurnal.id, Zahir'], true],
            ]],
            'reports' => ['Reports', [
                'sales' => ['Sales Reports', 'chart', 5, 'Laporan penjualan.', ['Detail dan ringkasan penjualan', 'Per cabang, kasir, produk, kategori, dan metode bayar', 'Retur, shift kasir, dan pelanggan', 'Ekspor XLSX, CSV, dan PDF'], true],
                'inventory' => ['Inventory Reports', 'layers', 5, 'Laporan persediaan.', ['Stock on hand dan valuasi', 'Stok per roll dan batch, umur stok', 'Slow moving, dead stock, dan selisih opname', 'Transfer, pembelian, dan kinerja supplier'], true],
                'margin' => ['Margin Reports', 'percent', 5, 'Laporan margin.', ['Gross margin per kategori, produk, cabang, dan hari', 'Cakupan HPP per baris penjualan'], true],
                'custom' => ['Custom Reports', 'files', 10, 'Laporan dengan kolom dan filter pilihan, dikirim terjadwal.', ['Pilih laporan dasar, kolom, filter, dan urutan', 'Simpan dan buka kapan saja', 'Kirim otomatis harian/mingguan/bulanan', 'Email (tabel) atau WhatsApp (ringkasan + tautan)'], true],
                'risk' => ['Cashier Risk', 'shield', 9, 'Pola transaksi kasir yang tidak wajar.', ['Void, diskon manual, refund tunai, kas kurang', 'Dibanding rekan satu cabang', 'Peringatan mingguan ke kantor pusat'], true],
                'financials' => ['Financial Statements', 'chart', 8, 'Laba rugi dan neraca sederhana.', ['Laba rugi per bulan, per cabang', 'Neraca per tanggal', 'Dari jurnal otomatis'], true],
                'staff' => ['Staff Performance', 'users', 7, 'Target dan komisi per kasir/sales.', ['Penjualan bersih per staf per bulan', 'Target bulanan dan proyeksi', 'Komisi dasar dan bonus target', 'Kasir dan sales melihat kinerjanya sendiri'], true],
                'branches' => ['Branch Performance', 'branches', 5, 'Perbandingan kinerja cabang.', ['Penjualan, margin, dan target per cabang', 'Pertumbuhan dibanding periode sebelumnya', 'Ringkasan per wilayah'], true],
            ]],
            'admin' => ['Administration', [
                'branches' => ['Branches & Warehouses', 'pin', 1, 'Struktur organisasi dan lokasi stok.', ['Buka cabang dan gudang', 'Admin Cabang per cabang', 'Wilayah dan status lokasi'], true],
                'users' => ['Users & Roles', 'users', 1, 'Pengguna, peran, dan hak akses.', ['Tambah, ubah, dan nonaktifkan pengguna', 'Peran bawaan: Admin Cabang, Kasir, Sales, Auditor, dan lainnya', 'Permission lihat / kelola per menu', 'Batas diskon per peran'], true],
                'pricing' => ['Pricing & Promotions', 'percent', 4, 'Harga dan promosi.', ['Price list per cabang, pelanggan, atau periode', 'Diskon dan voucher', 'Histori perubahan harga'], true],
                'approvals' => ['Approval Settings', 'shield', 5, 'Aturan dan kotak persetujuan.', ['Limit PO, void, diskon, dan koreksi stok', 'Persetujuan dua tingkat: lokasi → kantor pusat', 'Semua dokumen yang menunggu persetujuan'], true],
                'audit' => ['Audit Trail', 'files', 5, 'Jejak aktivitas pengguna di perusahaan.', ['Filter pengguna, kategori, lokasi, dan periode', 'Detail perubahan setiap aksi', 'Ekspor CSV'], true],
                'import' => ['Data Import', 'files', 7, 'Impor data awal dari Excel atau CSV.', ['Produk & varian, harga, stok awal roll/pcs', 'Pelanggan dan supplier', 'Pratinjau kesalahan per baris sebelum disimpan', 'Template siap isi'], true],
                'archive' => ['Data Archive', 'layers', 9, 'Arsip transaksi lama agar sistem tetap cepat.', ['Pindahkan penjualan lebih dari 24 bulan ke arsip', 'Laporan keuangan tetap utuh (jurnal ringkasan)', 'Cari struk lama di arsip'], true],
                'integrations' => ['Integrations & API', 'swap', 6, 'Kanal e-commerce dan marketplace.', ['Kunci API untuk toko online', 'API stok, harga, dan pesanan', 'Impor pesanan marketplace dari CSV'], true],
                'settings' => ['System Settings', 'grid', 1, 'Pengaturan sistem.', ['Profil perusahaan untuk struk', 'Awalan nomor dokumen', 'Presisi panjang dan satuan default', 'Batas hari retur'], true],
            ]],
        ];
    }

    /** @return array{group: string, groupLabel: string, item: array}|null */
    public static function find(string $group, string $item): ?array
    {
        $all = self::all();
        if (!isset($all[$group][1][$item])) {
            return null;
        }
        [$label, $icon, $phase, $desc, $features] = $all[$group][1][$item];
        return [
            'group' => $group,
            'groupLabel' => $all[$group][0],
            'slug' => $item,
            'label' => $label,
            'icon' => $icon,
            'phase' => $phase,
            'description' => $desc,
            'features' => $features,
            'permission' => "$group.$item.view",
            'ready' => !empty($all[$group][1][$item][5]),
            'location' => self::location($group, $item),
        ];
    }

    /** Grup modul operasional (semua kecuali platform), untuk permission peran perusahaan. */
    public static function clientGroups(): array
    {
        return array_values(array_diff(array_keys(self::all()), ['platform']));
    }

    public static function href(string $group, string $item): string
    {
        return $item === 'dashboard' && in_array($group, ['overview', 'platform'], true) ? '/app/dashboard' : "/app/$group/$item";
    }
}
