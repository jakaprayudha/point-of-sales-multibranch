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
    ];

    public static function all(): array
    {
        return [
            'overview' => ['Overview', [
                'dashboard' => ['Dashboard HO', 'chart', 1, 'Ringkasan kondisi seluruh perusahaan.', ['Penjualan hari ini, MTD, dan YTD', 'Estimasi gross profit', 'Nilai dan total panjang stok', 'Transfer dan PO yang tertunda'], true],
                'cabang' => ['Dashboard Cabang', 'store', 5, 'Ringkasan operasional untuk satu cabang.', ['Penjualan hari ini dan target', 'Stok cabang dan stok menipis', 'Transfer masuk dan keluar', 'Kasir aktif dan status closing']],
            ]],
            'sales' => ['Sales', [
                'pos' => ['POS', 'scan', 2, 'Layar kasir untuk penjualan kain dan produk lain.', ['Scan barcode produk atau roll', 'Input panjang kain dengan desimal', 'Pilih roll sumber, termasuk dari beberapa roll', 'Diskon sesuai hak akses', 'Pembayaran, split payment, dan struk']],
                'orders' => ['Sales Orders', 'clipboard', 2, 'Pesanan pelanggan sebelum barang diserahkan.', ['Pesanan grosir dan reseller', 'Reservasi stok untuk pesanan', 'Status pesanan']],
                'history' => ['Sales History', 'receipt', 2, 'Riwayat transaksi penjualan.', ['Pencarian transaksi', 'Cetak ulang struk dengan audit log', 'Void dengan alasan dan persetujuan']],
                'returns' => ['Returns', 'swap', 2, 'Retur penjualan penuh atau sebagian.', ['Merujuk transaksi asal', 'Pemeriksaan kondisi barang', 'Restock atau karantina', 'Refund atau store credit']],
            ]],
            'products' => ['Products', [
                'catalog' => ['Product Catalog', 'package', 1, 'Master data kain dan produk.', ['SKU, nama, kategori, dan brand', 'Bahan, lebar, dan GSM', 'Supplier utama dan foto produk', 'Status aktif']],
                'categories' => ['Categories', 'layers', 1, 'Kategori dan subkategori produk.', ['Struktur kategori bertingkat', 'Dipakai untuk filter dan laporan']],
                'variants' => ['Variants', 'tag', 1, 'Varian warna, motif, lebar, dan grade.', ['SKU unik per varian yang stoknya dibedakan', 'Satuan dasar dan satuan transaksi', 'Konversi meter, yard, dan centimeter']],
                'barcode' => ['Barcode', 'qr', 1, 'Barcode untuk produk dan roll.', ['Barcode per SKU', 'Barcode atau QR per roll', 'Cetak label']],
            ]],
            'inventory' => ['Inventory', [
                'overview' => ['Stock Overview', 'grid', 3, 'Posisi stok di semua lokasi.', ['Stok tersedia, reserved, dan in-transit', 'Stok rusak dan karantina', 'Stok menipis dan dead stock']],
                'ledger' => ['Stock Ledger', 'files', 3, 'Catatan setiap pergerakan stok.', ['Setiap perubahan stok memiliki referensi transaksi', 'Koreksi melalui reversal, bukan penghapusan', 'Kartu stok per SKU dan roll']],
                'rolls' => ['Roll Management', 'roll', 3, 'Pelacakan stok per roll.', ['Panjang awal, tersedia, dan terjual', 'Batch atau lot', 'Status dan lokasi roll']],
                'opname' => ['Stock Opname', 'check', 3, 'Penghitungan stok fisik.', ['Full, cycle, atau partial count', 'Scan barcode SKU dan roll', 'Alasan selisih dan persetujuan', 'Posting penyesuaian']],
                'reservations' => ['Stock Reservation', 'clock', 3, 'Reservasi stok untuk pesanan dan transfer.', ['Masa berlaku reservasi', 'Pelepasan otomatis atau manual']],
            ]],
            'warehouse' => ['Warehouse', [
                'receiving' => ['Receiving', 'package', 3, 'Penerimaan barang masuk gudang.', ['Penerimaan dari PO atau tanpa PO sesuai izin', 'Jumlah roll dan panjang aktual', 'Goods Receipt Note (GRN)']],
                'putaway' => ['Putaway', 'warehouse', 3, 'Penempatan barang ke lokasi simpan.', ['Scan lokasi dan roll', 'Histori perpindahan lokasi']],
                'picking' => ['Picking & Packing', 'clipboard', 3, 'Pengambilan barang untuk pesanan dan transfer.', ['Picking list', 'Pemilihan roll FIFO atau aturan perusahaan', 'Packing list']],
                'dispatch' => ['Dispatch', 'truck', 3, 'Pengeluaran barang dari gudang.', ['Scan sebelum barang keluar', 'Dokumen pengiriman', 'Petugas dan waktu dispatch']],
            ]],
            'purchasing' => ['Purchasing', [
                'requests' => ['Purchase Request', 'clipboard', 4, 'Permintaan pembelian dari cabang atau gudang.', ['Pilih SKU, kuantitas, dan lokasi tujuan', 'Pengajuan persetujuan']],
                'orders' => ['Purchase Orders', 'receipt', 4, 'Pesanan pembelian ke supplier.', ['Dibuat dari PR atau langsung', 'Harga, diskon, pajak, dan termin', 'Persetujuan berdasarkan limit']],
                'suppliers' => ['Suppliers', 'users', 4, 'Data pemasok.', ['Kontak, termin, dan rekening', 'Daftar produk yang disuplai']],
            ]],
            'transfers' => ['Transfers', [
                'requests' => ['Transfer Requests', 'swap', 3, 'Permintaan transfer antar-lokasi.', ['Lokasi asal dan tujuan', 'Persetujuan transfer', 'Status dari draft hingga diterima']],
                'in-transit' => ['In Transit', 'truck', 3, 'Barang yang sedang dalam perjalanan.', ['Stok tercatat sebagai in-transit', 'Roll tetap terlacak']],
                'receiving' => ['Transfer Receiving', 'check', 3, 'Penerimaan transfer di lokasi tujuan.', ['Penerimaan parsial', 'Selisih memerlukan alasan dan persetujuan']],
            ]],
            'customers' => ['Customers', [
                'list' => ['Customer List', 'users', 4, 'Data pelanggan.', ['Retail, grosir, dan reseller', 'Credit limit dan termin', 'Riwayat pembelian']],
                'groups' => ['Customer Groups', 'layers', 4, 'Kelompok pelanggan dan price group.', ['Harga khusus per kelompok']],
            ]],
            'finance' => ['Finance', [
                'cash' => ['Cash Management', 'cash', 2, 'Shift kasir dan kas.', ['Buka dan tutup shift', 'Kas masuk dan keluar', 'Rekonsiliasi dan selisih kas']],
                'receivables' => ['Receivables', 'trend', 4, 'Ringkasan piutang pelanggan.', ['Piutang per pelanggan', 'Penerimaan pembayaran']],
                'payables' => ['Payables', 'receipt', 4, 'Ringkasan hutang supplier.', ['Hutang per supplier', 'Jatuh tempo']],
            ]],
            'reports' => ['Reports', [
                'sales' => ['Sales Reports', 'chart', 5, 'Laporan penjualan.', ['Detail dan ringkasan penjualan', 'Per cabang, kasir, produk, dan kategori', 'Ekspor XLSX, CSV, dan PDF']],
                'inventory' => ['Inventory Reports', 'layers', 5, 'Laporan persediaan.', ['Stock on hand dan kartu stok', 'Stok per roll dan batch', 'Selisih opname dan valuasi']],
                'margin' => ['Margin Reports', 'percent', 5, 'Laporan margin.', ['Gross margin per kategori dan produk']],
                'branches' => ['Branch Performance', 'branches', 5, 'Perbandingan kinerja cabang.', ['Penjualan dan target per cabang', 'Perbandingan antar-wilayah']],
            ]],
            'admin' => ['Administration', [
                'branches' => ['Branches & Warehouses', 'pin', 1, 'Struktur organisasi dan lokasi stok.', ['Wilayah, cabang, dan gudang', 'Lokasi stok per cabang', 'Tipe lokasi, termasuk transit dan karantina']],
                'users' => ['Users & Roles', 'users', 1, 'Pengguna, peran, dan hak akses.', ['Tambah dan nonaktifkan pengguna', 'Peran sesuai PRD', 'Permission per modul, aksi, dan lokasi']],
                'pricing' => ['Pricing & Promotions', 'percent', 4, 'Harga dan promosi.', ['Price list per cabang, pelanggan, atau periode', 'Diskon dan voucher', 'Histori perubahan harga']],
                'approvals' => ['Approval Settings', 'shield', 5, 'Aturan persetujuan.', ['Limit diskon, void, dan penyesuaian stok', 'Alur persetujuan bertingkat']],
                'settings' => ['System Settings', 'grid', 1, 'Pengaturan sistem.', ['Profil perusahaan', 'Nomor dokumen', 'Presisi desimal dan satuan dasar']],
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
        ];
    }

    public static function href(string $group, string $item): string
    {
        return $group === 'overview' && $item === 'dashboard' ? '/app/dashboard' : "/app/$group/$item";
    }
}
