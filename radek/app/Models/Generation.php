<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One evaluated generation: the genomes that drove, and how well they did.
 * The next generation is bred from these genomes and their fitness.
 */
#[Fillable(['number', 'genomes', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time'])]
class Generation extends Model
{
    protected function casts(): array
    {
        return [
            'genomes' => 'array',
            'best_fitness' => 'float',
            'avg_fitness' => 'float',
        ];
    }

    public function trainingRun(): BelongsTo
    {
        return $this->belongsTo(TrainingRun::class);
    }
}
