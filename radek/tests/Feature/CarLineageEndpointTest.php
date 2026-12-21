<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use App\Neuro\NeuralNetwork;
use App\Services\TrainingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarLineageEndpointTest extends TestCase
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

    public function test_replay_brain_matches_the_run_shape(): void
    {
        app(TrainingService::class)->train($this->run, 3);

        $response = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/replay");

        $response->assertOk()->assertJsonStructure([
            'generation', 'best', 'cars' => [['fitness', 'finished', 'steps', 'path']],
            'brain' => ['hidden', 'genome', 'trace'],
        ]);

        $data = $response->json();
        $best = $data['best'];

        $this->assertIsInt($best);
        $this->assertSame(4, $data['brain']['hidden']);
        $this->assertCount(
            NeuralNetwork::genomeLength((int) config('neuro.inputs'), 4, (int) config('neuro.outputs')),
            $data['brain']['genome'],
        );
        $this->assertCount(count($data['cars'][$best]['path']), $data['brain']['trace']);

        foreach ($data['brain']['trace'] as $row) {
            $this->assertCount((int) config('neuro.inputs') + 4 + (int) config('neuro.outputs') + 1, $row);
            foreach ($row as $value) {
                $this->assertIsNumeric($value);
            }
        }
    }

    public function test_lineage_of_generation_one_is_random(): void
    {
        app(TrainingService::class)->train($this->run, 3);
        $generation = $this->generation(1);

        $data = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/1/cars/2/lineage")
            ->assertOk()
            ->json();

        $this->assertSame('random', $data['kind']);
        $this->assertSame(1, $data['generation']);
        $this->assertSame(2, $data['car']);
        $this->assertSame(4, $data['hidden']);
        $this->assertGreaterThanOrEqual(1, $data['rank']);
        $this->assertLessThanOrEqual(6, $data['rank']);

        $genome = $generation->genomes[2];
        $this->assertCount(count($genome), $data['genome']);
        foreach ($genome as $i => $weight) {
            $this->assertEqualsWithDelta($weight, $data['genome'][$i], 0.0001);
        }
    }

    public function test_elites_come_from_the_two_best_cars_of_the_parent_generation(): void
    {
        app(TrainingService::class)->train($this->run, 3);
        $parent = $this->generation(1);

        $first = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/0/lineage")
            ->assertOk()
            ->json();
        $second = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/1/lineage")
            ->assertOk()
            ->json();

        $this->assertSame('elite', $first['kind']);
        $this->assertSame('elite', $second['kind']);

        $bestTwo = $this->bestIndices($parent->fitness, 2);
        $this->assertSame($bestTwo[0], $first['from']['car']);
        $this->assertSame($bestTwo[1], $second['from']['car']);

        foreach ([$first, $second] as $elite) {
            $from = $elite['from']['car'];
            $this->assertGreaterThanOrEqual(1, $elite['from']['rank']);
            $this->assertLessThanOrEqual(6, $elite['from']['rank']);
            foreach ($parent->genomes[$from] as $i => $weight) {
                $this->assertEqualsWithDelta($weight, $elite['genome'][$i], 0.0001);
            }
        }

        $this->assertSame(1, $first['from']['rank']);
        $this->assertSame(2, $second['from']['rank']);
    }

    public function test_child_lineage_rebuilds_the_saved_genome(): void
    {
        app(TrainingService::class)->train($this->run, 3);

        $data = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/3/lineage")
            ->assertOk()
            ->json();

        $this->assertSame('child', $data['kind']);
        $this->assertCount(2, $data['parents']);
        $this->assertCount(2, $data['tournaments']);
        $this->assertSame(config('neuro.tournament_size'), count($data['tournaments'][0]));
        $this->assertSame(config('neuro.tournament_size'), count($data['tournaments'][1]));
        $this->assertSame(count($data['genome']), strlen($data['genes']));

        foreach ($data['parents'] as $i => $parent) {
            $this->assertArrayHasKey('genome', $parent);
            $this->assertCount(count($data['genome']), $parent['genome']);

            $tournament = $data['tournaments'][$i];
            $cars = array_column($tournament, 'car');
            $this->assertContains($parent['car'], $cars);

            $fitness = array_column($tournament, 'fitness');
            $this->assertSame(max($fitness), $parent['fitness']);
        }

        $rebuilt = [];
        foreach (str_split($data['genes']) as $i => $gene) {
            $rebuilt[$i] = $gene === 'A'
                ? $data['parents'][0]['genome'][$i]
                : $data['parents'][1]['genome'][$i];
        }
        foreach ($data['mutations'] as $mutation) {
            $rebuilt[$mutation['gene']] += $mutation['delta'];
        }

        $this->assertCount(count($data['genome']), $rebuilt);
        foreach ($data['genome'] as $i => $weight) {
            $this->assertEqualsWithDelta($weight, $rebuilt[$i], 0.0001);
        }
    }

    public function test_lineage_is_unknown_when_the_saved_genomes_do_not_match(): void
    {
        app(TrainingService::class)->train($this->run, 3);
        $generation = $this->generation(2);

        $tampered = $generation->genomes;
        foreach ($tampered as $car => $genome) {
            foreach ($genome as $gene => $weight) {
                $tampered[$car][$gene] = $weight + 0.5;
            }
        }
        $generation->genomes = $tampered;
        $generation->save();

        $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/3/lineage")
            ->assertOk()
            ->assertJsonPath('kind', 'unknown');
    }

    public function test_out_of_range_car_and_missing_generation_are_404(): void
    {
        app(TrainingService::class)->train($this->run, 3);

        $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/6/lineage")
            ->assertNotFound();
        $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/6/ancestry")
            ->assertNotFound();
        $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/99/cars/0/lineage")
            ->assertNotFound();
        $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/99/cars/0/ancestry")
            ->assertNotFound();
    }

    public function test_ancestry_walks_back_to_generation_one(): void
    {
        app(TrainingService::class)->train($this->run, 3);

        $data = $this->actingAs($this->owner)
            ->getJson("/runs/{$this->run->id}/generations/3/cars/0/ancestry")
            ->assertOk()
            ->assertJsonStructure(['line' => [['generation', 'car', 'rank', 'kind']]])
            ->json();

        $line = $data['line'];
        $this->assertSame(3, $line[0]['generation']);
        $this->assertSame(0, $line[0]['car']);
        $this->assertSame([3, 2, 1], array_column($line, 'generation'));
        $this->assertSame('random', $line[count($line) - 1]['kind']);
    }

    public function test_other_user_cannot_read_lineage_or_ancestry(): void
    {
        $stranger = User::factory()->create();
        app(TrainingService::class)->train($this->run, 3);

        $this->actingAs($stranger)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/0/lineage")
            ->assertForbidden();
        $this->actingAs($stranger)
            ->getJson("/runs/{$this->run->id}/generations/2/cars/0/ancestry")
            ->assertForbidden();
    }

    private function generation(int $number): Generation
    {
        return $this->run->generations()->where('number', $number)->firstOrFail();
    }

    /**
     * Indices of the $count best cars, ties going to the lower index, as Evolution sorts them.
     *
     * @return list<int>
     */
    private function bestIndices(array $fitness, int $count): array
    {
        $indices = array_keys($fitness);
        usort($indices, fn (int $a, int $b) => ($fitness[$b] <=> $fitness[$a]) ?: ($a <=> $b));

        return array_slice($indices, 0, $count);
    }
}
