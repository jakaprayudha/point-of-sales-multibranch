# Joinner POS

MVP dengan PHP, HTML, dan JavaScript untuk shared hosting. Berisi landing page dan fondasi aplikasi: register Super Admin, login, reset password lewat email, dan navigasi seluruh modul.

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
| Alamat | Fungsi |
|---|---|
| `/app/register` | Mendaftarkan Super Admin pertama. Wajib memasukkan `setup_key` dari `config.php`. Setelah ada pengguna, halaman ini tertutup. |
| `/app/login` | Login. Diblokir 15 menit setelah 5 kali salah. |
| `/app/forgot-password` | Mengirim link reset password (berlaku 60 menit, sekali pakai). |
| `/app/dashboard` | Dashboard dan daftar semua modul. |
| `/app/{grup}/{item}` | Halaman modul. Daftar modul ada di `app/Modules.php`. |

Super Admin memiliki permission `*`, jadi dapat membuka semua modul. Peran lain nanti diberi permission berformat `grup.item.view`, misalnya `sales.pos.view`. Login, logout, register, dan reset password dicatat di tabel `audit_logs`.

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

1. Unggah `app/`, `config/`, `database/`, dan `storage/` ke satu tingkat **di atas** `public_html`. Unggah isi `public_html/` ke `public_html`. Pastikan `storage/sessions` dan `storage/logs` dapat ditulis oleh PHP.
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
