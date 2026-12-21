<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class SimulationTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__ . '/../../../config/neuro.php';
    }

    public function test_network_that_wants_no_speed_stalls_without_moving(): void
    {
        $grid = new TrackGrid(10, 1, str_repeat('#', 9) . 'F');
        $hidden = 1;
        $genomeLength = NeuralNetwork::genomeLength(
            $this->config['inputs'],
            $hidden,
            $this->config['outputs'],
        );
        $genome = array_fill(0, $genomeLength, 0.0);
        $genome[$genomeLength - 1] = -5.0; // speed wish bias: stand still

        $simulation = new Simulation($grid, 0, 0, 0.0, $hidden, $this->config);
        $results = $simulation->run([$genome]);

        $this->assertCount(1, $results);
        $this->assertSame(0.0, $results[0]['fitness']);
        $this->assertFalse($results[0]['finished']);
        $this->assertSame($this->config['stall_steps'], $results[0]['steps']);
    }

    public function test_second_output_is_the_wanted_speed_not_the_pedal(): void
    {
        // 0 asks for half the top speed: the pedal eases in and out as the car nears 0.5 cells
        // per step, so it creeps up to that speed instead of flooring it, and the 29.5 cells
        // from the middle of the start cell take 72 steps.
        $grid = new TrackGrid(31, 1, str_repeat('#', 30) . 'F');
        $length = NeuralNetwork::genomeLength($this->config['inputs'], 1, $this->config['outputs']);
        $halfSpeed = (new Simulation($grid, 0, 0, 0.0, 1, $this->config))->run([array_fill(0, $length, 0.0)])[0];

        $this->assertTrue($halfSpeed['finished']);
        $this->assertSame(72, $halfSpeed['steps']);
    }

    public function test_same_genomes_produce_identical_results(): void
    {
        $grid = new TrackGrid(10, 1, str_repeat('#', 9) . 'F');
        $hidden = 1;
        $genomeLength = NeuralNetwork::genomeLength(
            $this->config['inputs'],
            $hidden,
            $this->config['outputs'],
        );
        $genome = array_fill(0, $genomeLength, 0.1);

        $simulation = new Simulation($grid, 0, 0, 0.0, $hidden, $this->config);
        $first = $simulation->run([$genome]);
        $second = $simulation->run([$genome]);

        $this->assertSame($first, $second);
    }

    public function test_straight_corridor_finishes_with_high_throttle_bias(): void
    {
        $grid = new TrackGrid(31, 1, str_repeat('#', 30) . 'F');
        $hidden = 1;
        $genomeLength = NeuralNetwork::genomeLength(
            $this->config['inputs'],
            $hidden,
            $this->config['outputs'],
        );
        $genome = array_fill(0, $genomeLength, 0.0);
        $genome[$genomeLength - 1] = 5.0;

        $simulation = new Simulation($grid, 0, 0, 0.0, $hidden, $this->config);
        $results = $simulation->run([$genome]);

        $this->assertTrue($results[0]['finished']);
        $this->assertGreaterThan($this->config['finish_bonus'], $results[0]['fitness']);
    }

    public function test_record_paths_flag_controls_path_output(): void
    {
        $grid = new TrackGrid(31, 1, str_repeat('#', 30) . 'F');
        $hidden = 1;
        $genomeLength = NeuralNetwork::genomeLength(
            $this->config['inputs'],
            $hidden,
            $this->config['outputs'],
        );
        $genome = array_fill(0, $genomeLength, 0.0);
        $genome[$genomeLength - 1] = 5.0;

        $simulation = new Simulation($grid, 0, 0, 0.0, $hidden, $this->config);
        $withoutPaths = $simulation->run([$genome], false);
        $withPaths = $simulation->run([$genome], true);

        $this->assertSame([], $withoutPaths[0]['path']);
        $this->assertNotEmpty($withPaths[0]['path']);
    }
}
