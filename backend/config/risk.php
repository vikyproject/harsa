<?php

return [
    // Event yang mulai dalam sekian hari dianggap "sudah dekat"
    'soon_days' => 7,

    // Event tanpa catatan risiko, atau tanpa bendahara dan sekretaris, diingatkan bila mulai dalam sekian hari
    'horizon_days' => 30,

    // Risiko Terbuka yang tidak diperbarui selama sekian hari dianggap terlupakan
    'stale_days' => 14,

    // Realisasi anggaran (persen) yang mulai diingatkan
    'budget_warn_pct' => 90,

    // Nilai sponsor Deal di bawah persen ini dari anggaran diingatkan
    'sponsor_min_pct' => 50,

    // Kata awal pada judul atau kategori risiko yang menandai suatu topik sudah punya catatan risiko
    'keywords' => [
        'finance' => ['dana', 'anggaran', 'keuangan', 'biaya', 'finansial', 'sponsor', 'kas'],
        'schedule' => ['jadwal', 'penjadwalan', 'peserta', 'turnamen', 'pertandingan', 'wasit', 'bagan', 'registrasi'],
    ],

    // ---- Analisis AI ----
    'ai' => [
        // Model khusus analisis risiko. Bila kosong, memakai GEMINI_CHAT_MODEL.
        'model' => env('GEMINI_RISK_MODEL'),

        // Batas analisis per hari (waktu Pasifik, sesuai reset kuota Gemini). 0 = tanpa batas.
        'daily_limit' => (int) env('RISK_AI_DAILY_LIMIT', 100),

        // Batas per menit untuk seluruh aplikasi, dan per pengguna. 0 = tanpa batas.
        'per_minute' => (int) env('RISK_AI_PER_MINUTE', 8),
        'per_user_per_minute' => 3,

        // Hasil yang sama (data event tidak berubah) dipakai ulang selama sekian menit
        'cache_minutes' => 10,

        'max_suggestions' => 6,
        'max_existing_risks' => 40,
        'max_output_tokens' => 4096,
        'temperature' => 0.4,
    ],
];