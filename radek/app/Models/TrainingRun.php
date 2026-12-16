<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'track_id', 'name', 'parent_run_id', 'population_size', 'hidden_size', 'mutation_rate', 'mutation_strength', 'seed',
    'activation', 'optimizer', 'crossover', 'scoring', 'elite_count', 'tournament_size', 'mutation_decay', 'epochs',
    'mutation_schedule', 'starter',
])]
class TrainingRun extends Model
{
    /** The lab settings of a run that names none: the recipe the app used before they could be chosen. */
    protected $attributes = [
        'activation' => 'tanh',
        'optimizer' => 'genetic',
        'crossover' => 'uniform',
        'scoring' => 'distance_time',
        'elite_count' => 2,
        'tournament_size' => 3,
        'mutation_decay' => 1.0,
        'epochs' => 100,
    ];

    protected function casts(): array
    {
        return [
            'mutation_rate' => 'float',
            'mutation_strength' => 'float',
            'mutation_decay' => 'float',
            'mutation_schedule' => 'array',
            'target_generation' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The track the run stands on now: the next generations train here. Earlier ones may have trained elsewhere. */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /** How many generations (epochs) of the budget are still left. */
    public function epochsLeft(): int
    {
        return max(0, $this->epochs - $this->lastGenerationNumber());
    }

    /** The run this one was transferred from (F16). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_run_id');
    }

    /** Number of the newest saved generation, 0 when the run has none yet. */
    public function lastGenerationNumber(): int
    {
        return (int) $this->generations()->max('number');
    }

    /** True while the background job still has generations to train (TrainRunJob). */
    public function isTraining(): bool
    {
        return $this->target_generation > $this->lastGenerationNumber();
    }

    /** The pretrained model (F17) is stored as a run without an owner (PretrainedRunSeeder). */
    public function isPretrained(): bool
    {
        return $this->user_id === null;
    }

    /** Short Czech name of a run for lists and the "start from" choice. */
    public function label(): string
    {
        if ($this->name !== null) {
            return "{$this->name} ({$this->track->name})";
        }

        return $this->isPretrained()
            ? "Předtrénovaný model ({$this->track->name})"
            : "Trénink #{$this->id} ({$this->track->name})";
    }

    public function generations(): HasMany
    {
        return $this->hasMany(Generation::class)->orderBy('number');
    }

    /** The campaign this run trains for, if it is one; such a run follows the campaign's plan and nothing else. */
    public function campaign(): HasOne
    {
        return $this->hasOne(Campaign::class);
    }

    /** Runs the player trains by hand: a campaign's run lives on the campaign page, not in the run lists. */
    public function scopeOutsideCampaigns(Builder $query): Builder
    {
        return $query->whereDoesntHave('campaign');
    }

    public function latestGeneration(): HasOne
    {
        return $this->hasOne(Generation::class)->latestOfMany('number');
    }
}
