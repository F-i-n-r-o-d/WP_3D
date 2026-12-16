<?php

declare(strict_types=1);

namespace App\Neuro;

final class Car
{
    public float $speed = 0.0;

    public bool $alive = true;

    public bool $finished = false;

    public int $steps = 0;

    // An overlap keeps the level of the road the car entered from.
    public ?string $level = null;

    public function __construct(
        public float $x,
        public float $y,
        public float $angle,
        private array $config,
    ) {}

    /**
     * Cast 5 distance rays relative to the car heading, plus normalized speed.
     *
     * @return list<float>
     */
    public function sensors(TrackGrid $grid): array
    {
        $readings = [];
        $surface = $grid->cellAt((int) floor($this->x), (int) floor($this->y));
        $level = $this->roadLevel($surface);
        $range = (int) $this->config['sensor_range'];

        foreach ($this->config['sensor_angles_deg'] as $angleDeg) {
            $direction = $this->angle + deg2rad((float) $angleDeg);
            $distance = $range;

            for ($d = 1; $d <= $range; $d++) {
                $px = $this->x + cos($direction) * $d;
                $py = $this->y + sin($direction) * $d;

                if (! $grid->isDrivable((int) floor($px), (int) floor($py), $level)) {
                    $distance = $d;
                    break;
                }
            }

            $readings[] = $distance / $range;
        }

        $readings[] = $this->speed / $this->config['max_speed'];

        return $readings;
    }

    private function roadLevel(string $cell): ?string
    {
        return match ($cell) {
            'U', 'D' => $cell,
            'X' => $this->level,
            default => null,
        };
    }

    public function step(float $steer, float $throttle, TrackGrid $grid): void
    {
        if (! $this->alive || $this->finished) {
            return;
        }

        $cellX = (int) floor($this->x);
        $cellY = (int) floor($this->y);
        $cell = $grid->cellAt($cellX, $cellY);
        $this->level = $this->roadLevel($cell);
        $surface = $this->config['surfaces'][$this->level === null && $cell !== 'X' ? $cell : '#'];

        $this->angle += $steer * $this->config['max_turn'] * $surface['grip'];

        // Clamp speed between 0 and the surface-adjusted maximum speed.
        $maxSpeed = $this->config['max_speed'] * $surface['speed'];
        $nextSpeed = $this->speed + $throttle * $this->config['acceleration'];
        $this->speed = max(0.0, min($maxSpeed, $nextSpeed));

        $this->x += cos($this->angle) * $this->speed;
        $this->y += sin($this->angle) * $this->speed;
        $this->steps++;

        $newX = (int) floor($this->x);
        $newY = (int) floor($this->y);

        if (! $grid->isDrivable($newX, $newY, $this->level)) {
            $this->alive = false;
        } elseif ($grid->isFinish($newX, $newY)) {
            $this->finished = true;
        }
    }
}
