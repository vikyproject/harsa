<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Team */
class TeamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'team_id' => $this->team_id,
            'tournament_id' => $this->tournament_id,
            'name' => $this->name,
            'captain_name' => $this->captain_name,
            'seed' => $this->seed,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}