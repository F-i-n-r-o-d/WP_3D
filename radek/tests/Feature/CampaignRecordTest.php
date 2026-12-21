<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A campaign generation stores each car's fitness summed over its phase's track and the tracks of
 * the earlier phases. So the car with the best stored fitness is not always the best one on the
 * track a record or a race opponent is asked for: it may even stall there.
 */
class CampaignRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->track = new Track([
            'name' => 'Koridor',
            'width' => 10,
            'height' => 1,
            'cells' => str_repeat('#', 9).'F',
            'start_x' => 0,
            'start_y' => 0,
            'start_angle' => 0.0,
        ]);
        $this->track->user()->associate($this->owner);
        $this->track->save();
    }

    private function simulation(TrainingRun $run): Simulation
    {
        return new Simulation(
            $this->track->grid(),
            $this->track->start_x,
            $this->track->start_y,
            $this->track->start_angle,
            $run->hidden_size,
            $this->track->simConfig(),
            $run->activation,
            $run->scoring,
        );
    }

    public function test_record_and_opponent_replay_the_car_that_is_best_on_the_track(): void
    {
        $run = new TrainingRun([
            'track_id' => $this->track->id,
            'population_size' => 2,
            'hidden_size' => 4,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => 1,
        ]);
        $run->user()->associate($this->owner);
        $run->save();

        // The run trains for a campaign, so its generations store fitness summed over phases.
        $campaign = new Campaign(['plan' => ['start' => 'scratch']]);
        $campaign->user()->associate($this->owner);
        $campaign->run()->associate($run);
        $campaign->save();
        $this->assertTrue($run->campaign()->exists());

        // The all-zero genome finishes the corridor at half speed; with the last gene at -5 it stalls.
        $length = NeuralNetwork::genomeLength(config('neuro.inputs'), $run->hidden_size, config('neuro.outputs'));
        $stalling = array_fill(0, $length, 0.0);
        $stalling[$length - 1] = -5.0;
        $zero = array_fill(0, $length, 0.0);

        $zeroCar = $this->simulation($run)->run([$zero])[0];
        $this->assertTrue($zeroCar['finished'], 'The all-zero genome must finish the corridor.');

        // The stalled car tops the stored (summed) fitness, yet only the zero car drives this track.
        $run->generations()->create([
            'number' => 1,
            'track_id' => $this->track->id,
            'genomes' => [$stalling, $zero],
            'fitness' => [1000.0, 1.0],
            'best_fitness' => 1000.0,
            'avg_fitness' => 500.5,
            'finished_count' => 1,
            'best_time' => $zeroCar['steps'],
        ]);

        $service = app(TrainingService::class);

        $record = $service->record($this->track);
        $this->assertNotNull($record);
        $this->assertSame($zeroCar['steps'], $record['steps']);

        $this->assertTrue($service->opponent($run, $this->track)['finished']);
    }
}
