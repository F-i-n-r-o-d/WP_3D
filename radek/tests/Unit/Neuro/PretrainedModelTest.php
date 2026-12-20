<?php

namespace Tests\Unit\Neuro;

use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every saved starter model must still reach the finish of its own track in the saved number of steps.
 * This catches physics changes that silently break a pretrained car, and saved weights that were rounded.
 */
class PretrainedModelTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    /** @return array<int, array{string, array<string, mixed>}> */
    public static function starters(): array
    {
        $circuits = json_decode(
            file_get_contents(self::ROOT.'/database/data/tracks/circuits.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $cases = [];
        foreach ($circuits as $key => $circuit) {
            if (isset($circuit['starter'])) {
                $cases[] = [$key, $circuit];
            }
        }

        return $cases;
    }

    #[DataProvider('starters')]
    public function test_pretrained_car_finishes_its_track(string $key, array $circuit): void
    {
        $model = json_decode(file_get_contents(self::ROOT.'/database/data/'.$circuit['starter']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($key, $model['track']);
        $grid = self::grid($circuit);

        $config = require self::ROOT.'/config/neuro.php';
        $config['max_steps'] = $circuit['max_steps'];

        $simulation = new Simulation($grid, $circuit['start_x'], $circuit['start_y'], $circuit['start_angle'], $model['hidden'], $config);
        [$result] = $simulation->run([$model['genome']]);

        $this->assertTrue($result['finished']);
        $this->assertSame($model['steps'], $result['steps']);
    }

    /** A circuit grid: the .txt cells plus the terrain heights when the circuit has them. */
    private static function grid(array $circuit): TrackGrid
    {
        $grid = TrackGrid::fromText(file_get_contents(self::ROOT.'/database/data/tracks/'.$circuit['file']));

        if (isset($circuit['heights'])) {
            $heights = json_decode(file_get_contents(self::ROOT.'/database/data/tracks/'.$circuit['heights']), true, flags: JSON_THROW_ON_ERROR);
            $grid = new TrackGrid($grid->width(), $grid->height(), $grid->cells(), $heights);
        }

        return $grid;
    }
}
