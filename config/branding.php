<?php

/*
|--------------------------------------------------------------------------
| Merek aplikasi (nama dan logo)
|--------------------------------------------------------------------------
|
| Bendera merek dibaca dari APP_NAME di .env: bila isinya "toktok" (huruf besar atau kecil bebas), aplikasi memakai
| nama "Toktok Attendance" dengan logo Toktok. Nilai lain (kosong, "todak", "Todak Attendance", dst.) memakai merek
| bawaan "Todak Attendance". Dibaca lewat config supaya tetap berlaku saat config di-cache.
|
| Logo dipakai di sidebar, header, halaman login, dan favicon. "logo_white" untuk latar gelap.
|
*/

return [
    'flag' => env('APP_NAME'),

    'brands' => [
        'todak' => [
            'name' => 'Todak Attendance',
            'logo' => 'assets/etherno/public/icon_trans_2.png',
            'logo_white' => 'assets/etherno/public/icon_trans_white_1.png',
            'favicon' => 'assets/etherno/public/icon_trans_2.png',
        ],
        'toktok' => [
            'name' => 'Toktok Attendance',
            'logo' => 'assets/brand/toktok/logo.png',
            'logo_white' => 'assets/brand/toktok/logo-white.png',
            'favicon' => 'assets/brand/toktok/favicon.png',
        ],
    ],
];
