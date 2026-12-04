<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $response = $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 3]);

        $response->assertOk()->assertJsonCount(3, 'generations')->assertJsonPath('generations.2.number', 3);
        $this->assertSame(3, $this->run->generations()->count());
    }

    public function test_count_must_be_between_1_and_10(): void
    {
        $this->actingAs($this->owner)->postJson("/runs/{$this->run->id}/train", ['count' => 11])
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
        $this->assertSame(1, $this->run->generations()->count());
    }

    public function test_admin_can_train_someone_elses_run(): void
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)->postJson("/runs/{$this->run->id}/train", ['count' => 1])->assertOk();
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
