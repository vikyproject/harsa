<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';
    public const ROLE_ANGGOTA = 'anggota';

    protected $primaryKey = 'user_id';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function committeeMemberships(): HasMany
    {
        return $this->hasMany(CommitteeMember::class, 'user_id', 'user_id');
    }

    /** Jabatan pengguna ini di sebuah event, atau null bila bukan panitia event tersebut. */
    public function positionIn(Event|int $event): ?string
    {
        $eventId = $event instanceof Event ? $event->event_id : $event;

        return $this->committeeMemberships()->where('event_id', $eventId)->value('position');
    }

    /** Admin, atau ketua/koordinator di setidaknya satu event yang masih ada. */
    public function canManageAnywhere(): bool
    {
        return $this->isAdmin() || $this->committeeMemberships()
            ->whereIn('position', CommitteeMember::MANAGER_POSITIONS)
            ->whereHas('event')
            ->exists();
    }
}