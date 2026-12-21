<?php

return [
    // Ukuran target satu potongan (karakter) dan tumpang tindih antarpotongan
    'chunk_size' => 1000,
    'chunk_overlap' => 150,

    // Sisa teks di ujung bagian yang lebih pendek dari ini digabung ke potongan sebelumnya
    'min_chunk_chars' => 40,

    // Batas satu dokumen. Melebihinya, dokumen dinyatakan gagal diindeks (tidak dipotong diam-diam).
    'max_chars' => 400000,
    'max_chunks' => 400,

    // Batas baris data yang dibaca dari satu lembar Excel atau satu berkas CSV
    'max_sheet_rows' => 5000,

    // Ukuran maksimal satu entri di dalam berkas docx, xlsx, atau pptx setelah dibuka (byte)
    'max_zip_entry_bytes' => 30 * 1024 * 1024,

    // Jenis berkas yang bisa dibaca
    'supported' => ['txt', 'csv', 'pdf', 'docx', 'xlsx', 'pptx'],

    // ---- Pengindeksan ----

    // Bila false, tidak ada dokumen yang dikirim otomatis ke Gemini; pengindeksan hanya lewat tombol Indeks
    'auto_index' => (bool) env('KNOWLEDGE_AUTO_INDEX', true),

    // Jumlah potongan per permintaan embedding
    'embed_batch' => 20,

    // Perkiraan karakter per token untuk teks Indonesia (sengaja rendah agar perkiraan token tidak terlalu kecil)
    'chars_per_token' => 3,

    // Pengatur laju: token per menit yang boleh dipakai pengindeksan (di bawah batas Gemini)
    'embed_tokens_per_minute' => (int) env('KNOWLEDGE_EMBED_TOKENS_PER_MINUTE', 25000),

    // Batas potongan teks yang dikirim per hari (waktu Pasifik, sesuai reset kuota Gemini). 0 = tanpa batas.
    // Sisanya dicadangkan untuk pertanyaan pengguna.
    'embed_daily_limit' => (int) env('KNOWLEDGE_EMBED_DAILY_LIMIT', 850),

    // Lama satu putaran pekerja sebelum tugas dilepas dan dilanjutkan (detik). Harus < batas waktu tugas (280).
    'run_budget_seconds' => 200,

    // ---- Pencarian dan jawaban ----

    // Jumlah potongan paling banyak yang dikirim sebagai konteks
    'top_k' => 6,

    // Potongan dengan kemiripan di bawah ini tidak dipakai. Setel dengan `php artisan knowledge:search`.
    'min_similarity' => (float) env('KNOWLEDGE_MIN_SIMILARITY', 0.45),

    // Potongan yang skornya lebih dari ini di bawah potongan terbaik juga dibuang
    'relative_margin' => 0.15,

    // Pertanyaan dan riwayat
    'max_question_chars' => 500,
    'history_turns' => 4,
    'history_chars' => 600,

    // Batas total teks kutipan yang dikirim ke model (karakter)
    'context_chars' => 7500,

    // Batas pertanyaan per pengguna per menit. 0 = tanpa batas.
    'ask_per_minute' => (int) env('KNOWLEDGE_ASK_PER_MINUTE', 10),

    // Anggaran token jawaban (mencakup "pemikiran" model)
    'answer_max_tokens' => 2048,
];