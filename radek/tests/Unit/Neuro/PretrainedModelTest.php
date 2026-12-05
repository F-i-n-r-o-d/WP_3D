<?php

namespace Tests\Unit\Neuro;

use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

/**
 * Every saved starter model must still reach the finish of its own track in the saved number of steps.
 * This catches physics changes that silently break a pretrained car, and saved weights that were rounded.
 */
class PretrainedModelTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('presets')]
    public function test_pretrained_car_finishes_its_track(string $key): void
    {
        $root = __DIR__.'/../../..';
        $config = require $root.'/config/neuro.php';
        $preset = (require $root.'/database/data/tracks/presets.php')[$key];
        $model = json_decode(file_get_contents($root.'/database/data/'.$preset['starter']), true);
        $this->assertSame($key, $model['track']);
        $grid = TrackGrid::fromText(file_get_contents($root.'/database/data/tracks/'.$preset['file']));

        $simulation = new Simulation($grid, $preset['start_x'], $preset['start_y'], $preset['start_angle'], $model['hidden'], $config);
        [$result] = $simulation->run([$model['genome']]);

        $this->assertTrue($result['finished']);
        $this->assertSame($model['steps'], $result['steps']);
    }

    public static function presets(): array
    {
        return [['easy'], ['medium'], ['hard'], ['monza']];
    }
}
