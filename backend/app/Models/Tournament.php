<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    public const FORMAT_GUGUR = 'gugur';

    public const STATUS_PERSIAPAN = 'persiapan';
    public const STATUS_BERJALAN = 'berjalan';
    public const STATUS_SELESAI = 'selesai';

    public const STATUSES = [
        self::STATUS_PERSIAPAN,
        self::STATUS_BERJALAN,
        self::STATUS_SELESAI,
    ];

    /** Batas jumlah tim per turnamen. */
    public const MIN_TEAMS = 2;
    public const MAX_TEAMS = 64;

    protected $table = 'tournaments';

    protected $primaryKey = 'tournament_id';

    protected $fillable = [
        'event_id',
        'name',
        'game',
        'format',
        'status',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class, 'tournament_id', 'tournament_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(GameMatch::class, 'tournament_id', 'tournament_id');
    }
}