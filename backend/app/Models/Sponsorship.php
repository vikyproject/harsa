<?php

namespace App\Models;

use Database\Factories\SponsorshipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sponsorship extends Model
{
    /** @use HasFactory<SponsorshipFactory> */
    use HasFactory;

    public const STATUS_PROSPEK = 'prospek';
    public const STATUS_DIHUBUNGI = 'dihubungi';
    public const STATUS_DEAL = 'deal';
    public const STATUS_DITOLAK = 'ditolak';

    public const STATUSES = [
        self::STATUS_PROSPEK,
        self::STATUS_DIHUBUNGI,
        self::STATUS_DEAL,
        self::STATUS_DITOLAK,
    ];

    protected $table = 'sponsorships';

    protected $primaryKey = 'sponsorship_id';

    protected $fillable = [
        'event_id',
        'sponsor_id',
        'package_name',
        'value',
        'status',
        'obligations',
    ];

    protected function casts(): array
    {
        // Nilai uang dikirim sebagai teks "8000000.00", bukan angka pecahan
        return [
            'value' => 'decimal:2',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class, 'sponsor_id', 'sponsor_id');
    }
}