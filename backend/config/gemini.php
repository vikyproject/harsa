<?php

return [
    'api_key' => env('GEMINI_API_KEY'),

    'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),

    // Model embedding dan jumlah dimensi vektor. Mengganti salah satunya berarti semua dokumen harus diindeks ulang.
    'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
    'embedding_dimensions' => (int) env('GEMINI_EMBEDDING_DIMENSIONS', 768),

    // Model untuk menyusun jawaban. Sengaja tidak punya nilai bawaan: pilih dari hasil `php artisan gemini:check`.
    'chat_model' => env('GEMINI_CHAT_MODEL'),

    'timeout' => (int) env('GEMINI_TIMEOUT', 30),
];