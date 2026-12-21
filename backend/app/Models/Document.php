<?php

namespace App\Models;

use App\Observers\DocumentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([DocumentObserver::class])]
class Document extends Model
{
    use SoftDeletes;

    public const ACCESS_SEMUA = 'semua_pengguna';
    public const ACCESS_PANITIA = 'panitia_event';
    public const ACCESS_PENGURUS = 'pengurus';

    public const ACCESS_LEVELS = [
        self::ACCESS_SEMUA,
        self::ACCESS_PANITIA,
        self::ACCESS_PENGURUS,
    ];

    public const INDEX_BELUM = 'belum';
    public const INDEX_ANTRE = 'antre';
    public const INDEX_TERINDEKS = 'terindeks';
    public const INDEX_GAGAL = 'gagal';
    public const INDEX_DIKECUALIKAN = 'dikecualikan';

    public const INDEX_STATUSES = [
        self::INDEX_BELUM,
        self::INDEX_ANTRE,
        self::INDEX_TERINDEKS,
        self::INDEX_GAGAL,
        self::INDEX_DIKECUALIKAN,
    ];

    protected $table = 'documents';

    protected $primaryKey = 'document_id';

    protected $fillable = [
        'event_id',
        'category',
        'title',
        'description',
        'content_text',
        'file_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'current_version',
        'access_level',
        'is_confidential',
        'index_status',
        'index_error',
        'index_hash',
        'indexed_at',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'is_confidential' => 'boolean',
            'size_bytes' => 'integer',
            'current_version' => 'integer',
            'indexed_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id', 'document_id');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class, 'document_id', 'document_id');
    }
}