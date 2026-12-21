<?php

namespace App\Models;

use App\Campaign\Plan;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One campaign of a player: the plan they fixed, the run that trained by it and the final test.
 * The plan never changes after the campaign is created; everything else is written by the job.
 */
#[Fillable(['plan'])]
class Campaign extends Model
{
    /** The background job is still training or testing. */
    public const TRAINING = 'training';

    /** Trained and tested: the exam holds the result. */
    public const FINISHED = 'finished';

    /** The job broke; the campaign has no result and can only be thrown away. */
    public const FAILED = 'failed';

    protected $attributes = ['status' => self::TRAINING];

    protected function casts(): array
    {
        return [
            'plan' => 'array',
            'history' => 'array',
            'exam' => 'array',
            'test_progress' => 'float',
            'finished_at' => 'datetime',
        ];
    }

    /** Keep 1.0 as 1.0 in the stored JSON, so a progress of exactly 1 comes back as a float. */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The run that trains by the plan. It belongs to the campaign: nobody trains or edits it by hand. */
    public function run(): BelongsTo
    {
        return $this->belongsTo(TrainingRun::class, 'training_run_id');
    }

    /** The stored plan as the object that knows its phases, timeline and learning curve. */
    public function toPlan(): Plan
    {
        return Plan::fromArray($this->plan);
    }

    public function isTraining(): bool
    {
        return $this->status === self::TRAINING;
    }

    public function isFinished(): bool
    {
        return $this->status === self::FINISHED;
    }
}
