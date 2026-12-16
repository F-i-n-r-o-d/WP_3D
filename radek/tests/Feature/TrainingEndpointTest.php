<?php

namespace Tests\Feature;

use App\Jobs\TrainRunJob;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TrainingEndpointTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private TrainingRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $track = new Track([
            'name' => 'Koridor',
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $track->user()->associate($this->owner);
        $track->save();

        $this->run = new TrainingRun([
            'track_id' => $track->id,
            'population_size' => 6,
            'hidden_size' => 4,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => 3,
        ]);
        $this->run->user()->associate($this->owner);
        $this->run->save();
    }

    public function test_owner_trains_generations(): void
    {
        // Tests use the sync queue, so the job runs inside the request.
        $response = $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 3]);

        $response->assertStatus(202)->assertJsonPath('target', 3);
        $this->assertSame(3, $this->run->generations()->count());
        $this->assertFalse($this->run->refresh()->isTraining());
    }

    public function test_train_only_queues_the_job(): void
    {
        Queue::fake();

        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 5])->assertStatus(202);
        // A second click while the first is planned adds to the target.
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 2])->assertJsonPath('target', 7);

        Queue::assertPushed(TrainRunJob::class, fn ($job) => $job->runId === $this->run->id);
        $this->assertSame(0, $this->run->generations()->count());
        $this->assertTrue($this->run->refresh()->isTraining());
    }

    public function test_progress_returns_only_newer_generations(): void
    {
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 3]);

        $this->actingAs($this->owner)->getJson("/runs/{$this->run->id}/progress?after=2")
            ->assertOk()
            ->assertJsonPath('training', false)
            ->assertJsonPath('target', 3)
            ->assertJsonCount(1, 'generations')
            ->assertJsonPath('generations.0.number', 3);
    }

    public function test_stop_lowers_the_target_and_the_job_trains_nothing_more(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 5]);

        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/stop")->assertOk()->assertJsonPath('target', 0);
        (new TrainRunJob($this->run->id))->handle(app(TrainingService::class));

        $this->assertSame(0, $this->run->generations()->count());
    }

    public function test_job_trains_up_to_the_target(): void
    {
        $this->run->target_generation = 4;
        $this->run->save();

        (new TrainRunJob($this->run->id))->handle(app(TrainingService::class));

        $this->assertSame(4, $this->run->lastGenerationNumber());
    }

    public function test_failed_job_lowers_the_target(): void
    {
        $this->run->target_generation = 9;
        $this->run->save();

        (new TrainRunJob($this->run->id))->failed(new \RuntimeException('boom'));

        $this->assertFalse($this->run->refresh()->isTraining());
    }

    public function test_target_is_capped(): void
    {
        $this->run->epochs = TrainingService::MAX_GENERATIONS;
        $this->run->target_generation = TrainingService::MAX_GENERATIONS;
        $this->run->save();
        Queue::fake();

        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 5])
            ->assertStatus(202)->assertJsonPath('target', TrainingService::MAX_GENERATIONS);
    }

    public function test_count_must_be_between_1_and_100(): void
    {
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 101])
            ->assertUnprocessable()->assertJsonValidationErrors('count');
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 0])
            ->assertUnprocessable();
    }

    public function test_other_user_cannot_train_or_replay(): void
    {
        $stranger = User::factory()->create();
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 1]);

        $this->actingAs($stranger)->postJson("/runs/{$this->run->id}/train", ['count' => 1])->assertForbidden();
        $this->actingAs($stranger)->getJson("/runs/{$this->run->id}/generations/1/replay")->assertForbidden();
        $this->actingAs($stranger)->getJson("/runs/{$this->run->id}/progress")->assertForbidden();
        $this->actingAs($stranger)->postJson("/runs/{$this->run->id}/stop")->assertForbidden();
        $this->assertSame(1, $this->run->generations()->count());
    }

    public function test_admin_can_train_someone_elses_run(): void
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)->postJson("/runs/{$this->run->id}/train", ['count' => 1])->assertStatus(202);
    }

    public function test_guest_is_rejected(): void
    {
        $this->postJson("/runs/{$this->run->id}/train", ['count' => 1])->assertUnauthorized();
    }

    public function test_replay_returns_paths_and_best_car(): void
    {
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 1]);

        $response = $this->actingAs($this->owner)->getJson("/runs/{$this->run->id}/generations/1/replay");

        $response->assertOk()->assertJsonCount(6, 'cars')->assertJsonStructure([
            'generation', 'best', 'cars' => [['fitness', 'finished', 'steps', 'path']],
        ]);
    }

    public function test_replay_of_missing_generation_is_404(): void
    {
        $this->actingAs($this->owner)->getJson("/runs/{$this->run->id}/generations/5/replay")->assertNotFound();
    }
}
