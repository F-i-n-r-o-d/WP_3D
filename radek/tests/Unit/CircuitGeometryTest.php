<?php

declare(strict_types=1);

use App\Neuro\TrackGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The real circuits of the campaign (database/data/tracks): the start must be on the road,
 * the lap must be about as long as the real one and the start must not be cheated by
 * reversing out of it.
 */
final class CircuitGeometryTest extends TestCase
{
    /** One cell of a track grid is 5 m of the real circuit. */
    private const CELL_SIZE_M = 5;

    /** @return array<string, array{array<string, mixed>}> */
    public static function circuits(): array
    {
        $circuits = json_decode(
            file_get_contents(dirname(__DIR__, 2).'/database/data/tracks/circuits.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $cases = [];
        foreach ($circuits as $key => $circuit) {
            $cases[$key] = [$circuit];
        }

        return $cases;
    }

    /** @param array<string, mixed> $circuit */
    private static function grid(array $circuit): TrackGrid
    {
        return TrackGrid::fromText(file_get_contents(
            dirname(__DIR__, 2).'/database/data/tracks/'.$circuit['file'],
        ));
    }

    /** @param array<string, mixed> $circuit */
    #[DataProvider('circuits')]
    public function test_grid_validates_and_the_start_is_on_the_road(array $circuit): void
    {
        $grid = self::grid($circuit);

        self::assertSame([], $grid->validate($circuit['start_x'], $circuit['start_y']));
        self::assertTrue($grid->isDrivable($circuit['start_x'], $circuit['start_y']));
        self::assertNotSame('.', $grid->cellAt($circuit['start_x'], $circuit['start_y']));
    }

    /** @param array<string, mixed> $circuit */
    #[DataProvider('circuits')]
    public function test_lap_is_not_shorter_than_the_real_track(array $circuit): void
    {
        $grid = self::grid($circuit);
        $distance = $grid->distanceToFinish($circuit['start_x'], $circuit['start_y']);

        self::assertNotNull($distance);

        // The 8 cells cover the start and finish line, which sit next to each other.
        $minimum = 0.9 * ($circuit['length_m'] / self::CELL_SIZE_M - 8);

        self::assertGreaterThanOrEqual($minimum, $distance, sprintf(
            '%s: the shortest drive is %d cells, the real lap needs about %.0f.',
            $circuit['name'],
            $distance,
            $circuit['length_m'] / self::CELL_SIZE_M,
        ));
    }

    /** @param array<string, mixed> $circuit */
    #[DataProvider('circuits')]
    public function test_reversing_out_of_the_start_is_not_a_shortcut(array $circuit): void
    {
        $grid = self::grid($circuit);
        $start = $grid->distanceToFinish($circuit['start_x'], $circuit['start_y']);

        self::assertNotNull($start);

        // One and two cells behind the car: the direction opposite to start_angle.
        for ($cells = 1; $cells <= 2; $cells++) {
            $x = (int) round($circuit['start_x'] - $cells * cos($circuit['start_angle']));
            $y = (int) round($circuit['start_y'] - $cells * sin($circuit['start_angle']));

            if (! $grid->isDrivable($x, $y)) {
                continue; // a wall behind the start, reversing ends off the track
            }

            $behind = $grid->distanceToFinish($x, $y);

            if ($behind === null) {
                continue; // drivable but cut off from the finish
            }

            self::assertGreaterThanOrEqual($start, $behind, sprintf(
                '%s: reversing %d cell(s) reaches the finish in %d steps, the start in %d.',
                $circuit['name'],
                $cells,
                $behind,
                $start,
            ));
        }
    }
}
