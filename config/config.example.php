<?php
// Salin menjadi config/config.php lalu sesuaikan. Jangan commit config.php.
return [
    // URL publik tanpa garis miring di akhir. Dipakai untuk canonical, sitemap, dan link di email.
    'base_url' => 'https://domainanda.com',
    'debug' => false,

    'db' => [
        'dsn' => 'mysql:host=localhost;dbname=NAMA_DB;charset=utf8mb4',
        'user' => 'USER_DB',
        'pass' => 'PASSWORD_DB',
    ],

    // Isi hanya dengan data resmi yang sudah diverifikasi. Yang kosong tidak ditampilkan.
    'contact' => [
        'company' => '',
        'email' => '',
        'phone' => '',
        'whatsapp' => '', // format internasional, angka saja: 62812xxxxxxx
        'address' => '',
    ],

    // Email untuk reset password dan notifikasi lead.
    //   'log'  : tidak dikirim, ditulis ke storage/logs/mail.log (untuk lokal)
    //   'smtp' : kirim lewat SMTP (disarankan, misalnya akun email di cPanel)
    //   'mail' : fungsi mail() bawaan PHP (sering masuk spam di shared hosting)
    'mail' => [
        'driver' => 'smtp',
        'from_address' => 'no-reply@domainanda.com',
        'from_name' => 'Joinner POS',
        'smtp' => [
            'host' => 'mail.domainanda.com',
            'port' => 465,            // 465 untuk ssl, 587 untuk tls
            'encryption' => 'ssl',    // 'ssl', 'tls', atau '' (tanpa enkripsi, tidak disarankan)
            'username' => 'no-reply@domainanda.com',
            'password' => '',
        ],
    ],

    // Alamat penerima notifikasi lead demo. Kosongkan untuk menonaktifkan.
    'sales_email' => '',

    // String acak panjang (minimal 32 karakter). Dipakai untuk menyamarkan alamat IP.
    'app_key' => 'GANTI-DENGAN-STRING-ACAK',

    // Folder unggahan (foto produk) di luar public_html. Kosongkan untuk memakai storage/uploads.
    'upload_dir' => '',

    // Kode yang wajib dimasukkan saat mendaftarkan Super Admin pertama di /app/register.
    // Selama masih kosong, pendaftaran tidak dapat dilakukan. Setelah Super Admin terdaftar,
    // halaman register tertutup otomatis.
    'setup_key' => '',

    // QRIS dinamis lewat payment gateway. provider: '' (nonaktif), 'midtrans', atau 'fake' (mode uji tanpa akun).
    // Midtrans: isi server_key (Sandbox: SB-Mid-server-…), set production true saat live, dan arahkan
    // Payment Notification URL di dashboard Midtrans ke https://domainanda.com/api/payments/midtrans
    'payment' => [
        'qris' => ['provider' => '', 'server_key' => '', 'production' => false, 'acquirer' => 'gopay'],
    ],

    // WhatsApp ke pelanggan lewat gateway. provider: '' (nonaktif), 'fonnte', 'wablas', 'webhook', atau 'fake' (uji).
    // Fonnte: token dari dashboard Fonnte. Wablas: token dan url server (mis. https://jkt.wablas.com).
    // Webhook: url penyedia lain yang menerima POST JSON {phone, message} dengan header Authorization: Bearer token.
    // Pilih jenis pesan yang dikirim di Administration › Integrations.
    'whatsapp' => ['provider' => '', 'token' => '', 'url' => ''],

    // Retensi data (cron harian): audit log diarsipkan ke backup.dir/archive lalu dihapus; data sementara lama dihapus.
    'retention' => ['audit_days' => 730, 'notifications_days' => 180, 'whatsapp_days' => 180, 'sessions_days' => 90],

    // Backup database (php database/backup.php atau cron harian). Kosongkan dir untuk storage/backups.
    'backup' => [
        'enabled' => true,
        'dir' => '',
        'keep' => 14,    // jumlah file backup terakhir yang disimpan
        // Salinan di luar server (S3-compatible: Cloudflare R2, AWS S3, Backblaze B2, Wasabi, MinIO). Kosongkan endpoint untuk menonaktifkan.
        'offsite' => [
            'endpoint' => '',          // mis. https://ACCOUNT_ID.r2.cloudflarestorage.com
            'region' => 'auto',        // R2: auto; AWS: ap-southeast-1
            'bucket' => '',
            'key' => '',
            'secret' => '',
            'prefix' => 'joinner/',
            'keep_days' => 30,
            'encrypt_key' => '',       // frasa rahasia untuk enkripsi AES-256-GCM (simpan juga di tempat aman lain)
        ],
    ],
];
