<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransactionLog extends Model
{
    public const ACTION_DIBUAT = 'dibuat';
    public const ACTION_DIUBAH = 'diubah';
    public const ACTION_DIHAPUS = 'dihapus';
    public const ACTION_DISETUJUI = 'disetujui';
    public const ACTION_DITOLAK = 'ditolak';

    /** Catatan log tidak pernah diubah: tidak ada kolom updated_at. */
    public const UPDATED_AT = null;

    protected $table = 'transaction_logs';

    protected $primaryKey = 'transaction_log_id';

    protected $fillable = [
        'transaction_id',
        'user_id',
        'action',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'transaction_id', 'transaction_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}