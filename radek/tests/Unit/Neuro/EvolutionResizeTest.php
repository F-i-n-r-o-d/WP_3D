<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Evolution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class EvolutionResizeTest extends TestCase
{
    /** Ten cars, the fitness rising with the car number: car 9 is the best, car 8 the second. */
    private const FITNESS = [0.0, 1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, 9.0];

    private function evolution(string $optimizer = 'genetic', int $seed = 5): Evolution
    {
        return new Evolution(new Randomizer(new Mt19937($seed)), 0.2, 0.5, 2, 3, $optimizer);
    }

    /** @return list<list<float>> */
    private function genomes(): array
    {
        $evolution = $this->evolution(seed: 1);

        return array_map(fn () => $evolution->randomGenome(8), range(1, 10));
    }

    #[DataProvider('sizes')]
    public function test_the_next_generation_has_the_asked_size(string $optimizer, int $size): void
    {
        $genomes = $this->genomes();

        $step = $this->evolution($optimizer)->nextGenerationWithLineage($genomes, self::FITNESS, $size);

        $this->assertCount($size, $step['genomes']);
        $this->assertCount($size, $step['lineage']);
        $this->assertSame($genomes[9], $step['genomes'][0]);
        $this->assertSame($genomes[8], $step['genomes'][1]);
    }

    public static function sizes(): array
    {
        return [
            'genetic, fewer cars' => ['genetic', 5],
            'genetic, more cars' => ['genetic', 20],
            'strategy, fewer cars' => ['strategy', 7],
            'random, more cars' => ['random', 13],
        ];
    }

    public function test_one_car_is_the_best_one(): void
    {
        $genomes = $this->genomes();

        $this->assertSame([$genomes[9]], $this->evolution()->nextGeneration($genomes, self::FITNESS, 1));
    }

    public function test_no_cars_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->evolution()->nextGeneration($this->genomes(), self::FITNESS, 0);
    }

    public function test_without_a_size_the_generation_stays_as_big_and_draws_the_same_cars(): void
    {
        $genomes = $this->genomes();

        $plain = $this->evolution()->nextGeneration($genomes, self::FITNESS);

        $this->assertCount(10, $plain);
        $this->assertSame($plain, $this->evolution()->nextGeneration($genomes, self::FITNESS, 10));
        // A bigger generation starts with the same cars: the size only says when to stop drawing.
        $this->assertSame($plain, array_slice($this->evolution()->nextGeneration($genomes, self::FITNESS, 20), 0, 10));
    }
}
