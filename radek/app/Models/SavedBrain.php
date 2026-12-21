<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A brain a player kept from a finished campaign. Only its owner sees it or starts from it. */
#[Fillable(['name', 'hidden_size', 'genome'])]
class SavedBrain extends Model
{
    /** How many brains one player may keep. */
    public const LIMIT = 3;

    /** The start value of a plan that begins from saved brain $id. */
    public static function startKey(int $id): string
    {
        return "saved:{$id}";
    }

    /** The id inside a start value like "saved:12", or null for every other start. */
    public static function idFromStart(?string $start): ?int
    {
        return $start !== null && preg_match('/^saved:([1-9]\d{0,8})\z/', $start, $m) ? (int) $m[1] : null;
    }

    protected function casts(): array
    {
        return ['genome' => 'array', 'hidden_size' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
