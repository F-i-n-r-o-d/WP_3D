<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Services\CampaignService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Trains a campaign from its first generation to its last and then runs the final test.
 *
 * One generation per step, and the campaign is read again every time, so a campaign the
 * player threw away in the meantime simply ends the job.
 */
class TrainCampaignJob implements ShouldQueue
{
    use Queueable;

    /** Seconds one job may run. The slowest plan (300 cars on one long circuit) trains in under a minute. */
    public int $timeout = 600;

    /** A failed campaign is not retried: the player starts a new one. */
    public int $tries = 1;

    public function __construct(public int $campaignId) {}

    public function handle(CampaignService $campaigns): void
    {
        while (true) {
            $campaign = Campaign::find($this->campaignId);
            if ($campaign === null || ! $campaign->isTraining()) {
                return;
            }

            if (! $campaigns->advance($campaign)) {
                $campaigns->finish($campaign);

                return;
            }
        }
    }

    /** Mark the campaign failed, so the page stops waiting and the player may start another one. */
    public function failed(?Throwable $exception): void
    {
        $campaign = Campaign::find($this->campaignId);
        if ($campaign === null || ! $campaign->isTraining()) {
            return;
        }

        $campaign->status = Campaign::FAILED;
        $campaign->save();

        $run = $campaign->run;
        $run->target_generation = $run->lastGenerationNumber();
        $run->save();
    }
}
