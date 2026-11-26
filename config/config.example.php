<?php
// Salin menjadi config/config.php lalu sesuaikan. Jangan commit config.php.
return [
    // URL publik tanpa garis miring di akhir. Dipakai untuk canonical, Open Graph, dan sitemap.
    'base_url' => 'http://localhost:8000',
    'debug' => false,

    // Lokal: SQLite (tabel dibuat otomatis).
    'db' => [
        'dsn' => 'sqlite:' . __DIR__ . '/../storage/local.sqlite',
        'user' => null,
        'pass' => null,
    ],
    // Shared hosting: impor database/schema.sql, lalu ganti blok di atas dengan:
    // 'db' => [
    //     'dsn' => 'mysql:host=localhost;dbname=NAMA_DB;charset=utf8mb4',
    //     'user' => 'USER_DB',
    //     'pass' => 'PASSWORD_DB',
    // ],

    // Isi hanya dengan data resmi yang sudah diverifikasi. Yang kosong tidak ditampilkan.
    'contact' => [
        'company' => '',
        'email' => '',
        'phone' => '',
        'whatsapp' => '', // format internasional, angka saja: 62812xxxxxxx
        'address' => '',
    ],

    // Notifikasi lead baru lewat mail(). Kosongkan untuk menonaktifkan.
    'sales_email' => '',
    'mail_from' => '', // alamat pada domain hosting, misalnya no-reply@domainanda.com

    // String acak panjang, untuk menyamarkan alamat IP pada pembatas pengiriman form.
    'app_key' => 'GANTI-DENGAN-STRING-ACAK',
];
