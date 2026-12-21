<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCommitteeMemberRequest;
use App\Http\Requests\UpdateCommitteeMemberRequest;
use App\Http\Resources\CommitteeMemberResource;
use App\Models\CommitteeMember;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CommitteeController extends Controller
{
    /** Urutan tampilan: ketua dulu, lalu koordinator, sekretaris, bendahara, dan anggota. */
    private const POSITION_ORDER = "CASE committee_members.position
        WHEN 'ketua' THEN 1 WHEN 'koordinator' THEN 2 WHEN 'sekretaris' THEN 3 WHEN 'bendahara' THEN 4 ELSE 5 END";

    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $perPage = max(1, min($request->integer('per_page', 10), 100));

        $members = $event->committeeMembers()
            ->select('committee_members.*')
            ->join('users', 'users.user_id', '=', 'committee_members.user_id')
            ->with('user:user_id,name,email')
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->input('q').'%';
                $query->where(fn ($w) => $w->where('users.name', 'like', $term)->orWhere('users.email', 'like', $term));
            })
            ->when($request->filled('division'), fn ($query) => $query->where('committee_members.division', $request->input('division')))
            ->orderByRaw(self::POSITION_ORDER)
            ->orderBy('users.name')
            ->paginate($perPage);

        // Daftar divisi yang ada di event ini, untuk pilihan filter di frontend
        $divisions = $event->committeeMembers()
            ->whereNotNull('division')
            ->distinct()
            ->orderBy('division')
            ->pluck('division');

        return CommitteeMemberResource::collection($members)->additional(['divisions' => $divisions]);
    }

    public function store(StoreCommitteeMemberRequest $request, Event $event): JsonResponse
    {
        $data = $request->validated();

        if ($event->committeeMembers()->where('user_id', $data['user_id'])->exists()) {
            throw ValidationException::withMessages([
                'user_id' => ['Pengguna ini sudah menjadi panitia event ini.'],
            ]);
        }

        $this->guardKetuaAssignment($event, $request->user(), $data['position']);

        $member = $event->committeeMembers()->create([
            'user_id' => $data['user_id'],
            'division' => $data['division'] ?? null,
            'position' => $data['position'],
        ]);

        return (new CommitteeMemberResource($member->load('user:user_id,name,email')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateCommitteeMemberRequest $request, Event $event, CommitteeMember $member): CommitteeMemberResource
    {
        $this->ensureBelongsToEvent($event, $member);

        $data = $request->validated();
        $actor = $request->user();

        if (array_key_exists('position', $data) && $data['position'] !== $member->position) {
            // Mengubah jabatan seorang ketua juga hanya boleh dilakukan Admin
            if ($member->position === CommitteeMember::POSITION_KETUA && ! $actor->isAdmin()) {
                abort(403, 'Hanya Admin yang dapat mengubah jabatan ketua.');
            }

            $this->guardKetuaAssignment($event, $actor, $data['position'], $member);
        }

        $member->update($data);

        return new CommitteeMemberResource($member->refresh()->load('user:user_id,name,email'));
    }

    public function destroy(Request $request, Event $event, CommitteeMember $member): JsonResponse
    {
        Gate::authorize('update', $event);
        $this->ensureBelongsToEvent($event, $member);

        if ($member->position === CommitteeMember::POSITION_KETUA && ! $request->user()->isAdmin()) {
            abort(403, 'Hanya Admin yang dapat mengeluarkan ketua.');
        }

        $member->delete();

        return response()->json(['message' => 'Anggota dikeluarkan dari panitia.']);
    }

    /**
     * Jabatan ketua: hanya Admin yang boleh menunjuk, dan satu event hanya boleh punya satu ketua.
     * $except dipakai saat mengubah anggota yang sudah ada, agar dirinya tidak dihitung dua kali.
     */
    private function guardKetuaAssignment(Event $event, User $actor, string $position, ?CommitteeMember $except = null): void
    {
        if ($position !== CommitteeMember::POSITION_KETUA) {
            return;
        }

        if (! $actor->isAdmin()) {
            abort(403, 'Hanya Admin yang dapat menunjuk ketua.');
        }

        $alreadyHasKetua = $event->committeeMembers()
            ->where('position', CommitteeMember::POSITION_KETUA)
            ->when($except, fn ($query) => $query->where('committee_member_id', '!=', $except->committee_member_id))
            ->exists();

        if ($alreadyHasKetua) {
            throw ValidationException::withMessages([
                'position' => ['Event ini sudah punya ketua. Ubah jabatan ketua saat ini terlebih dahulu.'],
            ]);
        }
    }

    /** Mencegah akses anggota milik event lain lewat alamat event yang berbeda. */
    private function ensureBelongsToEvent(Event $event, CommitteeMember $member): void
    {
        abort_unless($member->event_id === $event->event_id, 404);
    }
}