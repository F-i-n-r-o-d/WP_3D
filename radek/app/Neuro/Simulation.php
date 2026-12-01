<?php

declare(strict_types=1);

namespace App\Neuro;

final class Simulation
{
    public function __construct(
        private TrackGrid $grid,
        private int $startX,
        private int $startY,
        private float $startAngle,
        private int $hidden,
        private array $config,
    ) {
    }

    /**
     * Run all genomes on the track and return their results in the same order.
     *
     * @param list<list<float>> $genomes
     * @return list<array{fitness: float, finished: bool, steps: int, path: list<array{float, float, float}>}>
     */
    public function run(array $genomes, bool $recordPaths = false): array
    {
        $results = [];

        foreach ($genomes as $genome) {
            $results[] = $this->drive($genome, $recordPaths);
        }

        return $results;
    }

    private function drive(array $genome, bool $recordPaths): array
    {
        $network = new NeuralNetwork(
            $genome,
            $this->config['inputs'],
            $this->hidden,
            $this->config['outputs'],
        );

        $car = new Car(
            $this->startX + 0.5,
            $this->startY + 0.5,
            $this->startAngle,
            $this->config,
        );

        $startDistance = $this->grid->distanceToFinish($this->startX, $this->startY) ?? 0;
        $best = $startDistance;
        $stall = 0;
        $path = [];

        while ($car->alive && ! $car->finished && $car->steps < $this->config['max_steps']) {
            [$steer, $throttle] = $network->forward($car->sensors($this->grid));
            $car->step($steer, $throttle, $this->grid);

            if ($recordPaths && $car->steps % $this->config['path_every'] === 0) {
                $path[] = [round($car->x, 2), round($car->y, 2), round($car->angle, 3)];
            }

            $distance = $this->grid->distanceToFinish((int) floor($car->x), (int) floor($car->y));

            if ($distance !== null && $distance < $best) {
                $best = $distance;
                $stall = 0;
            } else {
                $stall++;
            }

            if ($stall >= $this->config['stall_steps']) {
                break;
            }
        }

        if ($recordPaths) {
            $path[] = [round($car->x, 2), round($car->y, 2), round($car->angle, 3)];
        }

        $fitness = (float) ($startDistance - $best);

        if ($car->finished) {
            $fitness += $this->config['finish_bonus'] + ($this->config['max_steps'] - $car->steps);
        }

        return [
            'fitness' => $fitness,
            'finished' => $car->finished,
            'steps' => $car->steps,
            'path' => $path,
        ];
    }
}
