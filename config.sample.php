<?php
// Salin file ini menjadi config.php untuk mengubah pengaturan bawaan.
return [
    // Lokasi file database SQLite. Sebaiknya di luar folder public.
    'db_path'  => __DIR__ . '/data/pakerte.sqlite',
    'timezone' => 'Asia/Jakarta',   // Asia/Makassar (WITA) / Asia/Jayapura (WIT)
    'debug'    => false,            // true hanya saat pengembangan

    // --- Pembayaran online (opsional) ---
    // Alamat lengkap aplikasi, dipakai untuk tautan kembali dari Midtrans & webhook.
    // Kosongkan agar dideteksi otomatis. Contoh: 'https://rt05.contoh.id'
    // 'base_url' => '',
    // Server key Midtrans lebih aman disimpan di sini daripada di database.
    // 'midtrans_server_key' => 'Mid-server-xxxxxxxxxxxxxxxx',
    // 'midtrans_production' => true,   // false = sandbox (uji coba)
];
