<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\GameMatchResource;
use App\Models\Event;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BracketController extends Controller
{
    /** Bagan lengkap: ronde demi ronde, beserta juara bila turnamen selesai. */
    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        $event = $this->eventOf($tournament);
        Gate::authorize('view', $event);

        return response()->json(['data' => $this->payload($tournament, $request->user(), $event)]);
    }

    /** Menyusun (atau menyusun ulang) bagan gugur. Parameter opsional: mode = unggulan (bawaan) atau acak. */
    public function generate(Request $request, Tournament $tournament): JsonResponse
    {
        $event = $this->eventOf($tournament);
        Gate::authorize('manageTournament', $event);

        $data = $request->validate([
            'mode' => ['sometimes', Rule::in(['unggulan', 'acak'])],
        ], [
            'mode.in' => 'Mode penyusunan harus unggulan atau acak.',
        ]);

        $teams = $tournament->teams()->get();

        if ($teams->count() < Tournament::MIN_TEAMS) {
            throw ValidationException::withMessages([
                'teams' => ['Minimal '.Tournament::MIN_TEAMS.' tim untuk menyusun bagan.'],
            ]);
        }
        if ($teams->count() > Tournament::MAX_TEAMS) {
            throw ValidationException::withMessages([
                'teams' => ['Jumlah tim melebihi batas '.Tournament::MAX_TEAMS.'.'],
            ]);
        }
        if ($this->hasPlayedMatches($tournament)) {
            throw ValidationException::withMessages([
                'bracket' => ['Bagan sudah berjalan sehingga tidak bisa disusun ulang. Reset bagan dulu bila ingin mengulang dari awal.'],
            ]);
        }

        $ordered = $this->orderTeams($teams, $data['mode'] ?? 'unggulan');

        DB::transaction(function () use ($tournament, $ordered) {
            $tournament->matches()->delete();
            $this->buildBracket($tournament, $ordered);
            $tournament->update(['status' => Tournament::STATUS_BERJALAN]);
        });

        return response()->json(['data' => $this->payload($tournament, $request->user(), $event)]);
    }

    /** Menghapus bagan dan semua hasilnya; turnamen kembali ke persiapan. */
    public function reset(Request $request, Tournament $tournament): JsonResponse
    {
        $event = $this->eventOf($tournament);
        Gate::authorize('manageTournament', $event);

        if ($this->hasPlayedMatches($tournament) && ! $request->boolean('confirm')) {
            throw ValidationException::withMessages([
                'confirm' => ['Bagan ini sudah punya hasil pertandingan. Kirim confirm bernilai true untuk menghapusnya.'],
            ]);
        }

        DB::transaction(function () use ($tournament) {
            $tournament->matches()->delete();
            $tournament->update(['status' => Tournament::STATUS_PERSIAPAN]);
        });

        return response()->json(['data' => $this->payload($tournament, $request->user(), $event)]);
    }

    // ---------------------------------------------------------------- penyusunan bagan

    /** Pertandingan nyata (bukan bye) yang sudah dimulai atau selesai. */
    private function hasPlayedMatches(Tournament $tournament): bool
    {
        return $tournament->matches()
            ->where('is_bye', false)
            ->where('status', '!=', GameMatch::STATUS_MENUNGGU)
            ->exists();
    }

    /** Urutan tim berdasarkan peringkat: berunggulan menurut nomornya, sisanya diacak. */
    private function orderTeams(Collection $teams, string $mode): Collection
    {
        if ($mode === 'acak') {
            return $teams->shuffle()->values();
        }

        $seeded = $teams->whereNotNull('seed')->sortBy('seed')->values();
        $unseeded = $teams->whereNull('seed')->shuffle()->values();

        return $seeded->concat($unseeded)->values();
    }

    /**
     * Urutan peringkat di ronde 1 menurut penempatan baku. Contoh untuk 8: [1,8,4,5,2,7,3,6],
     * artinya pertandingan 1 = peringkat 1 lawan 8, pertandingan 2 = 4 lawan 5, dan seterusnya.
     */
    private function seedOrder(int $size): array
    {
        $order = [1];
        for ($s = 2; $s <= $size; $s *= 2) {
            $next = [];
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $s + 1 - $seed;
            }
            $order = $next;
        }

        return $order;
    }

    private function buildBracket(Tournament $tournament, Collection $ordered): void
    {
        $count = $ordered->count();
        $size = 2;
        while ($size < $count) {
            $size *= 2;
        }
        $rounds = (int) round(log($size, 2));
        $order = $this->seedOrder($size);

        // 1) Buat seluruh pertandingan
        $matches = [];
        for ($round = 1; $round <= $rounds; $round++) {
            $inRound = intdiv($size, 2 ** $round);
            for ($position = 1; $position <= $inRound; $position++) {
                $matches[$round][$position] = $tournament->matches()->create(['round' => $round, 'position' => $position]);
            }
        }

        // 2) Hubungkan tiap pertandingan ke pertandingan tujuan pemenangnya
        for ($round = 1; $round < $rounds; $round++) {
            foreach ($matches[$round] as $position => $match) {
                $next = $matches[$round + 1][intdiv($position + 1, 2)];
                $match->update([
                    'next_match_id' => $next->match_id,
                    'next_slot' => $position % 2 === 1 ? GameMatch::SLOT_A : GameMatch::SLOT_B,
                ]);
            }
        }

        // 3) Isi ronde 1. Peringkat di luar jumlah tim berarti bye: tim lawannya lolos otomatis.
        foreach ($matches[1] as $position => $match) {
            $teamA = $ordered->get($order[($position - 1) * 2] - 1);
            $teamB = $ordered->get($order[($position - 1) * 2 + 1] - 1);

            if ($teamB === null) {
                $match->update([
                    'team_a_id' => $teamA->team_id,
                    'is_bye' => true,
                    'winner_id' => $teamA->team_id,
                    'status' => GameMatch::STATUS_SELESAI,
                ]);

                $next = $matches[2][intdiv($position + 1, 2)];
                $next->update([$match->next_slot === GameMatch::SLOT_A ? 'team_a_id' : 'team_b_id' => $teamA->team_id]);
            } else {
                $match->update(['team_a_id' => $teamA->team_id, 'team_b_id' => $teamB->team_id]);
            }
        }
    }

    // ---------------------------------------------------------------- tampilan bagan

    private function eventOf(Tournament $tournament): Event
    {
        $event = $tournament->event;
        abort_if(! $event, 404); // event-nya sudah dihapus

        return $event;
    }

    private function roundName(int $round, int $totalRounds): string
    {
        $fromEnd = $totalRounds - $round;

        return match ($fromEnd) {
            0 => 'Final',
            1 => 'Semifinal',
            2 => 'Perempat final',
            default => (2 ** ($fromEnd + 1)).' Besar',
        };
    }

    private function payload(Tournament $tournament, User $user, Event $event): array
    {
        $tournament->refresh()->loadCount('teams');

        $matches = $tournament->matches()
            ->with(['teamA:team_id,name,seed', 'teamB:team_id,name,seed', 'winner:team_id,name,seed'])
            ->orderBy('round')
            ->orderBy('position')
            ->get();

        $totalRounds = (int) ($matches->max('round') ?? 0);

        $rounds = $matches->groupBy('round')->map(fn (Collection $items, $round) => [
            'round' => (int) $round,
            'name' => $this->roundName((int) $round, $totalRounds),
            'matches' => GameMatchResource::collection($items)->resolve(),
        ])->values();

        $champion = null;
        if ($tournament->status === Tournament::STATUS_SELESAI && $totalRounds > 0) {
            $winner = $matches->firstWhere('round', $totalRounds)?->winner;
            $champion = $winner ? ['team_id' => $winner->team_id, 'name' => $winner->name] : null;
        }

        return [
            'tournament' => [
                'tournament_id' => $tournament->tournament_id,
                'event_id' => $tournament->event_id,
                'name' => $tournament->name,
                'game' => $tournament->game,
                'status' => $tournament->status,
                'teams_count' => $tournament->teams_count,
            ],
            'bracket_generated' => $matches->isNotEmpty(),
            // Sudah ada pertandingan yang dimulai atau selesai: tidak bisa disusun ulang, hanya direset
            'has_played' => $matches->contains(fn (GameMatch $match) => ! $match->is_bye && $match->status !== GameMatch::STATUS_MENUNGGU),
            'rounds' => $rounds,
            'champion' => $champion,
            'abilities' => ['manage' => Gate::forUser($user)->allows('manageTournament', $event)],
        ];
    }
}