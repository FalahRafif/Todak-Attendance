<?php

/*
|--------------------------------------------------------------------------
| Kata sandi awal akun Admin dan HRD (lingkungan selain local dan testing)
|--------------------------------------------------------------------------
|
| Migrasi lama membuat akun bawaan (admin@, hrd@, dan akun contoh lain) dengan kata sandi "password".
| Migrasi database/migrations/0.0.8 mengganti kata sandi itu pada deploy produksi dengan nilai di bawah, dan
| mematikan akun contoh lain. Dibaca lewat config (bukan env() langsung) supaya tetap terbaca saat config di-cache.
|
*/

return [
    'admin_password' => env('INITIAL_ADMIN_PASSWORD'),
    'hrd_password' => env('INITIAL_HRD_PASSWORD'),
    'min_length' => 12,
];
