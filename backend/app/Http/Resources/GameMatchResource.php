<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\GameMatch */
class GameMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'match_id' => $this->match_id,
            'tournament_id' => $this->tournament_id,
            'round' => $this->round,
            'position' => $this->position,
            'status' => $this->status,
            'is_bye' => $this->is_bye,
            // Siap dimainkan: kedua tim sudah ada dan bukan pertandingan bye
            'is_ready' => $this->team_a_id !== null && $this->team_b_id !== null && ! $this->is_bye,
            'team_a' => $this->team('teamA'),
            'team_b' => $this->team('teamB'),
            'score_a' => $this->score_a,
            'score_b' => $this->score_b,
            'winner_id' => $this->winner_id,
            // Waktu setempat tanpa zona waktu, agar tidak bergeser
            'scheduled_at' => $this->scheduled_at?->format('Y-m-d\TH:i'),
            'next_match_id' => $this->next_match_id,
            'next_slot' => $this->next_slot,
        ];
    }

    private function team(string $relation): ?array
    {
        if (! $this->resource->relationLoaded($relation)) {
            return null;
        }
        $team = $this->resource->getRelation($relation);

        return $team ? ['team_id' => $team->team_id, 'name' => $team->name, 'seed' => $team->seed] : null;
    }
}