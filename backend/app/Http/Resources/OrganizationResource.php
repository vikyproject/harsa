<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Organization */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'description' => $this->description,
            'contact_email' => $this->contact_email,
            'logo_url' => $this->logo_path ? asset('storage/' . ltrim($this->logo_path, '/')) : null,
        ];
    }
}