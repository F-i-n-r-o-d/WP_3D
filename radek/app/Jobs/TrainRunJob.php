<?php

namespace App\Jobs;

use App\Models\TrainingRun;
use App\Services\TrainingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Trains a run in the background until it reaches its target generation.
 *
 * The "Trénuj" request only raises training_runs.target_generation and queues this job,
 * so the request ends at once and the page shows each new generation as it is saved.
 * One queue worker runs jobs one after another, so two jobs never train the same run at once.
 */
class TrainRunJob implements ShouldQueue
{
    use Queueable;

    /** Seconds one job may run. 100 slow generations take under a minute (docs/progress.md, N6). */
    public int $timeout = 600;

    /** A failed training is not retried: the user can press "Trénuj" again. */
    public int $tries = 1;

    public function __construct(public int $runId)
    {
    }

    public function handle(TrainingService $training): void
    {
        // One generation per step: the target is read again every time,
        // so "Zastavit" or another "Trénuj" click takes effect after the current generation.
        while (true) {
            $run = TrainingRun::find($this->runId);
            if ($run === null || $run->lastGenerationNumber() >= $run->target_generation) {
                return; // deleted in the meantime, or the target is reached
            }

            $training->train($run, 1);
        }
    }

    /** Lower the target to what exists, so the page stops waiting for generations that will not come. */
    public function failed(?Throwable $exception): void
    {
        $run = TrainingRun::find($this->runId);
        if ($run !== null) {
            $run->target_generation = $run->lastGenerationNumber();
            $run->save();
        }
    }
}
