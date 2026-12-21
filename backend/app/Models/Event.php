<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_BERJALAN = 'berjalan';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DIBATALKAN = 'dibatalkan';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_BERJALAN,
        self::STATUS_SELESAI,
        self::STATUS_DIBATALKAN,
    ];

    protected $table = 'events';

    protected $primaryKey = 'event_id';

    protected $fillable = [
        'name',
        'description',
        'location',
        'start_date',
        'end_date',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        // Format Y-m-d menjaga tanggal tetap "2026-10-18" di JSON, tanpa jam dan zona waktu,
        // supaya tidak terulang bug tanggal bergeser satu hari.
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function committeeMembers(): HasMany
    {
        return $this->hasMany(CommitteeMember::class, 'event_id', 'event_id');
    }

    /** Panitia berjabatan ketua (paling banyak satu per event). */
    public function ketua(): HasOne
    {
        return $this->hasOne(CommitteeMember::class, 'event_id', 'event_id')
            ->where('position', CommitteeMember::POSITION_KETUA);
    }

    public function sponsorships(): HasMany
    {
        return $this->hasMany(Sponsorship::class, 'event_id', 'event_id');
    }

    public function budgets(): HasMany
    {
        return $this->hasMany(Budget::class, 'event_id', 'event_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'event_id', 'event_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'event_id', 'event_id');
    }

    public function risks(): HasMany
    {
        return $this->hasMany(Risk::class, 'event_id', 'event_id');
    }

    public function tournaments(): HasMany
    {
        return $this->hasMany(Tournament::class, 'event_id', 'event_id');
    }
}