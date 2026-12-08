<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Event extends Model
{
    use HasFactory;

    public const STATUSES = [
        'pending' => 'Čeká na lidi',
        'confirmed' => 'Potvrzená',
        'cancelled' => 'Zrušená',
        'finished' => 'Proběhla',
    ];

    protected $fillable = [
        'title', 'description', 'location', 'starts_at', 'ends_at',
        'capacity', 'min_participants', 'deadline_at', 'deposit',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'deadline_at' => 'datetime',
            'is_secret' => 'boolean',
            'is_now' => 'boolean',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['deposit_locked', 'checked_in_at'])
            ->withTimestamps();
    }

    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->where('starts_at', '>', now())->where('status', '!=', 'cancelled');
    }

    /** Počet přihlášených – použije participants_count z withCount, pokud je načtený. */
    public function participantCount(): int
    {
        return $this->participants_count ?? $this->participants()->count();
    }

    public function freeSpots(): int
    {
        return max(0, $this->capacity - $this->participantCount());
    }

    /** Kolik lidí ještě chybí do minima. */
    public function missingCount(): int
    {
        return max(0, $this->min_participants - $this->participantCount());
    }

    public function isFull(): bool
    {
        return $this->freeSpots() === 0;
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->isPast();
    }

    /** Přihlásit se jde až do začátku akce (po uzávěrce jen na potvrzenou akci). */
    public function registrationOpen(): bool
    {
        return ! $this->hasStarted()
            && in_array($this->status, ['pending', 'confirmed'], true);
    }

    /** Odhlásit se (a dostat kauci zpět) jde jen do uzávěrky. */
    public function unregistrationOpen(): bool
    {
        return $this->deadline_at->isFuture() && ! $this->hasStarted();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
