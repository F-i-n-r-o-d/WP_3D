<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One evaluated generation: the genomes that drove, and how well they did.
 * The next generation is bred from these genomes and their fitness.
 */
#[Fillable(['number', 'genomes', 'fitness', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time'])]
class Generation extends Model
{
    protected function casts(): array
    {
        return [
            'genomes' => 'array',
            'fitness' => 'array',
            'best_fitness' => 'float',
            'avg_fitness' => 'float',
        ];
    }

    /**
     * Keep 3.0 as 3.0 in JSON. Without the flag it comes back as the integer 3,
     * and a replayed genome would not be identical to the one that was evaluated.
     */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function trainingRun(): BelongsTo
    {
        return $this->belongsTo(TrainingRun::class);
    }

    /** The genome of the car with the highest fitness in this generation. */
    public function bestGenome(?array $fitness = null): array
    {
        $fitness ??= $this->fitness;
        $index = array_search(max($fitness), $fitness, true);

        return $this->genomes[$index];
    }
}
