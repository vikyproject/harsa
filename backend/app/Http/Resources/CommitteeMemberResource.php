<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\CommitteeMember */
class CommitteeMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'committee_member_id' => $this->committee_member_id,
            'event_id' => $this->event_id,
            'user_id' => $this->user_id,
            'division' => $this->division,
            'position' => $this->position,
            'user' => $this->whenLoaded('user', fn () => [
                'user_id' => $this->user->user_id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}