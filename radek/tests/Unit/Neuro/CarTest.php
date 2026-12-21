<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Car;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class CarTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__ . '/../../../config/neuro.php';
    }

    public function test_full_throttle_moves_right_and_increases_speed(): void
    {
        $grid = new TrackGrid(10, 1, str_repeat('#', 10));
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        $car->step(0.0, 1.0, $grid);

        $this->assertEqualsWithDelta($this->config['acceleration'], $car->speed, 1e-9);
        $this->assertGreaterThan(0.5, $car->x);
        $this->assertEqualsWithDelta(0.5, $car->y, 1e-9);
        $this->assertSame(1, $car->steps);
    }

    public function test_driving_onto_grass_kills_car(): void
    {
        $grid = new TrackGrid(3, 1, '#..');
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        for ($i = 0; $i < 10; $i++) {
            $car->step(0.0, 1.0, $grid);
        }

        $this->assertFalse($car->alive);
    }

    public function test_mud_caps_speed_at_half_max(): void
    {
        $grid = new TrackGrid(50, 1, str_repeat('m', 50));
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        for ($i = 0; $i < 40; $i++) {
            $car->step(0.0, 1.0, $grid);
        }

        $this->assertEqualsWithDelta($this->config['max_speed'] * 0.5, $car->speed, 1e-9);
    }

    public function test_ice_reduces_steering_by_grip(): void
    {
        $grid = new TrackGrid(5, 1, str_repeat('i', 5));
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        $car->step(-1.0, 0.0, $grid);

        $expectedAngle = -1.0 * $this->config['max_turn'] * 0.4;
        $this->assertEqualsWithDelta($expectedAngle, $car->angle, 1e-9);
    }

    public function test_sensors_return_eight_values_and_forward_detects_wall(): void
    {
        // Corridor: 4 road cells '#' (x = 0..3) followed by grass '.' (x = 4).
        // Car at (0.5, 0.5) facing +x (angle 0):
        //   d = 1 -> (1.5, 0.5) '#' drivable
        //   d = 2 -> (2.5, 0.5) '#' drivable
        //   d = 3 -> (3.5, 0.5) '#' drivable
        //   d = 4 -> (4.5, 0.5) '.' not drivable -> stops at d = 4.
        // Normalized forward reading (index 2) = 4 / sensor_range (20) = 0.2.
        $grid = new TrackGrid(5, 1, '####.');
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        $sensors = $car->sensors($grid);

        $this->assertCount(8, $sensors);
        $this->assertEqualsWithDelta(4 / $this->config['sensor_range'], $sensors[2], 1e-9);
        $this->assertEqualsWithDelta(0.0, $sensors[5], 1e-9);
        // Grip (7th value) is 1.0 on plain asphalt '#', slope (8th) is 0.0 without heights.
        $this->assertEqualsWithDelta($this->config['surfaces']['#']['grip'], $sensors[6], 1e-9);
        $this->assertEqualsWithDelta(1.0, $sensors[6], 1e-9);
        $this->assertEqualsWithDelta(0.0, $sensors[7], 1e-9);
    }
}
