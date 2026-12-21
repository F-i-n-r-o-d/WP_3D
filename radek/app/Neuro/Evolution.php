<?php

declare(strict_types=1);

namespace App\Neuro;

use Random\IntervalBoundary;
use Random\Randomizer;

final class Evolution
{
    public const INIT_RANGE = 2.0;

    /**
     * How the next generation is made: bred from two parents, mutated from one, drawn anew,
     * or sampled around a policy that a gradient step moved.
     */
    public const OPTIMIZERS = ['genetic', 'strategy', 'random', 'policy_gradient'];

    /** How a bred child takes genes from its two parents. */
    public const CROSSOVERS = ['uniform', 'one_point'];

    public function __construct(
        private Randomizer $random,
        private float $mutationRate,
        private float $mutationStrength,
        private int $eliteCount = 2,
        private int $tournamentSize = 3,
        private string $optimizer = 'genetic',
        private string $crossover = 'uniform',
    ) {}

    /**
     * Random weights in -INIT_RANGE..INIT_RANGE. Steering needs gains of about 4 between the side
     * rays: with -1..1 a first generation rarely gets there, with -2..2 it does (docs/progress.md, 2026-12-19).
     *
     * @return list<float>
     */
    public function randomGenome(int $length): array
    {
        $genome = [];
        for ($i = 0; $i < $length; $i++) {
            $genome[] = $this->random->getFloat(-self::INIT_RANGE, self::INIT_RANGE);
        }

        return $genome;
    }

    /**
     * @param  list<list<float>>  $genomes
     * @param  list<float>  $fitness
     * @return list<list<float>>
     */
    public function nextGeneration(array $genomes, array $fitness, ?int $size = null): array
    {
        return $this->nextGenerationWithLineage($genomes, $fitness, $size)['genomes'];
    }

    /**
     * Builds the next generation and records how each child was produced.
     *
     * @param  list<list<float>>  $genomes
     * @param  list<float>  $fitness
     * @param  int|null  $size  how many cars the next generation has; as many as this one when null
     * @return array{genomes: list<list<float>>, lineage: list<array>}
     */
    public function nextGenerationWithLineage(array $genomes, array $fitness, ?int $size = null): array
    {
        $count = count($genomes);
        if ($count !== count($fitness)) {
            throw new \InvalidArgumentException('Genomes and fitness arrays must have the same length.');
        }
        if ($count < $this->eliteCount) {
            throw new \InvalidArgumentException('Population size must be at least eliteCount.');
        }
        $size ??= $count;
        if ($size < 1) {
            throw new \InvalidArgumentException('The next generation needs at least one car.');
        }

        $indices = range(0, $count - 1);
        usort($indices, static function (int $a, int $b) use ($fitness): int {
            $cmp = $fitness[$b] <=> $fitness[$a];

            return $cmp !== 0 ? $cmp : ($a <=> $b);
        });

        if ($this->optimizer === 'policy_gradient') {
            return $this->policyStep($genomes, $indices, $size);
        }

        $next = [];
        $lineage = [];
        for ($i = 0; $i < min($this->eliteCount, $size); $i++) {
            $next[] = $genomes[$indices[$i]];
            $lineage[] = ['kind' => 'elite', 'from' => $indices[$i]];
        }

        while (count($next) < $size) {
            [$child, $entry] = match ($this->optimizer) {
                'strategy' => $this->mutant($genomes, $indices),
                'random' => [$this->randomGenome(count($genomes[0])), ['kind' => 'random']],
                default => $this->child($genomes, $fitness),
            };
            $next[] = $child;
            $lineage[] = $entry;
        }

        return ['genomes' => $next, 'lineage' => $lineage];
    }

    /**
     * Genetic algorithm: two tournaments pick two parents, the child takes genes from both and is mutated.
     *
     * @param  list<list<float>>  $genomes
     * @param  list<float>  $fitness
     * @return array{0: list<float>, 1: array}
     */
    private function child(array $genomes, array $fitness): array
    {
        [$parentA, $tournamentA] = $this->tournament($genomes, $fitness);
        [$parentB, $tournamentB] = $this->tournament($genomes, $fitness);
        [$child, $genes] = $this->crossoverTraced($genomes[$parentA], $genomes[$parentB]);
        [$child, $mutations] = $this->mutateTraced($child);

        return [$child, [
            'kind' => 'child',
            'parents' => [$parentA, $parentB],
            'tournaments' => [$tournamentA, $tournamentB],
            'genes' => $genes,
            'mutations' => $mutations,
        ]];
    }

    /**
     * Evolution strategy: no breeding. One car from the best quarter is copied and mutated.
     *
     * @param  list<list<float>>  $genomes
     * @param  list<int>  $ranked  car numbers, the best first
     * @return array{0: list<float>, 1: array}
     */
    private function mutant(array $genomes, array $ranked): array
    {
        $parents = max(1, intdiv(count($genomes), 4));
        $from = $ranked[$this->random->getInt(0, $parents - 1)];
        [$child, $mutations] = $this->mutateTraced($genomes[$from]);

        return [$child, ['kind' => 'mutant', 'from' => $from, 'mutations' => $mutations]];
    }

    /**
     * Policy gradient in parameter space (natural evolution strategies, PGPE). The policy is one
     * set of weights, the middle of the population; the cars are noisy samples of it. Each car's
     * rank says how good its noise was, so the policy moves towards the noise of the better half.
     * The next generation is the moved policy plus mirrored samples around it (+noise, -noise).
     *
     * @param  list<list<float>>  $genomes
     * @param  list<int>  $ranked  car numbers, the best first
     * @return array{genomes: list<list<float>>, lineage: list<array>}
     */
    private function policyStep(array $genomes, array $ranked, int $size): array
    {
        $count = count($genomes);
        $length = count($genomes[0]);

        $policy = array_fill(0, $length, 0.0);
        foreach ($genomes as $genome) {
            foreach ($genome as $gene => $weight) {
                $policy[$gene] += $weight / $count;
            }
        }

        // Rank utilities: the better half pulls, the best car the hardest; they add up to zero,
        // so a generation where no car is better than another moves nothing.
        $raw = [];
        for ($place = 1; $place <= $count; $place++) {
            $raw[] = max(0.0, log($count / 2 + 1) - log($place));
        }
        $total = array_sum($raw);

        $moved = $policy;
        foreach ($ranked as $place => $car) {
            $utility = $raw[$place] / $total - 1 / $count;
            foreach ($genomes[$car] as $gene => $weight) {
                $moved[$gene] += $utility * ($weight - $policy[$gene]);
            }
        }

        $next = [$moved];
        $lineage = [['kind' => 'policy', 'from' => 0]];

        while (count($next) < $size) {
            $noise = [];
            for ($gene = 0; $gene < $length; $gene++) {
                $noise[] = $this->gaussian() * $this->mutationStrength;
            }

            foreach ([1, -1] as $sign) {
                if (count($next) < $size) {
                    $next[] = array_map(static fn (float $weight, float $delta): float => $weight + $sign * $delta, $moved, $noise);
                    $lineage[] = ['kind' => 'sample', 'from' => 0];
                }
            }
        }

        return ['genomes' => $next, 'lineage' => $lineage];
    }

    /**
     * Runs one tournament and returns the winner index plus the candidates drawn, in draw order.
     *
     * @param  list<list<float>>  $genomes
     * @param  list<float>  $fitness
     * @return array{0: int, 1: list<int>}
     */
    private function tournament(array $genomes, array $fitness): array
    {
        $maxIndex = count($genomes) - 1;
        $bestIndex = $this->random->getInt(0, $maxIndex);
        $bestFitness = $fitness[$bestIndex];
        $candidates = [$bestIndex];

        for ($i = 1; $i < $this->tournamentSize; $i++) {
            $candidate = $this->random->getInt(0, $maxIndex);
            $candidates[] = $candidate;
            if ($fitness[$candidate] > $bestFitness) {
                $bestIndex = $candidate;
                $bestFitness = $fitness[$candidate];
            }
        }

        return [$bestIndex, $candidates];
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return list<float>
     */
    public function crossover(array $a, array $b): array
    {
        return $this->crossoverTraced($a, $b)[0];
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return array{0: list<float>, 1: string}
     */
    private function crossoverTraced(array $a, array $b): array
    {
        $length = count($a);

        // One point: everything before a random cut comes from parent A, the rest from parent B.
        if ($this->crossover === 'one_point') {
            $cut = $this->random->getInt(1, $length - 1);

            return [
                [...array_slice($a, 0, $cut), ...array_slice($b, $cut)],
                str_repeat('A', $cut).str_repeat('B', $length - $cut),
            ];
        }

        // Uniform: every gene is a coin toss between the parents.
        $child = [];
        $genes = '';
        for ($i = 0; $i < $length; $i++) {
            if ($this->random->getFloat(0.0, 1.0) < 0.5) {
                $child[] = $a[$i];
                $genes .= 'A';
            } else {
                $child[] = $b[$i];
                $genes .= 'B';
            }
        }

        return [$child, $genes];
    }

    /**
     * @param  list<float>  $genome
     * @return list<float>
     */
    public function mutate(array $genome): array
    {
        return $this->mutateTraced($genome)[0];
    }

    /**
     * @param  list<float>  $genome
     * @return array{0: list<float>, 1: list<array{gene: int, delta: float}>}
     */
    private function mutateTraced(array $genome): array
    {
        $mutated = [];
        $mutations = [];
        foreach ($genome as $gene => $weight) {
            if ($this->random->getFloat(0.0, 1.0) < $this->mutationRate) {
                $delta = $this->gaussian() * $this->mutationStrength;
                $weight += $delta;
                $mutations[] = ['gene' => $gene, 'delta' => $delta];
            }
            $mutated[] = $weight;
        }

        return [$mutated, $mutations];
    }

    public function gaussian(): float
    {
        // Box-Muller transform: converts two uniform (0,1) samples into a standard normal N(0,1) sample.
        $u1 = $this->random->getFloat(0.0, 1.0, IntervalBoundary::OpenOpen);
        $u2 = $this->random->getFloat(0.0, 1.0);

        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }
}
