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

## Pengujian dengan database terpisah
Jangan menguji di database yang sedang dipakai. Buat `config/config.test.php` (salinan `config.php` dengan `dbname=joinner_pos_test`, `base_url` `http://localhost:8099`, dan `upload_dir` ke folder terpisah), lalu:
```bash
mysql -uroot -e "CREATE DATABASE joinner_pos_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
JOINNER_CONFIG=$PWD/config/config.test.php php database/migrate.php
JOINNER_CONFIG=$PWD/config/config.test.php php -S localhost:8099 -t public_html public_html/index.php
```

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

Situs harus berada di root domain atau subdomain, bukan di subfolder.

## Melihat lead demo
Buka tabel `leads` melalui phpMyAdmin. Halaman admin untuk lead belum tersedia.

## Sebelum publikasi
- [ ] Data kontak resmi diisi di `config.php`
- [ ] SMTP diatur dan email reset password diuji
- [ ] Privacy Policy dan Terms ditinjau, dan label draf dihapus
- [ ] Alat analytics dipilih (event sudah masuk ke `window.dataLayer`)
- [ ] Form demo dan register diuji di hosting
