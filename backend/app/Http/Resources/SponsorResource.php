<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Sponsor */
class SponsorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasStats = array_key_exists('deal_events_count', $this->resource->getAttributes());

        return [
            'sponsor_id' => $this->sponsor_id,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'email' => $this->email,
            'phone' => $this->phone,
            'notes' => $this->notes,
            // Ringkasan dukungan (hanya kesepakatan berstatus deal di event yang masih ada)
            'deal_events_count' => $this->when($hasStats, fn () => (int) $this->deal_events_count),
            'deal_total_value' => $this->when(
                $hasStats,
                fn () => number_format((float) ($this->deal_total_value ?? 0), 2, '.', '')
            ),
            'last_deal_event' => $this->when(
                array_key_exists('last_deal_event', $this->resource->getAttributes()) || isset($this->resource->last_deal_event),
                fn () => $this->last_deal_event
                    ? [
                        'event_id' => $this->last_deal_event->event_id,
                        'name' => $this->last_deal_event->name,
                        'start_date' => $this->last_deal_event->start_date,
                    ]
                    : null
            ),
            // Riwayat dukungan, hanya muncul di halaman detail sponsor
            'history' => $this->whenLoaded('sponsorships', fn () => SponsorshipResource::collection($this->sponsorships)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}