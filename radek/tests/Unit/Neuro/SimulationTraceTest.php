<?php

declare(strict_types=1);

namespace Tests\Unit\Neuro;

use App\Neuro\NeuralNetwork;
use App\Neuro\Simulation;
use App\Neuro\TrackGrid;
use PHPUnit\Framework\TestCase;

final class SimulationTraceTest extends TestCase
{
    private const HIDDEN = 3;

    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__ . '/../../../config/neuro.php';
    }

    public function test_trace_matches_run_and_has_one_row_per_path_point(): void
    {
        $simulation = $this->simulation();

        foreach ($this->cases() as $name => $genome) {
            $traced = $simulation->trace($genome);
            $expected = $simulation->run([$genome], true)[0];

            $this->assertArrayNotHasKey('trace', $expected, $name);
            $this->assertSame($expected['path'], $traced['path'], $name);
            $this->assertSame($expected['fitness'], $traced['fitness'], $name);
            $this->assertSame($expected['finished'], $traced['finished'], $name);
            $this->assertSame($expected['steps'], $traced['steps'], $name);

            $this->assertCount(count($traced['path']), $traced['trace'], $name);

            // Inputs, hidden values, outputs and the pedal the car pressed.
            $rowLength = $this->config['inputs'] + self::HIDDEN + $this->config['outputs'] + 1;

            foreach ($traced['trace'] as $index => $row) {
                $this->assertCount($rowLength, $row, $name . ' row ' . $index);
            }
        }
    }

    public function test_crashing_genome_stops_early_and_is_traced(): void
    {
        $result = $this->simulation()->trace($this->crashGenome());

        $this->assertFalse($result['finished']);
        $this->assertLessThan($this->config['stall_steps'], $result['steps']);
        $this->assertNotEmpty($result['trace']);
        $this->assertSame(count($result['path']), count($result['trace']));
    }

    public function test_rows_hold_the_forward_pass_of_their_inputs(): void
    {
        foreach ($this->cases() as $name => $genome) {
            $network = $this->network($genome);

            foreach ($this->simulation()->trace($genome)['trace'] as $index => $row) {
                $inputs = array_slice($row, 0, $this->config['inputs']);
                $hidden = array_slice($row, $this->config['inputs'], self::HIDDEN);
                $outputs = array_slice($row, $this->config['inputs'] + self::HIDDEN, $this->config['outputs']);
                $pass = $network->activations($inputs);

                foreach ($outputs as $i => $value) {
                    $this->assertEqualsWithDelta($pass['outputs'][$i], $value, 0.002, $name . ' output ' . $index . '/' . $i);
                }

                foreach ($hidden as $i => $value) {
                    $this->assertEqualsWithDelta($pass['hidden'][$i], $value, 0.002, $name . ' hidden ' . $index . '/' . $i);
                }
            }
        }
    }

    public function test_the_pedal_moves_at_most_pedal_rate_per_step(): void
    {
        $config = ['path_every' => 1] + $this->config;
        $simulation = new Simulation(new TrackGrid(301, 1, str_repeat('#', 300) . 'F'), 0, 0, 0.0, self::HIDDEN, $config);
        $length = NeuralNetwork::genomeLength($config['inputs'], self::HIDDEN, $config['outputs']);
        $pedalAt = $config['inputs'] + self::HIDDEN + $config['outputs'];
        mt_srand(77);
        $moved = 0.0;

        for ($car = 0; $car < 30; $car++) {
            $genome = [];

            for ($i = 0; $i < $length; $i++) {
                $genome[] = mt_rand() / mt_getrandmax() * 4 - 2;
            }

            $pedals = array_column($simulation->trace($genome)['trace'], $pedalAt);

            for ($i = 1; $i < count($pedals); $i++) {
                $this->assertLessThanOrEqual($config['pedal_rate'] + 0.002, abs($pedals[$i] - $pedals[$i - 1]), "car {$car} step {$i}");
                $this->assertLessThanOrEqual(1.0, abs($pedals[$i]));
            }

            $moved = max($moved, max(array_map('abs', $pedals)));
        }

        // The foot does move: some car presses the pedal all the way.
        $this->assertSame(1.0, $moved);
    }

    public function test_forward_returns_the_same_outputs_as_activations(): void
    {
        mt_srand(1234);
        $length = NeuralNetwork::genomeLength($this->config['inputs'], self::HIDDEN, $this->config['outputs']);
        $genome = [];

        for ($i = 0; $i < $length; $i++) {
            $genome[] = mt_rand() / mt_getrandmax() * 2 - 1;
        }

        $inputs = [];

        for ($i = 0; $i < $this->config['inputs']; $i++) {
            $inputs[] = mt_rand() / mt_getrandmax();
        }

        $network = $this->network($genome);

        $this->assertSame($network->activations($inputs)['outputs'], $network->forward($inputs));
    }

    private function simulation(): Simulation
    {
        $grid = new TrackGrid(31, 1, str_repeat('#', 30) . 'F');

        return new Simulation($grid, 0, 0, 0.0, self::HIDDEN, $this->config);
    }

    private function network(array $genome): NeuralNetwork
    {
        return new NeuralNetwork($genome, $this->config['inputs'], self::HIDDEN, $this->config['outputs']);
    }

    /** @return array<string, list<float>> */
    private function cases(): array
    {
        $length = NeuralNetwork::genomeLength($this->config['inputs'], self::HIDDEN, $this->config['outputs']);

        mt_srand(2026);
        $random = [];

        for ($i = 0; $i < $length; $i++) {
            $random[] = mt_rand() / mt_getrandmax() * 1.0 - 0.5;
        }

        $finisher = array_fill(0, $length, 0.0);
        $finisher[$length - 1] = 5.0;

        return [
            'zero' => array_fill(0, $length, 0.0),
            'flat' => array_fill(0, $length, 0.1),
            'finisher' => $finisher,
            'crash' => $this->crashGenome(),
            'random' => $random,
        ];
    }

    /** Strong throttle and steering through a saturated hidden neuron: leaves the one-row track in a few steps. */
    private function crashGenome(): array
    {
        $hiddenBiasStart = $this->config['inputs'] * self::HIDDEN;
        $outputWeightStart = $hiddenBiasStart + self::HIDDEN;

        $genome = array_fill(0, NeuralNetwork::genomeLength($this->config['inputs'], self::HIDDEN, $this->config['outputs']), 0.0);
        $genome[$hiddenBiasStart] = 2.0;
        $genome[$outputWeightStart] = 5.0;
        $genome[$outputWeightStart + self::HIDDEN] = 5.0;

        return $genome;
    }
}
