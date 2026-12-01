<?php

declare(strict_types=1);

namespace App\Neuro;

final class Evolution
{
    public function __construct(
        private \Random\Randomizer $random,
        private float $mutationRate,
        private float $mutationStrength,
        private int $eliteCount = 2,
        private int $tournamentSize = 3,
    ) {
    }

    /**
     * @return list<float>
     */
    public function randomGenome(int $length): array
    {
        $genome = [];
        for ($i = 0; $i < $length; $i++) {
            $genome[] = $this->random->getFloat(-1.0, 1.0);
        }

        return $genome;
    }

    /**
     * @param list<list<float>> $genomes
     * @param list<float> $fitness
     * @return list<list<float>>
     */
    public function nextGeneration(array $genomes, array $fitness): array
    {
        $count = count($genomes);
        if ($count !== count($fitness)) {
            throw new \InvalidArgumentException('Genomes and fitness arrays must have the same length.');
        }
        if ($count < $this->eliteCount) {
            throw new \InvalidArgumentException('Population size must be at least eliteCount.');
        }

        $indices = range(0, $count - 1);
        usort($indices, static function (int $a, int $b) use ($fitness): int {
            $cmp = $fitness[$b] <=> $fitness[$a];

            return $cmp !== 0 ? $cmp : ($a <=> $b);
        });

        $next = [];
        for ($i = 0; $i < $this->eliteCount; $i++) {
            $next[] = $genomes[$indices[$i]];
        }

        while (count($next) < $count) {
            $parentA = $this->tournament($genomes, $fitness);
            $parentB = $this->tournament($genomes, $fitness);
            $next[] = $this->mutate($this->crossover($parentA, $parentB));
        }

        return $next;
    }

    /**
     * @param list<list<float>> $genomes
     * @param list<float> $fitness
     * @return list<float>
     */
    private function tournament(array $genomes, array $fitness): array
    {
        $maxIndex = count($genomes) - 1;
        $bestIndex = $this->random->getInt(0, $maxIndex);
        $bestFitness = $fitness[$bestIndex];

        for ($i = 1; $i < $this->tournamentSize; $i++) {
            $candidate = $this->random->getInt(0, $maxIndex);
            if ($fitness[$candidate] > $bestFitness) {
                $bestIndex = $candidate;
                $bestFitness = $fitness[$candidate];
            }
        }

        return $genomes[$bestIndex];
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     * @return list<float>
     */
    public function crossover(array $a, array $b): array
    {
        $child = [];
        $length = count($a);
        for ($i = 0; $i < $length; $i++) {
            $child[] = $this->random->getFloat(0.0, 1.0) < 0.5 ? $a[$i] : $b[$i];
        }

        return $child;
    }

    /**
     * @param list<float> $genome
     * @return list<float>
     */
    public function mutate(array $genome): array
    {
        $mutated = [];
        foreach ($genome as $weight) {
            if ($this->random->getFloat(0.0, 1.0) < $this->mutationRate) {
                $weight += $this->gaussian() * $this->mutationStrength;
            }
            $mutated[] = $weight;
        }

        return $mutated;
    }

    public function gaussian(): float
    {
        // Box-Muller transform: converts two uniform (0,1) samples into a standard normal N(0,1) sample.
        $u1 = $this->random->getFloat(0.0, 1.0, \Random\IntervalBoundary::OpenOpen);
        $u2 = $this->random->getFloat(0.0, 1.0);

        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }
}
