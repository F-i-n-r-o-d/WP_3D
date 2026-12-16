<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Evolution;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class EvolutionPolicyGradientTest extends TestCase
{
    private function policy(int $seed = 7, float $strength = 0.1): Evolution
    {
        return new Evolution(new Randomizer(new Mt19937($seed)), 0.2, $strength, 2, 3, 'policy_gradient');
    }

    /** @return list<list<float>> */
    private function randomGenomes(int $count, int $length, int $seed = 3): array
    {
        $evolution = $this->policy($seed);

        return array_map(fn () => $evolution->randomGenome($length), range(1, $count));
    }

    public function test_it_is_an_optimizer_a_run_can_choose(): void
    {
        $this->assertContains('policy_gradient', Evolution::OPTIMIZERS);
    }

    public function test_the_policy_moves_towards_the_better_car(): void
    {
        // Policy = 1 (the middle of 0 and 2). The car at 2 is better, utilities are +0.5 and -0.5,
        // so the step is 0.5 * (2 - 1) - 0.5 * (0 - 1) = +1.
        $next = $this->policy()->nextGeneration([[0.0], [2.0]], [0.0, 1.0], 1);

        $this->assertCount(1, $next);
        $this->assertEqualsWithDelta(2.0, $next[0][0], 1e-9);
    }

    public function test_equal_cars_move_nothing(): void
    {
        $genomes = [[0.25, -0.5], [0.25, -0.5], [0.25, -0.5], [0.25, -0.5]];

        $next = $this->policy()->nextGeneration($genomes, [5.0, 5.0, 5.0, 5.0], 1);

        $this->assertEqualsWithDelta([0.25, -0.5], $next[0], 1e-9);
    }

    public function test_the_samples_are_mirrored_around_the_policy(): void
    {
        $genomes = $this->randomGenomes(4, 6);

        $step = $this->policy()->nextGenerationWithLineage($genomes, [1.0, 4.0, 2.0, 3.0], 6);

        $this->assertCount(6, $step['genomes']);
        $this->assertSame(['kind' => 'policy', 'from' => 0], $step['lineage'][0]);
        $this->assertSame(array_fill(0, 5, ['kind' => 'sample', 'from' => 0]), array_slice($step['lineage'], 1));

        [$policy, $plus, $minus] = $step['genomes'];
        foreach ($policy as $gene => $weight) {
            $this->assertEqualsWithDelta(2 * $weight, $plus[$gene] + $minus[$gene], 1e-9);
            $this->assertNotSame($weight, $plus[$gene]);
        }
    }

    public function test_an_even_size_drops_the_last_mirror(): void
    {
        $genomes = $this->randomGenomes(4, 6);

        $next = $this->policy()->nextGeneration($genomes, [1.0, 4.0, 2.0, 3.0], 4);

        $this->assertCount(4, $next);
    }

    public function test_the_same_seed_gives_the_same_generation(): void
    {
        $genomes = $this->randomGenomes(8, 6);
        $fitness = [1.0, 4.0, 2.0, 3.0, 8.0, 7.0, 6.0, 5.0];

        $this->assertSame(
            $this->policy(11)->nextGeneration($genomes, $fitness),
            $this->policy(11)->nextGeneration($genomes, $fitness),
        );
        $this->assertNotSame(
            $this->policy(11)->nextGeneration($genomes, $fitness),
            $this->policy(12)->nextGeneration($genomes, $fitness),
        );
    }

    public function test_it_learns_a_target(): void
    {
        $target = [0.5, -0.3, 0.8, 0.1, -0.6];
        $miss = static fn (array $genome): float => array_sum(array_map(
            static fn (float $weight, float $goal): float => ($weight - $goal) ** 2,
            $genome,
            $target,
        ));

        $genomes = $this->randomGenomes(20, 5, 100);
        $centre = array_map(static fn (int $gene): float => array_sum(array_column($genomes, $gene)) / 20, range(0, 4));
        $before = $miss($centre);

        for ($step = 1; $step <= 40; $step++) {
            $fitness = array_map(static fn (array $genome): float => -$miss($genome), $genomes);
            $genomes = $this->policy(100 + $step)->nextGeneration($genomes, $fitness);
        }

        $this->assertLessThan(0.1 * $before, $miss($genomes[0]));
    }
}
