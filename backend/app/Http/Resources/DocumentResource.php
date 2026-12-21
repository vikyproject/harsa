<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Document */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $abilities = $this->resource->getAttribute('abilities');

        return [
            'document_id' => $this->document_id,
            'event_id' => $this->event_id,
            'event' => $this->whenLoaded('event', fn () => $this->event ? [
                'event_id' => $this->event->event_id,
                'name' => $this->event->name,
            ] : null),
            'category' => $this->category,
            'title' => $this->title,
            'description' => $this->description,
            // Isi materi hanya dikirim di halaman detail, karena bisa panjang
            'content_text' => $this->when($request->route('document') !== null, fn () => $this->content_text),
            'has_file' => $this->file_path !== null,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'current_version' => $this->current_version,
            'access_level' => $this->access_level,
            'is_confidential' => $this->is_confidential,
            'index_status' => $this->index_status,
            // Alasan gagal atau catatan pengindeksan: hanya untuk pengelola dokumen
            'index_error' => ($abilities['can_manage'] ?? false) ? $this->index_error : null,
            'indexed_at' => $this->indexed_at?->toIso8601String(),
            'uploader' => $this->whenLoaded('uploader', fn () => $this->uploader ? [
                'user_id' => $this->uploader->user_id,
                'name' => $this->uploader->name,
            ] : null),
            'abilities' => $abilities,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}