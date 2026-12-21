<?php

namespace App\Services;

use App\Models\CommitteeMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DocumentAccess
{
    /** Disimpan per pengguna dan jabatan agar tidak ada kueri berulang untuk setiap dokumen. */
    private array $cache = [];

    /** Id event (yang belum dihapus) tempat pengguna menjabat. Kosongkan $positions untuk semua jabatan. */
    public function eventIdsWith(User $user, array $positions = []): array
    {
        $key = $user->user_id.':'.implode(',', $positions);

        return $this->cache[$key] ??= CommitteeMember::query()
            ->join('events', fn ($join) => $join->on('events.event_id', '=', 'committee_members.event_id')->whereNull('events.deleted_at'))
            ->where('committee_members.user_id', $user->user_id)
            ->when($positions, fn ($query) => $query->whereIn('committee_members.position', $positions))
            ->pluck('committee_members.event_id')
            ->all();
    }

    public function canView(User $user, Document $document): bool
    {
        // Dokumen milik event yang sudah dihapus tidak bisa dibuka siapa pun
        if ($document->event_id && ! $document->event) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        $member = $this->eventIdsWith($user);
        $pengurus = $this->eventIdsWith($user, CommitteeMember::PENGURUS_POSITIONS);

        return match ($document->access_level) {
            Document::ACCESS_SEMUA => true,
            Document::ACCESS_PANITIA => $document->event_id !== null
                && in_array($document->event_id, $member, true),
            Document::ACCESS_PENGURUS => $document->event_id === null
                ? $pengurus !== []
                : in_array($document->event_id, $pengurus, true),
            default => false,
        };
    }

    public function canManage(User $user, Document $document): bool
    {
        return $this->canCreate($user, $document->event_id ? $document->event : null)
            && ! ($document->event_id && ! $document->event);
    }

    /** Admin; sekretaris event itu; atau, untuk dokumen organisasi, sekretaris di event mana pun. */
    public function canCreate(User $user, ?Event $event): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $ids = $this->eventIdsWith($user, [CommitteeMember::POSITION_SEKRETARIS]);

        return $event ? in_array($event->event_id, $ids) : $ids !== [];
    }

    /** Membatasi kueri dokumen pada yang boleh dilihat pengguna ini. */
    public function restrict(Builder $query, User $user): Builder
    {
        // Dokumen milik event yang sudah dihapus tidak tampil
        $query->where(fn ($q) => $q->whereNull('documents.event_id')->orWhereHas('event'));

        if ($user->isAdmin()) {
            return $query;
        }

        $member = $this->eventIdsWith($user);
        $pengurus = $this->eventIdsWith($user, CommitteeMember::PENGURUS_POSITIONS);

        return $query->where(function ($q) use ($member, $pengurus) {
            $q->where('documents.access_level', Document::ACCESS_SEMUA)
                ->orWhere(fn ($w) => $w
                    ->where('documents.access_level', Document::ACCESS_PANITIA)
                    ->whereNotNull('documents.event_id')
                    ->whereIn('documents.event_id', $member))
                ->orWhere(fn ($w) => $w
                    ->where('documents.access_level', Document::ACCESS_PENGURUS)
                    ->where(function ($x) use ($pengurus) {
                        $x->whereNotNull('documents.event_id')
                            ->whereIn('documents.event_id', $pengurus);

                        if ($pengurus !== []) {
                            $x->orWhereNull('documents.event_id');
                        }
                    }));
        });
    }
}