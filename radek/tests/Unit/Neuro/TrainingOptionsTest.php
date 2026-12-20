<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Evolution;
use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The choices of the training lab: activation function, score function, optimizer and crossover.
 */
final class TrainingOptionsTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__.'/../../../config/neuro.php';
    }

    public function test_relu_cuts_negative_sums(): void
    {
        $this->assertSame(0.0, NeuralNetwork::activate('relu', -2.0));
        $this->assertSame(3.0, NeuralNetwork::activate('relu', 3.0));
    }

    public function test_sigmoid_stays_between_zero_and_one(): void
    {
        $this->assertSame(0.5, NeuralNetwork::activate('sigmoid', 0.0));
        $this->assertGreaterThanOrEqual(0.0, NeuralNetwork::activate('sigmoid', -50.0));
        $this->assertLessThanOrEqual(1.0, NeuralNetwork::activate('sigmoid', 50.0));
        // A sum this low overflows exp(); the result must still be a number.
        $this->assertSame(0.0, NeuralNetwork::activate('sigmoid', -5000.0));
    }

    public function test_silu_is_the_sum_times_its_sigmoid(): void
    {
        $this->assertSame(0.0, NeuralNetwork::activate('silu', 0.0));
        $this->assertEqualsWithDelta(0.7311, NeuralNetwork::activate('silu', 1.0), 0.0001);
        $this->assertEqualsWithDelta(0.0, NeuralNetwork::activate('silu', -5000.0), 0.0001);
    }

    public function test_tanh_is_the_default_activation(): void
    {
        $this->assertSame(tanh(0.7), NeuralNetwork::activate('tanh', 0.7));
        $this->assertSame(tanh(0.7), NeuralNetwork::activate('something else', 0.7));
        $this->assertSame(['tanh', 'relu', 'silu', 'sigmoid'], NeuralNetwork::ACTIVATIONS);
    }

    public function test_only_the_hidden_layer_uses_the_chosen_activation(): void
    {
        // 2 inputs, 3 hidden, 2 outputs: big weights, so tanh would give negative hidden values.
        $genome = [-3.0, 2.0, 4.0, -1.0, -2.0, -2.0, 0.5, -0.5, 0.1, 5.0, -5.0, 3.0, 2.0, 2.0, 2.0, 0.0, 0.0];

        $relu = (new NeuralNetwork($genome, 2, 3, 2, 'relu'))->activations([1.0, 0.5]);
        foreach ($relu['hidden'] as $value) {
            $this->assertGreaterThanOrEqual(0.0, $value);
        }
        foreach ($relu['outputs'] as $value) {
            $this->assertGreaterThanOrEqual(-1.0, $value);
            $this->assertLessThanOrEqual(1.0, $value);
        }

        $this->assertSame(
            (new NeuralNetwork($genome, 2, 3, 2, 'tanh'))->activations([1.0, 0.5]),
            (new NeuralNetwork($genome, 2, 3, 2))->activations([1.0, 0.5]),
        );
        $this->assertNotSame($relu, (new NeuralNetwork($genome, 2, 3, 2))->activations([1.0, 0.5]));
    }

    /** A car that drives the straight corridor to the finish, scored three ways. */
    private function finisher(string $scoring): array
    {
        $grid = new TrackGrid(31, 1, str_repeat('#', 30).'F');
        $length = NeuralNetwork::genomeLength($this->config['inputs'], 1, $this->config['outputs']);
        $genome = array_fill(0, $length, 0.0);
        $genome[$length - 1] = 5.0; // throttle bias: full speed ahead

        return (new Simulation($grid, 0, 0, 0.0, 1, $this->config, 'tanh', $scoring))->run([$genome])[0];
    }

    public function test_distance_score_ignores_the_lap_time(): void
    {
        $withTime = $this->finisher('distance_time');
        $distanceOnly = $this->finisher('distance');

        $this->assertTrue($distanceOnly['finished']);
        $this->assertSame($withTime['steps'], $distanceOnly['steps']);
        $this->assertSame(
            (float) ($this->config['max_steps'] - $withTime['steps']),
            $withTime['fitness'] - $distanceOnly['fitness'],
        );
    }

    public function test_speed_score_is_distance_per_step(): void
    {
        $distance = $this->finisher('distance')['fitness'] - $this->config['finish_bonus'];
        $speed = $this->finisher('speed');

        $this->assertEqualsWithDelta(
            1000 * $distance / $speed['steps'] + $this->config['finish_bonus'],
            $speed['fitness'],
            0.0001,
        );
    }

    public function test_progress_is_the_share_of_the_way_to_the_finish(): void
    {
        $this->assertSame(1.0, $this->finisher('distance_time')['progress']);

        // A car that never moves has made no progress.
        $grid = new TrackGrid(31, 1, str_repeat('#', 30).'F');
        $length = NeuralNetwork::genomeLength($this->config['inputs'], 1, $this->config['outputs']);
        $genome = array_fill(0, $length, 0.0);
        $genome[$length - 1] = -5.0; // speed wish bias: stand still
        $parked = (new Simulation($grid, 0, 0, 0.0, 1, $this->config))->run([$genome])[0];

        $this->assertSame(0.0, $parked['progress']);
    }

    private function evolution(float $mutationRate, string $optimizer = 'genetic', string $crossover = 'uniform'): Evolution
    {
        return new Evolution(
            new Randomizer(new Mt19937(42)),
            $mutationRate,
            0.5,
            2,
            3,
            $optimizer,
            $crossover,
        );
    }

    /** 12 cars with 8 genes each; car n has fitness n, so car 11 is the best. */
    private function population(): array
    {
        $genomes = [];
        for ($car = 0; $car < 12; $car++) {
            $genomes[] = array_fill(0, 8, $car + 0.5);
        }

        return [$genomes, array_map('floatval', range(0, 11))];
    }

    public function test_strategy_mutates_a_copy_of_one_of_the_best_quarter(): void
    {
        [$genomes, $fitness] = $this->population();
        $step = $this->evolution(0.0, 'strategy')->nextGenerationWithLineage($genomes, $fitness);

        foreach (array_slice($step['lineage'], 2, null, true) as $car => $entry) {
            $this->assertSame('mutant', $entry['kind']);
            $this->assertContains($entry['from'], [11, 10, 9]); // a quarter of 12 cars
            $this->assertSame($genomes[$entry['from']], $step['genomes'][$car]); // mutation rate 0: an exact copy
        }
    }

    public function test_strategy_records_its_mutations(): void
    {
        [$genomes, $fitness] = $this->population();
        $step = $this->evolution(1.0, 'strategy')->nextGenerationWithLineage($genomes, $fitness);

        $entry = $step['lineage'][5];
        $this->assertCount(8, $entry['mutations']);
        foreach ($entry['mutations'] as $mutation) {
            $this->assertEqualsWithDelta(
                $genomes[$entry['from']][$mutation['gene']] + $mutation['delta'],
                $step['genomes'][5][$mutation['gene']],
                1e-12,
            );
        }
    }

    public function test_random_search_keeps_the_elites_and_draws_the_rest_anew(): void
    {
        [$genomes, $fitness] = $this->population();
        $step = $this->evolution(0.2, 'random')->nextGenerationWithLineage($genomes, $fitness);

        $this->assertSame($genomes[11], $step['genomes'][0]);
        $this->assertSame($genomes[10], $step['genomes'][1]);
        $this->assertCount(12, $step['genomes']);

        foreach (array_slice($step['lineage'], 2, null, true) as $car => $entry) {
            $this->assertSame(['kind' => 'random'], $entry);
            $this->assertNotContains($step['genomes'][$car], $genomes);
            $this->assertCount(8, $step['genomes'][$car]);
        }
    }

    public function test_one_point_crossover_takes_the_start_from_a_and_the_rest_from_b(): void
    {
        [$genomes, $fitness] = $this->population();
        $step = $this->evolution(0.0, 'genetic', 'one_point')->nextGenerationWithLineage($genomes, $fitness);

        foreach (array_slice($step['lineage'], 2, null, true) as $car => $entry) {
            $this->assertMatchesRegularExpression('/^A+B+$/', $entry['genes']);
            $cut = substr_count($entry['genes'], 'A');
            [$a, $b] = $entry['parents'];
            $this->assertSame(
                [...array_slice($genomes[$a], 0, $cut), ...array_slice($genomes[$b], $cut)],
                $step['genomes'][$car],
            );
        }
    }

    public function test_default_arguments_are_the_genetic_algorithm_with_uniform_crossover(): void
    {
        [$genomes, $fitness] = $this->population();
        $plain = new Evolution(new Randomizer(new Mt19937(42)), 0.2, 0.5);

        $this->assertSame(
            $this->evolution(0.2)->nextGenerationWithLineage($genomes, $fitness),
            $plain->nextGenerationWithLineage($genomes, $fitness),
        );
    }
}
