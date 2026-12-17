<?php

/**
 * Mode demo: akun publik (HRD demo dan karyawan demo) untuk mencoba aplikasi di server terbuka.
 * Akun demo ditandai users.is_demo. Kata sandi demo dibaca dari .env dan tidak ditulis di kode.
 */
return [
    // Menampilkan kartu "Coba demo" di halaman login. Pembatasan akun demo tidak bergantung pada nilai ini.
    'enabled' => (bool) env('DEMO_MODE', false),

    // Kartu login ikut menampilkan kata sandi demo (disengaja: akun demo bersifat publik dan terbatas).
    'show_credentials' => (bool) env('DEMO_SHOW_CREDENTIALS', true),

    'hrd_password' => env('DEMO_HRD_PASSWORD'),
    'employee_password' => env('DEMO_EMPLOYEE_PASSWORD'),
    'min_password_length' => 12,

    'hrd_email' => 'hrd-demo@demo.toktok',
    'employee_count' => 20,
    'employee_email_pattern' => 'demo-%02d@demo.toktok',

    'department' => 'Demo',

    // Titik contoh (bukan kantor asli). Radius sangat besar supaya siapa pun dianggap "di dalam radius".
    'location' => [
        'name' => 'Lokasi Demo',
        'latitude' => -6.175392,
        'longitude' => 106.827153,
        'radius_meter' => 20000000,
    ],

    // Berkas foto pengganti (satu untuk semua absen demo); foto pengunjung tidak disimpan.
    'placeholder_photo_path' => 'demo/placeholder.jpg',
];
