<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackStepLimitTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    /** A straight corridor: 9 road cells then the finish, so a full-throttle lap needs 18 steps. */
    private function track(?int $maxSteps = null): Track
    {
        $track = new Track([
            'name' => 'Koridor', 'is_public' => true, 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        if ($maxSteps !== null) {
            $track->max_steps = $maxSteps;
        }
        $track->user()->associate($this->me);
        $track->save();

        return $track;
    }

    private function makeRun(Track $track): TrainingRun
    {
        return $this->me->trainingRuns()->create([
            'track_id' => $track->id, 'population_size' => 8, 'hidden_size' => 4,
            'mutation_rate' => 0.2, 'mutation_strength' => 0.5, 'seed' => 7,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['name' => 'Tomáš']);
    }

    public function test_a_track_with_max_steps_uses_it_and_a_track_without_falls_back_to_config(): void
    {
        $small = $this->track(10);
        $this->assertSame(10, $small->maxSteps());
        $this->assertSame(10, $small->simConfig()['max_steps']);

        $default = $this->track(null);
        $this->assertSame(config('neuro.max_steps'), $default->maxSteps());
        $this->assertSame(config('neuro.max_steps'), $default->simConfig()['max_steps']);
    }

    public function test_a_lap_longer_than_the_track_max_steps_is_rejected(): void
    {
        $run = $this->makeRun($this->track(10));

        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $run), ['inputs' => str_repeat('5', 18)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('inputs');
    }

    public function test_a_lap_that_cannot_finish_within_the_track_max_steps_is_refused(): void
    {
        $run = $this->makeRun($this->track(5));

        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $run), ['inputs' => str_repeat('5', 5)])
            ->assertUnprocessable()
            ->assertJson(['message' => 'Server jízdu z tvých kláves nezopakoval až do cíle, čas se neuložil.']);

        $this->assertDatabaseCount('race_laps', 0);
    }

    public function test_a_track_without_max_steps_still_uses_the_config_limit(): void
    {
        $run = $this->makeRun($this->track(null));

        // A real 18-step lap is accepted, because 18 <= config('neuro.max_steps').
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $run), ['inputs' => str_repeat('5', 18)])
            ->assertCreated()
            ->assertJson(['steps' => 18]);

        // More than config('neuro.max_steps') inputs is rejected.
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $run), ['inputs' => str_repeat('5', config('neuro.max_steps') + 1)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('inputs');
    }

    public function test_a_track_with_a_larger_max_steps_still_allows_a_shorter_lap(): void
    {
        $run = $this->makeRun($this->track(20));

        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $run), ['inputs' => str_repeat('5', 18)])
            ->assertCreated()
            ->assertJson(['steps' => 18]);
    }

    public function test_a_simulation_on_a_track_with_a_small_max_steps_stops_before_the_finish(): void
    {
        $run = $this->makeRun($this->track(5));
        [$generation] = app(TrainingService::class)->train($run, 1);

        // The corridor needs 18 steps to finish, so with max_steps=5 no car can finish.
        $this->assertSame(0, $generation->finished_count);
        $this->assertNull($generation->best_time);
    }
}
