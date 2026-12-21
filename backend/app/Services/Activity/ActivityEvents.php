<?php

namespace App\Services\Activity;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Kejadian yang tidak berupa perubahan data: masuk, keluar, unduh, AI, dan pengindeksan manual. */
class ActivityEvents
{
    public function __construct(private ActivityRecorder $recorder) {}

    public function loginSucceeded(User $user): void
    {
        $this->recorder->record([
            'actor' => $user,
            'action' => 'login',
            'category' => 'keamanan',
            'subject_type' => 'akun',
            'subject_id' => $user->user_id,
            'subject_label' => $user->name,
            'description' => 'masuk ke aplikasi',
        ]);
    }

    /** Kata sandi yang dicoba tidak pernah diterima di sini. Dibatasi per alamat IP agar tabel tidak dibanjiri. */
    public function loginFailed(string $email, string $reason): void
    {
        $ip = request()->ip() ?? 'cli';
        if (! RateLimiter::attempt('activity-login-failed:'.$ip, 10, fn () => true, 60)) {
            return;
        }

        $email = Str::limit(mb_strtolower(trim($email)), 100, '');

        $this->recorder->record([
            'actor' => null,
            'action' => 'login_failed',
            'category' => 'keamanan',
            'subject_type' => 'akun',
            'subject_label' => $email,
            'description' => "gagal masuk dengan email {$email} ({$reason})",
        ]);
    }

    public function loggedOut(User $user): void
    {
        $this->recorder->record([
            'actor' => $user,
            'action' => 'logout',
            'category' => 'keamanan',
            'subject_type' => 'akun',
            'subject_id' => $user->user_id,
            'subject_label' => $user->name,
            'description' => 'keluar dari aplikasi',
        ]);
    }

    /** Unduhan yang berhasil. Unduhan berulang oleh orang yang sama dalam 10 menit dicatat sekali. */
    public function documentDownloaded(Document $document, ?DocumentVersion $version = null): void
    {
        $user = request()->user();
        $key = 'activity:download:'.($user?->user_id ?? 'x').':'.$document->document_id.':'.($version?->getKey() ?? 'terkini');
        if (! Cache::store('file')->add($key, 1, 600)) {
            return;
        }

        $proof = $document->category === 'Bukti transaksi';
        $noun = $proof ? 'bukti transaksi' : ($document->is_confidential ? 'dokumen rahasia' : 'dokumen');
        $number = $version ? ($version->getAttribute('version_number') ?? $version->getAttribute('version')) : null;
        $eventName = $document->event_id ? Event::withTrashed()->whereKey($document->event_id)->value('name') : null;

        $text = "mengunduh {$noun} {$document->title}"
            .($version ? ($number ? " (versi {$number})" : ' (versi lama)') : '')
            .($eventName ? " di {$eventName}" : '');

        $this->recorder->record([
            'action' => 'download',
            'category' => $proof ? 'keuangan' : 'dokumen',
            'subject_type' => 'dokumen',
            'subject_id' => $document->document_id,
            'subject_label' => $document->title,
            'event_id' => $document->event_id,
            'event_name' => $eventName,
            'description' => $text,
        ]);
    }

    /** Dipanggil hanya bila analisis benar-benar memanggil Gemini. */
    public function riskAnalysis(Event $event, int $suggestions, ?string $model): void
    {
        $this->recorder->record([
            'action' => 'ai_analysis',
            'category' => 'ai',
            'subject_type' => 'event',
            'subject_id' => $event->event_id,
            'subject_label' => $event->name,
            'event_id' => $event->event_id,
            'event_name' => $event->name,
            'description' => "menjalankan analisis risiko AI untuk {$event->name} ({$suggestions} usulan)",
            'diff' => $model ? ['model' => ['label' => 'Model', 'old' => null, 'new' => $model]] : null,
        ]);
    }

    public function indexRequested(Document $document): void
    {
        $this->recorder->record([
            'action' => 'index',
            'category' => 'ai',
            'subject_type' => 'dokumen',
            'subject_id' => $document->document_id,
            'subject_label' => $document->title,
            'event_id' => $document->event_id,
            'event_name' => $document->event_id ? Event::withTrashed()->whereKey($document->event_id)->value('name') : null,
            'description' => "meminta pengindeksan AI untuk dokumen {$document->title}",
        ]);
    }

    public function indexAll(int $count): void
    {
        $this->recorder->record([
            'action' => 'index',
            'category' => 'ai',
            'description' => "meminta pengindeksan AI untuk {$count} dokumen yang belum diindeks",
        ]);
    }
}