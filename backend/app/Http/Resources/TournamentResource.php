<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Tournament */
class TournamentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $matchesCount = (int) ($this->resource->getAttribute('matches_count') ?? 0);
        $champion = $this->resource->getAttribute('champion');

        return [
            'tournament_id' => $this->tournament_id,
            'event_id' => $this->event_id,
            'name' => $this->name,
            'game' => $this->game,
            'format' => $this->format,
            'status' => $this->status,
            'teams_count' => (int) ($this->resource->getAttribute('teams_count') ?? 0),
            // Bagan sudah disusun bila sudah ada pertandingan
            'bracket_generated' => $matchesCount > 0,
            // Juara: hanya terisi saat turnamen selesai
            'champion' => $champion ? ['team_id' => $champion->team_id, 'name' => $champion->name] : null,
            'teams' => $this->whenLoaded('teams', fn () => TeamResource::collection($this->teams)),
            'abilities' => $this->resource->getAttribute('abilities'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}