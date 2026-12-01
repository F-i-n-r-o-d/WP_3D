<?php

declare(strict_types=1);

use App\Neuro\NeuralNetwork;
use PHPUnit\Framework\TestCase;

final class NeuralNetworkTest extends TestCase
{
    public function testGenomeLength(): void { self::assertSame(56, NeuralNetwork::genomeLength(6, 6, 2)); }

    public function testRejectsWrongGenomeLength(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new NeuralNetwork([], 1, 1, 1);
    }

    public function testZeroGenomeReturnsZero(): void
    {
        self::assertSame([0.0, 0.0], (new NeuralNetwork(array_fill(0, 12, 0.0), 2, 2, 2))->forward([1.0, -2.0]));
    }

    public function testForwardMatchesHandCalculation(): void
    {
        $result = (new NeuralNetwork([0.4, -0.2, 0.1, 0.5, 0.0], 2, 1, 1))->forward([0.5, 1.0]);
        self::assertEqualsWithDelta(tanh(0.5 * tanh(0.1)), $result[0], 1e-9);
    }

    public function testOutputsStayWithinTanhRange(): void
    {
        $result = (new NeuralNetwork(array_fill(0, 12, 10.0), 2, 2, 2))->forward([10.0, 10.0]);
        // tanh never leaves [-1, 1]; with huge sums PHP rounds it to exactly 1.0.
        foreach ($result as $value) {
            self::assertGreaterThanOrEqual(-1.0, $value);
            self::assertLessThanOrEqual(1.0, $value);
        }
    }

    public function test_two_outputs_read_weights_then_biases(): void
    {
        // 1 input, 1 hidden, 2 outputs. Genome: [w_in, b_hidden, w_out1, w_out2, b_out1, b_out2]
        $network = new NeuralNetwork([1.0, 0.0, 0.5, -0.5, 0.1, 0.2], 1, 1, 2);

        $hidden = tanh(1.0);
        $outputs = $network->forward([1.0]);

        $this->assertEqualsWithDelta(tanh(0.5 * $hidden + 0.1), $outputs[0], 1e-9);
        $this->assertEqualsWithDelta(tanh(-0.5 * $hidden + 0.2), $outputs[1], 1e-9);
    }
}
