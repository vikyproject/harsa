<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'activity_logs';

    protected $primaryKey = 'activity_log_id';

    protected $fillable = [
        'actor_id', 'actor_name', 'actor_role', 'action', 'category',
        'subject_type', 'subject_id', 'subject_label', 'event_id', 'event_name',
        'description', 'diff', 'ip_address', 'user_agent', 'created_at',
    ];

    protected function casts(): array
    {
        return ['diff' => 'array', 'created_at' => 'datetime'];
    }

    /** Catatan audit tidak boleh diubah atau dihapus lewat aplikasi. Pembersihan memakai query langsung. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Catatan aktivitas tidak dapat diubah.'));
        static::deleting(fn () => throw new LogicException('Catatan aktivitas tidak dapat dihapus.'));
    }
}