<?php

declare(strict_types=1);

namespace App\Neuro;

final class Simulation
{
    /** Score functions a run can choose: what the evolution is rewarded for. */
    public const SCORINGS = ['distance_time', 'distance', 'speed'];

    public function __construct(
        private TrackGrid $grid,
        private int $startX,
        private int $startY,
        private float $startAngle,
        private int $hidden,
        private array $config,
        private string $activation = 'tanh',
        private string $scoring = 'distance_time',
    ) {}

    /**
     * Run all genomes on the track and return their results in the same order.
     *
     * @param  list<list<float>>  $genomes
     * @return list<array{fitness: float, finished: bool, crashed: bool, steps: int, progress: float, path: list<array{float, float, float}>}>
     */
    public function run(array $genomes, bool $recordPaths = false): array
    {
        $results = [];

        foreach ($genomes as $genome) {
            $results[] = $this->drive($genome, $recordPaths);
        }

        return $results;
    }

    /**
     * Same drive as run(), also returning what the network saw and did at every path point.
     *
     * @param  list<float>  $genome
     * @return array{fitness: float, finished: bool, steps: int, path: list<array{float, float, float}>, trace: list<list<float>>}
     */
    public function trace(array $genome): array
    {
        return $this->drive($genome, true, true);
    }

    /**
     * @param  list<float>  $genome
     * @return array{fitness: float, finished: bool, steps: int, path: list<array{float, float, float}>, trace?: list<list<float>>}
     */
    private function drive(array $genome, bool $recordPaths, bool $trace = false): array
    {
        $network = new NeuralNetwork(
            $genome,
            $this->config['inputs'],
            $this->hidden,
            $this->config['outputs'],
            $this->activation,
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
        $traceRows = [];
        $lastPass = null;

        while ($car->alive && ! $car->finished && $car->steps < $this->config['max_steps']) {
            $sensors = $car->sensors($this->grid);
            $activations = $network->activations($sensors);
            if ($trace) {
                $lastPass = [$sensors, $activations];
            }
            [$steer, $throttle] = $activations['outputs'];
            $car->step($steer, $throttle, $this->grid);

            if ($recordPaths && $car->steps % $this->config['path_every'] === 0) {
                $path[] = [round($car->x, 2), round($car->y, 2), round($car->angle, 3)];

                if ($trace) {
                    $traceRows[] = $this->flatTrace($sensors, $activations);
                }
            }

            $distance = $this->grid->distanceToFinish((int) floor($car->x), (int) floor($car->y), $car->level);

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

            if ($trace) {
                // The final point belongs to the last pass; with no steps at all, look once at the current sensors.
                if ($lastPass === null) {
                    $lastSensors = $car->sensors($this->grid);
                    $lastPass = [$lastSensors, $network->activations($lastSensors)];
                }

                $traceRows[] = $this->flatTrace(...$lastPass);
            }
        }

        // Cells the car got closer to the finish, counted along the road.
        $distance = (float) ($startDistance - $best);
        $finishBonus = $car->finished ? $this->config['finish_bonus'] : 0;

        $fitness = match ($this->scoring) {
            // Only how far the car got: every finisher scores the same, so nothing asks for a faster lap.
            'distance' => $distance + $finishBonus,
            // Average speed (cells per step × 1000). It also rewards a fast crash: a badly chosen score on purpose.
            'speed' => ($car->steps > 0 ? 1000 * $distance / $car->steps : 0.0) + $finishBonus,
            // Get as far as possible, and once in the finish, every saved step counts.
            default => $distance + $finishBonus + ($car->finished ? $this->config['max_steps'] - $car->steps : 0),
        };

        $result = [
            'fitness' => $fitness,
            'finished' => $car->finished,
            // Left the road. A car that neither finished nor crashed stood still or ran out of steps.
            'crashed' => ! $car->alive,
            'steps' => $car->steps,
            // Share of the way from the start to the finish, 0 to 1.
            'progress' => $car->finished ? 1.0 : ($startDistance > 0 ? $distance / $startDistance : 0.0),
            'path' => $path,
        ];

        if ($trace) {
            $result['trace'] = $traceRows;
        }

        return $result;
    }

    /**
     * Inputs, hidden values and outputs of one pass as a flat row, rounded for storage.
     *
     * @param  list<float>  $sensors
     * @param  array{hidden: list<float>, outputs: list<float>}  $activations
     * @return list<float>
     */
    private function flatTrace(array $sensors, array $activations): array
    {
        $row = [];

        foreach ([...$sensors, ...$activations['hidden'], ...$activations['outputs']] as $value) {
            $row[] = round($value, 3);
        }

        return $row;
    }
}
