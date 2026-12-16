<?php

namespace Tests\Feature;

use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordChaseTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Track $track;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['name' => 'Tomáš']);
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

    private function run_(int $population = 6, int $seed = 3): TrainingRun
    {
        $run = new TrainingRun([
            'track_id' => $this->track->id,
            'population_size' => $population,
            'hidden_size' => 4,
            'mutation_rate' => 0.1,
            'mutation_strength' => 0.3,
            'seed' => $seed,
        ]);
        $run->user()->associate($this->owner);
        $run->save();

        return $run;
    }

    public function test_swarm_has_every_car_as_a_thin_path_that_ends_where_the_car_stopped(): void
    {
        config(['neuro.replay_cars' => 2]);
        $run = $this->run_();
        app(TrainingService::class)->train($run, 2);
        $generation = $run->generations()->where('number', 2)->first();

        $swarm = $this->actingAs($this->owner)->getJson("/runs/{$run->id}/generations/2/swarm")->assertOk()->json('cars');
        $replay = $this->getJson("/runs/{$run->id}/generations/2/replay")->json('cars');

        // All six cars are in the swarm, in car order, and as many finished as the generation says.
        $this->assertCount(6, $swarm);
        $this->assertSame($generation->finished_count, count(array_filter(array_column($swarm, 'finished'))));

        foreach ($replay as $car) {
            $thin = $swarm[$car['id']];
            $full = $car['path'];
            // Same start, same end and the same length as the fully replayed path, in tenths of a cell.
            $this->assertSame(count($full) - 1, $thin['last']);
            $this->assertEqualsWithDelta($full[0][0] * 10, $thin['path'][0], 0.51);
            $this->assertEqualsWithDelta(end($full)[0] * 10, $thin['path'][count($thin['path']) - 2], 0.51);
            $this->assertEqualsWithDelta(end($full)[1] * 10, end($thin['path']), 0.51);
            // Every 3rd point plus the last one, two numbers per point.
            $kept = intdiv(count($full) - 1, 3) + 1 + ((count($full) - 1) % 3 === 0 ? 0 : 1);
            $this->assertCount($kept * 2, $thin['path']);
        }
    }

    public function test_stranger_cannot_read_the_swarm_of_a_private_run(): void
    {
        $run = $this->run_();
        app(TrainingService::class)->train($run, 1);

        $this->getJson("/runs/{$run->id}/generations/1/swarm")->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson("/runs/{$run->id}/generations/1/swarm")->assertForbidden();
    }

    public function test_record_is_the_fastest_lap_of_any_run_on_the_track(): void
    {
        $training = app(TrainingService::class);
        $this->assertNull($training->record($this->track));

        $first = $this->run_(seed: 3);
        $second = $this->run_(seed: 11);
        $training->train($first, 4);
        $training->train($second, 4);

        // With these seeds only the second run reaches the finish.
        $this->assertNull($first->generations()->min('best_time'));
        $fastest = $second->generations()->min('best_time');
        $record = $training->record($this->track);

        $this->assertSame($fastest, $record['steps']);
        $this->assertSame('Tomáš', $record['holder']);
        $this->assertSame($second->id, $record['run']);
        $this->assertSame(3, $record['generation']);
        // The ghost's path ends on the finish cell, the last one of the corridor.
        $this->assertGreaterThanOrEqual(9, end($record['path'])[0]);

        $this->actingAs($this->owner)->getJson("/runs/{$first->id}/chase")
            ->assertOk()->assertJsonPath('record.steps', $fastest);
    }

    public function test_replay_of_a_big_generation_drives_only_the_best_cars(): void
    {
        config(['neuro.replay_cars' => 5]);
        $run = $this->run_(population: 40);
        app(TrainingService::class)->train($run, 1);
        $generation = $run->generations()->first();

        $response = $this->actingAs($this->owner)->getJson("/runs/{$run->id}/generations/1/replay")->assertOk();

        $cars = $response->json('cars');
        $this->assertCount(5, $cars);
        // The five shown cars are the five best of all forty, each under its own number.
        $fitness = $generation->fitness;
        rsort($fitness);
        $shown = array_column($cars, 'fitness');
        rsort($shown);
        $this->assertEquals(array_slice($fitness, 0, 5), $shown);
        foreach ($cars as $car) {
            $this->assertEquals($generation->fitness[$car['id']], $car['fitness']);
        }
        $this->assertEquals(max($shown), $cars[$response->json('best')]['fitness']);
        // Every car, shown or not, is in the swarm.
        $this->assertCount(40, $this->getJson("/runs/{$run->id}/generations/1/swarm")->json('cars'));
    }

    public function test_run_form_accepts_a_thousand_cars(): void
    {
        $data = ['track_id' => $this->track->id, 'hidden_size' => 4, 'mutation_rate' => 0.1, 'mutation_strength' => 0.3];

        $this->actingAs($this->owner)->post('/runs', $data + ['population_size' => 1000])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/runs', $data + ['population_size' => 1001])->assertSessionHasErrors('population_size');
    }

    public function test_stranger_cannot_read_the_chase_of_a_private_run(): void
    {
        $run = $this->run_();

        $this->getJson("/runs/{$run->id}/chase")->assertUnauthorized();
    }
}
