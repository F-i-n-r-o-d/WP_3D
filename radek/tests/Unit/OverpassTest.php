<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Neuro\Car;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class OverpassTest extends TestCase
{
    private const CROSSING = "..D..\n..D..\nUUXUF\n..D..\n..D..";

    public function test_only_the_upper_road_leads_to_the_finish(): void
    {
        $grid = TrackGrid::fromText(self::CROSSING);
        self::assertSame(2, $grid->distanceToFinish(2, 2, 'U'));
        self::assertNull($grid->distanceToFinish(2, 2, 'D'));
        self::assertNull($grid->distanceToFinish(2, 1));
        self::assertNull($grid->distanceToFinish(3, 2, 'D'));
    }

    public function test_a_car_cannot_see_or_turn_onto_the_road_below(): void
    {
        $grid = TrackGrid::fromText(self::CROSSING);
        $config = require __DIR__.'/../../config/neuro.php';
        $config['sensor_angles_deg'] = [0, 90];
        $config['sensor_range'] = 20;
        $config['max_turn'] = M_PI_2;
        $car = new Car(1.5, 2.5, 0, $config);
        $car->speed = 1;
        $car->step(0, 0, $grid);
        self::assertTrue($car->alive);
        self::assertSame('U', $car->level);
        self::assertSame([3 / 20, 1 / 20, 1.0, 1.0, 0.0], $car->sensors($grid)); // two rays, speed, grip, slope
        $car->step(1, 0, $grid);
        self::assertFalse($car->alive);
    }

    public function test_sensors_leave_the_upper_level_as_soon_as_the_ramp_ends(): void
    {
        $grid = TrackGrid::fromText('U#DF');
        $config = require __DIR__.'/../../config/neuro.php';
        $config['sensor_angles_deg'] = [0];
        $config['sensor_range'] = 4;
        $car = new Car(0.5, 0.5, 0, $config);
        $car->speed = 1;
        $car->step(0, 0, $grid);
        self::assertSame(0.75, $car->sensors($grid)[0]);
    }
}
