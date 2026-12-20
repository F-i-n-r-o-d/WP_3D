<?php

declare(strict_types=1);

namespace App\Neuro;

/**
 * Fully connected network with one hidden layer: inputs -> hidden -> outputs (tanh).
 * The hidden layer uses the activation function chosen for the run (tanh by default).
 *
 * The genome is one flat list of numbers, in this order:
 *   1. weights input -> hidden, neuron by neuron (hidden × inputs numbers)
 *   2. hidden biases (hidden numbers)
 *   3. weights hidden -> output, neuron by neuron (outputs × hidden numbers)
 *   4. output biases (outputs numbers)
 */
final class NeuralNetwork
{
    /** Activation functions a run can choose for the hidden layer. */
    public const ACTIVATIONS = ['tanh', 'relu', 'silu', 'sigmoid'];

    public function __construct(
        private array $genome,
        private int $inputs,
        private int $hidden,
        private int $outputs,
        private string $activation = 'tanh',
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
     * @param  list<float>  $inputs
     * @return list<float> steering and wanted speed, each between -1 and 1
     */
    public function forward(array $inputs): array
    {
        return $this->activations($inputs)['outputs'];
    }

    /**
     * The same pass as forward(), also returning the hidden layer values.
     *
     * @param  list<float>  $inputs
     * @return array{hidden: list<float>, outputs: list<float>} outputs are between -1 and 1
     */
    public function activations(array $inputs): array
    {
        if (count($inputs) !== $this->inputs) {
            throw new \InvalidArgumentException('Input count does not match network dimensions.');
        }

        $hiddenBiasStart = $this->inputs * $this->hidden;
        $outputWeightStart = $hiddenBiasStart + $this->hidden;
        $outputBiasStart = $outputWeightStart + $this->hidden * $this->outputs;

        $hiddenValues = $this->layer($inputs, $this->hidden, 0, $hiddenBiasStart, $this->activation);

        return [
            'hidden' => $hiddenValues,
            // The outputs always use tanh: steering and wanted speed must stay between -1 and 1.
            'outputs' => $this->layer($hiddenValues, $this->outputs, $outputWeightStart, $outputBiasStart, 'tanh'),
        ];
    }

    /**
     * What a neuron does with its weighted sum. Without this bend the whole network
     * would be one straight line and could not learn a curve.
     */
    public static function activate(string $activation, float $sum): float
    {
        return match ($activation) {
            'relu' => max(0.0, $sum),               // negative sums become 0, positive ones pass unchanged
            'silu' => $sum / (1.0 + exp(-$sum)),    // x · sigmoid(x): a ReLU with a smooth bend
            'sigmoid' => 1.0 / (1.0 + exp(-$sum)),  // squeezes the sum between 0 and 1
            default => tanh($sum),                  // squeezes the sum between -1 and 1
        };
    }

    /**
     * One layer: neuron = activation(w1·x1 + w2·x2 + ... + bias).
     * Weights of neuron n start at $weightStart + n·count($values), its bias is at $biasStart + n.
     */
    private function layer(array $values, int $neurons, int $weightStart, int $biasStart, string $activation): array
    {
        $result = [];

        for ($n = 0; $n < $neurons; $n++) {
            $sum = $this->genome[$biasStart + $n];

            foreach ($values as $i => $value) {
                $sum += $this->genome[$weightStart + $n * count($values) + $i] * $value;
            }

            $result[] = self::activate($activation, $sum);
        }

        return $result;
    }
}
