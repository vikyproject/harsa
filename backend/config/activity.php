<?php

use App\Models\Budget;
use App\Models\CommitteeMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Organization;
use App\Models\Risk;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\Transaction;
use App\Models\User;

return [
    'enabled' => (bool) env('ACTIVITY_LOG_ENABLED', true),

    // Catatan yang lebih tua dari ini dihapus oleh perintah pembersihan (Langkah 8.4)
    'retention_days' => (int) env('ACTIVITY_LOG_RETENTION_DAYS', 365),

    // Data yang perubahannya dicatat otomatis
    'models' => [
        User::class,
        Organization::class,
        Event::class,
        CommitteeMember::class,
        Sponsor::class,
        Sponsorship::class,
        Budget::class,
        Transaction::class,
        Document::class,
        Risk::class,
        Tournament::class,
        Team::class,
        GameMatch::class,
    ],

    // Kolom yang diabaikan sama sekali (bukan aktivitas pengguna)
    'ignore' => [
        'created_at', 'updated_at', 'deleted_at', 'remember_token', 'email_verified_at', 'last_login_at',
        'index_status', 'index_error', 'index_hash', 'indexed_at', 'score',
    ],

    // Kolom yang perubahannya dicatat, tetapi nilainya tidak pernah disimpan
    'redact' => ['password', 'content_text', 'file_path', 'logo_path'],

    'categories' => [
        'akun' => 'Akun pengguna',
        'organisasi' => 'Organisasi',
        'event' => 'Event',
        'panitia' => 'Panitia',
        'sponsor' => 'Sponsor',
        'keuangan' => 'Keuangan',
        'dokumen' => 'Dokumen',
        'risiko' => 'Risiko',
        'turnamen' => 'Turnamen',
        'ai' => 'AI',
        'keamanan' => 'Keamanan',
    ],

    'actions' => [
        'created' => 'Dibuat',
        'updated' => 'Diubah',
        'deleted' => 'Dihapus',
        'restored' => 'Dipulihkan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'login' => 'Masuk',
        'logout' => 'Keluar',
        'login_failed' => 'Gagal masuk',
        'download' => 'Unduh',
        'export' => 'Ekspor',
        'ai_analysis' => 'Analisis AI',
        'index' => 'Pengindeksan',
    ],

    // Nama kolom yang tampil di rincian perubahan
    'labels' => [
        'name' => 'Nama', 'title' => 'Judul', 'status' => 'Status', 'location' => 'Lokasi', 'description' => 'Deskripsi',
        'start_date' => 'Tanggal mulai', 'end_date' => 'Tanggal selesai', 'category' => 'Kategori', 'amount' => 'Jumlah',
        'planned_amount' => 'Anggaran', 'position' => 'Jabatan', 'division' => 'Divisi', 'role' => 'Peran',
        'is_active' => 'Aktif', 'email' => 'Email', 'password' => 'Kata sandi', 'likelihood' => 'Kemungkinan',
        'impact' => 'Dampak', 'mitigation' => 'Rencana mitigasi', 'owner_id' => 'Penanggung jawab',
        'access_level' => 'Tingkat akses', 'is_confidential' => 'Rahasia', 'value' => 'Nilai', 'package_name' => 'Paket',
        'game' => 'Gim', 'seed' => 'Unggulan', 'captain_name' => 'Kapten', 'scheduled_at' => 'Jadwal',
        'score_a' => 'Skor A', 'score_b' => 'Skor B', 'type' => 'Jenis', 'transaction_date' => 'Tanggal transaksi',
        'content_text' => 'Isi materi', 'file_path' => 'Berkas', 'current_version' => 'Versi', 'event_id' => 'Event',
        'user_id' => 'Pengguna', 'sponsor_id' => 'Sponsor', 'team_a_id' => 'Tim A', 'team_b_id' => 'Tim B',
        'original_name' => 'Nama berkas', 'proof_document_id' => 'Bukti transaksi', 'round' => 'Ronde', 'format' => 'Format',
    ],
];