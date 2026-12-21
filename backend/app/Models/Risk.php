<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Risk extends Model
{
    public const STATUS_TERBUKA = 'terbuka';
    public const STATUS_DIMITIGASI = 'dimitigasi';
    public const STATUS_DITUTUP = 'ditutup';

    public const STATUSES = [
        self::STATUS_TERBUKA,
        self::STATUS_DIMITIGASI,
        self::STATUS_DITUTUP,
    ];

    public const LEVEL_TINGGI = 'tinggi';
    public const LEVEL_SEDANG = 'sedang';
    public const LEVEL_RENDAH = 'rendah';

    /** Batas bawah skor untuk tingkat tinggi dan sedang. */
    public const HIGH_FROM = 15;
    public const MEDIUM_FROM = 8;

    protected $table = 'risks';

    protected $primaryKey = 'risk_id';

    // "score" sengaja tidak ada di sini: kolom itu dihitung otomatis oleh database
    protected $fillable = [
        'event_id',
        'title',
        'description',
        'category',
        'likelihood',
        'impact',
        'mitigation',
        'owner_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'likelihood' => 'integer',
            'impact' => 'integer',
            'score' => 'integer',
        ];
    }

    public static function levelFor(int $score): string
    {
        return match (true) {
            $score >= self::HIGH_FROM => self::LEVEL_TINGGI,
            $score >= self::MEDIUM_FROM => self::LEVEL_SEDANG,
            default => self::LEVEL_RENDAH,
        };
    }

    /** Tingkat risiko. Bila model baru dibuat dan skornya belum dimuat, dihitung dari kedua kolom. */
    public function level(): string
    {
        return self::levelFor($this->score ?? ($this->likelihood * $this->impact));
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id', 'user_id');
    }
}