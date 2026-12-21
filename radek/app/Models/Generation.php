<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One evaluated generation: the genomes that drove, and how well they did.
 * The next generation is bred from these genomes and their fitness.
 */
#[Fillable(['number', 'track_id', 'genomes', 'fitness', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time', 'scores', 'score'])]
class Generation extends Model
{
    protected function casts(): array
    {
        return [
            'genomes' => 'array',
            'fitness' => 'array',
            'scores' => 'array',
            'score' => 'float',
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

    /** A generation trains on the track its run stands on at that moment, unless one is named. */
    protected static function booted(): void
    {
        static::creating(function (Generation $generation) {
            $generation->track_id ??= $generation->trainingRun->track_id;
        });
    }

    public function trainingRun(): BelongsTo
    {
        return $this->belongsTo(TrainingRun::class);
    }

    /** The track this generation was trained on; null after that track was deleted. */
    public function track(): BelongsTo
    {
        return $this->belongsTo(Track::class);
    }

    /** A track to drive this generation on: where it trained, or where its run stands now. */
    public function trainedOn(): Track
    {
        return $this->track ?? $this->trainingRun->track;
    }

    /**
     * The numbers the run page shows for this generation when it looks at one track.
     * On the track it trained on they are the whole generation's result; on any other track
     * only its best car was driven there (for the score table), so only that time is known.
     */
    public function onTrack(int $trackId): array
    {
        $here = $this->track_id === $trackId;
        $visit = $this->scores[$trackId] ?? null;

        return [
            'number' => $this->number,
            'best_fitness' => $this->best_fitness,
            'avg_fitness' => $this->avg_fitness,
            'here' => $here,
            'finished_count' => $here ? $this->finished_count : 0,
            'best_time' => $here ? $this->best_time : (($visit['finished'] ?? false) ? $visit['steps'] : null),
            'score' => $this->score,
        ];
    }

    /** The genome of the car with the highest fitness in this generation. */
    public function bestGenome(?array $fitness = null): array
    {
        $fitness ??= $this->fitness;
        $index = array_search(max($fitness), $fitness, true);

        return $this->genomes[$index];
    }
}
