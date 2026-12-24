<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jeden blok řetězce = jeden pohyb tokenů SLOVO.
 * Každý blok obsahuje hash předchozího bloku, takže starý záznam nejde nepozorovaně přepsat.
 */
class Block extends Model
{
    public const UPDATED_AT = null;

    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public const TYPES = [
        'welcome' => 'Uvítací bonus',
        'deposit_lock' => 'Zamčení kauce',
        'deposit_return' => 'Vrácení kauce',
        'deposit_forfeit' => 'Propadlá kauce',
        'reward' => 'Podíl z propadlých kaucí',
        'transfer' => 'Převod',
    ];

    protected $fillable = ['index', 'from_user_id', 'to_user_id', 'amount', 'type', 'event_id', 'prev_hash', 'hash', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Hash = SHA-256 ze všech údajů bloku a hashe předchozího bloku. */
    public static function computeHash(int $index, ?int $from, ?int $to, int $amount, string $type, ?int $eventId, string $createdAt, string $prevHash): string
    {
        return hash('sha256', implode('|', [$index, $from ?? '', $to ?? '', $amount, $type, $eventId ?? '', $createdAt, $prevHash]));
    }

    /** Přepočítá hash z aktuálně uložených údajů (pro ověření řetězce). */
    public function recomputeHash(): string
    {
        return self::computeHash(
            $this->index, $this->from_user_id, $this->to_user_id, $this->amount,
            $this->type, $this->event_id, $this->created_at->format('Y-m-d H:i:s'), $this->prev_hash,
        );
    }
}
