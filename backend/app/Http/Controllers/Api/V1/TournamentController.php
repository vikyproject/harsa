<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTournamentRequest;
use App\Http\Requests\UpdateTournamentRequest;
use App\Http\Resources\TournamentResource;
use App\Models\Event;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TournamentController extends Controller
{
    /** Semua turnamen sebuah event (jumlahnya kecil, tanpa penomoran halaman). */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        Gate::authorize('view', $event);

        $canManage = Gate::forUser($request->user())->allows('manageTournament', $event);

        $tournaments = $event->tournaments()
            ->withCount(['teams', 'matches'])
            ->orderBy('tournament_id')
            ->get();

        $statusCounts = array_fill_keys(Tournament::STATUSES, 0);
        foreach ($tournaments as $tournament) {
            $statusCounts[$tournament->status]++;
            $tournament->setAttribute('champion', $this->championOf($tournament));
            $tournament->setAttribute('abilities', ['can_manage' => $canManage]);
        }

        return TournamentResource::collection($tournaments)->additional([
            'summary' => ['total' => $tournaments->count(), 'status_counts' => $statusCounts],
            'abilities' => ['manage' => $canManage],
        ]);
    }

    public function store(StoreTournamentRequest $request, Event $event): JsonResponse
    {
        $tournament = $event->tournaments()->create([
            ...$request->validated(),
            'format' => Tournament::FORMAT_GUGUR,
            'status' => Tournament::STATUS_PERSIAPAN,
        ]);

        return $this->respond($tournament, $request->user(), $event)->response()->setStatusCode(201);
    }

    /** Detail turnamen beserta daftar timnya (urut unggulan, lalu nama). */
    public function show(Request $request, Tournament $tournament): TournamentResource
    {
        $event = $this->eventOf($tournament);
        Gate::authorize('view', $event);

        return $this->respond($tournament, $request->user(), $event, withTeams: true);
    }

    public function update(UpdateTournamentRequest $request, Tournament $tournament): TournamentResource
    {
        $event = $this->eventOf($tournament);
        $tournament->update($request->validated());

        return $this->respond($tournament, $request->user(), $event, withTeams: true);
    }

    /** Menghapus turnamen beserta tim, bagan, dan skornya (permanen). */
    public function destroy(Tournament $tournament): JsonResponse
    {
        $event = $this->eventOf($tournament);
        Gate::authorize('manageTournament', $event);

        $tournament->delete();

        return response()->json(['message' => 'Turnamen dihapus.']);
    }

    private function eventOf(Tournament $tournament): Event
    {
        $event = $tournament->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        return $event;
    }

    /** Juara: pemenang pertandingan ronde terakhir, hanya bila turnamen sudah selesai. */
    private function championOf(Tournament $tournament): ?Team
    {
        if ($tournament->status !== Tournament::STATUS_SELESAI) {
            return null;
        }

        return $tournament->matches()
            ->orderByDesc('round')
            ->orderBy('position')
            ->with('winner')
            ->first()
            ?->winner;
    }

    private function respond(Tournament $tournament, User $user, Event $event, bool $withTeams = false): TournamentResource
    {
        $tournament->refresh()->loadCount(['teams', 'matches']);

        if ($withTeams) {
            $tournament->load(['teams' => fn ($query) => $query->orderByRaw('seed IS NULL')->orderBy('seed')->orderBy('name')]);
        }

        $tournament->setAttribute('champion', $this->championOf($tournament));
        $tournament->setAttribute('abilities', [
            'can_manage' => Gate::forUser($user)->allows('manageTournament', $event),
        ]);

        return new TournamentResource($tournament);
    }
}