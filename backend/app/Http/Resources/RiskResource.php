<?php

namespace App\Http\Resources;

use App\Models\Risk;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Risk */
class RiskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $score = (int) $this->score;

        return [
            'risk_id' => $this->risk_id,
            'event_id' => $this->event_id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'likelihood' => $this->likelihood,
            'impact' => $this->impact,
            'score' => $score,
            'level' => Risk::levelFor($score),
            'mitigation' => $this->mitigation,
            'owner' => $this->whenLoaded('owner', fn () => $this->owner ? [
                'user_id' => $this->owner->user_id,
                'name' => $this->owner->name,
            ] : null),
            'owner_id' => $this->owner_id,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}