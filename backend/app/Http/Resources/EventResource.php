<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Event */
class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->event_id,
            'name' => $this->name,
            'description' => $this->description,
            'location' => $this->location,
            // Format Y-m-d tanpa jam dan zona waktu, agar tanggal tidak bergeser
            'start_date' => $this->start_date?->format('Y-m-d'),
            'end_date' => $this->end_date?->format('Y-m-d'),
            'status' => $this->status,
            'created_by' => $this->created_by,
            'committee_count' => (int) ($this->committee_members_count ?? 0),
            'ketua' => $this->whenLoaded('ketua', fn () => $this->ketua
                ? ['user_id' => $this->ketua->user_id, 'name' => $this->ketua->user?->name]
                : null),
            // Jabatan pengguna yang sedang login di event ini (null bila Admin yang bukan panitia)
            'my_position' => $this->my_position,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}