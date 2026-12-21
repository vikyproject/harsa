<?php

namespace App\Services\Activity;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Str;
use Throwable;

class ActivityRecorder
{
    /**
     * Menulis satu catatan. Tidak pernah melempar galat: kegagalan mencatat tidak boleh menggagalkan aksi pengguna.
     *
     * Kunci: action, category, description (wajib); subject_type, subject_id, subject_label, event_id, event_name, diff;
     * actor (User atau null untuk "Sistem"; bila tidak diberikan, pengguna yang sedang login).
     */
    public function record(array $data): void
    {
        if (! config('activity.enabled')) {
            return;
        }

        try {
            $actor = array_key_exists('actor', $data) ? $data['actor'] : $this->currentUser();
            $web = ! app()->runningInConsole();

            ActivityLog::create([
                'actor_id' => $actor?->user_id,
                'actor_name' => $actor ? Str::limit($actor->name, 100, '') : null,
                'actor_role' => $actor?->role,
                'action' => $data['action'],
                'category' => $data['category'],
                'subject_type' => $data['subject_type'] ?? null,
                'subject_id' => $data['subject_id'] ?? null,
                'subject_label' => isset($data['subject_label']) ? Str::limit((string) $data['subject_label'], 255, '') : null,
                'event_id' => $data['event_id'] ?? null,
                'event_name' => isset($data['event_name']) ? Str::limit((string) $data['event_name'], 255, '') : null,
                'description' => Str::limit((string) $data['description'], 600, '...'),
                'diff' => $data['diff'] ?? null,
                'ip_address' => $web ? request()->ip() : null,
                'user_agent' => $web ? Str::limit((string) request()->userAgent(), 255, '') : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function currentUser(): ?User
    {
        return app()->runningInConsole() ? null : request()->user();
    }
}