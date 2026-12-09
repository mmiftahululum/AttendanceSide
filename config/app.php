<?php
declare(strict_types=1);

return [
    'name' => 'HackAttend',
    'tagline' => 'Aplikasi Absensi PWA',
    'timezone' => 'Asia/Jakarta',
    // Kosongkan untuk deteksi otomatis base path sesuai lokasi folder di web server.
    'base_path' => getenv('APP_BASE_PATH') ?: '',
    'session' => [
        'name' => 'hackattend_sid',
        'lifetime' => 60 * 60 * 8, // 8 jam
        'samesite' => 'Lax',
    ],
];
