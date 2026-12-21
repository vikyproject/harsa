<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pertandingan di bagan. Dinamai GameMatch karena "Match" adalah kata terpadu di PHP 8. */
class GameMatch extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_BERLANGSUNG = 'berlangsung';
    public const STATUS_SELESAI = 'selesai';

    public const STATUSES = [
        self::STATUS_MENUNGGU,
        self::STATUS_BERLANGSUNG,
        self::STATUS_SELESAI,
    ];

    public const SLOT_A = 'a';
    public const SLOT_B = 'b';

    protected $table = 'matches';

    protected $primaryKey = 'match_id';

    protected $fillable = [
        'tournament_id',
        'round',
        'position',
        'team_a_id',
        'team_b_id',
        'score_a',
        'score_b',
        'winner_id',
        'status',
        'is_bye',
        'scheduled_at',
        'next_match_id',
        'next_slot',
    ];

    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'position' => 'integer',
            'score_a' => 'integer',
            'score_b' => 'integer',
            'is_bye' => 'boolean',
            'scheduled_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class, 'tournament_id', 'tournament_id');
    }

    public function teamA(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_a_id', 'team_id');
    }

    public function teamB(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_b_id', 'team_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_id', 'team_id');
    }

    /** Pertandingan tujuan pemenang. */
    public function next(): BelongsTo
    {
        return $this->belongsTo(GameMatch::class, 'next_match_id', 'match_id');
    }

    /** Pertandingan-pertandingan yang pemenangnya masuk ke pertandingan ini. */
    public function previous(): HasMany
    {
        return $this->hasMany(GameMatch::class, 'next_match_id', 'match_id');
    }
}