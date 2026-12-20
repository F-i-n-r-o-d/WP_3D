<?php

namespace Tests\Feature;

use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RacePageTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private TrainingRun $run;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $track = $this->owner->tracks()->create([
            'name' => 'Rovinka', 'width' => 20, 'height' => 1,
            'cells' => str_repeat('#', 19).'F',
            'start_x' => 0, 'start_y' => 0, 'start_angle' => 0,
        ]);
        $this->run = $this->owner->trainingRuns()->create([
            'track_id' => $track->id, 'population_size' => 10, 'hidden_size' => 4,
            'mutation_rate' => 0.1, 'mutation_strength' => 0.3, 'seed' => 1,
        ]);
    }

    public function test_race_requires_access_to_the_run(): void
    {
        $url = route('runs.race', $this->run);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_empty_run_explains_how_to_get_an_opponent(): void
    {
        $response = $this->actingAs($this->owner)->get(route('runs.race', $this->run));
        $response->assertOk()->assertSee('Nejdřív natrénuj');
        $this->assertNull($response->viewData('data')['opponent']);
    }

    public function test_race_can_use_a_legacy_generation_without_per_car_fitness(): void
    {
        $stalled = array_fill(0, $this->genomeLength(), 0.0);
        $fast = $stalled;
        $fast[$this->genomeLength() - 1] = 10.0; // the throttle bias
        $generation = $this->run->generations()->create([
            'number' => 1, 'genomes' => [$stalled, $fast], 'fitness' => null,
            'best_fitness' => 2000, 'avg_fitness' => 1000, 'finished_count' => 1, 'best_time' => 29,
        ]);

        $response = $this->actingAs($this->owner)->get(route('runs.race', $this->run))->assertOk();
        $this->assertTrue($response->viewData('data')['opponent']['finished']);
        $this->assertNull($generation->fresh()->fitness);
    }

    public function test_race_replays_the_best_saved_car_and_does_not_save_a_result(): void
    {
        // A straight-line driver with full throttle from the output bias.
        $genome = array_fill(0, $this->genomeLength(), 0.0);
        $genome[$this->genomeLength() - 1] = 10.0; // the throttle bias
        foreach ([1 => 2000, 2 => 1800, 3 => 2000] as $number => $fitness) {
            $this->run->generations()->create([
                'number' => $number, 'genomes' => [$genome], 'fitness' => [$fitness],
                'best_fitness' => $fitness, 'avg_fitness' => $fitness, 'finished_count' => 1,
                'best_time' => 29,
            ]);
        }

        $response = $this->actingAs($this->owner)->get(route('runs.race', $this->run));
        $response->assertOk()->assertDontSee('genomes');
        // The page turns steps into seconds with the same rate the simulation uses.
        $this->assertSame(config('neuro.steps_per_second'), $response->viewData('data')['physics']['steps_per_second']);
        $opponent = $response->viewData('data')['opponent'];
        $this->assertSame(1, $opponent['generation']);
        $this->assertTrue($opponent['finished']);
        $this->assertNotEmpty($opponent['path']);
        $this->assertDatabaseCount('generations', 3);
        $this->assertDatabaseCount('training_runs', 1);
    }

    /** Genome length for the run's 4 hidden neurons; its last value is the throttle bias. */
    private function genomeLength(): int
    {
        return NeuralNetwork::genomeLength(config('neuro.inputs'), 4, config('neuro.outputs'));
    }
}
