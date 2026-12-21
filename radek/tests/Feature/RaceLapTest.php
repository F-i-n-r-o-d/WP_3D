<?php

namespace Tests\Feature;

use App\Models\RaceLap;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaceLapTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    private Track $track;

    private TrainingRun $run;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->create(['name' => 'Tomáš']);
        $this->track = new Track([
            'name' => 'Koridor', 'is_public' => true, 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->me);
        $this->track->save();
        $this->run = $this->me->trainingRuns()->create([
            'track_id' => $this->track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 1,
        ]);
    }

    public function test_a_lap_the_server_can_repeat_is_saved(): void
    {
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 18)])
            ->assertCreated()
            ->assertJson(['steps' => 18, 'personal_best' => 18, 'place' => 1]);

        $this->assertDatabaseHas('race_laps', ['user_id' => $this->me->id, 'track_id' => $this->track->id, 'steps' => 18]);
    }

    public function test_a_lap_that_does_not_reach_the_finish_is_refused(): void
    {
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 17)])
            ->assertUnprocessable();

        $this->assertDatabaseCount('race_laps', 0);
    }

    public function test_inputs_must_be_keys_0_to_8(): void
    {
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $this->run), ['inputs' => '55a9'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('inputs');
    }

    public function test_place_counts_faster_drivers(): void
    {
        $rival = User::factory()->create();
        $lap = new RaceLap(['track_id' => $this->track->id, 'steps' => 10, 'inputs' => '']);
        $lap->user()->associate($rival);
        $lap->save();

        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 18)])
            ->assertJson(['place' => 2]);
    }

    public function test_someone_else_cannot_race_my_private_run(): void
    {
        $this->track->update(['is_public' => false]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 18)])
            ->assertForbidden();
    }

    public function test_a_lap_on_someone_elses_private_track_is_forbidden_before_validation(): void
    {
        $hidden = new Track([
            'name' => 'Tajná', 'is_public' => false, 'width' => 10, 'height' => 1, 'cells' => str_repeat('#', 9).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0.0,
        ]);
        $hidden->user()->associate(User::factory()->create());
        $hidden->save();

        // Inputs longer than any step limit: a 422 here would name the private track's limit.
        $this->actingAs($this->me)
            ->postJson(route('runs.laps.store', [$this->run, 'track' => $hidden->id]), ['inputs' => str_repeat('5', 100000)])
            ->assertForbidden();
    }

    public function test_editing_the_track_drops_laps_that_no_longer_finish(): void
    {
        $this->actingAs($this->me)->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 18)]);
        $short = new RaceLap(['track_id' => $this->track->id, 'steps' => 18, 'inputs' => str_repeat('5', 15)]);
        $short->user()->associate(User::factory()->create());
        $short->save(); // finishes only once the road gets shorter

        // The finish moves 3 cells closer: the 18-step lap now ends past it, the 15-step lap ends on it.
        $this->track->update(['cells' => str_repeat('#', 6).'F...']);
        $this->track->recheckLaps();

        $this->assertDatabaseMissing('race_laps', ['user_id' => $this->me->id]);
        $this->assertDatabaseHas('race_laps', ['id' => $short->id, 'steps' => 15]);
    }

    public function test_track_page_shows_the_drivers_leaderboard(): void
    {
        $this->actingAs($this->me)->postJson(route('runs.laps.store', $this->run), ['inputs' => str_repeat('5', 18)]);

        $this->actingAs($this->me)->get(route('tracks.show', $this->track))
            ->assertOk()
            ->assertSee('Řidiči')
            ->assertSee('Tomáš');
    }
}
