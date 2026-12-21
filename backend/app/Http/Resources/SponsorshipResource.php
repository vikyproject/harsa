<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Sponsorship */
class SponsorshipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'sponsorship_id' => $this->sponsorship_id,
            'event_id' => $this->event_id,
            'sponsor_id' => $this->sponsor_id,
            'package_name' => $this->package_name,
            'value' => $this->value, // teks dengan dua desimal, misalnya "8000000.00"
            'status' => $this->status,
            'obligations' => $this->obligations,
            'sponsor' => $this->whenLoaded('sponsor', fn () => [
                'sponsor_id' => $this->sponsor->sponsor_id,
                'name' => $this->sponsor->name,
                'contact_person' => $this->sponsor->contact_person,
            ]),
            'event' => $this->whenLoaded('event', fn () => $this->event ? [
                'event_id' => $this->event->event_id,
                'name' => $this->event->name,
                'start_date' => $this->event->start_date?->format('Y-m-d'),
                'end_date' => $this->event->end_date?->format('Y-m-d'),
                'status' => $this->event->status,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}