<?php

namespace Tests\Unit\Neuro;

use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

/**
 * The saved starter model must still reach the finish of its track.
 * This catches physics changes that silently break the pretrained car,
 * and checks that rounding the weights to 4 decimals did not change the drive.
 */
class PretrainedModelTest extends TestCase
{
    public function test_pretrained_car_finishes_its_track(): void
    {
        $root = __DIR__.'/../../..';
        $config = require $root.'/config/neuro.php';
        $model = json_decode(file_get_contents($root.'/database/data/pretrained.json'), true);
        $preset = (require $root.'/database/data/tracks/presets.php')[$model['track']];
        $grid = TrackGrid::fromText(file_get_contents($root.'/database/data/tracks/'.$preset['file']));

        $simulation = new Simulation($grid, $preset['start_x'], $preset['start_y'], $preset['start_angle'], $model['hidden'], $config);
        [$result] = $simulation->run([$model['genome']]);

        $this->assertTrue($result['finished']);
        $this->assertSame($model['steps'], $result['steps']);
    }
}
