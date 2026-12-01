<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['track_id', 'parent_run_id', 'population_size', 'hidden_size', 'mutation_rate', 'mutation_strength', 'seed'])]
class TrainingRun extends Model
{
    protected function casts(): array
    {
        return [
            'mutation_rate' => 'float',
            'mutation_strength' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /** The run this one was transferred from (F16). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_run_id');
    }

    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class)->orderBy('number');
    }

    public function latestGeneration(): HasOne
    {
        return $this->hasOne(Generation::class)->latestOfMany('number');
    }
}
