# Joinner POS

MVP dengan PHP, HTML, dan JavaScript untuk shared hosting. Saat ini berisi landing page. Aplikasi operasional belum dibuat.

## Menjalankan di lokal
```bash
cp config/config.example.php config/config.php   # jika belum ada
php -S localhost:8000 -t public_html public_html/index.php
```
Mode lokal memakai SQLite di `storage/local.sqlite`.

## Struktur
| Folder | Isi | Akses web |
|---|---|---|
| `public_html/` | `index.php`, `.htaccess`, aset | Publik |
| `app/` | logika dan tampilan | Tidak |
| `config/` | konfigurasi dan kredensial | Tidak |
| `database/` | skema MySQL | Tidak |
| `storage/` | database lokal | Tidak |

## Deploy ke shared hosting
Butuh PHP 8.2+ dengan `pdo_mysql` dan `mbstring`, Apache/LiteSpeed dengan rewrite, serta MySQL atau MariaDB.

1. Unggah `app/` dan `config/` ke satu tingkat **di atas** `public_html`. Unggah isi `public_html/` ke `public_html`.
2. Buat database, lalu impor `database/schema.sql`.
3. Di `config/config.php`: isi `base_url`, ganti `db` ke MySQL, isi `app_key` acak, dan pastikan `debug` bernilai `false`.
4. Pasang SSL, lalu aktifkan redirect HTTPS di `public_html/.htaccess`.

Situs harus berada di root domain atau subdomain, bukan di subfolder.

## Melihat lead
Buka tabel `leads` melalui phpMyAdmin. Halaman admin belum tersedia.

## Sebelum publikasi
- [ ] Data kontak resmi diisi di `config.php`
- [ ] `sales_email` dan `mail_from` diisi, lalu pengiriman email diuji
- [ ] Privacy Policy dan Terms ditinjau, dan label draf dihapus
- [ ] Logo final dan gambar Open Graph
- [ ] Alat analytics dipilih (event sudah masuk ke `window.dataLayer`)
- [ ] Form diuji di hosting dengan MySQL
