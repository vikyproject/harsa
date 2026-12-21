<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->user_id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'is_active' => $this->is_active,
            // Hanya muncul bila dimuat (daftar Users)
            'events_count' => $this->whenCounted('committeeMemberships'),
            // Hanya muncul bila dimuat (login dan /auth/me)
            'memberships' => $this->whenLoaded('committeeMemberships', fn () => $this->committeeMemberships
                ->filter(fn ($membership) => $membership->relationLoaded('event') && $membership->event)
                ->map(fn ($membership) => [
                    'event_id' => $membership->event_id,
                    'event_name' => $membership->event->name,
                    'position' => $membership->position,
                ])
                ->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}