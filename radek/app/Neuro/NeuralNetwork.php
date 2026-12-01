<?php

declare(strict_types=1);

namespace App\Neuro;

/**
 * Fully connected network with one hidden layer: inputs -> hidden (tanh) -> outputs (tanh).
 *
 * The genome is one flat list of numbers, in this order:
 *   1. weights input -> hidden, neuron by neuron (hidden × inputs numbers)
 *   2. hidden biases (hidden numbers)
 *   3. weights hidden -> output, neuron by neuron (outputs × hidden numbers)
 *   4. output biases (outputs numbers)
 */
final class NeuralNetwork
{
    public function __construct(
        private array $genome,
        private int $inputs,
        private int $hidden,
        private int $outputs,
    ) {
        if (count($genome) !== self::genomeLength($inputs, $hidden, $outputs)) {
            throw new \InvalidArgumentException('Genome length does not match network dimensions.');
        }
    }

    public static function genomeLength(int $inputs, int $hidden, int $outputs): int
    {
        return $inputs * $hidden + $hidden + $hidden * $outputs + $outputs;
    }

    /**
     * @param list<float> $inputs
     * @return list<float> values between -1 and 1
     */
    public function forward(array $inputs): array
    {
        if (count($inputs) !== $this->inputs) {
            throw new \InvalidArgumentException('Input count does not match network dimensions.');
        }

        $hiddenBiasStart = $this->inputs * $this->hidden;
        $outputWeightStart = $hiddenBiasStart + $this->hidden;
        $outputBiasStart = $outputWeightStart + $this->hidden * $this->outputs;

        $hiddenValues = $this->layer($inputs, $this->hidden, 0, $hiddenBiasStart);

        return $this->layer($hiddenValues, $this->outputs, $outputWeightStart, $outputBiasStart);
    }

    /**
     * One layer: neuron = tanh(w1·x1 + w2·x2 + ... + bias).
     * Weights of neuron n start at $weightStart + n·count($values), its bias is at $biasStart + n.
     */
    private function layer(array $values, int $neurons, int $weightStart, int $biasStart): array
    {
        $result = [];

        for ($n = 0; $n < $neurons; $n++) {
            $sum = $this->genome[$biasStart + $n];

            foreach ($values as $i => $value) {
                $sum += $this->genome[$weightStart + $n * count($values) + $i] * $value;
            }

            $result[] = tanh($sum);
        }

        return $result;
    }
}
