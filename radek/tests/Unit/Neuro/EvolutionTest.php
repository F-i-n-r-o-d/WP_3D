<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Evolution;
use PHPUnit\Framework\TestCase;

final class EvolutionTest extends TestCase
{
    private function makeEvolution(
        int $seed = 42,
        float $mutationRate = 0.2,
        float $mutationStrength = 0.5,
        int $eliteCount = 2,
        int $tournamentSize = 3,
    ): Evolution {
        return new Evolution(
            new \Random\Randomizer(new \Random\Engine\Mt19937($seed)),
            $mutationRate,
            $mutationStrength,
            $eliteCount,
            $tournamentSize,
        );
    }

    public function test_random_genome_length_and_range(): void
    {
        $evolution = $this->makeEvolution();
        $genome = $evolution->randomGenome(10);

        $this->assertCount(10, $genome);
        foreach ($genome as $weight) {
            $this->assertGreaterThanOrEqual(-Evolution::INIT_RANGE, $weight);
            $this->assertLessThanOrEqual(Evolution::INIT_RANGE, $weight);
        }
    }

    public function test_mutate_with_rate_zero_returns_identical_genome(): void
    {
        $evolution = $this->makeEvolution(mutationRate: 0.0, mutationStrength: 1.0);
        $genome = [0.1, -0.5, 0.9, 0.0];

        $this->assertSame($genome, $evolution->mutate($genome));
    }

    public function test_mutate_with_rate_one_changes_every_weight(): void
    {
        $evolution = $this->makeEvolution(mutationRate: 1.0, mutationStrength: 0.5);
        $genome = [0.1, -0.5, 0.9, 0.0];
        $mutated = $evolution->mutate($genome);

        $this->assertCount(count($genome), $mutated);
        foreach ($genome as $i => $weight) {
            $this->assertNotSame($weight, $mutated[$i]);
        }
    }

    public function test_next_generation_keeps_population_size_and_genome_length(): void
    {
        $evolution = $this->makeEvolution();
        $genomes = [
            $evolution->randomGenome(5),
            $evolution->randomGenome(5),
            $evolution->randomGenome(5),
            $evolution->randomGenome(5),
        ];
        $fitness = [1.0, 3.0, 2.0, 0.5];

        $next = $evolution->nextGeneration($genomes, $fitness);

        $this->assertCount(4, $next);
        foreach ($next as $genome) {
            $this->assertCount(5, $genome);
        }
    }

    public function test_two_best_genomes_appear_unchanged_at_positions_zero_and_one(): void
    {
        $evolution = $this->makeEvolution();
        $genomes = [
            [0.1, 0.1],
            [0.9, 0.9],
            [0.2, 0.2],
            [0.8, 0.8],
        ];
        $fitness = [1.0, 10.0, 2.0, 7.5];

        $next = $evolution->nextGeneration($genomes, $fitness);

        $this->assertSame([0.9, 0.9], $next[0]);
        $this->assertSame([0.8, 0.8], $next[1]);
    }

    public function test_same_seed_twice_produces_identical_next_generation(): void
    {
        $genomes = [
            [0.1, -0.2, 0.3],
            [-0.4, 0.5, -0.6],
            [0.7, -0.8, 0.9],
            [0.0, 0.2, -0.1],
        ];
        $fitness = [2.5, 1.0, 4.0, 3.0];

        $first = $this->makeEvolution(seed: 42)->nextGeneration($genomes, $fitness);
        $second = $this->makeEvolution(seed: 42)->nextGeneration($genomes, $fitness);

        $this->assertSame($first, $second);
    }

    public function test_mismatched_counts_throw_invalid_argument_exception(): void
    {
        $evolution = $this->makeEvolution();

        $this->expectException(\InvalidArgumentException::class);
        $evolution->nextGeneration([[0.1, 0.2], [0.3, 0.4]], [1.0]);
    }

    public function test_gaussian_distribution_mean_and_std_dev(): void
    {
        $evolution = $this->makeEvolution(seed: 42);
        $n = 20000;
        $samples = [];

        for ($i = 0; $i < $n; $i++) {
            $samples[] = $evolution->gaussian();
        }

        $mean = array_sum($samples) / $n;
        $variance = 0.0;
        foreach ($samples as $sample) {
            $diff = $sample - $mean;
            $variance += $diff * $diff;
        }
        $stdDev = sqrt($variance / $n);

        $this->assertEqualsWithDelta(0.0, $mean, 0.05);
        $this->assertEqualsWithDelta(1.0, $stdDev, 0.05);
    }
}
