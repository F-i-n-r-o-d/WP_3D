<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\Car;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class PhysicsV2Test extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__.'/../../../config/neuro.php';
    }

    public function test_height_at_bilinear_on_tiny_2x2_sample_grid(): void
    {
        $grid = new TrackGrid(20, 20, str_repeat('#', 400), [
            'every' => 4,
            'w' => 2,
            'h' => 2,
            'dm' => [0, 10, 20, 30],
        ]);

        // Corner (0,0).
        $this->assertEqualsWithDelta(0.0, $grid->heightAt(0.0, 0.0), 1e-9);
        // Edge midpoint (2,0).
        $this->assertEqualsWithDelta(0.5, $grid->heightAt(2.0, 0.0), 1e-9);
        // Centre point (2,2).
        $this->assertEqualsWithDelta(1.5, $grid->heightAt(2.0, 2.0), 1e-9);
    }

    public function test_slope_sign_uphill_and_downhill(): void
    {
        $grid = new TrackGrid(20, 20, str_repeat('#', 400), [
            'every' => 1,
            'w' => 3,
            'h' => 2,
            'dm' => [0, 5, 10, 0, 5, 10],
        ]);

        $uphill = $grid->slope(1.0, 0.5, 0.0, 5.0);
        $downhill = $grid->slope(1.0, 0.5, M_PI, 5.0);

        $this->assertGreaterThan(0.0, $uphill);
        $this->assertLessThan(0.0, $downhill);
        $this->assertEqualsWithDelta(-$uphill, $downhill, 1e-9);
    }

    public function test_flat_track_step_result_is_identical_to_before(): void
    {
        $grid = new TrackGrid(10, 1, str_repeat('#', 10));
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        $car->step(0.0, 1.0, $grid);
        $car->step(0.0, 1.0, $grid);
        $car->step(0.0, 1.0, $grid);

        $this->assertEqualsWithDelta(0.15, $car->speed, 1e-9);
    }

    public function test_uphill_slope_0_1_caps_speed_at_0_8_and_pulls_0_01_per_step(): void
    {
        $row = [];
        for ($i = 0; $i < 200; $i++) {
            $row[] = $i * 5;
        }
        $grid = new TrackGrid(200, 2, str_repeat('#', 400), [
            'every' => 1,
            'w' => 200,
            'h' => 2,
            'dm' => array_merge($row, $row),
        ]);

        $slope = $grid->slope(2.5, 0.5, 0.0, 5.0);
        $this->assertEqualsWithDelta(0.1, $slope, 1e-9);

        $car = new Car(2.5, 0.5, 0.0, $this->config);
        $car->step(0.0, 1.0, $grid);
        // Full throttle on flat would give 0.05; hill pull of 0.01 makes it 0.04.
        $this->assertEqualsWithDelta(0.04, $car->speed, 1e-9);

        for ($i = 0; $i < 100; $i++) {
            $car->step(0.0, 1.0, $grid);
        }

        $this->assertEqualsWithDelta(0.8, $car->speed, 1e-9);
        $this->assertTrue($car->alive);
    }

    public function test_s_cell_halves_steering(): void
    {
        $grid = new TrackGrid(5, 1, str_repeat('s', 5));
        $car = new Car(0.5, 0.5, 0.0, $this->config);

        $car->step(-1.0, 0.0, $grid);

        $this->assertEqualsWithDelta(-1.0 * $this->config['max_turn'] * 0.5, $car->angle, 1e-9);
    }

    public function test_sensors_has_8_values_with_grip_0_5_on_s_and_slope_in_clamped_on_30_percent_grade(): void
    {
        // 30% grade: slope 0.3. With cell_meters 5, need 3.0m height diff over 2 cells => 1.5m per cell.
        $dm = array_merge([0, 15, 30, 45, 60], [0, 15, 30, 45, 60]);
        $grid = new TrackGrid(5, 2, str_repeat('s', 10), [
            'every' => 1,
            'w' => 5,
            'h' => 2,
            'dm' => $dm,
        ]);
        $car = new Car(2.5, 0.5, 0.0, $this->config);

        $sensors = $car->sensors($grid);

        $this->assertCount(8, $sensors);
        $this->assertEqualsWithDelta(0.5, $sensors[6], 1e-9);
        $this->assertEqualsWithDelta(1.0, $sensors[7], 1e-9);
    }
}
