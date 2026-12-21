<?php

namespace App\Models;

use Database\Factories\CommitteeMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommitteeMember extends Model
{
    /** @use HasFactory<CommitteeMemberFactory> */
    use HasFactory;

    public const POSITION_KETUA = 'ketua';
    public const POSITION_KOORDINATOR = 'koordinator';
    public const POSITION_SEKRETARIS = 'sekretaris';
    public const POSITION_BENDAHARA = 'bendahara';
    public const POSITION_ANGGOTA = 'anggota';

    public const POSITIONS = [
        self::POSITION_KETUA,
        self::POSITION_KOORDINATOR,
        self::POSITION_SEKRETARIS,
        self::POSITION_BENDAHARA,
        self::POSITION_ANGGOTA,
    ];

    /** Jabatan yang boleh mengelola event (selain Admin). */
    public const MANAGER_POSITIONS = [
        self::POSITION_KETUA,
        self::POSITION_KOORDINATOR,
    ];

    /** Jabatan "pengurus": dipakai untuk tingkat akses dokumen pengurus. */
    public const PENGURUS_POSITIONS = [
        self::POSITION_KETUA,
        self::POSITION_KOORDINATOR,
        self::POSITION_SEKRETARIS,
        self::POSITION_BENDAHARA,
    ];

    protected $table = 'committee_members';

    protected $primaryKey = 'committee_member_id';

    protected $fillable = [
        'event_id',
        'user_id',
        'division',
        'position',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}