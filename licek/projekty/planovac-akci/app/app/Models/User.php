<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_blocked' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Součet kaucí, které má uživatel právě zamčené na akcích, jež ještě neproběhly. */
    public function lockedDeposits(): int
    {
        return (int) $this->registrations()
            ->whereIn('status', ['pending', 'confirmed'])
            ->sum('event_user.deposit_locked');
    }

    /** Akce, které uživatel vytvořil. */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** Akce, na které je uživatel přihlášený. */
    public function registrations(): BelongsToMany
    {
        return $this->belongsToMany(Event::class)
            ->withPivot(['deposit_locked', 'checked_in_at'])
            ->withTimestamps();
    }
}
