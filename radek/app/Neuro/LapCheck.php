<?php

declare(strict_types=1);

namespace App\Neuro;

/**
 * Drives a player's lap again on the server from the keys they pressed (F23).
 *
 * The browser sends one character per simulation step. Character = (steer + 1) * 3 + (throttle + 1),
 * so '0' is left + brake, '4' is no key and '8' is right + throttle. The same Car::step() that
 * drives the AI cars replays them; only a lap that reaches the finish on its last step counts.
 */
final class LapCheck
{
    /** @return int|null number of steps of the lap, or null when the keys do not lead to the finish */
    public static function steps(TrackGrid $grid, int $startX, int $startY, float $startAngle, string $inputs, array $config): ?int
    {
        $maxSteps = $config['max_steps'] ?? config('neuro.max_steps');
        if ($inputs === '' || strlen($inputs) > $maxSteps || ! ctype_digit($inputs)) {
            return null;
        }

        $car = new Car($startX + 0.5, $startY + 0.5, $startAngle, $config);

        foreach (str_split($inputs) as $key) {
            $code = (int) $key;
            if ($code > 8 || $car->finished || ! $car->alive) {
                return null; // an unknown key, or keys sent after the lap had already ended
            }

            $steer = intdiv($code, 3) - 1;
            $throttle = $code % 3 - 1;
            $car->step($steer, $throttle, $grid);
        }

        return $car->finished ? $car->steps : null;
    }
}
