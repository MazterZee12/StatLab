<?php

return [
    /*
    | Akun admin dibuat oleh UserSeeder. Atur lewat .env agar kredensial tidak
    | tertanam di kode, lalu jalankan: php artisan db:seed
    */
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@statlab.test'),
        'password' => env('ADMIN_PASSWORD', 'ganti-password-ini'),
    ],
];
