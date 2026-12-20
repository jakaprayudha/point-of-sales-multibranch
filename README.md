# Joinner POS

MVP dengan PHP, HTML, dan JavaScript untuk shared hosting. Berisi landing page dan fondasi aplikasi: Super Admin (vendor), perusahaan klien, Admin Head Office, login, reset password lewat email, dan navigasi seluruh modul.

## Menjalankan di lokal
Butuh PHP 8.2+ dan MySQL/MariaDB.

```bash
cp config/config.example.php config/config.php   # lalu isi koneksi database dan setup_key
mysql -uroot -e "CREATE DATABASE joinner_pos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php database/migrate.php
php -S localhost:8000 -t public_html public_html/index.php   # atau buka lewat Laravel Herd
```

Dengan `mail.driver = 'log'`, email (misalnya link reset password) tidak dikirim, tetapi ditulis ke `storage/logs/mail.log`.

## Aplikasi
### Peran
- **Super Admin**: akun vendor (pemilik platform), tidak terikat perusahaan. Hanya melihat menu **Platform Vendor**: perusahaan klien, cabang (hanya lihat), Admin Head Office, semua pengguna, dan audit log akun/administrasi. **Tidak** dapat membuka modul bisnis (POS, stok, pembelian, keuangan, laporan).
- **HO Admin**: dibuat oleh Super Admin untuk setiap perusahaan klien. Dapat membuka semua modul operasional perusahaannya, tetapi tidak menu Platform. Membuka cabang, membuat Admin Cabang, dan dapat melihat semua cabang atau masuk ke satu cabang lewat pemilih cabang di topbar.
- **Admin Cabang**: dibuat oleh HO Admin untuk satu **cabang**. Hanya untuk penjualan: POS, pesanan, retur, pelanggan, kas kasir, transfer, dan laporan penjualan.
- **Admin Gudang**: dibuat oleh HO Admin untuk satu **gudang**. Hanya untuk pembelian dan stok: purchasing, inventory, operasi gudang, transfer, dan laporan stok.

Admin Cabang dan Admin Gudang tidak memiliki menu Administration. Jika lokasinya dinonaktifkan, mereka tidak dapat login.

### Cabang dan gudang
| Jenis lokasi | Fungsi | Menu yang tersedia |
|---|---|---|
| Cabang | Penjualan | Sales, Customers, Cash Management, Sales Reports |
| Gudang pusat / regional | Pembelian dan stok | Purchasing, Inventory, Warehouse, Inventory Reports |
| Keduanya | Distribusi | Transfers, Dashboard Lokasi |

Menu kantor pusat (Products, Administration, piutang/hutang, laporan margin dan kinerja cabang) hanya bergantung pada peran. Ketika HO Admin memilih sebuah lokasi di topbar, menu menyesuaikan jenis lokasi itu. Pada tampilan "Semua lokasi", semua menu tampil. Pemetaan menu ke jenis lokasi ada di `Modules::LOCATION`.

Akun yang dibuat oleh admin lain wajib mengganti password awal saat login pertama (bisa dimatikan saat membuat akun).

### Halaman
| Alamat | Fungsi |
|---|---|
| `/app/register` | Mendaftarkan Super Admin pertama. Wajib memasukkan `setup_key` dari `config.php`. Setelah ada pengguna, halaman ini tertutup. |
| `/app/login` | Login dengan username atau email. Diblokir 15 menit setelah 5 kali salah. |
| `/app/forgot-password` | Mengirim link reset password (berlaku 60 menit, sekali pakai). |
| `/app/account/password` | Ganti password. Sesi di perangkat lain berakhir setelahnya. |
| `/app/platform/companies` | Super Admin: tambah, aktifkan, atau nonaktifkan perusahaan klien. Perusahaan nonaktif membuat semua penggunanya tidak bisa login. |
| `/app/platform/admins` | Super Admin: buat Admin HO, kirim link reset password, aktifkan atau nonaktifkan akun. |
| `/app/platform/branches` | Super Admin: cabang seluruh perusahaan (hanya lihat), filter per perusahaan dan status. |
| `/app/platform/users` | Super Admin: semua pengguna dengan filter perusahaan, peran, status, dan pencarian; kirim reset atau aktif/nonaktif. |
| `/app/platform/audit` | Super Admin: audit log kategori akun, platform, dan admin perusahaan. Aktivitas bisnis tidak ditampilkan. |
| `/app/admin/branches` | HO Admin: buka cabang atau gudang, aktifkan/nonaktifkan, masuk ke lokasi. |
| `/app/admin/branches/{id}` | HO Admin: detail lokasi dan adminnya (Admin Cabang atau Admin Gudang, sesuai jenis lokasi). |
| `/app/overview/cabang` | Dashboard Lokasi: ringkasan penjualan untuk cabang, atau pembelian dan stok untuk gudang. |
| `/app/dashboard` | Dashboard dan daftar semua modul. Admin Cabang diarahkan ke Dashboard Cabang. |
| `/app/{grup}/{item}` | Halaman modul. Daftar modul ada di `app/Modules.php`. |

### Membuat Super Admin dari server
Selain lewat `/app/register`, Super Admin bisa dibuat (misalnya untuk memulihkan akses) dengan:
```bash
php database/create-super-admin.php --name="Nama Lengkap" --username=nama --email=nama@domain.com
```
Password diminta lewat input, bukan ditulis di perintah.

Permission berformat `grup.item.view` (lihat) atau `grup.item.manage` (kelola, sudah termasuk lihat), misalnya `sales.pos.manage`; `grup.*` berarti seluruh item di grup itu. Lihat berarti boleh membuka menu dan datanya. Kelola diperlukan untuk transaksi dan perubahan: checkout POS, buka/tutup shift, void, retur, pesanan, master data, pengguna, dan pengaturan. Super Admin memiliki `platform.*`. Login, logout, perubahan password, serta aksi di menu Platform dicatat di tabel `audit_logs`.

## Fase 1: Users & Roles dan System Settings
| Alamat | Fungsi |
|---|---|
| `/app/admin/users` | Daftar pengguna perusahaan dengan filter peran, lokasi, dan status. Tab **Peran & Hak Akses** menampilkan semua peran. |
| `/app/admin/users/new`, `/{id}` | Buat atau ubah pengguna: peran, lokasi yang ditugaskan, aktif/nonaktif, link reset, password sementara, dan riwayat aktivitas akun. |
| `/app/admin/users/roles/new`, `/{id}` | Peran kustom: cakupan (seluruh perusahaan atau lokasi), batas diskon POS, dan matriks hak akses Tidak/Lihat/Kelola per menu. |
| `/app/admin/settings` | Profil perusahaan untuk struk (nama, NPWP, catatan kaki), awalan nomor dokumen, satuan default dan presisi panjang, serta batas hari retur. |

Peran bawaan mengikuti PRD bab 14 dan dibuat otomatis untuk setiap perusahaan:

| Peran | Cakupan | Akses | Diskon |
|---|---|---|---|
| HO Admin | Perusahaan | Semua menu (dikunci) | 100% |
| Admin Cabang | Lokasi | Penjualan lengkap, termasuk void dan retur | 10% |
| Admin Gudang | Lokasi | Pembelian dan stok | 0% |
| Kasir | Lokasi | POS dan shift. Riwayat, pesanan, dan retur hanya lihat | 5% |
| Sales | Lokasi | Pesanan dan pelanggan | 0% |
| Auditor | Perusahaan | Semua menu, hanya lihat | 0% |

Pengaman:
- Pengguna tidak dapat mengubah peran dan lokasinya sendiri, dan tidak dapat menonaktifkan akunnya sendiri.
- Perusahaan selalu memiliki minimal satu Admin HO aktif.
- Mengubah peran atau lokasi, menonaktifkan akun, atau mengatur password sementara langsung mengakhiri sesi pengguna tersebut.
- Perubahan hak akses dan batas diskon pada peran berlaku pada permintaan berikutnya, tanpa perlu login ulang.
- Semua perubahan tercatat di audit log.
- Awalan nomor dokumen boleh diubah. Nomor urut tetap berlanjut, sehingga tidak ada nomor ganda.

## Fase 1: Products
| Alamat | Fungsi |
|---|---|
| `/app/products/catalog` | Daftar produk dengan filter kategori, mode jual, dan status. Stok mengikuti lokasi terpilih. |
| `/app/products/catalog/new`, `/{id}` | Tambah atau ubah produk beserta variannya. Admin Cabang dan Admin Gudang hanya bisa melihat. |
| `/app/products/categories` | Kategori dan subkategori (dua tingkat), dengan aksi aktif/nonaktif. |
| `/app/products/variants` | Semua varian: SKU, barcode, harga, dan stok, dengan filter stok kosong. |
| `/app/products/barcode` | Cetak label Code 128 untuk varian (dengan harga) atau roll. Ukuran label: thermal 50×30, 38×25, atau A4. |

Aturan:
- Data produk sesuai PRD 4.1: kode, nama, kategori, brand, bahan, lebar, GSM, supplier utama (teks; akan terhubung ke modul Purchasing), deskripsi, foto, dan status.
- Mode jual: **Kain** (per meter/yard, stok per roll) atau **Satuan** (per pcs). Mode terkunci setelah produk punya stok atau transaksi.
- SKU dan barcode unik per perusahaan. Barcode kosong dibuat otomatis sebagai EAN-13 internal (awalan `2`, check digit valid).
- Varian tidak dihapus. Nonaktifkan bila tidak dijual lagi agar riwayat tetap utuh.
- Perubahan harga tercatat di audit log (`products.price_changed`, berisi harga lama dan baru).
- Foto (JPG/PNG/WebP, maks. 2 MB) divalidasi dan di-encode ulang dengan GD: metadata dihapus dan sisi terpanjang dibatasi 1.200 px. Foto disimpan di `storage/uploads` (di luar `public_html`) dan dilayani lewat `/app/files/product/{id}` setelah login. **Pastikan `storage/uploads` dapat ditulis di hosting.**
- Barcode Code 128 dibuat di server tanpa library tambahan, dan bisa dipindai langsung di POS.

## Fase 2: POS
| Alamat | Fungsi |
|---|---|
| `/app/sales/pos` | Layar kasir. Berjalan di **cabang** dengan shift terbuka. |
| `/app/finance/cash` | Buka dan tutup shift kasir. Saat ditutup, kas yang dihitung dibandingkan dengan kas seharusnya. |
| `/app/sales/history` | Riwayat penjualan beserta detailnya. |
| `/app/sales/receipt/{id}` | Struk 80 mm, siap cetak di printer thermal melalui browser. |
| `/app/products/catalog` | Katalog dan stok. Admin HO dapat mengisi **data demo** jika katalog masih kosong. |

Aturan transaksi:
- Kain dijual per meter atau yard. 1 yard = 0,9144 m, dibulatkan ke 3 desimal. Stok disimpan dalam meter.
- Satu baris bisa mengambil panjang dari beberapa roll. Penjualan yang melebihi sisa roll ditolak.
- Harga selalu diambil dari server dan disimpan sebagai snapshot di baris penjualan.
- Checkout berjalan dalam satu transaksi database. Roll dikunci dengan `SELECT ... FOR UPDATE`, sehingga dua kasir tidak bisa menjual sisa kain yang sama.
- Setiap checkout membawa `idempotency_key`. Kiriman ulang mengembalikan penjualan yang sama, tidak mencatat dua kali.
- Setiap pengurangan stok tercatat di `inventory_movements` (tipe `sales_issue`).
- Batas diskon: Admin Cabang 10%, HO Admin 100%. Approval untuk diskon di atas batas belum dibuat.
- Kembalian hanya dari tunai. Pembayaran non-tunai tidak boleh melebihi total.
- Nomor transaksi: `INV/{kode cabang}/{yymm}/{urut}`.

Isi data demo dari server: `php database/seed-demo.php --company=KODE`.

### Sales Orders, retur, dan void
| Alamat | Fungsi |
|---|---|
| `/app/sales/orders` | Daftar pesanan: aktif, selesai, dan dibatalkan. |
| `/app/sales/orders/new` | Pesanan baru. Stok direservasi otomatis dari roll terlama, harga dikunci, dan uang muka bersifat opsional. |
| `/app/sales/orders/{id}` | Detail pesanan, tombol **Proses di POS**, dan pembatalan dengan pengembalian uang muka. |
| `/app/sales/pos?order={id}` | POS dengan barang pesanan di keranjang (tidak bisa dihapus). Uang muka dihitung sebagai sudah dibayar. |
| `/app/sales/returns` | Daftar retur. |
| `/app/sales/returns/new?sale={id}` | Retur penuh atau sebagian dari transaksi asal. |
| `/app/sales/returns/{id}` dan `/print` | Detail dan bukti retur (80 mm). |
| `/app/sales/history/{id}` | Detail transaksi, termasuk tombol void dan retur. |

Aturan:
- **Void** hanya untuk transaksi yang shift-nya masih terbuka, belum diretur, dan bukan dari pesanan. Alasan wajib diisi. Seluruh stok kembali ke roll asal (ledger `sales_void`). Setelah shift ditutup, koreksi harus memakai retur.
- **Retur** merujuk transaksi asal dan tidak boleh melebihi jumlah yang terjual. Barang kondisi baik kembali ke roll asal (ledger `sales_return`). Barang rusak tidak menambah stok.
  - Refund = nilai barang dikurangi porsi diskon transaksi. Total refund tidak bisa melebihi total transaksi.
  - Batas retur 7 hari untuk peran cabang. HO Admin tidak dibatasi.
  - Retur memerlukan shift terbuka.
- **Reservasi pesanan** mengurangi stok yang bisa dijual di POS dan pesanan lain, tetapi tidak mengubah stok fisik. Reservasi dilepas saat pesanan selesai atau dibatalkan.
- **Kas seharusnya di shift** = saldo awal + tunai penjualan − kembalian + uang muka tunai − uang muka dikembalikan tunai − refund retur tunai.
- Nomor dokumen: pesanan `SO/{cabang}/{yymm}/{urut}`, retur `RTN/{cabang}/{yymm}/{urut}`.

Belum dibuat: approval untuk diskon di atas batas dan retur di luar kebijakan oleh peran cabang, store credit, serta penerimaan stok dan transfer dari gudang.

## Fase 3: Inventory, Warehouse, dan Transfer
| Alamat | Fungsi |
|---|---|
| `/app/inventory/overview` | Stok per varian: fisik, reserved, tersedia, dalam perjalanan, rusak; stok minimum/target per lokasi, saran isi ulang, stok tidak bergerak 60 hari, nilai stok (HPP rata-rata). |
| `/app/inventory/ledger` | Semua pergerakan stok dengan referensi dokumen; kartu stok per varian atau per roll dengan saldo berjalan; koreksi stok pcs. |
| `/app/inventory/rolls`, `/{id}` | Roll: panjang awal/sisa/terjual, batch, supplier, lokasi simpan, riwayat; karantina, rusak, koreksi panjang, write-off. |
| `/app/inventory/opname` | Opname full / per kategori / barang terpilih, blind count opsional, alasan selisih wajib, posting oleh kantor pusat. |
| `/app/inventory/reservations` | Reservasi pesanan pelanggan dan roll yang dipilih untuk transfer. |
| `/app/warehouse/receiving` | GRN dari PO (parsial, toleransi kain 5%) atau tanpa PO; panjang aktual per roll; roll rusak dicatat terpisah; cetak GRN. |
| `/app/warehouse/putaway` | Scan roll → lokasi simpan (rak/bin) dengan histori. |
| `/app/warehouse/picking`, `/dispatch` | Antrian transfer yang perlu di-picking dan dikirim. |
| `/app/transfers/requests`, `/in-transit`, `/receiving` | Transfer antar-lokasi: disetujui lokasi asal → picking roll FIFO → kirim (in-transit) → terima (selisih wajib beralasan, disetujui kantor pusat). Packing list dan surat jalan. |

Aturan stok:
- Kain dikirim per roll utuh sehingga ID roll tetap terlacak. Roll yang dipilih berstatus "reserved" dan tidak bisa dijual; saat dikirim stok keluar dari ledger asal dan masuk ke ledger tujuan saat diterima.
- Untuk setiap roll (kecuali yang sedang dalam perjalanan), jumlah ledger = sisa roll. Untuk barang satuan, jumlah ledger per lokasi = saldo stok.
- Status roll: tersedia, terjual sebagian, dipilih untuk transfer, dalam perjalanan, rusak, karantina, habis, hilang.

## Fase 4: Purchasing, Pelanggan, dan Harga
| Alamat | Fungsi |
|---|---|
| `/app/purchasing/suppliers` | Supplier: kontak, termin, rekening, produk yang disuplai, hutang dan pembayaran. |
| `/app/purchasing/requests` | Purchase Request dari cabang/gudang, disetujui kantor pusat, lalu dibuatkan PO. |
| `/app/purchasing/orders` | PO dengan harga beli, diskon, PPN, termin. PO di atas batas nilai (Approval Settings, default Rp 10 juta) menunggu persetujuan kantor pusat. Cetak PO. |
| `/app/customers/list`, `/groups` | Pelanggan (retail/grosir/reseller), kelompok harga dengan diskon otomatis, limit kredit dan termin (diatur kantor pusat), riwayat pembelian. |
| `/app/finance/receivables`, `/payables` | Piutang dengan umur 0/30/60/>60 hari dan hutang supplier; pembayaran dialokasikan ke tagihan terlama. |
| `/app/admin/pricing` | Price list per cabang, kelompok pelanggan, periode, dan minimum qty (harga khusus varian atau diskon % kategori); voucher dengan minimum belanja, maksimum potongan, dan kuota; histori perubahan harga. |

Di POS:
- Cari pelanggan terdaftar; harga mengikuti pricing engine (harga terendah dari harga dasar, diskon kelompok, dan price list yang berlaku) dan dihitung ulang oleh server.
- Voucher memotong total setelah diskon kasir. Void mengembalikan kuota voucher.
- Metode **Tempo** muncul untuk pelanggan dengan limit kredit dan membuat piutang. Retur penjualan tempo bisa memotong piutang.
- Harga pokok rata-rata (moving average) dihitung dari GRN dan disimpan pada setiap baris penjualan untuk estimasi margin.

## Fase 5: HO Analytics & Controls
| Alamat | Fungsi |
|---|---|
| `/app/dashboard` | Dashboard HO: penjualan hari ini (dibanding kemarin sampai jam yang sama), MTD, YTD, gross profit dan margin, nilai stok, stok menipis dan dead stock, kas di laci, tren 30 hari, cabang terhadap target, kategori, dan daftar yang perlu tindakan. Filter wilayah. |
| `/app/overview/cabang` | Dashboard cabang: penjualan dan transaksi hari ini, capaian target bulan berjalan dengan laju harian, kasir aktif dan status closing, transfer, produk terlaris. Dashboard gudang: stok, GRN, PO menunggu barang, transfer yang harus diproses. |
| `/app/reports/sales` | Ringkasan harian, per cabang, kasir, produk, kategori, metode bayar, detail struk, retur, shift kasir, pelanggan. |
| `/app/reports/inventory` | Stock on hand per lokasi, valuasi, roll & batch, umur stok, slow moving dan dead stock, selisih opname, transfer, pembelian, kinerja supplier (tepat waktu, fill rate, rusak saat terima). |
| `/app/reports/margin` | Gross margin per kategori, produk, cabang, dan hari, dengan cakupan HPP. |
| `/app/reports/branches` | Branch Performance: penjualan, margin, target, pertumbuhan dibanding periode sebelumnya, subtotal per wilayah. Kantor pusat mengatur target bulanan di sini. |
| `/app/admin/approvals` | Kotak persetujuan (void, PO, PR, opname, selisih transfer) dan batas: nilai PO, nilai void cabang, koreksi roll (meter) dan pcs, batas diskon per peran. |
| `/app/admin/audit` | Audit Trail perusahaan dengan filter kategori, pengguna, periode, dan pencarian; ekspor CSV. |

Semua laporan punya filter periode (preset atau tanggal), lokasi, wilayah, dan kategori/kasir, serta ekspor **XLSX** (angka tetap angka), **CSV**, dan **PDF** (halaman cetak A4 landscape; pilih "Simpan sebagai PDF"). Setiap ekspor tercatat di Audit Trail. Pengguna cabang hanya melihat lokasinya.

Konvensi angka: penjualan bersih = setelah diskon kasir dan voucher (dibagi proporsional per baris), void tidak dihitung, retur mengurangi penjualan. HPP retur kembali hanya bila barang masuk stok lagi.

### Data transaksi demo
Untuk mencoba laporan dan dashboard, isi transaksi N hari terakhir ke satu perusahaan:
```bash
php database/seed-transactions.php --company=KODE_PERUSAHAAN --days=90
```
Generator memakai fungsi aplikasi yang sama (checkout POS, void, retur, PO dan GRN, transfer gudang ke cabang, opname, pembayaran piutang dan hutang) dengan jam aplikasi dimajukan hari demi hari, sehingga stok, ledger, HPP, dan nomor dokumen konsisten. Kasir, supervisor cabang, dan admin gudang demo dibuat bila belum ada; username dan password awalnya dicetak di akhir. Perusahaan perlu minimal satu cabang, satu gudang, dan satu Admin HO aktif. **Jangan jalankan di perusahaan berisi data sungguhan**: transaksi demo tidak bisa dipisahkan lagi. Backup dulu (`mysqldump`).

## Fase 6: Enterprise Expansion
| Alamat | Fungsi |
|---|---|
| `/app/sales/pos` (offline) | POS tetap berjalan saat internet putus. Service worker (`/app/sales/pos-sw.js`) menyimpan halaman POS; katalog cabang (harga, roll, stok) disimpan di IndexedDB. Transaksi offline mendapat nomor lokal `OFF-…`, disimpan terenkripsi (AES-GCM, kunci perangkat yang tidak dapat diekspor), dan dikirim otomatis ke `/app/sales/pos/sync` saat online. Tempo, voucher, dan pesanan tidak tersedia saat offline. |
| `/app/sales/sync` | Offline Sync: transaksi offline yang gagal (roll sudah terjual di kasir lain, shift sudah ditutup) masuk antrean. Admin Cabang memproses ulang dengan alokasi roll FIFO baru atau menutup dengan catatan. |
| `/app/inventory/opname/{id}/scan` | Hitung opname dari ponsel: scan label roll/barcode/SKU dengan scanner atau kamera (BarcodeDetector), isi panjang/jumlah, tambah untuk pcs. Kamera juga tersedia di Putaway. Kamera butuh HTTPS. |
| `/app/inventory/forecast` | Demand Forecast per lokasi: rata-rata tertimbang 12 minggu, tren, pola harian, safety stock, titik pesan ulang, dan saran isi ulang. Cabang membuat permintaan transfer, gudang membuat Purchase Request langsung dari saran. |
| `/app/warehouse/bins` | Master rak per gudang (zona, kapasitas roll, buat dari pola). Setelah ada rak terdaftar, putaway hanya ke rak aktif yang belum penuh. |
| `/app/warehouse/cycle` | Cycle count ABC: kelas dari nilai penjualan 90 hari, interval per kelas (default A 30, B 60, C 90 hari), buat opname siklus blind dari barang jatuh tempo. |
| `/app/warehouse/wave` | Wave picking: gabungkan beberapa transfer menjadi satu daftar ambil urut rak, roll FIFO tanpa dipakai ganda, cetak, lalu konfirmasi picking sekaligus. |
| `/app/finance/journal` | Accounting Export: jurnal double entry (penjualan, HPP, retur, uang muka, piutang, GRN, hutang, penyesuaian persediaan, selisih kas), ringkas per hari/lokasi atau per dokumen, ekspor XLSX/CSV untuk Accurate, Jurnal.id, Zahir. Kode akun dapat dipetakan. |
| `/app/admin/integrations` | Kunci API untuk toko online/marketplace (hanya hash yang disimpan), dokumentasi API, impor pesanan marketplace dari CSV, daftar pesanan kanal online. |

REST API (header `Authorization: Bearer jnr_…` atau `X-Api-Key`, 600 permintaan/jam per kunci):
- `GET /api/v1/products` — katalog, harga, stok tersedia di cabang pemenuhan (sudah dikurangi reservasi). Filter `?sku=A,B`, `?updated_since=`.
- `GET /api/v1/stock?sku=A,B`
- `POST /api/v1/orders` — `{channel, external_ref, customer_name, customer_phone, lines:[{sku, qty}]}`. Pesanan menjadi Sales Order dengan reservasi stok, diselesaikan kasir di POS. Idempoten per `channel` + `external_ref`.
- `GET /api/v1/orders/{external_ref}?channel=…`

`.htaccess` meneruskan header Authorization ke PHP (dibutuhkan di PHP-FPM/CGI).

## Penyempurnaan setelah Fase 6
| Fitur | Keterangan |
|---|---|
| Retur pembelian (`/app/purchasing/returns`) | Roll rusak/salah kirim dan pcs dikembalikan ke supplier: stok keluar (ledger `purchase_return`, roll berstatus *Diretur*), nilai memotong hutang terbuka (FIFO) atau dicatat sebagai uang kembali. Nota retur untuk supplier. Tombol "Retur ke supplier" di detail GRN. |
| System Health (`/app/platform/health`, Super Admin) | Cek PHP, ekstensi, HTTPS, debug, `app_key`, folder, migrasi, disk, email, cron; backup database sekarang dan unduh backup. |
| Backup & cron | `php database/backup.php` (PHP murni, .sql.gz, rotasi `backup.keep`). `php database/cron.php` setiap hari: batalkan pesanan tanpa DP yang lewat batas ambil (System Settings), notifikasi harian, ringkasan email, bersihkan sesi/token/log/cache, lalu backup. |
| Struk | Kertas 58/80 mm (System Settings), cetak langsung ke printer thermal Bluetooth (ESC/POS, Web Bluetooth), struk sementara saat POS offline, kirim struk lewat WhatsApp atau email, tautan struk publik bertanda tangan `/struk/{id}-{tanda tangan}`. |
| Transfer potongan roll | Saat picking, isi "potong" untuk mengirim sebagian roll; potongan menjadi roll baru dengan jejak asal, ledger `roll_split` netral. Wave picking memotong roll terakhir agar kiriman pas. |
| Sales Order + pelanggan | Pilih pelanggan terdaftar di form pesanan: harga kelompok/price list berlaku, dan saat diselesaikan di POS pelanggan ikut (tempo tersedia). |
| QRIS dinamis | Midtrans (atau mode `fake` untuk uji/demo): QR bernominal tampil di POS, lunas otomatis lewat webhook bertanda tangan `/api/payments/midtrans` atau cek status; tombol Bayar aktif setelah lunas; tagihan tidak bisa dipakai dua kali. |
| Login 2 langkah | TOTP (Google/Microsoft Authenticator, Authy) dengan kode cadangan; secret terenkripsi. Opsi wajib 2FA untuk pengguna kantor pusat (System Settings). |
| Notifikasi | Lonceng di topbar: dokumen menunggu persetujuan, keputusan, transfer, selisih, konflik offline, stok menipis, piutang lewat jatuh tempo. Ringkasan email harian (bisa dimatikan per pengguna). |
| PO dua tingkat | Approval Settings: PO di atas batas kedua butuh dua Admin HO berbeda (termasuk PO buatan HO). |
| Biaya pendaratan & metode HPP | GRN dapat mencatat ongkir/bea: dibagi ke barang sesuai nilai, masuk harga roll dan HPP rata-rata, tidak menambah hutang supplier, dijurnal ke kas/bank. Metode HPP kain: rata-rata bergerak atau per roll (harga beli roll yang dipotong). |
| Performa | Laporan dikelompokkan per ID (bukan banyak kolom teks), Dashboard HO di-cache 2 menit (`storage/cache`, tombol muat ulang). Uji 35 ribu penjualan: halaman terberat < 0,3 detik. |

## Penyempurnaan tahap 2
| Fitur | Keterangan |
|---|---|
| Biaya operasional (`/app/finance/expenses`) | Biaya per lokasi dengan kategori ber-kode akun (dibuat otomatis, HO bisa menambah). Dibayar dari laci kasir (mengurangi kas seharusnya shift), kas kecil, transfer, QRIS, atau debit. Batal dengan alasan. Masuk jurnal dan kolom **Biaya operasional / Laba bersih** di Branch Performance. |
| Tutup harian (`/app/finance/closing`) | Laporan per cabang per tanggal: penjualan, metode bayar, retur, void, uang muka, biaya, kas laci tiap shift, stok & transfer. Admin Cabang mengirimnya setelah semua shift ditutup (angka dikunci, HO mendapat notifikasi). HO melihat status semua cabang; cron mengingatkan cabang yang belum tutup. Versi cetak dengan kolom tanda tangan. |
| Impor data (`/app/admin/import`) | Excel (.xlsx) atau CSV: produk & varian, harga jual, stok awal (roll per baris / pcs, ledger *Saldo awal*), pelanggan (termasuk tanggal lahir), supplier. Template siap isi, nama kolom bahasa Indonesia diterima, pemisah `,`/`;`. Pratinjau menjalankan proses yang sama lalu membatalkannya; impor semua-atau-tidak, kesalahan ditampilkan per baris. |
| Keamanan | Content-Security-Policy dengan nonce (tanpa skrip/handler inline), `nosniff`, `Permissions-Policy`, `COOP`, HSTS saat HTTPS. Uji otomatis: matriks akses semua menu untuk 5 peran, isolasi dokumen antar perusahaan, CSRF, unggahan. |
| CI (`.github/workflows/ci.yml`) | Setiap push/PR: lint PHP lalu `tests/run.sh` pada MySQL 8 (zona waktu Asia/Jakarta). Hasil uji diunggah bila gagal. |
| Backup offsite | Salinan backup ke penyimpanan S3-compatible (Cloudflare R2, AWS S3, Backblaze B2, Wasabi, MinIO) lewat Signature V4 tanpa SDK; opsional terenkripsi AES-256-GCM; salinan lebih tua dari `keep_days` dihapus (3 terbaru selalu disimpan). Dikirim oleh cron/`backup.php` atau tombol di System Health. |
| Loyalitas (`/app/customers/loyalty`) | Poin dari belanja pelanggan terdaftar, tingkatan member (belanja 12 bulan, pengali poin), penukaran poin sebagai metode bayar **Poin** di POS (jurnal ke akun loyalitas), koreksi otomatis saat void/retur, kedaluwarsa FIFO, voucher ulang tahun otomatis (khusus pemiliknya, dikirim via email). Poin tampil di struk. |
| Promo otomatis (Pricing › Promo otomatis) | Beli X dapat Y (gratis/diskon %), paket kain + aksesoris (% atau Rp per paket), happy hour per cabang/hari/jam. Dihitung server, tampil di keranjang POS dan struk; satu barang satu promo. |
| Staff Performance (`/app/reports/staff`) | Penjualan bersih per kasir/sales per bulan (pesanan dikreditkan ke pembuat pesanan), target, proyeksi, komisi dasar + bonus target, ekspor CSV. Kasir dan sales hanya melihat kinerjanya sendiri. |
| PWA | Aplikasi bisa dipasang (manifest, ikon, pintasan POS/Stok). Service worker menyimpan aset saja; halaman berisi data tidak disimpan. Saat offline tampil halaman "Tidak ada koneksi" dengan tautan ke POS offline. |

Integrasi langsung ke software akuntansi (mis. Jurnal.id, Accurate) dan marketplace (Tokopedia/Shopee) belum dibuat: perlu pilihan platform, akun mitra/API, dan kredensial dari pemilik usaha. Sementara itu tersedia ekspor jurnal CSV/XLSX, REST API `/api/v1`, dan impor pesanan marketplace dari CSV.

### Backup offsite
Tambahkan di `config/config.php`:
```php
'backup' => ['keep' => 14, 'offsite' => [
    'endpoint' => 'https://ACCOUNT_ID.r2.cloudflarestorage.com', // AWS: https://s3.ap-southeast-1.amazonaws.com
    'region' => 'auto',            // AWS: ap-southeast-1
    'bucket' => 'joinner-backup',
    'key' => 'ACCESS_KEY_ID', 'secret' => 'SECRET_ACCESS_KEY',
    'prefix' => 'joinner/', 'keep_days' => 30,
    'encrypt_key' => 'frasa-panjang-rahasia', // kosongkan bila tidak ingin dienkripsi; SIMPAN di tempat lain juga
]],
```
Gunakan kunci API yang hanya boleh menulis/membaca/menghapus di bucket itu. Memulihkan file terenkripsi: `php database/backup.php --decrypt=FILE.sql.gz.enc --out=FILE.sql.gz`, lalu `gunzip -c FILE.sql.gz | mysql -u USER -p NAMA_DB`.

## Penyempurnaan tahap 3
| Fitur | Keterangan |
|---|---|
| Hitung pecahan & setoran bank (`/app/finance/deposits`) | Tutup shift bisa dihitung per pecahan (rinciannya disimpan). Kas belum disetor per cabang; setoran dicatat cabang (maks. kas yang ada), diverifikasi HO dengan mutasi rekening, jurnal Dr Bank / Cr Kas, tampil di tutup harian. |
| Kain sisa (`/app/inventory/remnants`) | Roll dengan sisa ≤ batas (bawaan 1,5 m) ditandai "Sisa" di POS; menjual seluruh sisa satu roll otomatis mendapat diskon kain sisa (bawaan 30%), divalidasi server. Laporan susut potong per produk. |
| Label QR roll & rak | Products › Barcode: label roll format QR dan label rak (QR). QR berisi tautan `/app/scan/{kode}`: kamera HP membuka detail roll, isi rak, atau kartu stok; scanner di POS/opname membaca kodenya. |
| Piutang | Rekening koran pelanggan (cetak/PDF), tagihan publik bertanda tangan `/tagihan/{id}-{tanda tangan}`, kirim email/WhatsApp, pengingat otomatis H-n, jatuh tempo, lewat 7/14/30 hari (sekali per tahap). |
| WhatsApp ke pelanggan | Gateway Fonnte, Wablas, atau webhook penyedia lain (antrean, dikirim setelah respons, 3× percobaan): struk, pesanan siap diambil, voucher ulang tahun, pengingat tagihan, ringkasan pemilik. Diaktifkan per jenis di Integrations. |
| Gabung data ganda | Pelanggan (riwayat, piutang, poin, voucher) dan varian (stok, roll, ledger, transaksi, harga) dengan daftar dugaan ganda; sumber dinonaktifkan, tidak dihapus. |
| PPN & faktur pajak (`/app/finance/tax`) | Untuk PKP: PPN 12% dengan DPP nilai lain 11/12, harga termasuk/tidak termasuk PPN, PPN Keluaran terpisah di jurnal, draf faktur untuk pembeli ber-NPWP, ekspor XML impor Coretax, catat NSFP, cetak draf faktur. **Uji unggah satu file di Coretax dan cocokkan kode satuan sebelum dipakai rutin.** |
| Laporan keuangan (`/app/reports/financials`) | Laba rugi per bulan (per cabang) dan neraca per tanggal dari jurnal otomatis; saldo awal sebelum memakai Joinner ditampung sebagai "ekuitas awal". Ekspor CSV. |
| Saran pembelian otomatis | Demand Forecast (gudang): PR otomatis mingguan berisi barang "perlu pesan", menunggu persetujuan HO; tidak dobel selama PR sebelumnya belum diproses. |
| Konsinyasi (`/app/purchasing/consignment`) | Produk "titipan" diterima tanpa hutang; HPP terjualnya menjadi Hutang konsinyasi; tagihan konsinyasi (terjual − retur) menjadi hutang supplier di Payables. |
| Perangkat & sesi (`/app/account/sessions`) | Daftar sesi login, keluarkan perangkat lain; HO dapat membatasi akun kantor pusat ke IP/CIDR tertentu (dengan pengaman agar tidak terkunci). |
| Log & retensi | System Health: log error PHP (dikelompokkan), unduh, putar log. Cron mengarsipkan audit log lama ke CSV.gz lalu menghapusnya, juga notifikasi/WhatsApp/sesi lama (`retention` di config). |
| Ringkasan harian pemilik (`/app/reports/digest`) | Email/WhatsApp setiap pagi: penjualan vs minggu lalu, laba kotor, biaya, laba operasional, selisih kas, cabang belum tutup, piutang lewat jatuh tempo, stok menipis, persetujuan. |
| Katalog publik (`/katalog/{kode perusahaan}`) | Produk aktif, foto, harga (opsional), ketersediaan per cabang (Tersedia/Terbatas/Habis atau jumlah), tombol pesan WhatsApp. Tidak diindeks mesin pencari kecuali diizinkan. |

### WhatsApp gateway
```php
'whatsapp' => ['provider' => 'fonnte', 'token' => 'TOKEN_FONNTE', 'url' => ''],
// Wablas: ['provider' => 'wablas', 'token' => 'TOKEN', 'url' => 'https://jkt.wablas.com']
// Penyedia lain: ['provider' => 'webhook', 'token' => '...', 'url' => 'https://…'] menerima POST JSON {phone, message}
```
Setelah diatur, pilih jenis pesan di **Administration › Integrations** dan kirim pesan uji.

## Penyempurnaan tahap 4
| Fitur | Keterangan |
|---|---|
| Risiko kasir (`/app/reports/risk`) | Void, diskon manual, refund tunai, dan kas kurang per kasir dibanding median rekan satu cabang (≥ 2× dan di atas batas minimum, minimal 20 transaksi); peringatan mingguan ke HO. Penanda, bukan bukti. |
| Uji pulih backup | Backup menyimpan jumlah baris per tabel; cron mingguan (dan tombol di System Health) memulihkan backup ke tabel sementara lalu mencocokkan jumlahnya. |
| Tukar barang | Retur dengan pilihan "Tukar barang" membuka POS dengan kredit terkunci; barang pengganti minimal senilai kredit, selisih dibayar. Kredit bisa dicairkan tunai dari detail retur. |
| Saldo pelanggan | Isi ulang tunai/non-tunai di kasir, bayar dengan "Saldo", refund retur ke saldo, void mengembalikan saldo; buku saldo dan akun kewajiban di jurnal. |
| Jasa | Mode jual "Jasa" (jahit, potong, ongkir): tanpa stok, tidak bisa ditransfer/dipesan ke supplier. |
| Harga khusus & harga roll utuh | Harga per pelanggan per varian (HO); harga roll utuh berlaku otomatis bila seluruh roll yang belum dipotong dibeli. |
| PPh Final UMKM (`/app/finance/pph`) | 0,5% omzet bruto bulanan (orang pribadi: Rp 500 juta pertama per tahun bebas), pengingat setor, catat NTPN, peringatan mendekati batas Rp 4,8 miliar. |
| Persetujuan dari HP | Tautan sekali pakai (48 jam) lewat WhatsApp untuk PO, PR, dan void; buka tanpa login. Aktifkan di Approval Settings, isi nomor WA di Perangkat & sesi. |
| Retur barang titipan & umur | Retur pembelian "Barang titipan dikembalikan" ke penitip (tanpa potong hutang/jurnal); umur barang titipan per supplier. |
| Layar antrean (`/app/board`) | Mode TV per lokasi: picking/kirim, barang datang, PO ditunggu, roll belum di rak, pesanan pelanggan; diperbarui tiap 30 detik tanpa JavaScript. |
| Panduan awal (`/app/setup`) | Wizard 6 langkah untuk perusahaan baru (profil, lokasi, pengguna, produk, stok awal, transaksi pertama), status dicek dari data; banner di dashboard. |
| Bantuan & tur | Tombol **?** di topbar: panduan halaman, tanya-jawab, tur terpandu (POS, dashboard, katalog); Pusat Bantuan `/app/help` dengan pencarian sesuai hak akses. |
| Skala & arsip (`/app/admin/archive`) | Lihat di bawah. |
| English UI | Pilih bahasa di menu akun atau halaman login. Lihat di bawah. |

### Skala 1 juta transaksi
`tests/scale/run.sh [jumlah] [bulan]` menyalin data demo uji ke database terpisah `joinner_pos_scale`, mengisi transaksi sintetis (bawaan 1.000.000 penjualan dalam 36 bulan, ±75 detik), lalu mengukur 19 halaman berat dan kueri terberat (performance_schema). `ARCHIVE=1` juga menjalankan arsip dan memastikan neraca tidak berubah.

Hasil (1.002.783 penjualan, 2 juta baris, 2 juta mutasi stok): sebelum perbaikan 5 halaman > 3 detik (dashboard 5,8 dtk, neraca 9–15 dtk dan bisa kehabisan memori, laporan keuangan gagal karena > 65.535 placeholder). Sesudah: semua < 3 detik (dashboard ±2,5 dtk, neraca ±1 dtk, margin setahun ±2,6 dtk). Perbaikan (migrasi 039–040):
- indeks penutup untuk agregasi penjualan, pelanggan, pembayaran, dan baris penjualan; urutan kolom indeks unik `sales` dibalik agar optimizer tidak memindai semua penjualan perusahaan;
- "terakhir terjual/pertama masuk" memakai loose index scan;
- jurnal tidak lagi memakai daftar ID raksasa;
- laporan keuangan memakai snapshot total jurnal per bulan untuk bulan yang sudah lewat, dihitung ulang otomatis bila data bulan itu berubah (sidik jari per tabel sumber).

**Arsip transaksi**: penjualan > 24 bulan (beserta baris, roll, pembayaran, promo, dan returnya) dipindah ke tabel `arc_*`. Jurnal tiap bulan dihitung sebelum dan sesudah pemindahan; selisihnya disimpan sebagai jurnal ringkasan, sehingga laba rugi dan neraca tetap sama persis (diuji pada 299.315 penjualan). Yang tidak diarsip: penjualan dengan piutang, faktur pajak, pesanan, tukar barang, barang titipan belum ditagih, atau retur di bulan berikutnya. Struk lama tetap bisa dicari di Riwayat Penjualan (hanya-baca). Untuk data besar jalankan dari CLI: `php database/archive.php --company=KODE [--before=YYYY-MM] [--dry-run]`.

### English UI
Teks sumber tetap Bahasa Indonesia. `lang/en.php` (±2.000 teks) diterapkan saat render ke node teks dan atribut `placeholder`/`title`/`aria-label`/`alt` yang sama persis dengan kuncinya, sehingga data pengguna tidak ikut diterjemahkan (bungkus dengan `translate="no"` untuk memastikan). Kalimat dinamis memakai pola (`{n}` angka, `{s}` teks) atau `t()`; teks POS di `lang/en-js.php`. Struk, tagihan, label, dan dokumen untuk pelanggan/supplier tetap Bahasa Indonesia. Teks baru yang belum ada di kamus tampil dalam Bahasa Indonesia; tambahkan kuncinya ke `lang/en.php`.

## Penyempurnaan tahap 5
| Fitur | Keterangan |
|---|---|
| Rekonsiliasi bank (`/app/finance/bank`) | Impor CSV mutasi (BCA, Mandiri/BNI, BRI, atau format umum; baris ganda dilewati), lalu dicocokkan otomatis dengan transfer di kasir, setoran kas (otomatis terverifikasi), setelmen harian QRIS/kartu/e-wallet (toleransi MDR), terima piutang, bayar supplier, biaya, dan PPh. Kandidat bersaing dicocokkan manual. Biaya admin, MDR, dan bunga masuk jurnal. Ada daftar "di sistem, belum muncul di bank". |
| Persetujuan perubahan harga | Approval Settings › "Perubahan harga jual lebih dari (%)": perubahan harga atau harga roll di atas batas ditahan (harga lama tetap berlaku) dan harus disetujui pengguna lain (bukan pengaju). Berlaku juga untuk impor. |
| Portal pelanggan grosir (`/portal/{kode}`) | Akses dibuat HO dari halaman pelanggan (tautan aktivasi 72 jam lewat WhatsApp). Pelanggan login dengan email/HP untuk melihat harga khususnya dan stok per cabang, memesan (Sales Order kanal `portal` dengan cadangan stok, dicek terhadap limit kredit dan tagihan lewat jatuh tempo), melihat status pesanan, tagihan, dan rekening koran. |
| Penyeimbangan stok (`/app/inventory/rebalance`) | Saran memindahkan warna/motif dari cabang yang kelebihan (> 60 hari stok atau tidak laku) ke cabang yang hampir habis (< 7 hari) sampai 21 hari, dari laju jual 30 hari. Barang yang sudah diminta/dalam perjalanan ikut dihitung. Saran dibuat menjadi permintaan transfer biasa, dengan ringkasan mingguan ke HO. |
| Layar pelanggan | Tombol **Layar pelanggan** di POS: monitor kedua (BroadcastChannel, jalan offline) atau tablet (`/layar/{token}`, relay server) menampilkan barang, total, QRIS, kembalian, dan ucapan terima kasih. |
| Click & collect | Integrations › Katalog publik: pelanggan memesan dari katalog, memilih cabang, stok dicadangkan, lalu membayar QRIS dalam batas waktu (pembayaran menjadi uang muka penuh). Yang tidak dibayar dibatalkan otomatis. Halaman status bertanda tangan `/katalog/{kode}/pesanan/{id}-{sig}`. |
| Marketplace API langsung | Integrations › Marketplace: Shopee Open Platform v2 dan TikTok Shop 202309 (termasuk Tokopedia), dengan kredensial terenkripsi. Cron memetakan SKU, menarik pesanan siap kirim menjadi Sales Order (idempoten; pembatalan ikut), dan mengirim stok bebas yang berubah. **Uji dengan sandbox masing-masing sebelum produksi.** |
| Order jahit (`/app/sales/tailoring`) | Ukuran, asal kain, penjahit, tanggal jadi, alur potong → jahit → finishing → siap → diserahkan. WhatsApp dikirim saat siap, dan tiket bisa dicetak. Kain dan ongkos ditagih di POS, lalu struknya ditautkan. |
| Meteran digital & printer Bluetooth | POS: tombol **Meteran** membaca meteran kain USB/serial (Web Serial; kecepatan port di Integrations › Perangkat kasir) dan mengisi panjang saat bacaan stabil. Struk ESC/POS bisa langsung dicetak ke printer Bluetooth dari layar "Transaksi berhasil" (Chrome Android), dan printer diingat. |
| Absensi & jadwal (`/app/attendance`) | Kios QR per lokasi (kode berganti tiap 30 detik), karyawan memindai dengan HP. Dilengkapi jadwal mingguan, keterlambatan (dengan toleransi), koreksi admin, opsi wajib absen sebelum buka shift, dan rekap bulanan (hadir, jam, terlambat, upah harian, potongan, komisi) dengan ekspor CSV. |
| Cek terjemahan | Suite `i18n` merayapi ±380 halaman dalam English dan gagal bila ada teks UI Indonesia yang belum ada di `lang/en.php` (data dan dokumen pelanggan dikecualikan; pengecualian di `tests/i18n-allow.txt`). |
| Passkey & pemantauan | Akun › Login 2 langkah: tambah passkey (sidik jari/wajah/PIN), lalu login tanpa password. Passkey memenuhi kewajiban login 2 langkah. `/health?token=…` (config `monitor_token`) untuk UptimeRobot/Better Stack (200 sehat, 503 bermasalah). Cron mengirim email ke Super Admin bila backup, uji pulih, atau offsite gagal. |
| Laporan kustom (`/app/reports/custom`) | Pilih laporan dasar, kolom, filter, urutan, dan jumlah baris, lalu simpan. Bisa dikirim otomatis harian/mingguan/bulanan lewat email (tabel) atau WhatsApp (ringkasan + tautan), dengan hak akses pemilik. |

### Navigasi tanpa reload
Klik menu sidebar, link `/app/...`, dan form filter (GET) hanya mengganti topbar + konten. Sidebar tidak dimuat ulang, posisi gulirnya tetap, dan URL serta tombol Back/Forward tetap normal. Server menjawab `X-Pjax-Full` untuk halaman yang harus dimuat penuh: layout lain (struk, cetak, kios, login) atau halaman dengan skrip sendiri (POS, form PO/GRN/transfer/produk, opname). Form POST tetap dikirim biasa. Link dengan `data-no-pjax` atau `target` selalu dimuat penuh. Skrip yang perlu berjalan ulang setelah konten berganti bisa mendengarkan event `joinner:page`. Uji: `tests/browser/nav.py`.

## Pengujian
Semua uji memakai database terpisah dari `config/config.test.php` (salinan `config.php` dengan `dbname` berakhiran `_test`, `base_url` `http://localhost:8099`, `upload_dir` `storage/uploads-test`, `backup.dir` `storage/backups-test`, `payment.qris.provider` `fake`, `whatsapp.provider` `fake`, dan `error_log_file` `storage/logs-test/php-error.log`). Database utama tidak pernah disentuh.
```bash
tests/run.sh                 # semua suite (±1 menit): server uji dinyalakan otomatis
tests/run.sh pos phase7      # suite tertentu
UPDATE_EXPECTED=1 tests/run.sh pos   # perbarui baseline setelah perubahan perilaku yang disengaja
tests/bench.sh               # ukur waktu halaman berat (server uji harus jalan)
```
Suite lama (`pos`, `sales`, `products`, `users`, `stock3`, `purch4`) dibandingkan dengan `tests/expected/`; suite `phase5`–`phase11`, `i18n`, dan `pages` memeriksa sendiri (±1.180 pemeriksaan) di atas data transaksi demo 90 hari. `pages` membuka semua halaman untuk tiap peran, termasuk Super Admin, dan gagal bila ada error 500 atau pesan error PHP. Uji browser opsional (Chrome + `websocket-client`): `tests/browser/offline.py` (POS offline), `tests/browser/qris.py` (QRIS dinamis), `tests/browser/csp.py` (pelanggaran CSP/error JS), dan `tests/browser/pwa.py` (PWA & offline), `tests/browser/tour.py` (tur), `tests/browser/display.py` (layar pelanggan), dan `tests/browser/passkey.py` (passkey dengan virtual authenticator). Marketplace diuji dengan `tests/fake-marketplace.php` (memverifikasi tanda tangan Shopee/TikTok), passkey dengan autentikator perangkat lunak `tests/webauthn-soft.php`. Uji pemantauan butuh `'monitor_token' => 'uji-monitor-token'` di config.test.php. Uji backup offsite memakai server S3 tiruan `tests/fake-s3.php` dan vektor uji resmi AWS SigV4; format gateway WhatsApp diuji dengan `tests/fake-wa.php`.

## Struktur
| Folder | Isi | Akses web |
|---|---|---|
| `public_html/` | `index.php`, `.htaccess`, aset | Publik |
| `app/` | logika, rute, dan tampilan | Tidak |
| `config/` | konfigurasi dan kredensial | Tidak |
| `database/` | file migrasi dan `migrate.php` | Tidak |
| `storage/` | sesi dan log | Tidak |
| `brand/` | logo dan ikon (sumber) | Tidak perlu diunggah |

`LocalValetDriver.php` hanya untuk Laravel Herd di lokal dan tidak perlu diunggah.

## Deploy ke shared hosting
Butuh PHP 8.2+ dengan `pdo_mysql`, `mbstring`, dan `openssl`, Apache/LiteSpeed dengan rewrite, serta MySQL 5.7+ atau MariaDB 10.3+.

1. Unggah `app/`, `config/`, `database/`, dan `storage/` ke satu tingkat **di atas** `public_html`. Unggah isi `public_html/` ke `public_html`. Pastikan `storage/sessions`, `storage/logs`, dan `storage/uploads` dapat ditulis oleh PHP.
2. Buat database. Jika ada SSH, jalankan `php database/migrate.php`. Jika tidak, impor file di `database/migrations/` lewat phpMyAdmin **sesuai urutan nama**.
3. Di `config/config.php`: isi `base_url`, koneksi `db`, `app_key` acak, `setup_key`, dan pengaturan `mail` (SMTP dari akun email hosting). Pastikan `debug` bernilai `false`.
4. Pasang SSL, lalu aktifkan redirect HTTPS di `public_html/.htaccess`.
5. Buka `/app/register`, masukkan `setup_key`, dan daftarkan Super Admin.
6. Uji "Lupa password" untuk memastikan email terkirim.
7. cPanel › Cron Jobs: `0 2 * * * php /home/USER/joinner/database/cron.php --quiet` (tugas harian + backup).
8. Buka **Platform › System Health** dan pastikan tidak ada masalah (merah).
9. Atur backup offsite (lihat di atas) dan tekan **Kirim backup terbaru ke offsite** sekali untuk mengujinya.

### Deploy lewat SSH (`scripts/deploy.sh`)
Untuk server yang sudah terpasang (`config/config.php` dan database sudah ada). Sekali saja: salin `scripts/deploy.env.example` menjadi `scripts/deploy.env` (tidak masuk Git) dan isi alamat server, user, serta kunci SSH.

```bash
scripts/deploy.sh --dry-run   # lihat yang akan berubah, server tidak diubah
scripts/deploy.sh             # deploy commit terakhir (minta konfirmasi)
scripts/deploy.sh 1a2b3c4     # deploy commit tertentu, mis. kembali ke versi sebelumnya
```

- Hanya isi commit yang dikirim; perubahan yang belum di-commit tidak ikut.
- Folder kode di server disamakan persis dengan commit. `config/config.php` dan isi `storage/` tidak disentuh.
- Bila ada migrasi baru, database dibackup ke `storage/backups` di server, lalu migrasi dijalankan. Kembali ke commit lama tidak membatalkan migrasi.
- Setelah selesai, skrip memeriksa situs dan memastikan `config/` serta `database/` tidak terbuka ke publik.

### Checklist staging (sebelum produksi)
Buat subdomain staging (mis. `staging.domainanda.com`) dengan database terpisah, lalu:
- [ ] Salin backup produksi terbaru ke staging, jalankan `php database/migrate.php`, buka System Health: tidak ada merah.
- [ ] Login semua peran (HO, Admin Cabang, Admin Gudang, Kasir, Sales, Auditor); aktifkan 2FA untuk akun HO.
- [ ] POS: jual kain per meter dan pcs, retur, void, buka/tutup shift, biaya dari laci, kirim tutup harian.
- [ ] Printer thermal: cetak dari browser (58/80 mm) dan Bluetooth ESC/POS di perangkat kasir sesungguhnya.
- [ ] QRIS: `provider` `midtrans` dengan kunci **Sandbox**, URL notifikasi Midtrans ke `https://staging…/api/payments/midtrans`, bayar dari simulator Midtrans, pastikan tombol Bayar aktif otomatis. Baru setelah itu kunci Production.
- [ ] POS offline di tablet kasir: putus Wi-Fi, jual, sambung lagi, cek sinkron.
- [ ] Pasang PWA di tablet/HP (menu akun › Pasang aplikasi).
- [ ] Email: lupa password, struk via email, ringkasan notifikasi, voucher ulang tahun.
- [ ] Cron berjalan (System Health menampilkan waktu terakhir) dan backup offsite terkirim; uji pemulihan backup ke database kosong.
- [ ] Impor data awal dari Excel di staging dulu, periksa stok & harga, baru ulangi di produksi.

Situs harus berada di root domain atau subdomain, bukan di subfolder.

**Deploy lewat Git (seluruh repo di document root, mis. Hostinger Git → `public_html` akun):** `.htaccess` di root repo meneruskan semua URL ke `public_html/`, sehingga `app/`, `config/`, `storage/`, `tests/`, dan README tidak bisa diakses dari web. `config/config.php` tidak ada di Git, jadi buat sekali di server (salin dari `config/config.example.php`) lewat File Manager atau SSH.

## Permintaan demo
Semua tombol "Minta Demo" dan alamat `/demo` membuka WhatsApp (`demo_url()` di `app/helpers.php`). Nomornya bisa diganti lewat `contact.whatsapp` di `config.php`. Tabel `leads` tidak dipakai lagi.

## Sebelum publikasi
- [ ] Data kontak resmi diisi di `config.php`
- [ ] SMTP diatur dan email reset password diuji
- [ ] Privacy Policy dan Terms ditinjau, dan label draf dihapus
- [ ] Alat analytics dipilih (event sudah masuk ke `window.dataLayer`)
- [ ] Tombol minta demo (WhatsApp) dan register diuji di hosting
