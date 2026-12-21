<?php

return [
    // Batas permintaan API per menit: per pengguna yang sudah masuk, dan per alamat IP untuk tamu. 0 = tanpa batas.
    'api_rate_limit' => (int) env('API_RATE_LIMIT_PER_MINUTE', 240),
    'guest_rate_limit' => (int) env('API_GUEST_RATE_LIMIT_PER_MINUTE', 60),

    // Aktifkan hanya setelah aplikasi dilayani lewat HTTPS (Langkah 9.3)
    'hsts' => (bool) env('SECURITY_HSTS', false),

    // Masa berlaku token dalam menit sejak dibuat (saat masuk). 720 = 12 jam. null = tidak pernah kedaluwarsa.
    'expiration' => env('SANCTUM_TOKEN_EXPIRATION', 720) ? (int) env('SANCTUM_TOKEN_EXPIRATION', 720) : null,
];