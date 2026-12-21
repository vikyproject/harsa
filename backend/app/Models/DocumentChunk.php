<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'document_chunks';

    protected $primaryKey = 'document_chunk_id';

    protected $fillable = [
        'document_id',
        'chunk_index',
        'content',
        'embedding',
        'embedding_model',
    ];

    protected function casts(): array
    {
        return [
            'chunk_index' => 'integer',
            'embedding' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id', 'document_id');
    }
}