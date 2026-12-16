<?php

namespace Tests\Feature;

use App\Jobs\TrainRunJob;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** A new run starts training by itself: the epoch budget of the form becomes its target. */
class RunAutostartTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->track = new Track([
            'name' => 'Koridor', 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->owner);
        $this->track->save();
    }

    private function createRun(array $overrides = [])
    {
        return $this->actingAs($this->owner)->post('/runs', $overrides + [
            'track_id' => $this->track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 5,
        ]);
    }

    public function test_a_new_run_asks_for_its_whole_epoch_budget(): void
    {
        Queue::fake();

        $this->createRun(['epochs' => 30])->assertRedirect();

        $run = $this->owner->trainingRuns()->sole();
        $this->assertSame(30, $run->target_generation);
        Queue::assertPushed(TrainRunJob::class, fn ($job) => $job->runId === $run->id);
    }

    public function test_the_job_trains_the_run_without_the_train_button(): void
    {
        // Tests use the sync queue, so the job runs inside the request.
        $this->createRun(['epochs' => 10])->assertRedirect();

        $run = $this->owner->trainingRuns()->sole();
        $this->assertSame(10, $run->lastGenerationNumber());
        $this->assertFalse($run->refresh()->isTraining());
    }

    public function test_the_train_button_still_works_after_the_autostart(): void
    {
        Queue::fake();
        // The new run already asks for its whole budget, so more epochs need a higher budget first.
        $this->createRun(['epochs' => 60]);
        $run = $this->owner->trainingRuns()->sole();

        $this->actingAs($this->owner)->patch("/runs/{$run->id}", ['name' => '', 'epochs' => 80]);
        $this->actingAs($this->owner)->postJson("/runs/{$run->id}/train", ['count' => 5])
            ->assertStatus(202)->assertJsonPath('target', 65);
    }

    public function test_a_run_without_an_epoch_budget_still_starts_with_the_default_one(): void
    {
        Queue::fake();

        $this->createRun()->assertRedirect();

        $this->assertSame(100, $this->owner->trainingRuns()->sole()->target_generation);
    }
}
