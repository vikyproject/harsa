<?php

namespace App\Services;

use App\Models\CommitteeMember;
use App\Models\Document;
use App\Models\Event;
use App\Models\User;

class GlobalSearch
{
    private const LIMIT = 5;

    public function __construct(private Analytics $analytics, private DocumentAccess $access) {}

    public function search(User $user, string $term): array
    {
        // Karakter khusus LIKE (% dan _) dicari apa adanya, bukan sebagai pola
        $like = '%'.addcslashes($term, '\\%_').'%';
        $ids = $this->analytics->eventIds($user);

        return [
            'query' => $term,
            'events' => $this->events($ids, $like),
            'documents' => $this->documents($user, $like),
            'committee' => $this->committee($ids, $like),
        ];
    }

    private function events(array $ids, string $like): array
    {
        $query = Event::query()
            ->whereIn('event_id', $ids)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('location', 'like', $like));

        $total = (clone $query)->count();

        $items = $query
            ->orderByDesc('start_date')
            ->orderByDesc('event_id')
            ->limit(self::LIMIT)
            ->get(['event_id', 'name', 'location', 'start_date', 'end_date', 'status'])
            ->map(fn (Event $event) => [
                'event_id' => $event->event_id,
                'name' => $event->name,
                'location' => $event->location,
                'status' => $event->status,
                'start_date' => $event->start_date->format('Y-m-d'),
                'end_date' => $event->end_date->format('Y-m-d'),
            ])
            ->values()
            ->all();

        return ['total' => $total, 'items' => $items];
    }

    /** Hanya dokumen yang boleh dilihat pengguna ini (aturan akses yang sama dengan menu Dokumen). */
    private function documents(User $user, string $like): array
    {
        $query = $this->access->restrict(Document::query(), $user)
            ->where(fn ($q) => $q
                ->where('documents.title', 'like', $like)
                ->orWhere('documents.description', 'like', $like)
                ->orWhere('documents.category', 'like', $like)
                ->orWhere('documents.original_name', 'like', $like));

        $total = (clone $query)->count();

        $items = $query
            ->with('event:event_id,name')
            ->orderByDesc('documents.updated_at')
            ->limit(self::LIMIT)
            ->get(['documents.document_id', 'documents.event_id', 'documents.title', 'documents.category', 'documents.file_path'])
            ->map(fn (Document $document) => [
                'document_id' => $document->document_id,
                'title' => $document->title,
                'category' => $document->category,
                'has_file' => $document->file_path !== null,
                'event' => $document->event ? ['event_id' => $document->event->event_id, 'name' => $document->event->name] : null,
            ])
            ->values()
            ->all();

        return ['total' => $total, 'items' => $items];
    }

    /** Keanggotaan panitia (satu baris per orang per event) pada event dalam cakupan, dicari menurut nama. */
    private function committee(array $ids, string $like): array
    {
        $query = CommitteeMember::query()
            ->join('users', 'users.user_id', '=', 'committee_members.user_id')
            ->join('events', 'events.event_id', '=', 'committee_members.event_id')
            ->whereNull('events.deleted_at')
            ->where('users.is_active', true)
            ->whereIn('committee_members.event_id', $ids)
            ->where('users.name', 'like', $like);

        $total = (clone $query)->count();

        $items = $query
            ->orderBy('users.name')
            ->orderByDesc('events.start_date')
            ->limit(self::LIMIT)
            ->get([
                'committee_members.event_id',
                'committee_members.position',
                'committee_members.division',
                'users.user_id',
                'users.name as user_name',
                'events.name as event_name',
            ])
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'name' => $row->user_name,
                'position' => $row->position,
                'division' => $row->division,
                'event' => ['event_id' => (int) $row->event_id, 'name' => $row->event_name],
            ])
            ->values()
            ->all();

        return ['total' => $total, 'items' => $items];
    }
}