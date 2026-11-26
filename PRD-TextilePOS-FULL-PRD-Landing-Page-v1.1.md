# PRODUCT REQUIREMENT DOCUMENT (PRD)

# TEXTILE POS --- MULTI-BRANCH RETAIL & WAREHOUSE MANAGEMENT

  ---------------------------------------------------------------------
  Informasi                          Detail
  ---------------------------------- ----------------------------------
  Produk                             TextilePOS

  Kategori                           Retail POS, Inventory, Warehouse &
                                     Multi-Branch ERP

  Versi                              1.0 --- MVP

  Tanggal                            26 November 2026

  Platform                           Responsive Web Application

  Target                             Distributor dan retailer
                                     kain/tekstil dengan gudang pusat
                                     dan puluhan cabang

  Status                             Draft for Product Discovery
  ---------------------------------------------------------------------

------------------------------------------------------------------------

# 1. Product Overview

## 1.1 Latar Belakang

Bisnis tekstil memiliki karakteristik persediaan yang berbeda dari
retail barang satuan. Kain dapat dijual berdasarkan meter, yard, roll,
potong, atau satuan lain. Satu produk dapat memiliki variasi warna,
motif, lebar, bahan, grade, batch, serta panjang aktual per roll yang
berbeda.

Perusahaan dengan gudang pusat dan puluhan cabang membutuhkan sistem
terpusat untuk mengelola pembelian, penerimaan, persediaan, transfer
antar-lokasi, penjualan kasir, pemotongan kain, retur, harga, dan
laporan konsolidasi.

TextilePOS mengintegrasikan aktivitas kantor pusat, gudang, dan toko
dalam satu platform. Kantor pusat dapat memantau seluruh cabang,
sementara pengguna cabang hanya mengakses data sesuai kewenangannya.

## 1.2 Visi Produk

Menjadi platform operasional retail tekstil multi-cabang yang akurat
dalam pengukuran stok kain, cepat dalam transaksi penjualan, dan
transparan dalam pengendalian persediaan seluruh lokasi.

## 1.3 Tujuan Bisnis

1.  Menyatukan data produk, harga, pelanggan, supplier, dan stok seluruh
    cabang.
2.  Mengurangi selisih stok sistem dengan stok fisik.
3.  Mengendalikan stok kain berdasarkan meter, roll, batch, warna, dan
    motif.
4.  Mempercepat transaksi kasir dan proses pemotongan kain.
5.  Mengelola pembelian dan distribusi stok dari gudang pusat ke cabang.
6.  Menyediakan laporan penjualan, margin, persediaan, dan performa
    cabang.
7.  Meningkatkan traceability setiap pergerakan barang dan perubahan
    stok.

## 1.4 Prinsip Produk

-   Centralized Control --- kebijakan dan master data dikelola HO.
-   Branch Autonomy --- cabang menjalankan transaksi sesuai hak akses.
-   Textile-Aware Inventory --- stok dapat dicatat per roll dan satuan
    panjang.
-   Traceable Inventory --- setiap perubahan stok memiliki referensi
    transaksi.
-   Multi-Location Visibility --- stok dan penjualan dapat dipantau
    lintas lokasi.
-   Configurable Operations --- harga, satuan, approval, dan workflow
    dapat dikonfigurasi.

------------------------------------------------------------------------

# 2. Product Scope

## 2.1 Modul Utama

  ---------------------------------------------------------------------
  Modul                              Deskripsi
  ---------------------------------- ----------------------------------
  Organization & Branch              Struktur perusahaan, wilayah,
                                     cabang, gudang, lokasi stok

  Product Catalog                    Master kain, variasi, warna,
                                     motif, bahan, ukuran, dan UOM

  POS / Sales                        Penjualan retail, pemotongan kain,
                                     pembayaran, struk

  Inventory                          Stok per lokasi, roll, batch,
                                     adjustment, stock opname

  Warehouse                          Receiving, putaway, picking,
                                     packing, dispatch

  Purchasing                         Purchase request, purchase order,
                                     penerimaan pembelian

  Stock Transfer                     Transfer antar-gudang dan
                                     antar-cabang

  Pricing & Promotion                Harga retail, grosir, diskon,
                                     promosi

  Customer Management                Pelanggan, price group, piutang,
                                     histori pembelian

  Supplier Management                Pemasok, pembelian, termin
                                     pembayaran

  Cash Management                    Shift kasir, kas masuk/keluar,
                                     rekonsiliasi

  Reports & Analytics                Dashboard HO, cabang, penjualan,
                                     margin, stok

  User & Access Control              Role, permission, approval, audit
                                     trail
  ---------------------------------------------------------------------

## 2.2 Di Luar Ruang Lingkup MVP

Marketplace/e-commerce, manufacturing, payroll, general ledger penuh,
demand forecasting AI, integrasi semua marketplace, RFID/IoT warehouse
automation, dan aplikasi native khusus sales lapangan dapat dikembangkan
pada fase berikutnya.

------------------------------------------------------------------------

# 3. Organization & Multi-Branch

## 3.1 Hierarki Organisasi

``` text
Company / Head Office
├── Central Warehouse
│   ├── Receiving Area
│   ├── Storage Area A
│   └── Storage Area B
├── Region North
│   ├── Branch 001
│   └── Branch 002
├── Region South
│   ├── Branch 003
│   └── Branch 004
└── Branch N
    ├── Store
    └── Branch Warehouse
```

Sistem harus mendukung puluhan cabang dan dapat ditingkatkan untuk
ratusan lokasi.

## 3.2 Tipe Lokasi

-   Head Office
-   Central Warehouse
-   Regional Warehouse
-   Branch Warehouse
-   Retail Store
-   Transit Location
-   Damaged / Quarantine Location

Satu cabang dapat memiliki lebih dari satu lokasi stok.

## 3.3 Aturan Multi-Branch

-   Setiap transaksi memiliki `company_id` dan `location_id`.
-   Pengguna cabang hanya dapat melihat lokasi yang diizinkan.
-   HO dapat melihat seluruh lokasi sesuai permission.
-   Transfer harus memiliki lokasi asal dan tujuan.
-   Stok tidak boleh berubah tanpa inventory movement record.
-   Laporan dapat dikonsolidasikan berdasarkan wilayah, cabang, gudang,
    dan periode.

------------------------------------------------------------------------

# 4. Product Catalog --- Master Produk Tekstil

## 4.1 Data Produk

Field: - SKU / Product Code - Barcode - Nama kain / produk - Kategori
dan subkategori - Brand - Jenis bahan / komposisi - Lebar kain - GSM /
berat (opsional) - Warna - Motif / pattern - Grade / kualitas - Supplier
utama - Foto produk - Status aktif

## 4.2 Product Variant

Satu produk dapat memiliki banyak varian. Contoh:

-   Katun Premium --- Putih --- 150 cm
-   Katun Premium --- Hitam --- 150 cm
-   Katun Premium --- Navy --- 150 cm
-   Katun Premium --- Floral --- 150 cm

Setiap varian yang stoknya dibedakan harus memiliki SKU unik.

## 4.3 Unit of Measurement (UOM)

Satuan yang didukung: - Meter (m) - Yard (yd) - Centimeter (cm) - Roll -
Piece (pcs) - Kilogram (kg), jika relevan - Satuan khusus yang dapat
dikonfigurasi

Konversi standar: - 1 yard = 0,9144 meter. - 1 meter = 100 centimeter. -
Panjang 1 roll dapat berbeda-beda; jangan mengasumsikan semua roll
memiliki panjang standar.

Simpan kuantitas dalam satuan dasar dan kuantitas transaksi. Gunakan
presisi desimal yang dapat dikonfigurasi. Jangan menggunakan floating
point untuk kuantitas stok.

## 4.4 Roll-Level Tracking

Untuk produk yang memerlukan pelacakan roll, sistem mencatat: - Roll ID
dan barcode/QR. - SKU varian. - Batch / lot. - Panjang awal. - Panjang
tersedia. - Panjang terjual. - Lokasi. - Supplier dan tanggal
penerimaan. - Status roll.

Status: - Available - Partially Sold - Reserved - In Transfer -
Damaged - Empty - Quarantined

Contoh:

  Roll ID   SKU            Panjang Awal   Sisa Panjang Lokasi
  --------- ------------ -------------- -------------- --------------
  RL-0001   KT-001-BLK             50 m         32,5 m Cabang 01
  RL-0002   KT-001-BLK             48 m           48 m Gudang Pusat

## 4.5 Batch / Lot Tracking

Batch digunakan untuk menelusuri asal penerimaan, supplier, tanggal
masuk, kualitas, dan potensi perbedaan warna atau grade. Sistem harus
dapat menelusuri batch dari penerimaan sampai penjualan atau retur.

------------------------------------------------------------------------

# 5. POS / Sales Management

## 5.1 POS Screen

Route: `/pos`

Fitur: - Pilih cabang dan terminal kasir. - Scan barcode produk atau
roll. - Cari SKU, nama, kategori, warna, motif. - Pilih varian dan roll
sumber. - Input panjang kain dengan desimal. - Tambahkan banyak item ke
keranjang. - Pilih pelanggan. - Terapkan diskon sesuai hak akses. -
Pilih metode pembayaran. - Cetak / unduh / kirim struk. - Simpan draft
jika diizinkan.

## 5.2 Alur Penjualan Kain

Contoh penjualan 2,75 meter: 1. Kasir mencari atau scan SKU kain. 2.
Sistem menampilkan varian dan stok tersedia. 3. Kasir memilih roll
sumber. 4. Kasir memasukkan panjang 2,75 meter. 5. Sistem memvalidasi
panjang tersedia pada roll. 6. Sistem menghitung harga berdasarkan UOM
dan price rule. 7. Kasir menyelesaikan pembayaran. 8. Sistem membuat
sales invoice dan stock movement. 9. Panjang roll berkurang 2,75 meter.
10. Struk diterbitkan.

## 5.3 Penjualan Multi-Item

Keranjang dapat berisi kain per meter/yard, kain per roll, aksesori per
pcs, dan produk lain dengan satuan serta harga berbeda.

Sistem harus mendukung satu item penjualan dialokasikan ke satu roll
atau beberapa roll. Jika satu permintaan panjang harus dipenuhi dari
beberapa roll, sistem menampilkan alokasi masing-masing roll.

## 5.4 Pricing Engine

Dukung: - Harga retail. - Harga grosir. - Harga reseller. - Harga per
meter / yard / roll / pcs. - Harga khusus pelanggan. - Harga khusus
cabang. - Harga berdasarkan periode. - Minimum quantity pricing. -
Diskon nominal dan persentase.

Harga transaksi harus disimpan sebagai snapshot agar histori tidak
berubah ketika master harga diperbarui.

## 5.5 Promotion & Discount

-   Diskon per item.
-   Diskon seluruh transaksi.
-   Promo berdasarkan kuantitas/kategori/periode.
-   Voucher / coupon.
-   Batas diskon per role.
-   Approval untuk diskon di atas limit.

## 5.6 Payment

Metode: - Cash - Debit / credit card - QRIS - Bank transfer - E-wallet -
Split payment - Deposit / store credit jika diaktifkan

Status: Unpaid, Partially Paid, Paid, Refunded, Void.

## 5.7 Sales Return

-   Retur penuh atau parsial.
-   Referensi transaksi asli.
-   Alasan retur.
-   Pemeriksaan kondisi barang.
-   Restock atau quarantine.
-   Refund atau store credit.
-   Approval untuk retur di luar kebijakan.

Kebijakan retur kain yang telah dipotong harus dapat dikonfigurasi
berdasarkan SOP perusahaan.

## 5.8 Cashier Shift

-   Open shift dan saldo awal.
-   Cash in / cash out.
-   Close shift.
-   Rekonsiliasi kas.
-   Selisih kas.
-   Histori transaksi kasir.
-   Void / cancel dengan alasan dan approval.
-   Reprint receipt dengan audit log.

------------------------------------------------------------------------

# 6. Inventory Management

## 6.1 Inventory Overview

KPI: - Total SKU. - Total roll. - Total panjang stok. - Stok tersedia. -
Stok reserved. - Stok in-transit. - Stok rusak / karantina. - Low
stock. - Dead stock / slow moving.

## 6.2 Stock Ledger

Semua perubahan stok dicatat sebagai inventory movement. Jenis
movement: - Purchase Receipt - Sales Issue - Sales Return - Purchase
Return - Transfer Out - Transfer In - Stock Adjustment - Stock Opname
Adjustment - Reservation - Reservation Release - Damage / Write-off

Setiap movement memiliki movement ID, reference type/id, SKU, roll ID
jika berlaku, quantity, base UOM, source/destination location, tanggal,
user, dan alasan.

Posted movement tidak dihapus secara fisik. Koreksi dilakukan melalui
reversal atau adjustment terotorisasi.

## 6.3 Stock Opname

-   Buat sesi opname per lokasi/kategori.
-   Full count, cycle count, atau partial count.
-   Scan barcode SKU/roll.
-   Input hasil hitung fisik.
-   Blind stock opname opsional.
-   Bandingkan sistem dengan fisik.
-   Catat alasan selisih.
-   Ajukan approval.
-   Posting adjustment.
-   Simpan histori.

## 6.4 Stock Reservation

Reservasi untuk pesanan pelanggan, pesanan cabang, order grosir, atau
picking transfer. Reservasi memiliki masa berlaku dan mekanisme release.

## 6.5 Reorder & Stock Alert

-   Minimum stock per lokasi.
-   Reorder point.
-   Safety stock.
-   Target stock.
-   Suggested replenishment.
-   Alert stok menipis dan stok tidak bergerak.

------------------------------------------------------------------------

# 7. Warehouse Management

## 7.1 Goods Receiving

1.  Pilih PO atau penerimaan tanpa PO sesuai permission.
2.  Scan SKU/barcode.
3.  Input jumlah roll dan panjang aktual.
4.  Catat batch/lot.
5.  Catat kondisi barang.
6.  Verifikasi kuantitas.
7.  Buat Goods Receipt Note (GRN).
8.  Posting penerimaan untuk menambah stok.

## 7.2 Putaway

-   Tentukan storage location.
-   Scan lokasi dan roll.
-   Pindahkan dari receiving area.
-   Catat histori perpindahan lokasi.

## 7.3 Picking & Packing

-   Picking list berdasarkan order/transfer.
-   Pilih roll berdasarkan kebijakan FIFO atau aturan perusahaan.
-   Verifikasi SKU, roll, dan panjang.
-   Buat packing list.
-   Ubah status menjadi ready to dispatch.

## 7.4 Dispatch

-   Pengeluaran berdasarkan transfer atau sales order.
-   Scan sebelum barang keluar.
-   Validasi jumlah dan lokasi.
-   Buat dokumen pengiriman.
-   Catat petugas dan waktu dispatch.

------------------------------------------------------------------------

# 8. Purchasing & Supplier

## 8.1 Supplier Master

Supplier code, nama, alamat, kontak, termin pembayaran, rekening,
status, dan daftar produk yang disuplai.

## 8.2 Purchase Request (PR)

-   Dibuat cabang atau gudang.
-   Pilih SKU dan kuantitas.
-   Tentukan lokasi tujuan.
-   Lampirkan catatan.
-   Submit approval.

## 8.3 Purchase Order (PO)

-   Buat dari PR atau langsung sesuai role.
-   Pilih supplier.
-   Harga beli, diskon, pajak, termin, expected delivery.
-   Multi-item.
-   Approval berdasarkan limit.

## 8.4 Goods Receipt

-   Penerimaan penuh atau parsial.
-   Catat panjang aktual per roll.
-   Catat batch.
-   Cocokkan PO dengan barang diterima.
-   Catat selisih dan barang rusak.
-   Supplier claim bila diperlukan.

## 8.5 Purchase Return

Retur merujuk GRN/PO, memilih roll dan kuantitas, mencatat alasan,
meminta approval, lalu memperbarui stok dan kewajiban sesuai proses
finansial.

------------------------------------------------------------------------

# 9. Stock Transfer Antar-Gudang dan Cabang

## 9.1 Transfer Workflow

Status: - Draft - Submitted - Approved - Picking - Dispatched - In
Transit - Partially Received - Received - Rejected - Cancelled

Alur: 1. Cabang membuat Stock Transfer Request. 2. Gudang asal memeriksa
stok. 3. Approver menyetujui. 4. Petugas picking dan scan roll. 5.
Barang dikirim; stok asal dipindahkan ke status in-transit. 6. Cabang
tujuan menerima dan memverifikasi. 7. Selisih dicatat. 8. Transfer
ditutup setelah rekonsiliasi.

## 9.2 Transfer Rules

-   Stok tujuan tidak bertambah sebelum penerimaan.
-   Barang dalam perjalanan tercatat sebagai in-transit.
-   Penerimaan parsial didukung.
-   Selisih transfer memerlukan alasan dan approval.
-   Roll ID tetap terlacak.
-   Dokumen transfer menghubungkan lokasi asal dan tujuan.

------------------------------------------------------------------------

# 10. Customer Management

Data pelanggan: - Customer Code. - Nama dan kontak. - Alamat. - Jenis
retail / wholesale / reseller. - Price group. - Tax profile jika
relevan. - Credit limit. - Payment terms. - Deposit. - Purchase
history. - Outstanding receivable. - Catatan.

POS mendukung walk-in customer tanpa membuat profil lengkap.

------------------------------------------------------------------------

# 11. Finance & Cash Management

MVP menyediakan ringkasan keuangan operasional, bukan menggantikan
general ledger penuh.

Fitur: - Sales collection. - Payment reconciliation. - Cash drawer. -
Cash in / cash out. - Ringkasan piutang pelanggan. - Ringkasan hutang
supplier. - Purchase cost. - Discount summary. - Refund summary. -
Expense recording sederhana. - Daily closing report.

Integrasi ke sistem akuntansi dapat ditambahkan pada fase berikutnya.

------------------------------------------------------------------------

# 12. Costing, Pricing & Promotion

## 12.1 Costing

Simpan purchase cost, landed cost opsional, average cost, last purchase
cost, cost per base UOM, dan estimated margin.

Metode costing (misalnya moving average atau FIFO) harus dipilih dan
dikunci oleh perusahaan serta konsisten dengan kebijakan akuntansi.

## 12.2 Price Lists

Price list dapat berlaku untuk seluruh perusahaan, wilayah, cabang,
kelompok pelanggan, atau periode tertentu. Setiap perubahan harga
memiliki histori dan tanggal efektif.

------------------------------------------------------------------------

# 13. Dashboard & Reporting

## 13.1 Head Office Dashboard

KPI: - Sales today, MTD, YTD. - Gross profit estimate. - Jumlah
transaksi. - Average transaction value. - Top performing branches. -
Sales by category. - Stock value. - Total stock dalam meter. - Low
stock. - Dead stock. - Pending PO. - Pending transfers. - Ringkasan
posisi kas.

Filter: periode, wilayah, cabang, gudang, kategori, brand, SKU.

## 13.2 Branch Dashboard

-   Penjualan hari ini.
-   Target vs actual.
-   Jumlah transaksi.
-   Average basket.
-   Stok cabang.
-   Stok menipis.
-   Transfer masuk/keluar.
-   Kasir aktif.
-   Status closing.

## 13.3 Operational Reports

1.  Sales Detail dan Summary.
2.  Sales by Branch / Cashier / Product / Category.
3.  Gross Margin.
4.  Stock On Hand.
5.  Stock Card / Ledger.
6.  Stock by Roll dan Batch.
7.  Stock Opname Variance.
8.  Transfer Report.
9.  Purchase Report.
10. Supplier Performance.
11. Customer Purchase History.
12. Return Report.
13. Cashier Shift Report.
14. Dead Stock / Slow Moving.
15. Inventory Valuation.

Export XLSX, CSV, dan PDF.

------------------------------------------------------------------------

# 14. User Roles & Access Control

  Role                   Scope / Responsibility
  ---------------------- ------------------------------------------
  Super Admin            Seluruh konfigurasi dan organisasi
  Owner / Director       Dashboard dan laporan seluruh perusahaan
  HO Admin               Master data dan operasional pusat
  Finance Manager        Keuangan dan rekonsiliasi
  Purchasing Manager     PR, PO, supplier
  Warehouse Manager      Gudang dan transfer
  Inventory Controller   Stok dan stock opname
  Area Manager           Cabang dalam wilayah
  Branch Manager         Operasional cabang
  Branch Admin           Administrasi cabang
  Cashier                POS dan shift kasir
  Sales                  Pelanggan dan pesanan
  Auditor                Read-only dan audit trail

Permission granular berdasarkan module, action
(view/create/edit/approve/export), company, region, branch, warehouse,
dan transaction limit.

Approval dapat diwajibkan untuk diskon di atas limit, void, stock
adjustment, PO, transfer tertentu, retur, perubahan harga, dan perubahan
stok manual.

------------------------------------------------------------------------

# 15. Core Business Rules

1.  SKU varian yang stoknya dibedakan harus memiliki identitas unik.
2.  Stok dasar disimpan dalam satuan dasar yang konsisten.
3.  Panjang aktual roll disimpan terpisah dari jumlah roll.
4.  Penjualan kain mengurangi panjang roll yang dialokasikan.
5.  Sistem menolak penjualan melebihi panjang tersedia.
6.  Setiap transaksi stok menghasilkan ledger entry.
7.  Posted transaction tidak dihapus; koreksi melalui
    reversal/adjustment.
8.  Transfer memakai status in-transit sampai diterima.
9.  Harga transaksi disimpan sebagai snapshot.
10. Retur merujuk transaksi asal jika tersedia.
11. Perubahan master penting tercatat di audit log.
12. Stok negatif ditolak secara default.
13. Nomor dokumen unik sesuai company dan document type.
14. Transaksi POS menggunakan idempotency untuk mencegah transaksi
    ganda.
15. Kuantitas panjang menggunakan DECIMAL/NUMERIC, bukan floating point.

------------------------------------------------------------------------

# 16. UX / UI Requirements

## 16.1 Design Direction

Gaya modern enterprise retail operations: - Clean dan fungsional. -
Data-dense tetapi mudah dibaca. - Navigasi konsisten. - POS cepat untuk
kasir. - Fokus pada tabel, filter, dan status. - Tidak berlebihan
menggunakan gradient/dekorasi. - Status transaksi memiliki warna
konsisten.

## 16.2 Main Navigation

``` text
Overview
├── Dashboard HO
└── Dashboard Cabang
Sales
├── POS
├── Sales Orders
├── Sales History
└── Returns
Products
├── Product Catalog
├── Categories
├── Variants
└── Barcode
Inventory
├── Stock Overview
├── Stock Ledger
├── Roll Management
├── Stock Opname
└── Stock Reservation
Warehouse
├── Receiving
├── Putaway
├── Picking & Packing
└── Dispatch
Purchasing
├── Purchase Request
├── Purchase Orders
└── Suppliers
Transfers
├── Transfer Requests
├── In Transit
└── Transfer Receiving
Customers
├── Customer List
└── Customer Groups
Finance
├── Cash Management
├── Receivables
└── Payables
Reports
├── Sales Reports
├── Inventory Reports
├── Margin Reports
└── Branch Performance
Administration
├── Branches & Warehouses
├── Users & Roles
├── Pricing & Promotions
├── Approval Settings
└── System Settings
```

## 16.3 POS Screen

Prioritaskan: - Search/barcode input yang selalu mudah diakses. -
Product result. - Variant selector. - Roll selector. - Input panjang
dengan desimal. - Cart summary. - Discount. - Payment. - Print receipt.

Sediakan keyboard shortcuts bila memungkinkan.

------------------------------------------------------------------------

# 17. Non-Functional Requirements

## 17.1 Performance Targets

Target awal yang harus divalidasi dengan load test: - Halaman
operasional umum: p95 \< 2,5 detik. - Pencarian SKU: p95 \< 1 detik pada
dataset terindeks. - POS checkout: target \< 3 detik, di luar waktu
provider pembayaran. - Dashboard memakai agregasi/materialized view jika
diperlukan.

## 17.2 Scalability

-   Puluhan cabang pada fase awal.
-   Dapat ditingkatkan untuk ratusan lokasi.
-   Server-side pagination dan filtering.
-   Queue untuk proses berat.
-   Caching master data yang sering dibaca.

## 17.3 Reliability

-   Monitoring service.
-   Automated backup dan restore testing.
-   Retry untuk proses asynchronous.
-   Idempotency pada endpoint transaksi.
-   Transactional consistency untuk update stok dan penjualan.
-   Logs, metrics, dan tracing.

## 17.4 Security

-   HTTPS.
-   Secure password hashing.
-   MFA untuk role sensitif sesuai kebijakan.
-   RBAC dan scope per lokasi.
-   Encryption untuk secret.
-   Session management.
-   Audit trail.
-   Rate limiting.
-   Input validation.
-   Backup encryption.

## 17.5 Offline / Network Resilience

Mode POS offline dapat dipertimbangkan untuk cabang dengan koneksi tidak
stabil.

Jika diimplementasikan: - Transaksi sementara disimpan terenkripsi. -
Nomor transaksi lokal unik. - Sinkronisasi saat koneksi pulih. -
Idempotency mencegah transaksi ganda. - Kebijakan stok offline harus
jelas karena stok lintas cabang tidak dapat dijamin real-time. - Konflik
masuk antrean rekonsiliasi.

Offline mode bukan bagian MVP kecuali menjadi kebutuhan wajib.

------------------------------------------------------------------------

# 18. Suggested Database Model

## 18.1 Organization & Access

-   `companies`
-   `regions`
-   `branches`
-   `warehouses`
-   `warehouse_locations`
-   `users`
-   `roles`
-   `permissions`
-   `user_roles`
-   `user_location_scopes`

## 18.2 Product

-   `product_categories`
-   `products`
-   `product_variants`
-   `product_attributes`
-   `units_of_measure`
-   `uom_conversions`
-   `barcodes`
-   `batches`
-   `rolls`

## 18.3 Inventory

-   `inventory_balances`
-   `inventory_movements`
-   `inventory_reservations`
-   `stock_counts`
-   `stock_count_lines`
-   `stock_adjustments`
-   `stock_transfer_orders`
-   `stock_transfer_lines`
-   `stock_transfer_events`

## 18.4 Sales

-   `sales`
-   `sales_lines`
-   `sale_line_roll_allocations`
-   `payments`
-   `payment_methods`
-   `cash_registers`
-   `cashier_shifts`
-   `sales_returns`
-   `sales_return_lines`
-   `receipts`

## 18.5 Purchasing

-   `suppliers`
-   `purchase_requests`
-   `purchase_request_lines`
-   `purchase_orders`
-   `purchase_order_lines`
-   `goods_receipts`
-   `goods_receipt_lines`
-   `purchase_returns`

## 18.6 Customer & Pricing

-   `customers`
-   `customer_groups`
-   `price_lists`
-   `price_list_items`
-   `promotions`
-   `discounts`
-   `customer_deposits`

## 18.7 Governance

-   `approval_requests`
-   `approval_steps`
-   `audit_logs`
-   `document_sequences`
-   `notifications`
-   `system_settings`

### Data Design Notes

-   Gunakan primary key internal yang stabil (UUID atau BIGINT sesuai
    standar proyek).
-   Unique constraint untuk SKU, barcode, dan nomor dokumen sesuai
    scope.
-   Kuantitas panjang memakai DECIMAL/NUMERIC.
-   Nilai uang memakai DECIMAL/NUMERIC dan mata uang eksplisit.
-   Ledger movement menjadi sumber audit persediaan.
-   `inventory_balances` adalah ringkasan saldo yang diperbarui secara
    konsisten.
-   Transaksi memiliki `created_at`, `created_by`, `updated_at`, dan
    status.
-   Master data dapat dinonaktifkan; transaksi posted tidak dihapus.

------------------------------------------------------------------------

# 19. High-Level API Scope

Prefix: `/api/v1`

## Organization

-   `GET /companies`
-   `GET /branches`
-   `POST /branches`
-   `GET /warehouses`

## Products

-   `GET /products`
-   `POST /products`
-   `GET /products/:id`
-   `POST /products/:id/variants`
-   `GET /products/:id/stock`

## POS / Sales

-   `POST /sales`
-   `GET /sales`
-   `GET /sales/:id`
-   `POST /sales/:id/payments`
-   `POST /sales/:id/complete`
-   `POST /sales/:id/void`
-   `POST /sales/:id/returns`

## Inventory

-   `GET /inventory/balances`
-   `GET /inventory/ledger`
-   `POST /inventory/adjustments`
-   `POST /inventory/stock-counts`
-   `POST /inventory/stock-counts/:id/submit`

## Purchasing

-   `POST /purchase-requests`
-   `POST /purchase-orders`
-   `POST /goods-receipts`
-   `POST /purchase-returns`

## Transfers

-   `POST /transfers`
-   `POST /transfers/:id/approve`
-   `POST /transfers/:id/dispatch`
-   `POST /transfers/:id/receive`

## Reports

-   `GET /reports/sales-summary`
-   `GET /reports/branch-performance`
-   `GET /reports/inventory-valuation`
-   `GET /reports/stock-aging`

Semua endpoint harus menerapkan authorization per lokasi, validation,
pagination, idempotency pada transaksi kritikal, dan format error
konsisten.

------------------------------------------------------------------------

# 20. MVP Development Roadmap

## Phase 1 --- Foundation

-   Company, branch, warehouse.
-   User, role, permission.
-   Product catalog.
-   Variant dan UOM.
-   Barcode.
-   Basic dashboard.

## Phase 2 --- POS & Sales

-   POS checkout.
-   Meter / yard / roll selling.
-   Roll allocation.
-   Payment.
-   Receipt.
-   Shift management.
-   Sales return.

## Phase 3 --- Inventory & Warehouse

-   Stock ledger.
-   Roll tracking.
-   Goods receiving.
-   Stock adjustment.
-   Stock opname.
-   Stock transfer.
-   In-transit inventory.

## Phase 4 --- Purchasing & Pricing

-   Supplier.
-   Purchase request.
-   Purchase order.
-   Goods receipt.
-   Price list.
-   Discount and promotion.
-   Customer groups.

## Phase 5 --- HO Analytics & Controls

-   Consolidated dashboard.
-   Branch comparison.
-   Margin reports.
-   Inventory valuation.
-   Approval workflows.
-   Audit trail.
-   Export reports.

## Phase 6 --- Enterprise Expansion

-   Offline POS.
-   Advanced warehouse management.
-   Accounting integration.
-   Demand forecasting.
-   Mobile stock counting.
-   E-commerce / omnichannel.

------------------------------------------------------------------------

# 21. MVP Acceptance Criteria

MVP diterima jika: 1. Admin HO dapat membuat perusahaan, cabang, dan
gudang. 2. Admin dapat membuat produk, varian, barcode, dan UOM. 3.
Produk dapat memiliki roll dengan panjang aktual berbeda. 4. Stok dapat
dilihat berdasarkan cabang dan gudang. 5. Kasir dapat menjual kain
berdasarkan meter atau yard. 6. Kasir dapat memilih roll sumber dan stok
panjang berkurang benar. 7. Sistem menolak penjualan melebihi panjang
tersedia. 8. Pembayaran dapat dicatat dengan metode yang didukung. 9.
Struk dapat dicetak atau diunduh. 10. Pembelian dapat dibuat dan
diterima. 11. Penerimaan menambah stok berdasarkan kuantitas aktual. 12.
Transfer memiliki status in-transit dan penerimaan. 13. Stock opname
dapat mencatat dan mengajukan selisih. 14. Semua stock movement dapat
ditelusuri ke transaksi asal. 15. HO dapat melihat penjualan dan stok
seluruh cabang. 16. Pengguna cabang tidak dapat mengakses cabang lain
tanpa izin. 17. Aksi sensitif tercatat di audit trail. 18. Laporan dapat
difilter berdasarkan periode dan lokasi.

------------------------------------------------------------------------

# 22. Open Decisions / Business Discovery

Hal berikut perlu dikonfirmasi sebelum development penuh:

1.  Apakah semua kain dijual per meter, atau ada yang dijual per yard,
    roll, kilogram, dan pcs?
2.  Apakah setiap roll wajib dilacak secara individual dengan barcode?
3.  Apakah panjang setiap roll dicatat aktual saat penerimaan?
4.  Apakah satu item penjualan boleh mengambil panjang dari beberapa
    roll?
5.  Apakah harga berbeda per cabang atau terpusat dari HO?
6.  Apakah cabang boleh membeli langsung ke supplier?
7.  Apakah transfer harus disetujui HO atau cukup Area Manager?
8.  Apakah pelanggan grosir/reseller dan penjualan tempo didukung?
9.  Apakah sistem harus tetap beroperasi saat internet cabang terputus?
10. Apakah integrasi akuntansi, pajak, marketplace, atau payment gateway
    wajib sejak MVP?

Keputusan ini memengaruhi inventory, POS, costing, approval, dan
arsitektur sinkronisasi.

------------------------------------------------------------------------

# 23. Product Success Metrics

## Operational Metrics

-   Akurasi stok per lokasi.
-   Selisih stock opname.
-   Waktu rata-rata transaksi POS.
-   Waktu pemenuhan transfer.
-   Persentase penerimaan sesuai PO.
-   Jumlah transaksi stok tanpa referensi (target nol).

## Business Metrics

-   Net sales per branch.
-   Gross margin per category.
-   Average transaction value.
-   Sales per cashier.
-   Stock turnover.
-   Dead stock value.
-   Purchase lead time.
-   Branch target achievement.

## Adoption Metrics

-   Active branches.
-   Active cashiers.
-   POS transactions per day.
-   Persentase stok yang dilacak per roll.
-   Persentase transfer yang diproses melalui sistem.

------------------------------------------------------------------------

# 24. Definition of Done

Fitur selesai apabila: - Business rule telah diimplementasikan. - UI
memiliki loading, empty, success, dan error states. - API memiliki
validation dan authorization. - Transaksi kritikal menggunakan database
transaction. - Aktivitas penting tercatat di audit log. - Unit test dan
integration test tersedia. - Tidak ada kebocoran data antar-cabang. -
Dokumentasi teknis diperbarui. - Acceptance criteria fitur terpenuhi.

------------------------------------------------------------------------

# 25. Product Positioning

**TextilePOS --- One Platform to Manage Every Meter, Roll, Warehouse,
and Branch.**

Platform POS dan inventory terintegrasi untuk bisnis tekstil
multi-cabang, mulai dari transaksi kasir, pemotongan kain, pengelolaan
roll, distribusi stok, hingga analitik performa seluruh jaringan toko.

**Fokus utama:** akurasi stok kain, kecepatan penjualan, kontrol gudang,
dan visibilitas bisnis lintas cabang.

------------------------------------------------------------------------

**Dokumen:** Product Requirement Document\
**Versi:** 1.0\
**Status:** Draft for Product Discovery\
**Catatan:** Kebijakan yang belum dikonfirmasi ditandai sebagai
configurable atau open decision dan perlu divalidasi bersama pemilik
bisnis sebelum implementasi.

------------------------------------------------------------------------

# 26. Public Website & Landing Page Requirements

Bagian ini melengkapi PRD aplikasi operasional TextilePOS. Landing page
merupakan website publik untuk memperkenalkan produk, menjelaskan
manfaat, membangun kepercayaan calon pelanggan, dan menghasilkan
permintaan demo atau konsultasi.

Landing page dan aplikasi menggunakan satu identitas produk, tetapi
memiliki tujuan dan navigasi yang berbeda: - **Public Website:**
marketing, product education, lead generation. - **Application:**
operasional POS, inventory, warehouse, purchasing, dan multi-branch
management.

## 26.1 Landing Page Objectives

1.  Menjelaskan TextilePOS sebagai sistem POS dan inventory khusus
    bisnis tekstil.
2.  Menonjolkan kemampuan pengelolaan meter, yard, roll, warna, motif,
    dan batch.
3.  Menunjukkan kontrol gudang pusat dan puluhan cabang dari satu
    platform.
4.  Memperlihatkan gambaran nyata dashboard dan proses POS.
5.  Mengarahkan pengunjung untuk meminta demo atau konsultasi.
6.  Menyediakan informasi produk yang cukup untuk owner, direktur, dan
    tim operasional.

## 26.2 Target Audience

  Audience               Pesan Utama
  ---------------------- -----------------------------------------------------
  Owner / Direktur       Pantau performa bisnis dan seluruh cabang
  Retail Manager         Kendalikan penjualan, harga, dan operasional cabang
  Warehouse Manager      Akurasi stok roll, penerimaan, dan distribusi
  Inventory Controller   Lacak pergerakan dan selisih persediaan
  Purchasing Manager     Kendalikan pembelian dan replenishment
  IT Manager             Satu platform terpusat dengan akses berbasis role

## 26.3 Sitemap Public Website

  ---------------------------------------------------------------------------
  Route                       Page                    Tujuan
  --------------------------- ----------------------- -----------------------
  `/`                         Home                    Pengenalan produk dan
                                                      konversi

  `/fitur`                    Features Overview       Ringkasan modul

  `/fitur/pos-tekstil`        Textile POS             Penjualan kain per
                                                      meter, yard, roll

  `/fitur/inventory`          Inventory & Roll        Stok per SKU, roll,
                              Tracking                batch, lokasi

  `/fitur/multi-cabang`       Multi-Branch Management Kontrol HO dan cabang

  `/fitur/manajemen-gudang`   Warehouse Management    Receiving, putaway,
                                                      picking, dispatch

  `/fitur/purchasing`         Purchasing              PR, PO, receiving,
                                                      supplier

  `/fitur/laporan`            Reports & Analytics     Dashboard dan laporan

  `/solusi`                   Solutions               Solusi berdasarkan tipe
                                                      bisnis

  `/demo`                     Request a Demo          Form permintaan demo

  `/tentang`                  About                   Profil
                                                      produk/perusahaan

  `/kontak`                   Contact                 Informasi kontak

  `/privacy`                  Privacy Policy          Kebijakan privasi

  `/terms`                    Terms of Service        Ketentuan penggunaan
  ---------------------------------------------------------------------------

Route dapat disederhanakan untuk MVP. Halaman fitur dapat menggunakan
section anchor pada homepage sebelum dibuat menjadi halaman tersendiri.

## 26.4 Homepage Structure

Urutan section homepage yang direkomendasikan:

1.  Header / Navigation.
2.  Hero.
3.  Trust / Business Context Strip.
4.  Problem Statement.
5.  Product Value Proposition.
6.  Core Features.
7.  Textile POS Preview.
8.  Roll-Level Inventory.
9.  Multi-Branch & Warehouse Workflow.
10. Purchasing & Stock Transfer.
11. Dashboard & Analytics.
12. User Roles / Operational Control.
13. Implementation Process.
14. FAQ.
15. Final CTA.
16. Footer.

## 26.5 Header & Navigation

Komponen: - Logo TextilePOS. - Fitur. - Solusi. - Cara Kerja. -
Tentang. - Kontak. - Tombol **Minta Demo**. - Tombol **Login** untuk
pengguna aplikasi.

Perilaku: - Sticky header saat scroll. - Mobile navigation menggunakan
drawer. - CTA Minta Demo terlihat jelas. - Login diarahkan ke route
aplikasi, misalnya `/app/login` atau subdomain aplikasi sesuai
deployment.

## 26.6 Hero Section --- Final Copy

**Eyebrow:** RETAIL & INVENTORY MANAGEMENT FOR TEXTILE BUSINESS

**Headline:**\
**Kelola Setiap Meter Kain. Kendalikan Semua Cabang.**

**Supporting Copy:**\
TextilePOS membantu bisnis tekstil mengelola penjualan kain, stok per
roll, gudang, pembelian, dan puluhan cabang dalam satu sistem
terintegrasi. Dari transaksi kasir hingga laporan kantor pusat, seluruh
operasional lebih terukur dan mudah dipantau.

**Primary CTA:** Minta Demo\
**Secondary CTA:** Jelajahi Fitur

**Hero Visual Direction:** - Gunakan mockup dashboard aplikasi yang
realistis. - Tampilkan ringkasan penjualan beberapa cabang. - Tampilkan
tabel stok kain dengan SKU, warna, roll, dan sisa meter. - Hindari
ilustrasi abstrak, robot, hologram, atau visual AI generik. - Jangan
menggunakan angka performa atau klaim pelanggan yang belum memiliki data
valid.

## 26.7 Problem Section

**Headline:** Operasional Toko Kain Punya Tantangan yang Berbeda.

Tampilkan masalah yang relevan: - Stok kain dihitung per meter, tetapi
barang datang dalam roll. - Panjang setiap roll bisa berbeda. - Warna
dan motif yang mirip dapat tertukar. - Stok gudang pusat dan cabang
sulit dipantau bersamaan. - Transfer barang antar-cabang sulit
ditelusuri. - Laporan penjualan dan persediaan tersebar di banyak file
atau aplikasi.

Gunakan copy yang faktual dan tidak menyatakan semua bisnis mengalami
masalah yang sama.

## 26.8 Value Proposition Section

**Headline:** Satu Sistem untuk Toko, Gudang, dan Kantor Pusat.

Tiga value utama:

### Penjualan Lebih Terkontrol

Kasir dapat mencari produk, memilih roll, memasukkan panjang kain,
menghitung harga, dan menyelesaikan pembayaran dalam satu alur.

### Stok Lebih Terukur

Pantau stok berdasarkan SKU, varian, warna, motif, batch, roll, dan
lokasi penyimpanan.

### Seluruh Cabang Terhubung

Kantor pusat dapat melihat performa penjualan, stok, transfer, dan
aktivitas cabang melalui dashboard terpusat.

## 26.9 Features Section

Tampilkan kartu fitur dengan deskripsi singkat dan tautan ke detail
fitur.

  Feature               Short Description
  --------------------- --------------------------------------------------
  Textile POS           Penjualan kain per meter, yard, roll, dan pcs
  Roll Tracking         Catat panjang aktual dan sisa setiap roll
  Product Variants      Kelola warna, motif, lebar, bahan, dan grade
  Multi-Branch          Pantau puluhan cabang dari kantor pusat
  Warehouse             Kelola receiving, putaway, picking, dan dispatch
  Stock Transfer        Distribusi barang antar-gudang dan cabang
  Purchasing            Kelola PR, PO, supplier, dan penerimaan
  Pricing & Promotion   Harga retail, grosir, reseller, dan diskon
  Customer Management   Histori pembelian dan kelompok pelanggan
  Reports & Analytics   Analisis penjualan, margin, dan persediaan

## 26.10 Textile POS Preview

**Headline:** Transaksi Kain Dirancang Sesuai Cara Bisnis Anda Bekerja.

Visual aplikasi harus memperlihatkan: - Search / barcode input. -
Product variant selector. - Roll selection. - Input panjang, misalnya
`2,75 m`. - Harga per meter. - Cart summary. - Payment panel. - Receipt
preview.

Contoh skenario pada mockup: - Produk: Katun Premium. - Warna: Navy. -
Lebar: 150 cm. - Roll: RL-0001. - Panjang tersedia: 32,50 m. - Panjang
penjualan: 2,75 m.

Angka di atas hanya data demo, bukan data pelanggan nyata.

## 26.11 Roll Inventory Preview

**Headline:** Ketahui Sisa Kain pada Setiap Roll.

Visual tabel:
`Roll ID | SKU | Warna | Batch | Panjang Awal | Sisa | Lokasi | Status`

Fokus pesan: - Panjang aktual dicatat saat penerimaan. - Penjualan
mengurangi roll yang dipilih. - Roll dapat dipindahkan antar-lokasi. -
Histori roll dapat ditelusuri. - Stok tersedia dan stok reserved
dibedakan.

## 26.12 Multi-Branch & Warehouse Preview

**Headline:** Pantau Gudang Pusat dan Seluruh Cabang dari Satu
Dashboard.

Visual: - Peta atau daftar cabang, jika data lokasi telah tersedia. -
Ringkasan stok per cabang. - Transfer pending. - Transfer in-transit. -
Penerimaan cabang. - Perbandingan penjualan antar-cabang.

Jangan menampilkan lokasi atau jumlah cabang sebagai klaim aktual
sebelum dikonfirmasi oleh perusahaan pengguna.

## 26.13 Purchasing & Transfer Workflow

Tampilkan workflow ringkas:

`Purchase Request → Purchase Order → Goods Receiving → Central Warehouse → Stock Transfer → Branch Receiving → POS Sales`

Jelaskan bahwa status transfer dan penerimaan dapat ditelusuri dari
lokasi asal hingga lokasi tujuan.

## 26.14 Reports & Analytics Preview

Visual dashboard: - Sales Today. - Sales MTD. - Sales by Branch. - Stock
Value. - Total Stock Length. - Low Stock. - Pending Transfers. - Top
Selling Products. - Gross Margin Estimate.

Semua angka pada preview harus diberi label **Demo Data** jika bukan
data produksi.

## 26.15 Implementation Process

**Headline:** Mulai dari Data Produk hingga Cabang Siap Beroperasi.

Tahapan implementasi: 1. Discovery proses bisnis dan struktur cabang. 2.
Persiapan master produk, varian, UOM, dan barcode. 3. Setup gudang,
cabang, role, dan permission. 4. Migrasi saldo awal dan validasi stok.
5. Pelatihan kasir, gudang, dan administrator. 6. Pilot pada lokasi
terpilih. 7. Rollout bertahap ke seluruh cabang. 8. Monitoring dan
evaluasi pasca go-live.

Durasi implementasi harus ditentukan berdasarkan jumlah cabang, volume
SKU, kualitas data, integrasi, dan kesiapan tim. Jangan menjanjikan
durasi baku sebelum discovery.

## 26.16 FAQ

Pertanyaan yang harus dijawab di landing page:

**Apakah TextilePOS bisa menjual kain per meter?**\
Ya. POS dirancang untuk transaksi dengan satuan panjang seperti meter
dan yard, serta dapat mendukung roll dan pcs sesuai konfigurasi produk.

**Apakah setiap roll bisa memiliki panjang berbeda?**\
Ya. Panjang aktual dapat dicatat untuk setiap roll sehingga sisa panjang
tiap roll dapat dipantau.

**Apakah sistem mendukung banyak cabang?**\
Ya. Data penjualan dan persediaan dapat dikelola berdasarkan cabang dan
gudang dengan pembatasan akses pengguna.

**Apakah stok gudang pusat bisa ditransfer ke cabang?**\
Ya. Sistem menyediakan workflow permintaan, approval, dispatch,
in-transit, dan penerimaan.

**Apakah kantor pusat dapat melihat laporan semua cabang?**\
Ya, sesuai hak akses dan konfigurasi organisasi.

**Apakah TextilePOS dapat digunakan ketika internet terputus?**\
Mode offline merupakan opsi pengembangan lanjutan dan bukan bagian dari
MVP standar, kecuali disepakati sebagai kebutuhan khusus.

**Apakah dapat menggunakan barcode scanner dan printer kasir?**\
Aplikasi dirancang untuk mendukung perangkat POS umum melalui browser
dan konfigurasi perangkat yang kompatibel. Perangkat spesifik perlu
diuji sebelum implementasi.

## 26.17 Final CTA

**Headline:** Siap Mengelola Bisnis Tekstil dengan Lebih Terukur?

**Supporting Copy:**\
Lihat bagaimana TextilePOS membantu menghubungkan transaksi toko, stok
roll, gudang, dan seluruh cabang dalam satu platform.

**CTA:** Jadwalkan Demo\
**Secondary:** Hubungi Tim Kami

## 26.18 Footer

Kolom: - Product: POS, Inventory, Multi-Branch, Warehouse, Reports. -
Solutions: Retail Toko Kain, Distributor Tekstil, Jaringan Cabang. -
Company: Tentang, Kontak. - Resources: FAQ, Privacy Policy, Terms. -
Contact: email, telepon, alamat resmi perusahaan.

Gunakan identitas perusahaan, kontak, dan tautan sosial yang telah
diverifikasi. Jangan membuat alamat atau nomor kontak fiktif.

------------------------------------------------------------------------

# 27. Landing Page Design System

## 27.1 Visual Direction

Arah desain: **Modern Retail Operations --- Clean, Confident,
Practical.**

Karakter: - Corporate dan profesional. - Mengutamakan screenshot
aplikasi yang realistis. - Layout editorial dengan ruang putih cukup. -
Komposisi visual seimbang. - Tidak menggunakan dekorasi berlebihan. -
Tidak menggunakan gradient di setiap section. - Tidak memakai ilustrasi
generik yang tidak menjelaskan fitur.

## 27.2 Suggested Color Tokens

  Token        Value       Usage
  ------------ ----------- -----------------------------
  Ink / Navy   `#142B3B`   Heading dan teks utama
  Deep Teal    `#0D5962`   Primary action dan emphasis
  Teal         `#168A8A`   Secondary accent
  Warm Sand    `#E9DDC8`   Accent tekstil
  Off White    `#F7F8F6`   Background
  White        `#FFFFFF`   Surface
  Slate        `#64748B`   Secondary text
  Border       `#DCE3E5`   Divider dan card border
  Success      `#15803D`   Status sukses
  Warning      `#B45309`   Status peringatan
  Danger       `#B91C1C`   Status gagal

Warna dapat disesuaikan setelah logo final disetujui. Gunakan warna
status secara konsisten dan jangan menjadikan semua elemen berwarna
aksen.

## 27.3 Typography

Rekomendasi: - Heading: Plus Jakarta Sans atau Inter. - Body: Inter. -
Numeric / KPI: Inter dengan tabular numerals. - Hindari terlalu banyak
jenis font. - Jaga ukuran teks minimum yang nyaman dibaca.

## 27.4 Layout & Components

-   Max content width: sekitar 1200--1280 px.
-   Desktop grid: 12 columns.
-   Mobile: single-column layout.
-   Border radius moderat.
-   Shadow tipis hanya pada surface yang perlu.
-   Button primary dan secondary konsisten.
-   Card, table, tabs, badges, form, accordion, modal, dan toast
    mengikuti satu design system.

## 27.5 Responsive Behavior

**Desktop** - Full navigation. - Hero dua kolom. - Screenshot aplikasi
berukuran besar. - Grid fitur 3 atau 4 kolom.

**Tablet** - Navigation disederhanakan. - Grid fitur 2 kolom. - Tabel
dapat horizontal scroll.

**Mobile** - Drawer navigation. - Hero satu kolom. - CTA mudah
dijangkau. - Screenshot aplikasi dapat digeser atau ditampilkan dalam
frame. - Tabel berubah menjadi card/list bila lebih mudah dibaca. - Form
demo menggunakan input yang nyaman untuk layar kecil.

## 27.6 Accessibility

-   Kontras warna yang memadai.
-   Semua input memiliki label.
-   Navigasi dapat digunakan dengan keyboard.
-   Focus state terlihat.
-   Alt text untuk gambar.
-   Jangan mengandalkan warna saja untuk menunjukkan status.
-   Ukuran target sentuh memadai di mobile.

------------------------------------------------------------------------

# 28. Landing Page Functional Requirements

## 28.1 Lead / Demo Request Form

Route: `/demo`

Field: - Nama lengkap. - Nama perusahaan. - Jabatan. - Email bisnis. -
Nomor telepon / WhatsApp. - Jumlah cabang (range). - Perkiraan jumlah
SKU (opsional). - Kebutuhan utama. - Catatan tambahan. - Persetujuan
privacy notice.

Validasi: - Field wajib harus diisi. - Email memiliki format valid. -
Nomor telepon memiliki format yang dapat diterima. - Persetujuan privacy
notice wajib sebelum submit. - Tampilkan success dan error state. -
Hindari mengumpulkan data yang tidak diperlukan.

Setelah submit: - Simpan lead ke backend. - Buat lead ID. - Kirim
notifikasi ke tim sales melalui mekanisme yang dikonfigurasi. -
Tampilkan halaman konfirmasi. - Jangan menampilkan data lead ke publik.

## 28.2 Contact Actions

-   Tombol email membuka alamat resmi.
-   Tombol WhatsApp menggunakan nomor bisnis yang telah diverifikasi.
-   Tombol demo mengarah ke form demo.
-   Login mengarah ke aplikasi.

## 28.3 Analytics & SEO

SEO: - Title dan meta description per route. - Canonical URL. - Open
Graph metadata. - Sitemap XML. - Robots.txt. - Semantic heading
hierarchy. - Structured data hanya untuk informasi yang benar. -
Optimasi ukuran gambar dan Core Web Vitals.

Analytics: - Page views. - CTA clicks. - Demo form started. - Demo form
submitted. - Contact clicks. - Feature page views.

Pastikan analytics mematuhi privacy notice dan aturan perlindungan data
yang berlaku.

## 28.4 Content Management

Untuk MVP, konten dapat disimpan sebagai konfigurasi statis di
repository. CMS dapat ditambahkan jika tim marketing perlu memperbarui
konten tanpa deployment.

------------------------------------------------------------------------

# 29. Application & Public Website Architecture

## 29.1 Separation of Concerns

Public website dan aplikasi operasional memiliki route serta layout
terpisah.

``` text
TextilePOS Platform
├── Public Website
│   ├── Home
│   ├── Features
│   ├── Solutions
│   ├── Demo Request
│   ├── About
│   └── Contact
└── Application
    ├── Authentication
    ├── HO Dashboard
    ├── Branch Dashboard
    ├── POS
    ├── Products
    ├── Inventory
    ├── Warehouse
    ├── Purchasing
    ├── Transfers
    ├── Customers
    ├── Finance
    └── Reports
```

## 29.2 Suggested URL Strategy

Pilihan satu domain: - `textilepos.example/` --- landing page. -
`textilepos.example/fitur` --- halaman fitur. -
`textilepos.example/demo` --- demo request. -
`textilepos.example/app/login` --- login. -
`textilepos.example/app/dashboard` --- aplikasi.

Alternatif subdomain: - `www.domain-perusahaan.com` --- public
website. - `app.domain-perusahaan.com` --- aplikasi. -
`api.domain-perusahaan.com` --- backend API.

Gunakan satu strategi URL yang konsisten setelah keputusan deployment.

## 29.3 Suggested Technology Stack

  Layer               Technology
  ------------------- ----------------------------------
  Public Website      Next.js 16
  Application UI      Next.js 16
  Styling             Tailwind CSS
  UI Components       shadcn/ui
  Backend API         Node.js + Express
  Database            PostgreSQL
  ORM                 Prisma
  Queue / Cache       Redis + BullMQ
  Authentication      Secure session / JWT strategy
  Charts              Recharts
  API Documentation   OpenAPI / Swagger
  File Storage        S3-compatible storage
  Testing             Unit, integration, and E2E tests

Stack ini merupakan rekomendasi implementasi. Pemilihan final mengikuti
kemampuan tim, hosting, dan kebutuhan integrasi.

## 29.4 Suggested Next.js Route Structure

``` text
app/
├── (marketing)/
│   ├── page.tsx
│   ├── fitur/
│   ├── solusi/
│   ├── demo/
│   ├── tentang/
│   ├── kontak/
│   ├── privacy/
│   └── terms/
├── (auth)/
│   ├── login/
│   └── forgot-password/
└── app/
    ├── layout.tsx
    ├── dashboard/
    ├── pos/
    ├── products/
    ├── inventory/
    ├── warehouse/
    ├── purchasing/
    ├── transfers/
    ├── customers/
    ├── finance/
    ├── reports/
    └── settings/
```

## 29.5 Suggested Project Structure

``` text
src/
├── app/
├── components/
│   ├── marketing/
│   ├── layout/
│   ├── dashboard/
│   ├── pos/
│   ├── inventory/
│   └── shared/
├── features/
│   ├── auth/
│   ├── branches/
│   ├── products/
│   ├── sales/
│   ├── inventory/
│   ├── warehouse/
│   ├── purchasing/
│   └── reporting/
├── lib/
├── hooks/
├── types/
└── styles/
```

Backend Express dapat dikelola dalam repository atau package terpisah,
dengan modular domain untuk sales, inventory, warehouse, purchasing,
organization, dan reporting.

------------------------------------------------------------------------

# 30. Landing Page Acceptance Criteria

Landing page dianggap selesai jika:

1.  Homepage menampilkan positioning TextilePOS secara jelas.
2.  Pengunjung memahami dukungan penjualan kain per meter, yard, roll,
    dan pcs.
3.  Pengunjung memahami fitur roll-level tracking.
4.  Pengunjung memahami kemampuan multi-cabang dan multi-gudang.
5.  Setiap section memiliki hierarchy dan CTA yang konsisten.
6.  Screenshot atau mockup aplikasi sesuai fitur yang benar-benar
    direncanakan.
7.  Demo request form memiliki validasi dan success/error state.
8.  Lead berhasil disimpan ke backend.
9.  Login mengarah ke halaman autentikasi aplikasi.
10. Seluruh navigation link berfungsi.
11. Halaman responsif pada desktop, tablet, dan mobile.
12. SEO metadata dan sitemap tersedia.
13. Accessibility dasar diterapkan.
14. Tidak ada klaim pelanggan, sertifikasi, integrasi, atau angka
    performa yang belum diverifikasi.
15. Privacy Policy dan Terms dapat diakses.
16. Seluruh data contoh diberi label Demo Data jika bukan data produksi.

------------------------------------------------------------------------

# 31. Consolidated Delivery Checklist

## Product & Business

-   [ ] Scope POS tekstil disetujui.
-   [ ] Aturan meter, yard, roll, dan konversi dikonfirmasi.
-   [ ] Kebijakan retur kain disepakati.
-   [ ] Struktur HO, wilayah, cabang, dan gudang disetujui.
-   [ ] Alur approval dan limit transaksi disepakati.

## Public Website

-   [ ] Brand identity dan logo final.
-   [ ] Homepage.
-   [ ] Features pages.
-   [ ] Solutions section.
-   [ ] Product screenshots.
-   [ ] Demo request form.
-   [ ] Contact page.
-   [ ] Privacy Policy dan Terms.
-   [ ] Responsive QA.
-   [ ] SEO and analytics.

## Application

-   [ ] Authentication.
-   [ ] Organization & branch setup.
-   [ ] Product catalog and variants.
-   [ ] UOM and roll tracking.
-   [ ] POS checkout.
-   [ ] Inventory ledger.
-   [ ] Warehouse receiving.
-   [ ] Stock opname.
-   [ ] Stock transfer.
-   [ ] Purchasing.
-   [ ] Reports.
-   [ ] RBAC and audit trail.

## Production Readiness

-   [ ] Automated tests.
-   [ ] Security review.
-   [ ] Performance/load testing.
-   [ ] Backup and restore test.
-   [ ] Monitoring and alerting.
-   [ ] User acceptance testing.
-   [ ] Pilot branch.
-   [ ] Rollout plan.

------------------------------------------------------------------------

# 32. Final Product Statement

**TextilePOS --- Kelola Setiap Meter Kain. Kendalikan Semua Cabang.**

TextilePOS adalah platform operasional retail tekstil multi-cabang yang
menghubungkan transaksi POS, pengelolaan roll, inventory, warehouse,
purchasing, stock transfer, dan analitik bisnis dalam satu sistem.

Public website berfungsi sebagai kanal pengenalan dan akuisisi
pelanggan. Application menjadi pusat operasional harian untuk kantor
pusat, gudang, dan seluruh cabang.

**Product focus:** akurasi stok kain, kecepatan transaksi, distribusi
persediaan, dan visibilitas bisnis lintas lokasi.

------------------------------------------------------------------------

**Dokumen:** Product Requirement Document + Public Landing Page
Specification\
**Versi:** 1.1\
**Status:** Consolidated Product Specification\
**Tanggal:** 26 November 2026\
**Catatan:** Dokumen ini menggabungkan spesifikasi produk sebelumnya
dengan kebutuhan landing page. Keputusan yang belum dikonfirmasi tetap
dicatat sebagai configurable atau open decision dan harus divalidasi
sebelum implementasi.
