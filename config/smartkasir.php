<?php

return [
    /*
    | First Owner account created by `php artisan db:seed` on a production
    | server. Read through config (not env()) so it still works after
    | `php artisan config:cache`.
    */
    'owner' => [
        'name' => env('OWNER_NAME', 'Pemilik Toko'),
        'email' => env('OWNER_EMAIL', 'owner@smartkasir.com'),
        'password' => env('OWNER_PASSWORD'),
    ],
];
