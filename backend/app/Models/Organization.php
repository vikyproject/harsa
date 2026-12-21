<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Organization extends Model
{
    protected $table = 'organization';

    protected $primaryKey = 'organization_id';

    protected $fillable = [
        'name',
        'description',
        'logo_path',
        'contact_email',
    ];

    /** Sistem single-organisasi: selalu hanya ada satu baris. */
    public static function current(): self
    {
        return static::query()->firstOrFail();
    }
}