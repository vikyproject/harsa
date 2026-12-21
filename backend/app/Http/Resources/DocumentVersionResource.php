<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\DocumentVersion */
class DocumentVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'document_version_id' => $this->document_version_id,
            'document_id' => $this->document_id,
            'version' => $this->version,
            'is_current' => (bool) $this->resource->getAttribute('is_current'),
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'uploader' => $this->whenLoaded('uploader', fn () => $this->uploader ? [
                'user_id' => $this->uploader->user_id,
                'name' => $this->uploader->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}