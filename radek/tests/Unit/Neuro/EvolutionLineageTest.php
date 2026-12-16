<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Evolution;
use PHPUnit\Framework\TestCase;

final class EvolutionLineageTest extends TestCase
{
    private const GENOME_COUNT = 10;

    private const GENOME_LENGTH = 12;

    private const EXPECTED_MD5 = 'ded0247d49ec4aa6610a482192c9a8f7';

    /**
     * @return list<list<float>>
     */
    private function makeGenomes(): array
    {
        $evolution = new Evolution(
            new \Random\Randomizer(new \Random\Engine\Mt19937(42)),
            0.1,
            0.5,
            2,
            3,
        );

        $genomes = [];
        for ($i = 0; $i < self::GENOME_COUNT; $i++) {
            $genomes[] = $evolution->randomGenome(self::GENOME_LENGTH);
        }

        return $genomes;
    }

    /**
     * @return list<float>
     */
    private function makeFitness(): array
    {
        $fitness = [];
        for ($i = 0; $i < self::GENOME_COUNT; $i++) {
            $fitness[$i] = (float) (($i * 37) % 11);
        }

        return $fitness;
    }

    private function makeBreedingEvolution(): Evolution
    {
        return new Evolution(
            new \Random\Randomizer(new \Random\Engine\Mt19937(7)),
            0.2,
            0.5,
            2,
            3,
        );
    }

    public function test_next_generation_matches_golden_output(): void
    {
        $genomes = $this->makeGenomes();
        $fitness = $this->makeFitness();

        $next = $this->makeBreedingEvolution()->nextGeneration($genomes, $fitness);
        $withLineage = $this->makeBreedingEvolution()->nextGenerationWithLineage($genomes, $fitness);

        $this->assertSame(self::EXPECTED_MD5, md5(json_encode($next)));
        $this->assertSame(self::EXPECTED_MD5, md5(json_encode($withLineage['genomes'])));
        $this->assertSame($next, $withLineage['genomes']);
    }

    public function test_lineage_has_one_entry_per_child_and_starts_with_elites(): void
    {
        $genomes = $this->makeGenomes();
        $fitness = $this->makeFitness();

        $result = $this->makeBreedingEvolution()->nextGenerationWithLineage($genomes, $fitness);
        $lineage = $result['lineage'];

        $this->assertCount(self::GENOME_COUNT, $lineage);
        $this->assertCount(self::GENOME_COUNT, $result['genomes']);

        // Fitness is 10.0 at index 8 and 9.0 at index 5, the two highest of the population.
        $this->assertSame(['kind' => 'elite', 'from' => 8], $lineage[0]);
        $this->assertSame(['kind' => 'elite', 'from' => 5], $lineage[1]);
        $this->assertSame($genomes[8], $result['genomes'][0]);
        $this->assertSame($genomes[5], $result['genomes'][1]);
    }

    public function test_every_child_can_be_rebuilt_from_its_lineage(): void
    {
        $genomes = $this->makeGenomes();
        $fitness = $this->makeFitness();

        $result = $this->makeBreedingEvolution()->nextGenerationWithLineage($genomes, $fitness);

        foreach ($result['lineage'] as $index => $entry) {
            if ($entry['kind'] !== 'child') {
                continue;
            }

            [$parentA, $parentB] = $entry['parents'];
            $rebuilt = [];
            foreach (str_split($entry['genes']) as $gene => $source) {
                $rebuilt[$gene] = $source === 'A' ? $genomes[$parentA][$gene] : $genomes[$parentB][$gene];
            }

            foreach ($entry['mutations'] as $mutation) {
                $rebuilt[$mutation['gene']] += $mutation['delta'];
            }

            $this->assertSame($result['genomes'][$index], $rebuilt);
        }
    }

    public function test_tournaments_and_gene_strings_are_consistent(): void
    {
        $genomes = $this->makeGenomes();
        $fitness = $this->makeFitness();

        $result = $this->makeBreedingEvolution()->nextGenerationWithLineage($genomes, $fitness);

        foreach ($result['lineage'] as $entry) {
            if ($entry['kind'] !== 'child') {
                continue;
            }

            $this->assertSame(self::GENOME_LENGTH, strlen($entry['genes']));

            foreach ($entry['tournaments'] as $position => $tournament) {
                $this->assertCount(3, $tournament);

                $bestFitness = max(array_map(static fn (int $i): float => $fitness[$i], $tournament));
                $expectedWinner = null;
                foreach ($tournament as $candidate) {
                    if ($fitness[$candidate] === $bestFitness) {
                        $expectedWinner = $candidate;
                        break;
                    }
                }

                $this->assertSame($expectedWinner, $entry['parents'][$position]);
            }
        }
    }
}
