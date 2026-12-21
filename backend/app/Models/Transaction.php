<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Transaction extends Model
{
    use SoftDeletes;

    public const TYPE_PEMASUKAN = 'pemasukan';
    public const TYPE_PENGELUARAN = 'pengeluaran';

    public const TYPES = [
        self::TYPE_PEMASUKAN,
        self::TYPE_PENGELUARAN,
    ];

    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DISETUJUI = 'disetujui';
    public const STATUS_DITOLAK = 'ditolak';

    public const STATUSES = [
        self::STATUS_MENUNGGU,
        self::STATUS_DISETUJUI,
        self::STATUS_DITOLAK,
    ];

    protected $table = 'transactions';

    protected $primaryKey = 'transaction_id';

    protected $fillable = [
        'event_id',
        'type',
        'category',
        'amount',
        'transaction_date',
        'description',
        'sponsorship_id',
        'proof_document_id',
        'status',
        'recorded_by',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            // Tanggal tanpa jam dan zona waktu, supaya tidak bergeser satu hari
            'transaction_date' => 'date:Y-m-d',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id', 'event_id');
    }

    public function sponsorship(): BelongsTo
    {
        return $this->belongsTo(Sponsorship::class, 'sponsorship_id', 'sponsorship_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by', 'user_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'user_id');
    }

    /** Bukti transaksi (nota atau bukti transfer). */
    public function proofDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'proof_document_id', 'document_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TransactionLog::class, 'transaction_id', 'transaction_id');
    }
}