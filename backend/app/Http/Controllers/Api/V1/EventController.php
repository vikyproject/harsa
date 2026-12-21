<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    /** Admin melihat semua event; pengguna lain hanya event yang diikuti. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $perPage = max(1, min($request->integer('per_page', 12), 50));

        // Dasar bersama: hak akses, pencarian, dan tahun (tanpa filter status)
        $base = Event::query()
            ->when(! $user->isAdmin(), function ($query) use ($user) {
                $query->whereHas('committeeMembers', fn ($m) => $m->where('user_id', $user->user_id));
            })
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->input('q').'%'))
            ->when($request->filled('year'), fn ($query) => $query->whereYear('start_date', $request->integer('year')));

        // Jumlah per status, dipakai untuk chip filter di frontend
        $counts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $statusCounts = ['semua' => (int) $counts->sum()];
        foreach (Event::STATUSES as $status) {
            $statusCounts[$status] = (int) ($counts[$status] ?? 0);
        }

        $events = (clone $base)
            ->select('events.*')
            ->addSelect([
                'my_position' => CommitteeMember::query()
                    ->select('position')
                    ->whereColumn('committee_members.event_id', 'events.event_id')
                    ->where('committee_members.user_id', $user->user_id)
                    ->limit(1),
            ])
            ->withCount('committeeMembers')
            ->with('ketua.user:user_id,name')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderByDesc('start_date')
            ->orderByDesc('event_id')
            ->paginate($perPage);

        return EventResource::collection($events)->additional(['status_counts' => $statusCounts]);
    }

    public function store(StoreEventRequest $request): JsonResponse
    {
        $data = $request->validated();

        $event = DB::transaction(function () use ($request, $data) {
            $event = Event::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'location' => $data['location'] ?? null,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => Event::STATUS_DRAFT,
                'created_by' => $request->user()->user_id,
            ]);

            $event->committeeMembers()->create([
                'user_id' => $data['ketua_id'],
                'position' => CommitteeMember::POSITION_KETUA,
            ]);

            return $event;
        });

        return (new EventResource($this->decorate($event, $request->user())))->response()->setStatusCode(201);
    }

    public function show(Request $request, Event $event): EventResource
    {
        Gate::authorize('view', $event);

        return new EventResource($this->decorate($event, $request->user()));
    }

    public function update(UpdateEventRequest $request, Event $event): EventResource
    {
        $data = $request->validated();

        // Bandingkan dengan tanggal yang tersimpan bila hanya salah satunya yang dikirim
        $start = $data['start_date'] ?? $event->start_date->format('Y-m-d');
        $end = $data['end_date'] ?? $event->end_date->format('Y-m-d');
        if ($end < $start) {
            throw ValidationException::withMessages([
                'end_date' => ['Tanggal selesai tidak boleh sebelum tanggal mulai.'],
            ]);
        }

        $event->update($data);

        return new EventResource($this->decorate($event->refresh(), $request->user()));
    }

    public function updateStatus(Request $request, Event $event): EventResource
    {
        Gate::authorize('update', $event);

        $data = $request->validate([
            'status' => ['required', Rule::in(Event::STATUSES)],
        ], [
            'status.required' => 'Status wajib diisi.',
            'status.in' => 'Status tidak dikenal.',
        ]);

        $event->update(['status' => $data['status']]);

        return new EventResource($this->decorate($event->refresh(), $request->user()));
    }

    public function destroy(Event $event): JsonResponse
    {
        Gate::authorize('delete', $event);

        $event->delete(); // soft delete: data tetap ada di database

        return response()->json(['message' => 'Event dihapus.']);
    }

    /** Melengkapi satu event dengan jumlah panitia, ketua, dan jabatan pengguna yang sedang login. */
    private function decorate(Event $event, User $user): Event
    {
        $event->loadCount('committeeMembers')->load('ketua.user:user_id,name');
        $event->setAttribute('my_position', $user->positionIn($event));

        return $event;
    }
}