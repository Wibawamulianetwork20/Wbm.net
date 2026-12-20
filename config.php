<?php
// Salin menjadi config.php, lalu isi sesuai hosting WBM.NET.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'Info-gangguan',
    'db_user' => 'root',
    'db_pass' => 'root',
    'db_charset' => 'utf8mb4',

    // Isi token Fonnte di server. Jangan bagikan token ini.
    'fonnte_token' => 'ISI_TOKEN_FONNTE',

    // WAJIB disesuaikan dengan session login admin WBM.NET.
    // Contoh: 'admin_id' jika aplikasi memakai $_SESSION['admin_id'].
    // 'admin_session_key' => 'admin_id',

    // Batasi pengiriman untuk uji coba. Ganti 0 setelah pengujian.
    'test_mode' => true,
    'test_number' => '628xxxxxxxxxx',

    'app_name' => 'WBM.NET - Notifikasi Gangguan',
];
